<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\BusinessHour;
use App\Models\ServiceBay;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Service bays, business hours and availability blocks (holidays / maintenance). */
class CapacityController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function bays(): JsonResponse
    {
        return response()->json(['data' => ServiceBay::with('categories:id,name')->orderBy('sort_order')->get()]);
    }

    public function saveBay(Request $request, ?ServiceBay $bay = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'string', 'max:20', Rule::unique('service_bays', 'code')->ignore($bay?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
            'category_ids' => ['array'], 'category_ids.*' => ['exists:service_categories,id'],
        ]);
        $bay ??= new ServiceBay;
        if ($bay->exists && ($data['is_active'] ?? true) === false && $bay->is_active
            && $bay->bookings()->whereIn('status', Booking::BLOCKING_STATUSES)->where('scheduled_end', '>', now())->exists()) {
            throw new BusinessRuleException('This bay has upcoming bookings. Reschedule them before deactivating it.');
        }
        DB::transaction(function () use ($bay, $data) {
            $bay->fill(collect($data)->except('category_ids')->all())->save();
            if (array_key_exists('category_ids', $data)) {
                $bay->categories()->sync($data['category_ids']);
            }
        });
        $this->audit->changes('bay.saved', $bay);

        return response()->json(['data' => $bay->load('categories:id,name')], $bay->wasRecentlyCreated ? 201 : 200);
    }

    public function hours(): JsonResponse
    {
        return response()->json(['data' => BusinessHour::orderBy('day_of_week')->get()]);
    }

    public function saveHours(Request $request): JsonResponse
    {
        $data = $request->validate([
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.day_of_week' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hours.*.is_closed' => ['required', 'boolean'],
            'hours.*.opens_at' => ['nullable', 'required_if:hours.*.is_closed,false', 'date_format:H:i'],
            'hours.*.closes_at' => ['nullable', 'required_if:hours.*.is_closed,false', 'date_format:H:i', 'after:hours.*.opens_at'],
        ]);
        foreach ($data['hours'] as $h) {
            BusinessHour::updateOrCreate(['day_of_week' => $h['day_of_week']], [
                'is_closed' => $h['is_closed'],
                'opens_at' => $h['is_closed'] ? null : $h['opens_at'],
                'closes_at' => $h['is_closed'] ? null : $h['closes_at'],
            ]);
        }
        $this->audit->log('business_hours.updated', null, [], $data);

        return response()->json(['data' => BusinessHour::orderBy('day_of_week')->get(), 'message' => 'Business hours saved.']);
    }

    public function blocks(Request $request): JsonResponse
    {
        return response()->json(['data' => AvailabilityBlock::with('bay:id,code,name')
            ->where('ends_at', '>=', $request->boolean('include_past') ? now()->subYear() : now())->orderBy('starts_at')->get()]);
    }

    public function storeBlock(Request $request): JsonResponse
    {
        $data = $request->validate([
            'service_bay_id' => ['nullable', 'exists:service_bays,id'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'reason' => ['required', 'string', 'max:255'],
            'force' => ['boolean'],
        ]);
        $conflicts = Booking::whereIn('status', Booking::BLOCKING_STATUSES)
            ->where('scheduled_start', '<', $data['ends_at'])->where('scheduled_end', '>', $data['starts_at'])
            ->when($data['service_bay_id'] ?? null, fn ($q, $b) => $q->where('service_bay_id', $b))
            ->get(['id', 'reference', 'scheduled_start']);
        if ($conflicts->isNotEmpty() && empty($data['force'])) {
            return response()->json(['message' => "{$conflicts->count()} active booking(s) fall in this window. Reschedule them or confirm to block anyway.",
                'code' => 'block_conflicts', 'conflicts' => $conflicts], 409);
        }
        $block = AvailabilityBlock::create(collect($data)->except('force')->all() + ['created_by' => $request->user()->id]);
        $this->audit->log('availability_block.created', $block);

        return response()->json(['data' => $block->load('bay:id,code,name')], 201);
    }

    public function deleteBlock(AvailabilityBlock $block): JsonResponse
    {
        $block->delete();
        $this->audit->log('availability_block.deleted', $block);

        return response()->json(['message' => 'Block removed.']);
    }
}
