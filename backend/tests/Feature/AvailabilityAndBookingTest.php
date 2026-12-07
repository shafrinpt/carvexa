<?php

namespace Tests\Feature;

use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceBay;
use Tests\TestCase;

class AvailabilityAndBookingTest extends TestCase
{
    private function book($user, $vehicle, string $start, array $serviceSlugs = ['periodic-service'], string $pref = 'at_station')
    {
        return $this->actingAsUser($user)->postJson('/api/v1/customer/bookings', [
            'vehicle_id' => $vehicle->id,
            'service_ids' => Service::whereIn('slug', $serviceSlugs)->pluck('id')->all(),
            'scheduled_start' => $start,
            'payment_preference' => $pref,
        ]);
    }

    public function test_public_availability_returns_slots_within_business_hours(): void
    {
        $res = $this->getJson('/api/v1/public/availability?date=2027-01-04&service_ids[]='.Service::where('slug', 'periodic-service')->value('id'));
        $res->assertOk()->assertJsonPath('data.is_open', true)->assertJsonPath('data.opens_at', '09:00');
        $slots = collect($res->json('data.slots'));
        $this->assertSame('09:00', $slots->first()['time']);
        // 180-minute service must finish by 19:00 → last start 16:00
        $this->assertSame('16:00', $slots->last()['time']);
        // Maintenance can only use the two unrestricted bays (S1, S2)
        $this->assertSame(2, $slots->firstWhere('time', '10:00')['available_bays']);
    }

    public function test_capacity_cannot_be_overbooked_and_is_shared_with_walk_ins(): void
    {
        $start = '2027-01-04 10:00:00';
        [$a, $b, $c] = [$this->customer(), $this->customer(), $this->customer()];
        $this->book($a, $this->vehicleFor($a), $start)->assertCreated();

        // Walk-in through the admin portal consumes the second (and last) maintenance bay.
        $staff = $this->backoffice('staff');
        $this->actingAsUser($staff)->postJson('/api/v1/admin/bookings/walk-in', [
            'customer_id' => $b->id, 'vehicle_id' => $this->vehicleFor($b)->id,
            'service_ids' => [Service::where('slug', 'periodic-service')->value('id')],
            'scheduled_start' => $start,
        ])->assertCreated();

        // Third overlapping request is rejected with 409.
        $this->book($c, $this->vehicleFor($c), '2027-01-04 11:30:00')->assertStatus(409)->assertJsonPath('code', 'slot_unavailable');
        $this->assertSame(2, Booking::count());

        // A car-wash service can still use a wash bay at the same time.
        $this->book($c, $this->vehicleFor($c), $start, ['express-exterior-wash'])->assertCreated();
    }

    public function test_cancelled_booking_releases_capacity(): void
    {
        $u = $this->customer();
        $v = $this->vehicleFor($u);
        $id1 = $this->book($u, $v, '2027-01-04 10:00:00')->json('data.id');
        $this->book($u, $this->vehicleFor($u), '2027-01-04 10:00:00')->assertCreated();
        $this->book($u, $this->vehicleFor($u), '2027-01-04 10:00:00')->assertStatus(409);

        $this->actingAsUser($u)->postJson("/api/v1/customer/bookings/{$id1}/cancel", ['reason' => 'Plans changed'])->assertOk();
        $this->book($u, $this->vehicleFor($u), '2027-01-04 10:00:00')->assertCreated();
    }

    public function test_business_rules_lead_time_hours_and_blocks(): void
    {
        $u = $this->customer();
        $v = $this->vehicleFor($u);
        $this->book($u, $v, '2027-01-04 08:30:00')->assertStatus(422);            // before opening / lead time
        $this->book($u, $v, '2027-01-04 17:00:00')->assertStatus(422)->assertJsonPath('code', 'outside_hours'); // 180 min overruns 19:00

        AvailabilityBlock::create(['starts_at' => '2027-01-05 09:00', 'ends_at' => '2027-01-05 19:00', 'reason' => 'Holiday']);
        $this->getJson('/api/v1/public/availability?date=2027-01-05')->assertJsonPath('data.is_open', false);
        $this->book($u, $v, '2027-01-05 10:00:00')->assertStatus(422)->assertJsonPath('code', 'closed');

        ServiceBay::where('code', 'S1')->first()->update(['is_active' => false]);
        $this->book($u, $v, '2027-01-06 10:00:00')->assertCreated();
        $this->book($u, $this->vehicleFor($u), '2027-01-06 10:00:00')->assertStatus(409);
    }

    public function test_server_side_pricing_ignores_client_amounts_and_applies_vehicle_type_coupon_and_tax(): void
    {
        $u = $this->customer();
        $suv = $this->vehicleFor($u, 'suv');
        $service = Service::where('slug', 'periodic-service')->first();         // base 3999, SUV explicit price 5599
        $res = $this->actingAsUser($u)->postJson('/api/v1/customer/bookings', [
            'vehicle_id' => $suv->id, 'service_ids' => [$service->id], 'scheduled_start' => '2027-01-04 10:00:00',
            'payment_preference' => 'at_station', 'coupon_code' => 'welcome20', 'total_amount' => 1, 'subtotal' => 1,
        ])->assertCreated();

        $this->assertEquals(5599.00, (float) $res->json('data.subtotal'));
        $this->assertEquals(500.00, (float) $res->json('data.discount_amount'));    // 20% capped at 500
        $this->assertEquals(917.82, (float) $res->json('data.tax_amount'));         // 18% of 5099
        $this->assertEquals(6016.82, (float) $res->json('data.total_amount'));

        // Sedan has no explicit price → base × 1.15 multiplier
        $quote = $this->postJson('/api/v1/customer/bookings/quote', ['vehicle_id' => $this->vehicleFor($u)->id, 'service_ids' => [$service->id]])->assertOk();
        $this->assertEquals(4598.85, (float) $quote->json('data.subtotal'));

        // WELCOME20 is limited to once per user
        $this->postJson('/api/v1/customer/bookings', [
            'vehicle_id' => $this->vehicleFor($u)->id, 'service_ids' => [$service->id], 'scheduled_start' => '2027-01-04 13:00:00',
            'payment_preference' => 'at_station', 'coupon_code' => 'WELCOME20',
        ])->assertStatus(422)->assertJsonPath('code', 'invalid_coupon');
    }

    public function test_customer_cannot_book_with_someone_elses_vehicle_or_view_their_booking(): void
    {
        [$a, $b] = [$this->customer(), $this->customer()];
        $va = $this->vehicleFor($a);
        $this->book($b, $va, '2027-01-04 10:00:00')->assertNotFound();
        $id = $this->book($a, $va, '2027-01-04 10:00:00')->json('data.id');
        $this->actingAsUser($b)->getJson("/api/v1/customer/bookings/{$id}")->assertNotFound();
    }

    public function test_reschedule_respects_limits_cutoff_and_keeps_own_slot_free(): void
    {
        $u = $this->customer();
        $id = $this->book($u, $this->vehicleFor($u), '2027-01-05 10:00:00')->json('data.id');
        // Overlapping its own current slot must be allowed.
        $this->postJson("/api/v1/customer/bookings/{$id}/reschedule", ['scheduled_start' => '2027-01-05 10:30:00'])->assertOk()
            ->assertJsonPath('data.reschedule_count', 1);
        $this->postJson("/api/v1/customer/bookings/{$id}/reschedule", ['scheduled_start' => '2027-01-05 12:00:00'])->assertOk();
        $this->postJson("/api/v1/customer/bookings/{$id}/reschedule", ['scheduled_start' => '2027-01-05 13:00:00'])->assertStatus(422);

        // Within the cut-off window customers can no longer reschedule
        $soon = $this->book($u, $this->vehicleFor($u), '2027-01-04 10:00:00')->json('data.id');
        $this->postJson("/api/v1/customer/bookings/{$soon}/reschedule", ['scheduled_start' => '2027-01-04 14:00:00'])->assertStatus(422);
        // …but staff can.
        $this->actingAsUser($this->backoffice('staff'))->postJson("/api/v1/admin/bookings/{$soon}/reschedule", ['scheduled_start' => '2027-01-04 14:00:00'])->assertOk();
    }

    public function test_status_lifecycle_generates_invoice_and_enables_review(): void
    {
        $u = $this->customer();
        $id = $this->book($u, $this->vehicleFor($u), '2027-01-04 10:00:00')->json('data.id');
        $staff = $this->backoffice('staff');
        $this->actingAsUser($staff)->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'completed'])->assertStatus(422);
        $this->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/admin/bookings/{$id}/status", ['status' => 'completed'])->assertOk();
        $this->assertNotNull(Booking::find($id)->invoice);

        $this->actingAsUser($u)->get("/api/v1/customer/bookings/{$id}/invoice")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->postJson("/api/v1/customer/bookings/{$id}/review", ['rating' => 5, 'comment' => 'Great'])->assertCreated();
        $this->postJson("/api/v1/customer/bookings/{$id}/review", ['rating' => 4])->assertStatus(422);
    }
}
