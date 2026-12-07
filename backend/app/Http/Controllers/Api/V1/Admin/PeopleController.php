<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Customers, their vehicles, back-office users and the audit trail. */
class PeopleController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function customers(Request $request): JsonResponse
    {
        $q = User::where('role', User::ROLE_CUSTOMER)
            ->withCount(['vehicles', 'bookings'])
            ->withSum(['bookings as lifetime_value' => fn ($q) => $q->where('status', 'completed')], 'total_amount')
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")
                ->orWhere('phone', 'like', "%{$s}%")->orWhereHas('vehicles', fn ($v) => $v->where('registration_number', 'like', '%'.strtoupper(str_replace(' ', '', $s)).'%'))))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function customer(User $user): JsonResponse
    {
        abort_unless($user->isCustomer(), 404);

        return response()->json(['data' => $user->load([
            'vehicles' => fn ($q) => $q->with(['vehicleType', 'documents'])->withCount('bookings'),
            'bookings' => fn ($q) => $q->with(['vehicle:id,registration_number', 'items:id,booking_id,name'])->latest('scheduled_start')->limit(50),
            'insurancePolicies' => fn ($q) => $q->with('vehicle:id,registration_number')->latest('end_date'),
        ])]);
    }

    public function saveCustomer(Request $request, ?User $user = null): JsonResponse
    {
        abort_if($user?->exists && ! $user->isCustomer(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['required', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($user?->id)],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'regex:/^[0-9]{6}$/'],
            'is_active' => ['boolean'],
        ]);
        $user ??= new User;
        if (! $user->exists) {
            // Customer can set their own password via "Forgot password".
            $data += ['role' => User::ROLE_CUSTOMER, 'password' => Str::password(20)];
        }
        $user->fill($data)->save();
        if (($data['is_active'] ?? true) === false) {
            $user->tokens()->delete();
        }
        $this->audit->changes('customer.saved', $user);

        return response()->json(['data' => $user], $user->wasRecentlyCreated ? 201 : 200);
    }

    public function saveVehicle(Request $request, User $user, ?Vehicle $vehicle = null): JsonResponse
    {
        abort_unless($user->isCustomer(), 404);
        abort_if($vehicle?->exists && $vehicle->user_id !== $user->id, 404);
        $request->merge(['registration_number' => strtoupper(preg_replace('/[\s-]+/', '', (string) $request->registration_number))]);
        $data = $request->validate([
            'vehicle_type_id' => ['required', 'exists:vehicle_types,id'],
            'make' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'registration_number' => ['required', 'max:20', Rule::unique('vehicles')->ignore($vehicle?->id)->whereNull('deleted_at')],
            'fuel_type' => ['required', 'in:petrol,diesel,cng,electric,hybrid'],
            'color' => ['nullable', 'string', 'max:40'],
            'odometer_km' => ['nullable', 'integer', 'min:0'],
        ]);
        $vehicle ??= new Vehicle;
        $vehicle->fill($data + ['user_id' => $user->id])->save();
        $this->audit->changes('vehicle.saved', $vehicle);

        return response()->json(['data' => $vehicle->load('vehicleType')], $vehicle->wasRecentlyCreated ? 201 : 200);
    }

    public function vehicles(Request $request): JsonResponse
    {
        $q = Vehicle::with(['user:id,name,phone', 'vehicleType:id,name'])->withCount('bookings')
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('registration_number', 'like', '%'.strtoupper(str_replace(' ', '', $s)).'%')
                ->orWhere('make', 'like', "%{$s}%")->orWhere('model', 'like', "%{$s}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"))))
            ->when($request->vehicle_type_id, fn ($q, $t) => $q->where('vehicle_type_id', $t))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    // ---------- Back-office users (admin only) ----------
    public function staff(): JsonResponse
    {
        return response()->json(['data' => User::with('insurancePartner:id,name')->whereIn('role', User::BACKOFFICE_ROLES)->orderBy('role')->orderBy('name')->get()]);
    }

    public function saveStaff(Request $request, ?User $user = null): JsonResponse
    {
        abort_if($user?->exists && $user->isCustomer(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'regex:/^\+?[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($user?->id)],
            'role' => ['required', Rule::in(User::BACKOFFICE_ROLES)],
            'insurance_partner_id' => ['nullable', 'required_if:role,insurance_partner', 'exists:insurance_partners,id'],
            'password' => [$user?->exists ? 'nullable' : 'required', Password::min(10)->letters()->numbers()->mixedCase()],
            'is_active' => ['boolean'],
        ]);
        abort_if($user?->id === $request->user()->id && (($data['role'] ?? null) !== User::ROLE_ADMIN || ($data['is_active'] ?? true) === false), 422, 'You cannot demote or deactivate your own account.');
        if ($data['role'] !== User::ROLE_PARTNER) {
            $data['insurance_partner_id'] = null;
        }
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user ??= new User;
        $user->fill($data)->save();
        if (($data['is_active'] ?? true) === false || isset($data['password'])) {
            $user->tokens()->delete();
        }
        $this->audit->changes('staff.saved', $user);

        return response()->json(['data' => $user->load('insurancePartner:id,name')], $user->wasRecentlyCreated ? 201 : 200);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $q = AuditLog::with('user:id,name,role')
            ->when($request->action, fn ($q, $a) => $q->where('action', 'like', "{$a}%"))
            ->when($request->user_id, fn ($q, $u) => $q->where('user_id', $u))
            ->when($request->from, fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->latest('id');

        return response()->json($q->paginate(min((int) $request->input('per_page', 30), 100)));
    }
}
