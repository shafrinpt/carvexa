<?php

namespace App\Services;

use App\Events\BookingChanged;
use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\CarvexaNotification;
use App\Support\Reference;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class BookingService
{
    public function __construct(
        private AvailabilityService $availability,
        private PricingService $pricing,
        private RefundService $refunds,
        private InvoiceService $invoices,
        private SettingsService $settings,
        private AuditLogger $audit,
    ) {}

    /**
     * Create a booking (online or walk-in). Capacity check + insert happen under a bay lock so two
     * concurrent requests can never claim the same bay/time.
     *
     * @param  array{service_ids?:int[], package_ids?:int[], coupon_code?:?string, scheduled_start:string,
     *               payment_preference?:string, customer_notes?:?string, internal_notes?:?string, service_bay_id?:?int}  $data
     */
    public function create(User $customer, Vehicle $vehicle, array $data, string $source, ?User $actor = null): Booking
    {
        if ($vehicle->user_id !== $customer->id) {
            throw new BusinessRuleException('Vehicle does not belong to this customer.', 422);
        }

        $isWalkIn = $source === 'walk_in';
        $quote = $this->pricing->quote($vehicle->loadMissing('vehicleType'), $data['service_ids'] ?? [], $data['package_ids'] ?? [], $data['coupon_code'] ?? null, $customer);
        $start = CarbonImmutable::parse($data['scheduled_start'])->setSecond(0);

        $preference = $isWalkIn ? 'at_station' : ($data['payment_preference'] ?? 'online');
        if ($preference === 'at_station' && ! $isWalkIn && ! $this->settings->get('booking.allow_pay_at_station', true)) {
            throw new BusinessRuleException('Pay at station is currently disabled. Please pay online.');
        }

        $booking = DB::transaction(function () use ($customer, $vehicle, $data, $source, $actor, $quote, $start, $isWalkIn, $preference) {
            $this->availability->lockBays();
            $bay = $this->availability->assertAndPickBay(
                $start, $quote['duration_minutes'], $quote['category_ids'], null, ! $isWalkIn, $data['service_bay_id'] ?? null
            );

            if ($quote['coupon']) {
                $this->lockAndRecheckCoupon($quote['coupon']);
            }

            $status = ($isWalkIn || $preference === 'at_station') ? 'confirmed' : 'pending';
            $booking = Booking::create([
                'reference' => Reference::unique('CVX', Booking::class),
                'user_id' => $customer->id,
                'vehicle_id' => $vehicle->id,
                'service_bay_id' => $bay->id,
                'coupon_id' => $quote['coupon']?->id,
                'source' => $source,
                'status' => $status,
                'payment_preference' => $preference,
                'scheduled_start' => $start,
                'scheduled_end' => $start->addMinutes($quote['duration_minutes']),
                'duration_minutes' => $quote['duration_minutes'],
                'subtotal' => $quote['subtotal'],
                'discount_amount' => $quote['discount_amount'],
                'tax_amount' => $quote['tax_amount'],
                'total_amount' => $quote['total_amount'],
                'customer_notes' => $data['customer_notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
                'created_by' => $actor?->id ?? $customer->id,
            ]);
            $booking->items()->createMany($quote['items']);
            $booking->statusHistory()->create(['to_status' => $status, 'note' => $isWalkIn ? 'Walk-in booking created' : 'Booking created', 'changed_by' => $actor?->id ?? $customer->id]);

            if ($quote['coupon']) {
                CouponRedemption::create(['coupon_id' => $quote['coupon']->id, 'user_id' => $customer->id, 'booking_id' => $booking->id, 'discount_amount' => $quote['discount_amount']]);
                $quote['coupon']->increment('used_count');
            }

            return $booking;
        });

        $this->audit->log($isWalkIn ? 'booking.walk_in_created' : 'booking.created', $booking, [], ['reference' => $booking->reference, 'total' => $booking->total_amount]);
        BookingChanged::dispatch($booking, 'created');
        $customer->notify(new CarvexaNotification(
            'booking',
            $booking->status === 'confirmed' ? 'Booking confirmed' : 'Booking received',
            "Your booking {$booking->reference} for {$booking->scheduled_start->format('D, d M Y \a\t h:i A')} has been ".($booking->status === 'confirmed' ? 'confirmed.' : 'received. Complete the payment to confirm your slot.'),
            $this->customerUrl("/account/bookings/{$booking->id}"),
            'View booking',
            ['booking_id' => $booking->id],
        ));

        return $booking->load(['items', 'vehicle.vehicleType', 'bay']);
    }

    public function reschedule(Booking $booking, string $newStart, User $actor): Booking
    {
        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            throw new BusinessRuleException('Only pending or confirmed bookings can be rescheduled.');
        }

        $byCustomer = $actor->isCustomer();
        if ($byCustomer) {
            $max = (int) $this->settings->get('booking.max_reschedules', 2);
            if ($booking->reschedule_count >= $max) {
                throw new BusinessRuleException("A booking can be rescheduled at most {$max} times. Please contact us for help.");
            }
            $cutoff = (int) $this->settings->get('booking.reschedule_cutoff_hours', 4);
            if (now()->diffInHours($booking->scheduled_start, false) < $cutoff) {
                throw new BusinessRuleException("Rescheduling closes {$cutoff} hours before the slot.");
            }
        }

        $start = CarbonImmutable::parse($newStart)->setSecond(0);
        $categoryIds = $this->categoryIdsFor($booking);
        $old = ['scheduled_start' => $booking->scheduled_start->toIso8601String(), 'service_bay_id' => $booking->service_bay_id];

        DB::transaction(function () use ($booking, $start, $categoryIds, $byCustomer, $actor) {
            $this->availability->lockBays();
            $bay = $this->availability->assertAndPickBay($start, $booking->duration_minutes, $categoryIds, $booking->id, $byCustomer);
            $booking->update([
                'scheduled_start' => $start,
                'scheduled_end' => $start->addMinutes($booking->duration_minutes),
                'service_bay_id' => $bay->id,
                'reschedule_count' => $booking->reschedule_count + 1,
            ]);
            $booking->statusHistory()->create(['from_status' => $booking->status, 'to_status' => $booking->status, 'note' => 'Rescheduled to '.$start->format('d M Y h:i A'), 'changed_by' => $actor->id]);
        });

        $this->audit->log('booking.rescheduled', $booking, $old, ['scheduled_start' => $booking->scheduled_start->toIso8601String(), 'service_bay_id' => $booking->service_bay_id]);
        BookingChanged::dispatch($booking, 'rescheduled');
        $booking->user->notify(new CarvexaNotification('booking', 'Booking rescheduled',
            "Booking {$booking->reference} is now scheduled for {$booking->scheduled_start->format('D, d M Y \a\t h:i A')}.",
            $this->customerUrl("/account/bookings/{$booking->id}"), 'View booking', ['booking_id' => $booking->id]));

        return $booking->fresh(['items', 'vehicle.vehicleType', 'bay']);
    }

    /** Cancels and, when paid, refunds per policy (customer) or the given amount (back-office). */
    public function cancel(Booking $booking, User $actor, ?string $reason = null, ?float $refundOverride = null): Booking
    {
        if (! in_array($booking->status, ['pending', 'confirmed'], true)) {
            throw new BusinessRuleException('This booking can no longer be cancelled.');
        }

        $byCustomer = $actor->isCustomer();
        if ($byCustomer) {
            $cutoff = (int) $this->settings->get('booking.cancellation_cutoff_hours', 2);
            if (now()->diffInMinutes($booking->scheduled_start, false) < $cutoff * 60) {
                throw new BusinessRuleException("Online cancellation closes {$cutoff} hours before the slot. Please call us.");
            }
        }

        $refundAmount = $byCustomer || $refundOverride === null
            ? $this->refunds->cancellationRefundAmount($booking, ! $byCustomer)
            : $refundOverride;

        DB::transaction(function () use ($booking, $actor, $reason) {
            $from = $booking->status;
            $booking->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            $booking->statusHistory()->create(['from_status' => $from, 'to_status' => 'cancelled', 'note' => $reason, 'changed_by' => $actor->id]);
            if ($booking->coupon_id) {
                Coupon::whereKey($booking->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                CouponRedemption::where('booking_id', $booking->id)->delete();
            }
        });

        if ($refundAmount > 0) {
            $this->refunds->refundBooking($booking, $refundAmount, 'Cancellation: '.($reason ?: 'no reason given'), $actor);
        }

        $this->audit->log('booking.cancelled', $booking, [], ['reason' => $reason, 'refund' => $refundAmount]);
        BookingChanged::dispatch($booking, 'cancelled');
        $booking->user->notify(new CarvexaNotification('booking', 'Booking cancelled',
            "Booking {$booking->reference} has been cancelled.".($refundAmount > 0 ? ' A refund of ₹'.number_format($refundAmount, 2).' has been initiated.' : ''),
            $this->customerUrl("/account/bookings/{$booking->id}"), 'View booking', ['booking_id' => $booking->id]));

        return $booking->fresh(['items', 'refunds', 'payments']);
    }

    public function transition(Booking $booking, string $to, User $actor, ?string $note = null): Booking
    {
        if ($to === 'cancelled') {
            return $this->cancel($booking, $actor, $note);
        }
        if (! $booking->canTransitionTo($to)) {
            throw new BusinessRuleException("Cannot move a {$booking->status} booking to {$to}.");
        }

        $from = $booking->status;
        $attrs = ['status' => $to];
        if ($to === 'in_progress') {
            $attrs['started_at'] = now();
        }
        if ($to === 'completed') {
            $attrs['completed_at'] = now();
        }

        DB::transaction(function () use ($booking, $attrs, $from, $to, $note, $actor) {
            $booking->update($attrs);
            $booking->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'note' => $note, 'changed_by' => $actor->id]);
        });

        if ($to === 'completed') {
            $this->invoices->ensureFor($booking);
        }

        $this->audit->log('booking.status_changed', $booking, ['status' => $from], ['status' => $to, 'note' => $note]);
        BookingChanged::dispatch($booking, 'status');

        $messages = [
            'confirmed' => 'is confirmed. See you soon!',
            'in_progress' => 'is now being serviced in bay '.($booking->bay?->code ?? '').'.',
            'completed' => 'is complete. Your car is ready for pickup — we would love your review!',
            'no_show' => 'was marked as a no-show.',
        ];
        $booking->user->notify(new CarvexaNotification('booking', 'Booking '.str_replace('_', ' ', $to),
            "Booking {$booking->reference} ".($messages[$to] ?? "is now {$to}."),
            $this->customerUrl("/account/bookings/{$booking->id}"), 'Track booking', ['booking_id' => $booking->id]));

        return $booking->fresh(['items', 'vehicle.vehicleType', 'bay', 'statusHistory']);
    }

    /** Releases slots held by online bookings that were never paid. */
    public function expireUnpaid(): int
    {
        $minutes = (int) $this->settings->get('booking.unpaid_hold_minutes', 30);
        $count = 0;
        Booking::where('status', 'pending')->where('payment_status', 'unpaid')->where('payment_preference', 'online')
            ->where('created_at', '<', now()->subMinutes($minutes))
            ->each(function (Booking $b) use (&$count) {
                $b->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => 'Payment not completed in time']);
                $b->statusHistory()->create(['from_status' => 'pending', 'to_status' => 'cancelled', 'note' => 'Auto-cancelled: unpaid']);
                if ($b->coupon_id) {
                    Coupon::whereKey($b->coupon_id)->where('used_count', '>', 0)->decrement('used_count');
                    CouponRedemption::where('booking_id', $b->id)->delete();
                }
                BookingChanged::dispatch($b, 'expired');
                $count++;
            });

        return $count;
    }

    public function categoryIdsFor(Booking $booking): array
    {
        $booking->loadMissing(['items.service:id,service_category_id', 'items.package.services:id,service_category_id']);

        return $booking->items->flatMap(fn ($i) => $i->service
            ? [$i->service->service_category_id]
            : ($i->package?->services->pluck('service_category_id')->all() ?? []))->unique()->values()->all();
    }

    private function lockAndRecheckCoupon(Coupon $coupon): void
    {
        $fresh = Coupon::whereKey($coupon->id)->lockForUpdate()->first();
        if ($fresh->usage_limit !== null && $fresh->used_count >= $fresh->usage_limit) {
            throw new BusinessRuleException('This coupon has just reached its usage limit.', 422, 'invalid_coupon');
        }
    }

    private function customerUrl(string $path): string
    {
        return rtrim(config('carvexa.customer_url'), '/').$path;
    }
}
