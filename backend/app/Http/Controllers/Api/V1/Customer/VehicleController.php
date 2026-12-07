<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->vehicles()->with(['vehicleType', 'documents'])
            ->withCount('bookings')->orderByDesc('is_default')->latest()->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $user = $request->user();
        $vehicle = $user->vehicles()->create($data + ['is_default' => ! $user->vehicles()->exists()]);
        if (! empty($data['is_default'])) {
            $this->makeDefault($vehicle);
        }
        $this->audit->log('vehicle.created', $vehicle);

        return response()->json(['data' => $vehicle->load('vehicleType')], 201);
    }

    public function show(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->own($request, $vehicle);

        return response()->json(['data' => $vehicle->load(['vehicleType', 'documents', 'bookings' => fn ($q) => $q->latest('scheduled_start')->limit(10)])]);
    }

    public function update(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->own($request, $vehicle);
        $data = $this->validated($request, $vehicle);
        $vehicle->update($data);
        if (! empty($data['is_default'])) {
            $this->makeDefault($vehicle);
        }
        $this->audit->changes('vehicle.updated', $vehicle);

        return response()->json(['data' => $vehicle->load('vehicleType')]);
    }

    public function destroy(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->own($request, $vehicle);
        if ($vehicle->bookings()->whereIn('status', ['pending', 'confirmed', 'in_progress'])->exists()) {
            throw new BusinessRuleException('This vehicle has active bookings and cannot be removed.');
        }
        $vehicle->delete();
        $this->audit->log('vehicle.deleted', $vehicle);

        return response()->json(['message' => 'Vehicle removed.']);
    }

    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['registration_number' => strtoupper(preg_replace('/[\s-]+/', '', (string) $request->registration_number))]);

        return $request->validate([
            'vehicle_type_id' => ['required', Rule::exists('vehicle_types', 'id')->where('is_active', true)],
            'make' => ['required', 'string', 'max:60'],
            'model' => ['required', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'registration_number' => ['required', 'regex:/^[A-Z]{2}[0-9]{1,2}[A-Z]{0,3}[0-9]{1,4}$|^[0-9]{2}BH[0-9]{4}[A-Z]{1,2}$/',
                Rule::unique('vehicles', 'registration_number')->ignore($vehicle?->id)->whereNull('deleted_at')],
            'fuel_type' => ['required', 'in:petrol,diesel,cng,electric,hybrid'],
            'color' => ['nullable', 'string', 'max:40'],
            'vin' => ['nullable', 'string', 'max:40'],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:2000000'],
            'is_default' => ['boolean'],
        ], ['registration_number.regex' => 'Enter a valid Indian registration number, e.g. KA01AB1234.']);
    }

    private function makeDefault(Vehicle $vehicle): void
    {
        Vehicle::where('user_id', $vehicle->user_id)->where('id', '!=', $vehicle->id)->update(['is_default' => false]);
        $vehicle->update(['is_default' => true]);
    }

    private function own(Request $request, Vehicle $vehicle): void
    {
        abort_unless($vehicle->user_id === $request->user()->id, 404);
    }
}
