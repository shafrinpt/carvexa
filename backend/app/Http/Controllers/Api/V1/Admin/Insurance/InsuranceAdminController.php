<?php

namespace App\Http\Controllers\Api\V1\Admin\Insurance;

use App\Http\Controllers\Controller;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePartner;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Models\InsuranceRenewalRequest;
use App\Models\User;
use App\Notifications\CarvexaNotification;
use App\Services\AuditLogger;
use App\Services\InsuranceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Back-office insurance. Admin/manager see everything and coordinate; partner users only see records
 * assigned to their company and are the only ones who can quote / issue.
 */
class InsuranceAdminController extends Controller
{
    public function __construct(private InsuranceService $insurance, private AuditLogger $audit) {}

    public function summary(Request $request): JsonResponse
    {
        $s = fn (string $model) => $this->scoped($request, $model::query());

        return response()->json(['data' => [
            'enquiries_open' => $s(InsuranceEnquiry::class)->whereIn('status', ['new', 'assigned', 'quoted', 'accepted'])->count(),
            'quotations_accepted' => $s(InsuranceQuotation::class)->where('status', 'accepted')->count(),
            'renewals_open' => $s(InsuranceRenewalRequest::class)->whereIn('status', ['requested', 'in_review', 'quoted'])->count(),
            'claims_open' => $s(InsuranceClaim::class)->whereNotIn('status', ['settled', 'rejected'])->count(),
            'expiring_30d' => $s(InsurancePolicy::class)->where('status', 'active')->whereBetween('end_date', [today(), today()->addDays(30)])->count(),
            'can_issue' => $request->user()->isAuthorisedInsurancePartner(),
        ]]);
    }

    // ---------- Partners (admin) ----------
    public function partners(): JsonResponse
    {
        return response()->json(['data' => InsurancePartner::withCount(['users', 'policies'])->orderBy('name')->get()]);
    }

    public function savePartner(Request $request, ?InsurancePartner $partner = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'licence_number' => ['required', 'string', 'max:60', Rule::unique('insurance_partners')->ignore($partner?->id)],
            'licence_valid_until' => ['required', 'date'],
            'contact_email' => ['nullable', 'email'],
            'contact_phone' => ['nullable', 'regex:/^\+?[0-9]{10,15}$/'],
            'website' => ['nullable', 'url:https'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_verified' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $partner ??= new InsurancePartner;
        $partner->fill($data + ['slug' => $partner->slug ?? Str::slug($data['name']).'-'.Str::lower(Str::random(4))])->save();
        $this->audit->changes('insurance_partner.saved', $partner);

        return response()->json(['data' => $partner], $partner->wasRecentlyCreated ? 201 : 200);
    }

    // ---------- Enquiries ----------
    public function enquiries(Request $request): JsonResponse
    {
        $q = $this->scoped($request, InsuranceEnquiry::query())
            ->with(['user:id,name,phone,email', 'vehicle:id,make,model,registration_number,year,fuel_type', 'partner:id,name', 'documents', 'quotations'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$s}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"))))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function assignEnquiry(Request $request, InsuranceEnquiry $enquiry): JsonResponse
    {
        $data = $request->validate(['insurance_partner_id' => ['required', 'exists:insurance_partners,id']]);

        return response()->json(['data' => $this->insurance->assignEnquiry($enquiry, InsurancePartner::findOrFail($data['insurance_partner_id']))->load('partner:id,name')]);
    }

    public function closeEnquiry(Request $request, InsuranceEnquiry $enquiry): JsonResponse
    {
        $this->authoriseRecord($request, $enquiry);
        $enquiry->update(['status' => 'closed']);
        $this->audit->log('insurance.enquiry_closed', $enquiry);

        return response()->json(['data' => $enquiry]);
    }

    // ---------- Quotations ----------
    public function quotations(Request $request): JsonResponse
    {
        $q = $this->scoped($request, InsuranceQuotation::query())
            ->with(['user:id,name,phone', 'partner:id,name', 'enquiry:id,reference,vehicle_id', 'enquiry.vehicle:id,registration_number', 'policy:id,policy_number'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    /** Partner-only (enforced in InsuranceService). */
    public function storeQuotation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'insurance_enquiry_id' => ['nullable', 'required_without:renewal_request_id', 'exists:insurance_enquiries,id'],
            'renewal_request_id' => ['nullable', 'required_without:insurance_enquiry_id', 'exists:insurance_renewal_requests,id'],
            'plan_name' => ['required', 'string', 'max:150'],
            'coverage_type' => ['required', 'in:comprehensive,third_party,own_damage,zero_dep'],
            'idv_amount' => ['nullable', 'numeric', 'min:0'],
            'premium_amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'add_ons' => ['array'], 'add_ons.*' => ['string', 'max:60'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'valid_until' => ['required', 'date', 'after_or_equal:today'],
        ]);

        return response()->json(['data' => $this->insurance->createQuotation($request->user(), $data)], 201);
    }

    /** Partner-only (enforced in InsuranceService). */
    public function issuePolicy(Request $request, InsuranceQuotation $quotation): JsonResponse
    {
        $data = $request->validate([
            'policy_number' => ['required', 'string', 'max:60'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        return response()->json(['data' => $this->insurance->issuePolicy($request->user(), $quotation, $data)], 201);
    }

    // ---------- Policies ----------
    public function policies(Request $request): JsonResponse
    {
        $q = $this->scoped($request, InsurancePolicy::query())
            ->with(['user:id,name,phone', 'vehicle:id,make,model,registration_number', 'partner:id,name', 'documents'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->source, fn ($q, $s) => $q->where('source', $s))
            ->when($request->expiring_in_days, fn ($q, $d) => $q->where('status', 'active')->whereBetween('end_date', [today(), today()->addDays((int) $d)]))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('policy_number', 'like', "%{$s}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%"))
                ->orWhereHas('vehicle', fn ($v) => $v->where('registration_number', 'like', '%'.strtoupper($s).'%'))))
            ->orderBy('end_date');

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function updatePolicyStatus(Request $request, InsurancePolicy $policy): JsonResponse
    {
        $this->authoriseRecord($request, $policy);
        $data = $request->validate(['status' => ['required', 'in:active,expired,cancelled']]);
        $policy->update($data);
        $this->audit->changes('insurance.policy_status', $policy);

        return response()->json(['data' => $policy]);
    }

    public function remindPolicy(Request $request, InsurancePolicy $policy): JsonResponse
    {
        $this->authoriseRecord($request, $policy);
        $policy->loadMissing(['user', 'vehicle']);
        $policy->user->notify(new CarvexaNotification('insurance', 'Policy renewal reminder',
            "Your {$policy->insurer_name} policy {$policy->policy_number} for {$policy->vehicle?->registration_number} expires on {$policy->end_date->format('d M Y')}.",
            rtrim(config('carvexa.customer_url'), '/').'/account/insurance', 'Renew now'));
        $this->audit->log('insurance.manual_reminder', $policy);

        return response()->json(['message' => 'Reminder sent.']);
    }

    // ---------- Renewals ----------
    public function renewals(Request $request): JsonResponse
    {
        $q = $this->scoped($request, InsuranceRenewalRequest::query())
            ->with(['user:id,name,phone', 'policy:id,policy_number,insurer_name,end_date,vehicle_id,coverage_type', 'policy.vehicle:id,registration_number', 'partner:id,name'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function assignRenewal(Request $request, InsuranceRenewalRequest $renewal): JsonResponse
    {
        $data = $request->validate(['insurance_partner_id' => ['required', 'exists:insurance_partners,id']]);

        return response()->json(['data' => $this->insurance->assignRenewal($renewal, InsurancePartner::findOrFail($data['insurance_partner_id']))]);
    }

    public function updateRenewal(Request $request, InsuranceRenewalRequest $renewal): JsonResponse
    {
        $this->authoriseRecord($request, $renewal);
        $data = $request->validate(['status' => ['required', 'in:in_review,rejected']]);
        $renewal->update($data);
        $this->audit->changes('insurance.renewal_updated', $renewal);

        return response()->json(['data' => $renewal]);
    }

    // ---------- Claims ----------
    public function claims(Request $request): JsonResponse
    {
        $q = $this->scoped($request, InsuranceClaim::query())
            ->with(['user:id,name,phone', 'policy:id,policy_number,insurer_name,vehicle_id', 'policy.vehicle:id,registration_number', 'documents'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function updateClaim(Request $request, InsuranceClaim $claim): JsonResponse
    {
        $this->authoriseRecord($request, $claim);
        $data = $request->validate([
            'status' => ['required', 'in:submitted,under_review,documents_required,approved,rejected,settled'],
            'assistance_notes' => ['nullable', 'string', 'max:5000'],
            'insurer_claim_number' => ['nullable', 'string', 'max:60'],
        ]);
        $claim->update($data);
        $this->audit->changes('insurance.claim_updated', $claim);
        $claim->user->notify(new CarvexaNotification('insurance', 'Claim update',
            "Claim {$claim->reference} is now ".str_replace('_', ' ', $claim->status).'.'.($claim->assistance_notes ? ' Note: '.Str::limit($claim->assistance_notes, 200) : ''),
            rtrim(config('carvexa.customer_url'), '/').'/account/insurance', 'View claim'));

        return response()->json(['data' => $claim]);
    }

    /** Partner users only see their own company's records. */
    private function scoped(Request $request, Builder $q): Builder
    {
        $user = $request->user();

        return $user->hasRole(User::ROLE_PARTNER) ? $q->where('insurance_partner_id', $user->insurance_partner_id ?? 0) : $q;
    }

    private function authoriseRecord(Request $request, $record): void
    {
        $user = $request->user();
        abort_if($user->hasRole(User::ROLE_PARTNER) && $record->insurance_partner_id !== $user->insurance_partner_id, 404);
    }
}
