<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Service;
use App\Services\BookingService;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    private function onlineBooking($u, string $start = '2027-01-06 10:00:00'): Booking
    {
        $id = $this->actingAsUser($u)->postJson('/api/v1/customer/bookings', [
            'vehicle_id' => $this->vehicleFor($u)->id, 'service_ids' => [Service::where('slug', 'premium-wash-vacuum')->value('id')],
            'scheduled_start' => $start, 'payment_preference' => 'online',
        ])->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');

        return Booking::find($id);
    }

    public function test_razorpay_flow_requires_valid_signature_then_confirms_booking(): void
    {
        $u = $this->customer();
        $b = $this->onlineBooking($u);
        $order = $this->postJson("/api/v1/customer/bookings/{$b->id}/pay")->assertOk()->json('data');
        $this->assertSame((int) round($b->total_amount * 100), $order['amount']);

        $this->postJson("/api/v1/customer/bookings/{$b->id}/pay/verify", [
            'razorpay_order_id' => $order['order_id'], 'razorpay_payment_id' => 'pay_123', 'razorpay_signature' => 'forged',
        ])->assertStatus(422)->assertJsonPath('code', 'signature_invalid');
        $this->assertSame('pending', $b->fresh()->status);

        // Retry creates a fresh order because the previous one failed.
        $order = $this->postJson("/api/v1/customer/bookings/{$b->id}/pay")->json('data');
        $this->postJson("/api/v1/customer/bookings/{$b->id}/pay/verify", [
            'razorpay_order_id' => $order['order_id'], 'razorpay_payment_id' => 'pay_456',
            'razorpay_signature' => $this->gateway->sign($order['order_id'], 'pay_456'),
        ])->assertOk();

        $b->refresh();
        $this->assertSame(['confirmed', 'paid'], [$b->status, $b->payment_status]);
        $this->assertNotNull($b->invoice);
        $this->postJson("/api/v1/customer/bookings/{$b->id}/pay")->assertStatus(422);
    }

    public function test_customer_cancellation_refund_follows_policy(): void
    {
        $u = $this->customer();
        // > 24h before → full refund
        $b = $this->onlineBooking($u, '2027-01-08 10:00:00');
        $order = $this->postJson("/api/v1/customer/bookings/{$b->id}/pay")->json('data');
        $this->postJson("/api/v1/customer/bookings/{$b->id}/pay/verify", ['razorpay_order_id' => $order['order_id'], 'razorpay_payment_id' => 'pay_a',
            'razorpay_signature' => $this->gateway->sign($order['order_id'], 'pay_a')])->assertOk();
        $this->postJson("/api/v1/customer/bookings/{$b->id}/cancel", ['reason' => 'Travel'])->assertOk();
        $b->refresh();
        $this->assertSame('refunded', $b->payment_status);
        $this->assertEquals((float) $b->total_amount, (float) $b->refunded_amount);
        $this->assertCount(1, $this->gateway->refunds);

        // Between 2h and 24h → 50%
        $b2 = $this->onlineBooking($u, '2027-01-04 18:00:00');
        $order = $this->postJson("/api/v1/customer/bookings/{$b2->id}/pay")->json('data');
        $this->postJson("/api/v1/customer/bookings/{$b2->id}/pay/verify", ['razorpay_order_id' => $order['order_id'], 'razorpay_payment_id' => 'pay_b',
            'razorpay_signature' => $this->gateway->sign($order['order_id'], 'pay_b')])->assertOk();
        $this->postJson("/api/v1/customer/bookings/{$b2->id}/cancel", ['reason' => 'Busy'])->assertOk();
        $this->assertEquals(round($b2->total_amount / 2, 2), (float) $b2->fresh()->refunded_amount);
        $this->assertSame('partially_refunded', $b2->fresh()->payment_status);
    }

    public function test_webhook_rejects_bad_signature_and_captures_payment_idempotently(): void
    {
        $u = $this->customer();
        $b = $this->onlineBooking($u);
        $order = $this->postJson("/api/v1/customer/bookings/{$b->id}/pay")->json('data');
        $payload = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => [
            'id' => 'pay_wh', 'order_id' => $order['order_id'], 'amount' => $order['amount']]]]]);

        $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => 'bad', 'CONTENT_TYPE' => 'application/json'], $payload)->assertStatus(401);
        $sig = hash_hmac('sha256', $payload, 'fake_webhook_secret');
        foreach ([1, 2] as $_) {
            $this->call('POST', '/api/v1/webhooks/razorpay', [], [], [], ['HTTP_X_RAZORPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $payload)->assertOk();
        }
        $this->assertSame('paid', $b->fresh()->payment_status);
        $this->assertSame(1, $b->payments()->where('status', 'paid')->count());
    }

    public function test_unpaid_online_bookings_expire_and_release_the_slot(): void
    {
        $u = $this->customer();
        $b = $this->onlineBooking($u);
        $this->travel(31)->minutes();
        $this->assertSame(1, app(BookingService::class)->expireUnpaid());
        $this->assertSame('cancelled', $b->fresh()->status);
    }

    public function test_counter_payment_cannot_exceed_amount_due(): void
    {
        $u = $this->customer();
        $b = $this->onlineBooking($u);
        $this->actingAsUser($this->backoffice('staff'));
        $this->postJson("/api/v1/admin/bookings/{$b->id}/payments", ['method' => 'cash', 'amount' => $b->total_amount + 1])->assertStatus(422);
        $this->postJson("/api/v1/admin/bookings/{$b->id}/payments", ['method' => 'cash', 'amount' => $b->total_amount])->assertCreated();
        $this->assertSame('paid', $b->fresh()->payment_status);
    }
}
