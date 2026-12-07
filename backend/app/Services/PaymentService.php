<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Events\BookingChanged;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Notifications\CarvexaNotification;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(
        private PaymentGateway $gateway,
        private InvoiceService $invoices,
        private AuditLogger $audit,
    ) {}

    public function amountDue(Booking $booking): float
    {
        return Money::round(max(0, (float) $booking->total_amount - $booking->amountPaid()));
    }

    /** Creates a gateway order for the outstanding amount and returns checkout options for the browser. */
    public function initiate(Booking $booking, User $user): array
    {
        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            throw new BusinessRuleException('Payment is not allowed for this booking.');
        }
        $due = $this->amountDue($booking);
        if ($due <= 0) {
            throw new BusinessRuleException('This booking is already fully paid.');
        }
        if (! $this->gateway->isConfigured()) {
            throw new BusinessRuleException('Online payments are not configured yet. Please choose "Pay at station" or contact support.', 503, 'gateway_unconfigured');
        }

        // Re-use an open order for the same amount to avoid duplicate orders on retries.
        $payment = $booking->payments()->where('status', 'created')->where('method', 'razorpay')->where('amount', $due)->latest()->first();
        if (! $payment) {
            $order = $this->gateway->createOrder(Money::toPaise($due), $booking->reference, ['booking_id' => (string) $booking->id]);
            $payment = $booking->payments()->create([
                'user_id' => $booking->user_id, 'method' => 'razorpay', 'gateway_order_id' => $order['id'],
                'amount' => $due, 'currency' => 'INR', 'status' => 'created',
            ]);
        }

        return [
            'key' => $this->gateway->publicKey(),
            'order_id' => $payment->gateway_order_id,
            'amount' => Money::toPaise($due),
            'currency' => 'INR',
            'name' => 'Carvexa',
            'description' => "Booking {$booking->reference}",
            'prefill' => ['name' => $user->name, 'email' => $user->email, 'contact' => $user->phone],
            'payment_id' => $payment->id,
        ];
    }

    /** Verifies the Razorpay checkout signature server-side before marking anything as paid. */
    public function verify(Booking $booking, string $orderId, string $paymentId, string $signature): Payment
    {
        $payment = $booking->payments()->where('gateway_order_id', $orderId)->first();
        if (! $payment) {
            throw new BusinessRuleException('Unknown payment order.', 404);
        }
        if ($payment->status === 'paid') {
            return $payment;
        }
        if (! $this->gateway->verifyPaymentSignature($orderId, $paymentId, $signature)) {
            $payment->update(['status' => 'failed', 'failure_reason' => 'Signature verification failed']);
            $this->audit->log('payment.signature_failed', $payment, [], ['order_id' => $orderId]);
            throw new BusinessRuleException('Payment verification failed. If money was debited it will be auto-reversed by your bank.', 422, 'signature_invalid');
        }

        return $this->markPaid($payment, $paymentId, $signature);
    }

    public function markPaid(Payment $payment, string $gatewayPaymentId, ?string $signature = null): Payment
    {
        DB::transaction(function () use ($payment, $gatewayPaymentId, $signature) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($payment->status === 'paid') {
                return;
            }
            $payment->update(['status' => 'paid', 'gateway_payment_id' => $gatewayPaymentId, 'gateway_signature' => $signature,
                'paid_at' => now(), 'verified_at' => now()]);
            $this->syncBooking($payment->booking);
        });

        $payment->refresh();
        $this->audit->log('payment.captured', $payment, [], ['amount' => $payment->amount, 'method' => $payment->method]);
        $booking = $payment->booking;
        BookingChanged::dispatch($booking, 'payment');
        $booking->user->notify(new CarvexaNotification('payment', 'Payment received',
            '₹'.number_format((float) $payment->amount, 2)." received for booking {$booking->reference}. Thank you!",
            rtrim(config('carvexa.customer_url'), '/')."/account/bookings/{$booking->id}", 'View invoice',
            ['booking_id' => $booking->id]));

        return $payment;
    }

    /** Cash/card/UPI collected at the counter (walk-ins or pay-at-station). */
    public function recordManual(Booking $booking, string $method, float $amount, User $actor, ?string $note = null): Payment
    {
        $due = $this->amountDue($booking);
        if ($amount <= 0 || Money::round($amount) > $due) {
            throw new BusinessRuleException('Amount must be greater than zero and not exceed the amount due (₹'.number_format($due, 2).').');
        }
        if (in_array($booking->status, ['cancelled', 'no_show'], true)) {
            throw new BusinessRuleException('Cannot record payment for a cancelled booking.');
        }

        $payment = DB::transaction(function () use ($booking, $method, $amount, $actor, $note) {
            $payment = $booking->payments()->create([
                'user_id' => $booking->user_id, 'method' => $method, 'amount' => Money::round($amount), 'currency' => 'INR',
                'status' => 'paid', 'paid_at' => now(), 'verified_at' => now(), 'recorded_by' => $actor->id,
                'meta' => $note ? ['note' => $note] : null,
            ]);
            $this->syncBooking($booking);

            return $payment;
        });

        $this->audit->log('payment.recorded', $payment, [], ['amount' => $payment->amount, 'method' => $method]);
        BookingChanged::dispatch($booking->fresh(), 'payment');

        return $payment;
    }

    /** Razorpay webhook: idempotent handling of captured payments, failures and processed refunds. */
    public function handleWebhook(array $event): void
    {
        $type = $event['event'] ?? '';
        $entity = $event['payload']['payment']['entity'] ?? null;

        if ($type === 'payment.captured' && $entity) {
            $payment = Payment::where('gateway_order_id', $entity['order_id'] ?? '')->first();
            if ($payment && $payment->status !== 'paid' && Money::toPaise((float) $payment->amount) === (int) $entity['amount']) {
                $this->markPaid($payment, $entity['id']);
            }
        } elseif ($type === 'payment.failed' && $entity) {
            Payment::where('gateway_order_id', $entity['order_id'] ?? '')->where('status', 'created')
                ->update(['status' => 'failed', 'failure_reason' => $entity['error_description'] ?? 'Payment failed']);
        } elseif (str_starts_with($type, 'refund.')) {
            $refund = $event['payload']['refund']['entity'] ?? null;
            if ($refund) {
                Refund::where('gateway_refund_id', $refund['id'])->update([
                    'status' => $type === 'refund.failed' ? 'failed' : 'processed',
                    'processed_at' => now(),
                ]);
            }
        }
    }

    /** Recomputes booking payment status from its payments; confirms pending bookings when fully paid. */
    public function syncBooking(Booking $booking): void
    {
        $booking->refresh();
        $paid = $booking->amountPaid();
        $refunded = (float) $booking->payments()->sum('refunded_amount');

        $status = match (true) {
            $refunded > 0 && $refunded >= $paid => 'refunded',
            $refunded > 0 => 'partially_refunded',
            $paid > 0 && Money::round($paid) >= Money::round((float) $booking->total_amount) => 'paid',
            default => 'unpaid',
        };
        $booking->update(['payment_status' => $status, 'refunded_amount' => Money::round($refunded)]);

        if ($status === 'paid' && $booking->status === 'pending') {
            $booking->update(['status' => 'confirmed']);
            $booking->statusHistory()->create(['from_status' => 'pending', 'to_status' => 'confirmed', 'note' => 'Payment received']);
        }
        if ($status === 'paid') {
            $this->invoices->ensureFor($booking);
        }
    }
}
