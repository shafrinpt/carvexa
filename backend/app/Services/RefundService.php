<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Throwable;

class RefundService
{
    public function __construct(
        private PaymentGateway $gateway,
        private SettingsService $settings,
        private AuditLogger $audit,
    ) {}

    /**
     * Refund owed on cancellation. Back-office cancellations refund in full; customer cancellations follow
     * the configured policy (full ≥ X hours before, partial % until the cut-off, nothing after).
     */
    public function cancellationRefundAmount(Booking $booking, bool $fullRefund = false): float
    {
        $refundable = $this->refundableAmount($booking);
        if ($refundable <= 0) {
            return 0.0;
        }
        if ($fullRefund) {
            return $refundable;
        }

        $hours = now()->diffInMinutes($booking->scheduled_start, false) / 60;
        $fullHours = (int) $this->settings->get('booking.full_refund_hours', 24);
        $cutoff = (int) $this->settings->get('booking.cancellation_cutoff_hours', 2);
        $percent = (float) $this->settings->get('booking.partial_refund_percent', 50);

        return match (true) {
            $hours >= $fullHours => $refundable,
            $hours >= $cutoff => Money::round($refundable * $percent / 100),
            default => 0.0,
        };
    }

    public function refundableAmount(Booking $booking): float
    {
        return Money::round((float) $booking->payments()->whereIn('status', ['paid', 'partially_refunded'])
            ->get()->sum(fn (Payment $p) => $p->refundableAmount()));
    }

    /** Spreads a refund across the booking's payments (newest first). Gateway refunds go via Razorpay. */
    public function refundBooking(Booking $booking, float $amount, string $reason, User $actor): array
    {
        $amount = Money::round($amount);
        $refundable = $this->refundableAmount($booking);
        if ($amount <= 0 || $amount > $refundable) {
            throw new BusinessRuleException('Refund amount must be between ₹0.01 and ₹'.number_format($refundable, 2).'.');
        }

        $created = [];
        $remaining = $amount;
        $payments = $booking->payments()->whereIn('status', ['paid', 'partially_refunded'])->latest('paid_at')->get();

        foreach ($payments as $payment) {
            if ($remaining <= 0) {
                break;
            }
            $portion = min($remaining, $payment->refundableAmount());
            if ($portion <= 0) {
                continue;
            }
            $created[] = $this->refundPayment($payment, $portion, $reason, $actor);
            $remaining = Money::round($remaining - $portion);
        }

        app(PaymentService::class)->syncBooking($booking);

        return $created;
    }

    private function refundPayment(Payment $payment, float $amount, string $reason, User $actor): Refund
    {
        $refund = DB::transaction(function () use ($payment, $amount, $reason, $actor) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            $refund = Refund::create([
                'payment_id' => $payment->id, 'booking_id' => $payment->booking_id, 'amount' => $amount,
                'reason' => $reason, 'status' => 'pending', 'requested_by' => $actor->id,
            ]);
            $refunded = Money::round((float) $payment->refunded_amount + $amount);
            $payment->update([
                'refunded_amount' => $refunded,
                'status' => $refunded >= (float) $payment->amount ? 'refunded' : 'partially_refunded',
            ]);

            return $refund;
        });

        if ($payment->method === 'razorpay' && $payment->gateway_payment_id) {
            try {
                $result = $this->gateway->refund($payment->gateway_payment_id, Money::toPaise($amount), ['refund_id' => (string) $refund->id]);
                $refund->update(['gateway_refund_id' => $result['id'], 'status' => $result['status'] === 'processed' ? 'processed' : 'pending',
                    'processed_by' => $actor->id, 'processed_at' => $result['status'] === 'processed' ? now() : null]);
            } catch (Throwable $e) {
                report($e);
                $refund->update(['status' => 'failed', 'meta' => ['error' => $e->getMessage()]]);
            }
        } else {
            // Cash / card-terminal / UPI refunds are settled at the counter.
            $refund->update(['status' => 'processed', 'processed_by' => $actor->id, 'processed_at' => now()]);
        }

        $this->audit->log('refund.created', $refund, [], ['amount' => $amount, 'status' => $refund->status]);

        return $refund;
    }

    /** Retries a failed gateway refund. */
    public function retry(Refund $refund, User $actor): Refund
    {
        if ($refund->status !== 'failed') {
            throw new BusinessRuleException('Only failed refunds can be retried.');
        }
        $payment = $refund->payment;
        $result = $this->gateway->refund($payment->gateway_payment_id, Money::toPaise((float) $refund->amount), ['refund_id' => (string) $refund->id]);
        $refund->update(['gateway_refund_id' => $result['id'], 'status' => $result['status'] === 'processed' ? 'processed' : 'pending', 'processed_by' => $actor->id]);
        $this->audit->log('refund.retried', $refund);

        return $refund;
    }
}
