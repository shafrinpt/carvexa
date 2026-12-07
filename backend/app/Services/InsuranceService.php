<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePartner;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Models\InsuranceReminder;
use App\Models\InsuranceRenewalRequest;
use App\Models\User;
use App\Notifications\CarvexaNotification;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Insurance workflows. Carvexa facilitates; only authorised (active, verified, licence-valid)
 * insurance partners may create quotations or issue policies.
 */
class InsuranceService
{
    public const GST_RATE = 18.0;

    public function __construct(private AuditLogger $audit, private SettingsService $settings) {}

    public function createEnquiry(User $customer, array $data): InsuranceEnquiry
    {
        $enquiry = InsuranceEnquiry::create($data + [
            'reference' => Reference::unique('INQ', InsuranceEnquiry::class),
            'user_id' => $customer->id,
            'status' => 'new',
        ]);
        $this->audit->log('insurance.enquiry_created', $enquiry);
        $this->notifyBackoffice('New insurance enquiry', "Enquiry {$enquiry->reference} from {$customer->name}.", '/insurance/enquiries');

        return $enquiry;
    }

    public function assignEnquiry(InsuranceEnquiry $enquiry, InsurancePartner $partner): InsuranceEnquiry
    {
        $this->assertPartnerAuthorised($partner);
        if (in_array($enquiry->status, ['converted', 'closed'], true)) {
            throw new BusinessRuleException('This enquiry is already closed.');
        }
        $enquiry->update(['insurance_partner_id' => $partner->id, 'status' => $enquiry->status === 'new' ? 'assigned' : $enquiry->status]);
        $this->audit->log('insurance.enquiry_assigned', $enquiry, [], ['partner_id' => $partner->id]);
        $this->notifyPartner($partner, 'New enquiry assigned', "Enquiry {$enquiry->reference} has been assigned to you.");

        return $enquiry;
    }

    public function assignRenewal(InsuranceRenewalRequest $renewal, InsurancePartner $partner): InsuranceRenewalRequest
    {
        $this->assertPartnerAuthorised($partner);
        $renewal->update(['insurance_partner_id' => $partner->id, 'status' => 'in_review']);
        $this->audit->log('insurance.renewal_assigned', $renewal, [], ['partner_id' => $partner->id]);
        $this->notifyPartner($partner, 'Renewal request assigned', "Renewal {$renewal->reference} has been assigned to you.");

        return $renewal;
    }

    /** Only an authorised partner user may quote, and only for work assigned to their company. */
    public function createQuotation(User $actor, array $data): InsuranceQuotation
    {
        $partner = $this->authorisedPartnerFor($actor);
        $enquiry = isset($data['insurance_enquiry_id']) ? InsuranceEnquiry::findOrFail($data['insurance_enquiry_id']) : null;
        $renewal = isset($data['renewal_request_id']) ? InsuranceRenewalRequest::with('policy')->findOrFail($data['renewal_request_id']) : null;

        if (! $enquiry && ! $renewal) {
            throw new BusinessRuleException('A quotation must reference an enquiry or a renewal request.');
        }
        $subject = $enquiry ?? $renewal;
        if ($subject->insurance_partner_id && $subject->insurance_partner_id !== $partner->id) {
            throw new BusinessRuleException('This request is assigned to another insurance partner.', 403);
        }
        if ($enquiry && in_array($enquiry->status, ['converted', 'closed'], true)) {
            throw new BusinessRuleException('This enquiry is already closed.');
        }

        $premium = Money::round((float) $data['premium_amount']);
        $tax = Money::round($premium * self::GST_RATE / 100);

        $quotation = DB::transaction(function () use ($data, $partner, $actor, $enquiry, $renewal, $premium, $tax) {
            $q = InsuranceQuotation::create([
                'reference' => Reference::unique('QTN', InsuranceQuotation::class),
                'insurance_enquiry_id' => $enquiry?->id,
                'insurance_policy_id' => $renewal?->insurance_policy_id,
                'insurance_partner_id' => $partner->id,
                'user_id' => $enquiry?->user_id ?? $renewal->user_id,
                'plan_name' => $data['plan_name'],
                'coverage_type' => $data['coverage_type'],
                'idv_amount' => $data['idv_amount'] ?? null,
                'premium_amount' => $premium,
                'tax_amount' => $tax,
                'total_premium' => Money::round($premium + $tax),
                'add_ons' => $data['add_ons'] ?? [],
                'terms' => $data['terms'] ?? null,
                'valid_until' => $data['valid_until'],
                'status' => 'sent',
                'created_by' => $actor->id,
            ]);
            $enquiry?->update(['status' => 'quoted', 'insurance_partner_id' => $partner->id]);
            $renewal?->update(['status' => 'quoted', 'insurance_partner_id' => $partner->id]);

            return $q;
        });

        $this->audit->log('insurance.quotation_created', $quotation, [], ['total_premium' => $quotation->total_premium]);
        $quotation->user->notify(new CarvexaNotification('insurance', 'New insurance quotation',
            "{$partner->name} has sent quotation {$quotation->reference}: {$quotation->plan_name} at ₹".number_format((float) $quotation->total_premium, 2).' (incl. GST).',
            $this->customerUrl('/account/insurance'), 'Review quotation', ['quotation_id' => $quotation->id]));

        return $quotation;
    }

    public function respondToQuotation(InsuranceQuotation $quotation, User $customer, bool $accept): InsuranceQuotation
    {
        if ($quotation->user_id !== $customer->id) {
            abort(404);
        }
        if ($quotation->status !== 'sent') {
            throw new BusinessRuleException('This quotation has already been responded to.');
        }
        if ($quotation->valid_until->endOfDay()->isPast()) {
            $quotation->update(['status' => 'expired']);
            throw new BusinessRuleException('This quotation has expired. Please request a fresh quote.');
        }

        $quotation->update(['status' => $accept ? 'accepted' : 'rejected', 'responded_at' => now()]);
        if ($accept) {
            $quotation->enquiry?->update(['status' => 'accepted']);
        }
        $this->audit->log($accept ? 'insurance.quotation_accepted' : 'insurance.quotation_rejected', $quotation);
        $this->notifyPartner($quotation->partner, 'Quotation '.($accept ? 'accepted' : 'declined'),
            "Customer {$customer->name} ".($accept ? 'accepted' : 'declined')." quotation {$quotation->reference}.");

        return $quotation;
    }

    /** Policy issuance — partner only, against an accepted quotation of their own company. */
    public function issuePolicy(User $actor, InsuranceQuotation $quotation, array $data): InsurancePolicy
    {
        $partner = $this->authorisedPartnerFor($actor);
        if ($quotation->insurance_partner_id !== $partner->id) {
            throw new BusinessRuleException('You can only issue policies for your own quotations.', 403);
        }
        if ($quotation->status !== 'accepted') {
            throw new BusinessRuleException('A policy can only be issued after the customer accepts the quotation.');
        }

        $start = Carbon::parse($data['start_date']);
        $vehicleId = $quotation->enquiry?->vehicle_id ?? $quotation->policy?->vehicle_id;

        $policy = DB::transaction(function () use ($quotation, $partner, $actor, $data, $start, $vehicleId) {
            $policy = InsurancePolicy::create([
                'user_id' => $quotation->user_id,
                'vehicle_id' => $vehicleId,
                'insurance_partner_id' => $partner->id,
                'source' => 'issued',
                'insurer_name' => $partner->name,
                'policy_number' => $data['policy_number'],
                'coverage_type' => $quotation->coverage_type,
                'start_date' => $start->toDateString(),
                'end_date' => $start->copy()->addYear()->subDay()->toDateString(),
                'premium_amount' => $quotation->total_premium,
                'idv_amount' => $quotation->idv_amount,
                'status' => 'active',
                'issued_by' => $actor->id,
            ]);
            $quotation->update(['status' => 'issued']);
            $quotation->enquiry?->update(['status' => 'converted']);
            if ($quotation->insurance_policy_id) {
                InsuranceRenewalRequest::where('insurance_policy_id', $quotation->insurance_policy_id)
                    ->whereIn('status', ['requested', 'in_review', 'quoted'])->update(['status' => 'renewed']);
            }

            return $policy;
        });

        $this->audit->log('insurance.policy_issued', $policy, [], ['policy_number' => $policy->policy_number, 'partner_id' => $partner->id]);
        $policy->user->notify(new CarvexaNotification('insurance', 'Your policy is issued',
            "Policy {$policy->policy_number} by {$partner->name} is active from {$policy->start_date->format('d M Y')} to {$policy->end_date->format('d M Y')}.",
            $this->customerUrl('/account/insurance'), 'View policy', ['policy_id' => $policy->id]));

        return $policy;
    }

    public function requestRenewal(InsurancePolicy $policy, User $customer, ?string $notes): InsuranceRenewalRequest
    {
        if ($policy->user_id !== $customer->id) {
            abort(404);
        }
        if ($policy->renewalRequests()->whereIn('status', ['requested', 'in_review', 'quoted'])->exists()) {
            throw new BusinessRuleException('A renewal request for this policy is already in progress.');
        }
        $renewal = $policy->renewalRequests()->create([
            'reference' => Reference::unique('RNW', InsuranceRenewalRequest::class),
            'user_id' => $customer->id,
            'insurance_partner_id' => $policy->partner?->isAuthorised() ? $policy->insurance_partner_id : null,
            'notes' => $notes,
            'status' => 'requested',
        ]);
        $this->audit->log('insurance.renewal_requested', $renewal);
        $this->notifyBackoffice('Renewal requested', "Renewal {$renewal->reference} for policy {$policy->policy_number}.", '/insurance/renewals');

        return $renewal;
    }

    public function submitClaim(InsurancePolicy $policy, User $customer, array $data): InsuranceClaim
    {
        if ($policy->user_id !== $customer->id) {
            abort(404);
        }
        if ($policy->status !== 'active') {
            throw new BusinessRuleException('Claims can only be raised on an active policy.');
        }
        $claim = $policy->claims()->create($data + [
            'reference' => Reference::unique('CLM', InsuranceClaim::class),
            'user_id' => $customer->id,
            'insurance_partner_id' => $policy->insurance_partner_id,
            'status' => 'submitted',
        ]);
        $this->audit->log('insurance.claim_submitted', $claim);
        $this->notifyBackoffice('New claim assistance request', "Claim {$claim->reference} on policy {$policy->policy_number}.", '/insurance/claims');

        return $claim;
    }

    /** Scheduled daily: reminds owners as policies approach expiry; marks lapsed policies expired. */
    public function sendExpiryReminders(): array
    {
        $expired = InsurancePolicy::where('status', 'active')->whereDate('end_date', '<', today())->update(['status' => 'expired']);
        $sent = 0;
        $days = collect($this->settings->get('insurance.reminder_days', [30, 15, 7, 1]))->map(fn ($d) => (int) $d)->sortDesc();

        foreach ($days as $d) {
            InsurancePolicy::with('user', 'vehicle')->where('status', 'active')
                ->whereDate('end_date', today()->addDays($d))
                ->whereDoesntHave('reminders', fn ($q) => $q->where('days_before', $d))
                ->each(function (InsurancePolicy $p) use ($d, &$sent) {
                    InsuranceReminder::create(['insurance_policy_id' => $p->id, 'days_before' => $d, 'sent_at' => now()]);
                    $p->user?->notify(new CarvexaNotification('insurance', $d === 1 ? 'Your policy expires tomorrow' : "Policy expires in {$d} days",
                        "Your {$p->insurer_name} policy {$p->policy_number} for {$p->vehicle?->registration_number} expires on {$p->end_date->format('d M Y')}. Renew now to stay protected.",
                        $this->customerUrl('/account/insurance'), 'Request renewal', ['policy_id' => $p->id]));
                    $sent++;
                });
        }

        return ['reminders_sent' => $sent, 'policies_expired' => $expired];
    }

    public function authorisedPartnerFor(User $actor): InsurancePartner
    {
        if (! $actor->isAuthorisedInsurancePartner()) {
            throw new BusinessRuleException('Only authorised insurance partners can create quotations or issue policies.', 403, 'partner_not_authorised');
        }

        return $actor->insurancePartner;
    }

    private function assertPartnerAuthorised(InsurancePartner $partner): void
    {
        if (! $partner->isAuthorised()) {
            throw new BusinessRuleException('This insurance partner is not currently authorised (inactive, unverified or licence expired).');
        }
    }

    private function notifyBackoffice(string $title, string $message, string $path): void
    {
        $users = User::whereIn('role', [User::ROLE_ADMIN, User::ROLE_MANAGER])->where('is_active', true)->get();
        Notification::send($users, new CarvexaNotification('insurance', $title, $message,
            rtrim(config('carvexa.admin_url'), '/').$path, 'Open', [], false));
    }

    private function notifyPartner(?InsurancePartner $partner, string $title, string $message): void
    {
        if (! $partner) {
            return;
        }
        Notification::send($partner->users()->where('is_active', true)->get(),
            new CarvexaNotification('insurance', $title, $message, rtrim(config('carvexa.admin_url'), '/').'/insurance', 'Open'));
    }

    private function customerUrl(string $path): string
    {
        return rtrim(config('carvexa.customer_url'), '/').$path;
    }
}
