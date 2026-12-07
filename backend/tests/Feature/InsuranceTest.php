<?php

namespace Tests\Feature;

use App\Models\InsuranceEnquiry;
use App\Models\InsurancePartner;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Models\User;
use App\Notifications\CarvexaNotification;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InsuranceTest extends TestCase
{
    private function partner(bool $authorised = true): array
    {
        $p = InsurancePartner::create(['name' => 'P'.uniqid(), 'slug' => uniqid(), 'licence_number' => uniqid('LIC'),
            'licence_valid_until' => $authorised ? now()->addYear() : now()->subDay(), 'is_verified' => true, 'is_active' => true]);

        return [$p, $this->backoffice('insurance_partner', ['insurance_partner_id' => $p->id])];
    }

    private function enquiry(User $customer): int
    {
        return $this->actingAsUser($customer)->postJson('/api/v1/customer/insurance/enquiries', [
            'vehicle_id' => $this->vehicleFor($customer)->id, 'enquiry_type' => 'new', 'coverage_type' => 'comprehensive',
        ])->assertCreated()->json('data.id');
    }

    private function quote(User $as, int $enquiryId)
    {
        return $this->actingAsUser($as)->postJson('/api/v1/admin/insurance/quotations', [
            'insurance_enquiry_id' => $enquiryId, 'plan_name' => 'Comprehensive Plus', 'coverage_type' => 'comprehensive',
            'premium_amount' => 10000, 'valid_until' => now()->addDays(10)->toDateString(),
        ]);
    }

    public function test_only_authorised_partners_can_quote_and_issue(): void
    {
        $customer = $this->customer();
        $enquiryId = $this->enquiry($customer);

        // Admin coordinates but may not sell insurance.
        $this->quote($this->backoffice('admin'), $enquiryId)->assertForbidden()->assertJsonPath('code', 'partner_not_authorised');
        // Partner with an expired licence is blocked.
        [, $expiredUser] = $this->partner(false);
        $this->quote($expiredUser, $enquiryId)->assertForbidden();

        [$partner, $partnerUser] = $this->partner();
        $this->actingAsUser($this->backoffice('admin'))->postJson("/api/v1/admin/insurance/enquiries/{$enquiryId}/assign", ['insurance_partner_id' => $partner->id])->assertOk();

        // A different authorised partner can't quote on someone else's assignment
        [, $otherPartnerUser] = $this->partner();
        $this->quote($otherPartnerUser, $enquiryId)->assertForbidden();

        $q = $this->quote($partnerUser, $enquiryId)->assertCreated();
        $this->assertEquals(1800.00, (float) $q->json('data.tax_amount'));
        $this->assertEquals(11800.00, (float) $q->json('data.total_premium'));
        $qid = $q->json('data.id');

        // Cannot issue before acceptance
        $this->postJson("/api/v1/admin/insurance/quotations/{$qid}/issue", ['policy_number' => 'POL-1', 'start_date' => today()->toDateString()])->assertStatus(422);

        $this->actingAsUser($customer)->postJson("/api/v1/customer/insurance/quotations/{$qid}/respond", ['decision' => 'accept'])->assertOk();

        // Admin still cannot issue
        $this->actingAsUser($this->backoffice('admin'))->postJson("/api/v1/admin/insurance/quotations/{$qid}/issue", ['policy_number' => 'POL-1', 'start_date' => today()->toDateString()])->assertForbidden();

        $this->actingAsUser($partnerUser)->postJson("/api/v1/admin/insurance/quotations/{$qid}/issue", ['policy_number' => 'POL-1', 'start_date' => today()->toDateString()])
            ->assertCreated()->assertJsonPath('data.source', 'issued');
        $this->assertSame('converted', InsuranceEnquiry::find($enquiryId)->status);
        $this->assertSame('issued', InsuranceQuotation::find($qid)->status);
    }

    public function test_partners_only_see_their_own_records(): void
    {
        $customer = $this->customer();
        [$p1, $u1] = $this->partner();
        [, $u2] = $this->partner();
        $e = $this->enquiry($customer);
        InsuranceEnquiry::find($e)->update(['insurance_partner_id' => $p1->id]);

        $this->actingAsUser($u1)->getJson('/api/v1/admin/insurance/enquiries')->assertJsonCount(1, 'data');
        $this->actingAsUser($u2)->getJson('/api/v1/admin/insurance/enquiries')->assertJsonCount(0, 'data');
        $this->actingAsUser($u2)->getJson('/api/v1/admin/bookings')->assertForbidden();
        $this->actingAsUser($u2)->getJson('/api/v1/admin/insurance/partners')->assertForbidden();
    }

    public function test_expiry_reminders_are_sent_once_per_threshold_and_policies_expire(): void
    {
        Notification::fake();
        $customer = $this->customer();
        $v = $this->vehicleFor($customer);
        $this->actingAsUser($customer)->postJson('/api/v1/customer/insurance/policies', [
            'vehicle_id' => $v->id, 'insurer_name' => 'ACME', 'policy_number' => 'A-1', 'coverage_type' => 'comprehensive',
            'start_date' => now()->subYear()->addDays(15)->toDateString(), 'end_date' => now()->addDays(15)->toDateString(),
        ])->assertCreated();
        $old = InsurancePolicy::create(['user_id' => $customer->id, 'vehicle_id' => $v->id, 'insurer_name' => 'Old', 'policy_number' => 'O-1',
            'start_date' => now()->subYears(2), 'end_date' => now()->subDay(), 'status' => 'active']);

        $this->artisan('carvexa:insurance-reminders')->assertSuccessful();
        $this->artisan('carvexa:insurance-reminders')->assertSuccessful();

        Notification::assertSentToTimes($customer, CarvexaNotification::class, 1);
        $this->assertSame('expired', $old->fresh()->status);
    }

    public function test_customer_can_request_renewal_and_claim_assistance_only_on_own_policy(): void
    {
        [$a, $b] = [$this->customer(), $this->customer()];
        $policy = InsurancePolicy::create(['user_id' => $a->id, 'vehicle_id' => $this->vehicleFor($a)->id, 'insurer_name' => 'X', 'policy_number' => 'X-1',
            'start_date' => now()->subMonths(11), 'end_date' => now()->addMonth(), 'status' => 'active']);

        $this->actingAsUser($b)->postJson("/api/v1/customer/insurance/policies/{$policy->id}/renewal")->assertNotFound();
        $this->actingAsUser($a)->postJson("/api/v1/customer/insurance/policies/{$policy->id}/renewal")->assertCreated();
        $this->postJson("/api/v1/customer/insurance/policies/{$policy->id}/renewal")->assertStatus(422);
        $this->postJson("/api/v1/customer/insurance/policies/{$policy->id}/claims", [
            'claim_type' => 'accident', 'incident_date' => today()->toDateString(), 'description' => 'Rear bumper damaged in a parking lot collision.',
        ])->assertCreated();
        $this->getJson('/api/v1/customer/insurance')->assertOk()->assertJsonCount(1, 'data.claims');
    }
}
