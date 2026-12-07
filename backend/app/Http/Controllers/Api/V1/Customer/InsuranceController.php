<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePolicy;
use App\Models\InsuranceQuotation;
use App\Services\AuditLogger;
use App\Services\InsuranceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InsuranceController extends Controller
{
    private const COVERAGE = 'comprehensive,third_party,own_damage,zero_dep';

    public function __construct(private InsuranceService $insurance, private AuditLogger $audit) {}

    /** One call for the customer insurance dashboard. */
    public function overview(Request $request): JsonResponse
    {
        $uid = $request->user()->id;

        return response()->json(['data' => [
            'policies' => InsurancePolicy::with(['vehicle:id,make,model,registration_number', 'partner:id,name', 'documents', 'renewalRequests' => fn ($q) => $q->latest()])
                ->where('user_id', $uid)->orderBy('end_date')->get(),
            'enquiries' => InsuranceEnquiry::with(['vehicle:id,make,model,registration_number', 'partner:id,name', 'documents'])->where('user_id', $uid)->latest()->get(),
            'quotations' => InsuranceQuotation::with(['partner:id,name', 'enquiry:id,reference,vehicle_id', 'policy:id,policy_number'])->where('user_id', $uid)->latest()->get(),
            'claims' => InsuranceClaim::with(['policy:id,policy_number,insurer_name', 'documents'])->where('user_id', $uid)->latest()->get(),
        ]]);
    }

    public function storeEnquiry(Request $request): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)->whereNull('deleted_at')],
            'enquiry_type' => ['required', 'in:new,renewal,switch'],
            'coverage_type' => ['required', 'in:'.self::COVERAGE],
            'add_ons' => ['array', 'max:10'], 'add_ons.*' => ['string', 'max:60'],
            'previous_insurer' => ['nullable', 'string', 'max:150'],
            'had_claims_last_year' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return response()->json(['data' => $this->insurance->createEnquiry($request->user(), $data), 'message' => 'Enquiry submitted. An authorised partner will send you a quotation shortly.'], 201);
    }

    /** Add an existing (externally purchased) policy to the customer's vault. */
    public function storePolicy(Request $request): JsonResponse
    {
        $data = $this->validatePolicy($request);
        $policy = InsurancePolicy::create($data + ['user_id' => $request->user()->id, 'source' => 'external',
            'status' => now()->startOfDay()->gt($data['end_date']) ? 'expired' : 'active']);
        $this->audit->log('insurance.policy_added', $policy);

        return response()->json(['data' => $policy->load('vehicle:id,make,model,registration_number'), 'message' => 'Policy saved. We will remind you before it expires.'], 201);
    }

    public function updatePolicy(Request $request, InsurancePolicy $policy): JsonResponse
    {
        abort_unless($policy->user_id === $request->user()->id && $policy->source === 'external', 404);
        $data = $this->validatePolicy($request, $policy);
        $policy->update($data + ['status' => now()->startOfDay()->gt($data['end_date']) ? 'expired' : 'active']);
        $policy->reminders()->delete(); // dates may have moved
        $this->audit->changes('insurance.policy_updated', $policy);

        return response()->json(['data' => $policy]);
    }

    public function destroyPolicy(Request $request, InsurancePolicy $policy): JsonResponse
    {
        abort_unless($policy->user_id === $request->user()->id && $policy->source === 'external', 404);
        $policy->delete();
        $this->audit->log('insurance.policy_removed', $policy);

        return response()->json(['message' => 'Policy removed.']);
    }

    public function respondQuotation(Request $request, InsuranceQuotation $quotation): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,reject']]);

        return response()->json(['data' => $this->insurance->respondToQuotation($quotation, $request->user(), $data['decision'] === 'accept')]);
    }

    public function requestRenewal(Request $request, InsurancePolicy $policy): JsonResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->insurance->requestRenewal($policy, $request->user(), $data['notes'] ?? null), 'message' => 'Renewal requested.'], 201);
    }

    public function storeClaim(Request $request, InsurancePolicy $policy): JsonResponse
    {
        $data = $request->validate([
            'claim_type' => ['required', 'in:accident,theft,natural_calamity,fire,glass,other'],
            'incident_date' => ['required', 'date', 'before_or_equal:today'],
            'incident_location' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'estimated_amount' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        return response()->json(['data' => $this->insurance->submitClaim($policy, $request->user(), $data), 'message' => 'Claim assistance request submitted.'], 201);
    }

    private function validatePolicy(Request $request, ?InsurancePolicy $policy = null): array
    {
        return $request->validate([
            'vehicle_id' => ['required', Rule::exists('vehicles', 'id')->where('user_id', $request->user()->id)->whereNull('deleted_at')],
            'insurer_name' => ['required', 'string', 'max:150'],
            'policy_number' => ['required', 'string', 'max:60', Rule::unique('insurance_policies')->where('insurer_name', $request->insurer_name)->ignore($policy?->id)],
            'coverage_type' => ['required', 'in:'.self::COVERAGE],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'premium_amount' => ['nullable', 'numeric', 'min:0'],
            'idv_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
