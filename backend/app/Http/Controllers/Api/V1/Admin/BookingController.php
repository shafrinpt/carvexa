<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityBlock;
use App\Models\Booking;
use App\Models\ServiceBay;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AuditLogger;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private PaymentService $payments,
        private RefundService $refunds,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'string'], 'source' => ['nullable', 'in:online,walk_in'],
            'payment_status' => ['nullable', 'string'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'], 'bay_id' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:scheduled_start,-scheduled_start,created_at,-created_at,total_amount,-total_amount'],
        ]);
        $sort = $request->input('sort', '-scheduled_start');

        $q = Booking::with(['user:id,name,phone,email', 'vehicle:id,make,model,registration_number', 'bay:id,code', 'items:id,booking_id,name'])
            ->when($request->status, fn ($q, $s) => $q->whereIn('status', explode(',', $s)))
            ->when($request->source, fn ($q, $s) => $q->where('source', $s))
            ->when($request->payment_status, fn ($q, $s) => $q->whereIn('payment_status', explode(',', $s)))
            ->when($request->bay_id, fn ($q, $b) => $q->where('service_bay_id', $b))
            ->when($request->from, fn ($q, $d) => $q->where('scheduled_start', '>=', Carbon::parse($d)->startOfDay()))
            ->when($request->to, fn ($q, $d) => $q->where('scheduled_start', '<=', Carbon::parse($d)->endOfDay()))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$s}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%"))
                ->orWhereHas('vehicle', fn ($v) => $v->where('registration_number', 'like', '%'.strtoupper(str_replace(' ', '', $s)).'%'))))
            ->orderBy(ltrim($sort, '-'), str_starts_with($sort, '-') ? 'desc' : 'asc');

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function show(Booking $booking): JsonResponse
    {
        $booking->load(['user', 'vehicle.vehicleType', 'vehicle.documents', 'bay', 'items', 'statusHistory.changedBy', 'payments', 'refunds', 'invoice', 'review', 'coupon:id,code,title']);

        return response()->json(['data' => $booking, 'meta' => [
            'amount_due' => $this->payments->amountDue($booking),
            'refundable' => $this->refunds->refundableAmount($booking),
            'allowed_transitions' => Booking::TRANSITIONS[$booking->status] ?? [],
        ]]);
    }

    /** Calendar feed: bookings + blocks within a range, grouped by bay on the client. */
    public function calendar(Request $request): JsonResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->endOfDay();
        abort_if($from->diffInDays($to) > 62, 422, 'Range too large.');

        return response()->json(['data' => [
            'bookings' => Booking::with(['user:id,name,phone', 'vehicle:id,make,model,registration_number', 'items:id,booking_id,name'])
                ->where('scheduled_start', '<', $to)->where('scheduled_end', '>', $from)
                ->whereNotIn('status', $request->boolean('include_cancelled') ? [] : ['cancelled'])
                ->orderBy('scheduled_start')->get(),
            'blocks' => AvailabilityBlock::with('bay:id,code')->where('starts_at', '<', $to)->where('ends_at', '>', $from)->get(),
            'bays' => ServiceBay::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'code']),
        ]]);
    }

    /** Same engine as online bookings, but without lead-time limits (for walk-ins / phone bookings). */
    public function slots(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'service_ids' => ['array'], 'service_ids.*' => ['integer'],
            'package_ids' => ['array'], 'package_ids.*' => ['integer'],
            'exclude_booking_id' => ['nullable', 'integer'],
        ]);
        $vehicle = Vehicle::with('vehicleType')->findOrFail($data['vehicle_id']);
        $quote = app(PricingService::class)->quote($vehicle, $data['service_ids'] ?? [], $data['package_ids'] ?? []);

        return response()->json(['data' => $availability->slotsForDate($data['date'], $quote['duration_minutes'], $quote['category_ids'], $data['exclude_booking_id'] ?? null, false)]);
    }

    public function quote(Request $request, PricingService $pricing): JsonResponse
    {
        $data = $request->validate([
            'vehicle_id' => ['required', 'exists:vehicles,id'],
            'service_ids' => ['array'], 'service_ids.*' => ['integer'],
            'package_ids' => ['array'], 'package_ids.*' => ['integer'],
            'coupon_code' => ['nullable', 'string'],
        ]);
        $vehicle = Vehicle::with(['vehicleType', 'user'])->findOrFail($data['vehicle_id']);
        $quote = $pricing->quote($vehicle, $data['service_ids'] ?? [], $data['package_ids'] ?? [], $data['coupon_code'] ?? null, $vehicle->user, false);
        $quote['coupon'] = $quote['coupon']?->only(['code', 'title']);

        return response()->json(['data' => $quote]);
    }

    /**
     * Manual / walk-in booking. Can create the customer and vehicle inline.
     */
    public function storeWalkIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['nullable', 'required_without:customer', 'exists:users,id'],
            'customer' => ['nullable', 'array'],
            'customer.name' => ['required_with:customer', 'string', 'max:120'],
            'customer.phone' => ['required_with:customer', 'regex:/^\+?[0-9]{10,15}$/', 'unique:users,phone'],
            'customer.email' => ['required_with:customer', 'email', 'unique:users,email'],
            'vehicle_id' => ['nullable', 'required_without:vehicle', 'integer'],
            'vehicle' => ['nullable', 'array'],
            'vehicle.vehicle_type_id' => ['required_with:vehicle', 'exists:vehicle_types,id'],
            'vehicle.make' => ['required_with:vehicle', 'string', 'max:60'],
            'vehicle.model' => ['required_with:vehicle', 'string', 'max:80'],
            'vehicle.registration_number' => ['required_with:vehicle', 'string', 'max:20'],
            'vehicle.fuel_type' => ['nullable', 'in:petrol,diesel,cng,electric,hybrid'],
            'service_ids' => ['array'], 'service_ids.*' => ['integer', 'distinct'],
            'package_ids' => ['array'], 'package_ids.*' => ['integer', 'distinct'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'scheduled_start' => ['required', 'date'],
            'service_bay_id' => ['nullable', 'exists:service_bays,id'],
            'internal_notes' => ['nullable', 'string', 'max:1000'],
            'start_now' => ['boolean'],
            'payment' => ['nullable', 'array'],
            'payment.method' => ['required_with:payment', 'in:cash,card,upi,bank_transfer'],
            'payment.amount' => ['required_with:payment', 'numeric', 'min:0.01'],
        ]);
        $actor = $request->user();

        [$customer, $vehicle] = DB::transaction(function () use ($data) {
            $customer = isset($data['customer_id'])
                ? User::where('role', 'customer')->findOrFail($data['customer_id'])
                : User::create($data['customer'] + ['role' => 'customer', 'password' => Str::password(16)]);
            if (isset($data['vehicle_id'])) {
                $vehicle = Vehicle::where('user_id', $customer->id)->findOrFail($data['vehicle_id']);
            } else {
                $reg = strtoupper(preg_replace('/[\s-]+/', '', $data['vehicle']['registration_number']));
                $vehicle = Vehicle::where('registration_number', $reg)->first();
                abort_if($vehicle && $vehicle->user_id !== $customer->id, 422, 'This registration number belongs to another customer.');
                $vehicle ??= $customer->vehicles()->create(array_filter($data['vehicle'], fn ($v) => $v !== null) + ['fuel_type' => 'petrol', 'is_default' => true]);
            }

            return [$customer, $vehicle];
        });

        $booking = $this->bookings->create($customer, $vehicle, $data, 'walk_in', $actor);
        if (! empty($data['payment'])) {
            $this->payments->recordManual($booking, $data['payment']['method'], (float) $data['payment']['amount'], $actor);
        }
        if (! empty($data['start_now'])) {
            $booking = $this->bookings->transition($booking->fresh(), 'in_progress', $actor, 'Walk-in started');
        }

        return response()->json(['data' => $booking->fresh(['items', 'user', 'vehicle', 'bay', 'payments']), 'message' => 'Walk-in booking created.'], 201);
    }

    public function updateStatus(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'in_progress', 'completed', 'cancelled', 'no_show'])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->bookings->transition($booking, $data['status'], $request->user(), $data['note'] ?? null)]);
    }

    public function reschedule(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate(['scheduled_start' => ['required', 'date']]);

        return response()->json(['data' => $this->bookings->reschedule($booking, $data['scheduled_start'], $request->user())]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
            'refund_amount' => ['nullable', 'numeric', 'min:0', 'max:'.$this->refunds->refundableAmount($booking)],
        ]);

        return response()->json(['data' => $this->bookings->cancel($booking, $request->user(), $data['reason'],
            isset($data['refund_amount']) ? (float) $data['refund_amount'] : null)]);
    }

    public function recordPayment(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate([
            'method' => ['required', 'in:cash,card,upi,bank_transfer'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(['data' => $this->payments->recordManual($booking, $data['method'], (float) $data['amount'], $request->user(), $data['note'] ?? null)], 201);
    }

    public function updateNotes(Request $request, Booking $booking): JsonResponse
    {
        $data = $request->validate(['internal_notes' => ['nullable', 'string', 'max:2000']]);
        $booking->update($data);
        $this->audit->changes('booking.notes_updated', $booking);

        return response()->json(['data' => $booking]);
    }
}
