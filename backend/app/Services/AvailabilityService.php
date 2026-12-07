<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\SlotUnavailableException;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\BusinessHour;
use App\Models\ServiceBay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Centralised availability engine shared by online bookings, walk-ins and reschedules.
 *
 * Capacity model: each active service bay can host one booking at a time. A bay is eligible for a
 * booking if it has no category restrictions, or it supports every category in the booking.
 */
class AvailabilityService
{
    public function __construct(private SettingsService $settings) {}

    /**
     * Slots for a date. Each slot reports how many eligible bays are free for the full duration.
     *
     * @return array{date:string, is_open:bool, opens_at:?string, closes_at:?string, slots:array<int,array>}
     */
    public function slotsForDate(string $date, int $durationMinutes, array $categoryIds = [], ?int $excludeBookingId = null, bool $enforceLeadTime = true): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        [$open, $close] = $this->openingWindow($day);
        $result = ['date' => $day->toDateString(), 'is_open' => $open !== null, 'opens_at' => $open?->format('H:i'),
            'closes_at' => $close?->format('H:i'), 'slots' => []];

        if ($open === null || $day->gt(now()->startOfDay()->addDays((int) $this->settings->get('booking.max_advance_days', 30)))) {
            $result['is_open'] = $open !== null;

            return $result;
        }

        $bays = $this->eligibleBays($categoryIds);
        $bookings = $this->blockingBookings($open, $close, $excludeBookingId)->groupBy('service_bay_id');
        $blocks = AvailabilityBlock::where('starts_at', '<', $close)->where('ends_at', '>', $open)->get();
        $interval = max(5, (int) $this->settings->get('booking.slot_interval_minutes', 30));
        $earliest = $enforceLeadTime ? now()->toImmutable()->addMinutes((int) $this->settings->get('booking.min_lead_minutes', 60)) : now()->toImmutable();

        for ($start = $open; $start->addMinutes($durationMinutes)->lte($close); $start = $start->addMinutes($interval)) {
            $end = $start->addMinutes($durationMinutes);
            $free = $start->lt($earliest) ? 0 : $bays->filter(
                fn (ServiceBay $bay) => $this->bayIsFree($bay->id, $start, $end, $bookings, $blocks)
            )->count();
            $result['slots'][] = [
                'start' => $start->toIso8601String(),
                'end' => $end->toIso8601String(),
                'time' => $start->format('H:i'),
                'available_bays' => $free,
                'is_available' => $free > 0,
            ];
        }

        return $result;
    }

    /**
     * Validates a requested window against business hours / lead time, then returns a free bay.
     * MUST be called inside a DB transaction after lockBays() to be race-free.
     */
    public function assertAndPickBay(CarbonImmutable $start, int $durationMinutes, array $categoryIds, ?int $excludeBookingId = null, bool $enforceLeadTime = true, ?int $preferredBayId = null): ServiceBay
    {
        $end = $start->addMinutes($durationMinutes);
        [$open, $close] = $this->openingWindow($start->startOfDay());

        if ($open === null) {
            throw new BusinessRuleException('The station is closed on the selected date.', 422, 'closed');
        }
        if ($start->lt($open) || $end->gt($close)) {
            throw new BusinessRuleException("Booking must fit within business hours ({$open->format('H:i')}–{$close->format('H:i')}).", 422, 'outside_hours');
        }
        if ($enforceLeadTime) {
            $earliest = now()->addMinutes((int) $this->settings->get('booking.min_lead_minutes', 60));
            if ($start->lt($earliest)) {
                throw new BusinessRuleException('Please choose a slot at least '.$this->settings->get('booking.min_lead_minutes', 60).' minutes from now.', 422, 'lead_time');
            }
            if ($start->gt(now()->addDays((int) $this->settings->get('booking.max_advance_days', 30))->endOfDay())) {
                throw new BusinessRuleException('Bookings can only be made '.$this->settings->get('booking.max_advance_days', 30).' days in advance.', 422, 'too_far');
            }
        } elseif ($end->lt(now())) {
            throw new BusinessRuleException('Cannot create a booking in the past.', 422, 'past');
        }

        $bays = $this->eligibleBays($categoryIds);
        if ($preferredBayId) {
            $bays = $bays->where('id', $preferredBayId)->values();
        }
        $bookings = $this->blockingBookings($start, $end, $excludeBookingId)->groupBy('service_bay_id');
        $blocks = AvailabilityBlock::where('starts_at', '<', $end)->where('ends_at', '>', $start)->get();

        $bay = $bays->first(fn (ServiceBay $bay) => $this->bayIsFree($bay->id, $start, $end, $bookings, $blocks));
        if (! $bay) {
            throw new SlotUnavailableException;
        }

        return $bay;
    }

    /** Pessimistic lock that serialises every booking mutation competing for capacity. */
    public function lockBays(): void
    {
        ServiceBay::query()->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
    }

    /** @return array{0:?CarbonImmutable,1:?CarbonImmutable} */
    public function openingWindow(CarbonImmutable $day): array
    {
        $hours = BusinessHour::where('day_of_week', $day->dayOfWeek)->first();
        if (! $hours || $hours->is_closed || ! $hours->opens_at || ! $hours->closes_at) {
            return [null, null];
        }

        // A full-day station-wide block (holiday) closes the station.
        $dayBlock = AvailabilityBlock::whereNull('service_bay_id')
            ->where('starts_at', '<=', $day->setTimeFromTimeString($hours->opens_at))
            ->where('ends_at', '>=', $day->setTimeFromTimeString($hours->closes_at))
            ->exists();
        if ($dayBlock) {
            return [null, null];
        }

        return [$day->setTimeFromTimeString($hours->opens_at), $day->setTimeFromTimeString($hours->closes_at)];
    }

    public function eligibleBays(array $categoryIds): Collection
    {
        $categoryIds = array_values(array_unique(array_filter($categoryIds)));

        return ServiceBay::with('categories:id')->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            ->filter(function (ServiceBay $bay) use ($categoryIds) {
                $supported = $bay->categories->pluck('id')->all();

                return $supported === [] || array_diff($categoryIds, $supported) === [];
            })->values();
    }

    private function blockingBookings(CarbonImmutable $from, CarbonImmutable $to, ?int $excludeId): Collection
    {
        return Booking::query()
            ->whereIn('status', Booking::BLOCKING_STATUSES)
            ->whereNotNull('service_bay_id')
            ->where('scheduled_start', '<', $to)
            ->where('scheduled_end', '>', $from)
            ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
            ->get(['id', 'service_bay_id', 'scheduled_start', 'scheduled_end']);
    }

    private function bayIsFree(int $bayId, CarbonImmutable $start, CarbonImmutable $end, Collection $bookingsByBay, Collection $blocks): bool
    {
        foreach ($bookingsByBay->get($bayId, collect()) as $b) {
            if ($b->scheduled_start->lt($end) && $b->scheduled_end->gt($start)) {
                return false;
            }
        }
        foreach ($blocks as $block) {
            if (($block->service_bay_id === null || $block->service_bay_id === $bayId)
                && $block->starts_at->lt($end) && $block->ends_at->gt($start)) {
                return false;
            }
        }

        return true;
    }
}
