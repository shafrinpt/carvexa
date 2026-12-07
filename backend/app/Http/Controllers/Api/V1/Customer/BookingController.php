<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Vehicle;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Services\RefundService;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BookingController extends Controller
{
    public function __construct(
        private BookingService $bookings,
        private PricingService $pricing,
        private PaymentService $payments,
        private RefundService $refunds,
        private SettingsService $settings,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:upcoming,past,cancelled,all']]);
        $q = $request->user()->bookings()->with(['vehicle:id,make,model,registration_number', 'items:id,booking_id,name', 'review:id,booking_id,rating'])
            ->when($request->status === 'upcoming', fn ($q) => $q->whereIn('status', ['pending', 'confirmed', 'in_progress']))
            ->when($request->status === 'past', fn ($q) => $q->whereIn('status', ['completed', 'no_show']))
            ->when($request->status === 'cancelled', fn ($q) => $q->where('status', 'cancelled'))
            ->orderByDesc('scheduled_start');

        return response()->json($q->paginate(min((int) $request->input('per_page', 10), 50)));
    }

    /** Server-side price quote (used by the booking wizard before confirmation). */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->validateItems($request);
        $vehicle = $this->ownVehicle($request, $data['vehicle_id']);
        $quote = $this->pricing->quote($vehicle, $data['service_ids'] ?? [], $data['package_ids'] ?? [], $data['coupon_code'] ?? null, $request->user(), false);
        $quote['coupon'] = $quote['coupon']?->only(['code', 'title']);

        return response()->json(['data' => $quote]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateItems($request) + $request->validate([
            'scheduled_start' => ['required', 'date', 'after:now'],
            'payment_preference' => ['required', 'in:online,at_station'],
            'customer_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $vehicle = $this->ownVehicle($request, $data['vehicle_id']);
        $booking = $this->bookings->create($request->user(), $vehicle, $data, 'online');

        return response()->json(['data' => $booking, 'message' => 'Booking created.'], 201);
    }

    public function show(Request $request, Booking $booking): JsonResponse
    {
        $this->own($request, $booking);
        $booking->load(['items', 'vehicle.vehicleType', 'bay:id,name,code', 'statusHistory', 'payments', 'refunds', 'invoice:id,booking_id,number,issued_on', 'review', 'coupon:id,code,title']);

        return response()->json(['data' => $booking, 'meta' => [
            'amount_due' => $this->payments->amountDue($booking),
            'refund_if_cancelled_now' => $booking->isActive() ? $this->refunds->cancellationRefundAmount($booking) : 0,
            'can_cancel' => in_array($booking->status, ['pending', 'confirmed'], true)
                && now()->diffInMinutes($booking->scheduled_start, false) >= (int) $this->settings->get('booking.cancellation_cutoff_hours', 2) * 60,
            'can_reschedule' => in_array($booking->status, ['pending', 'confirmed'], true)
                && $booking->reschedule_count < (int) $this->settings->get('booking.max_reschedules', 2)
                && now()->diffInHours($booking->scheduled_start, false) >= (int) $this->settings->get('booking.reschedule_cutoff_hours', 4),
            'can_review' => $booking->status === 'completed' && ! $booking->review,
            'can_pay' => in_array($booking->status, ['pending', 'confirmed'], true) && $this->payments->amountDue($booking) > 0,
        ]]);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $this->own($request, $booking);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return response()->json(['data' => $this->bookings->cancel($booking, $request->user(), $data['reason']), 'message' => 'Booking cancelled.']);
    }

    public function reschedule(Request $request, Booking $booking): JsonResponse
    {
        $this->own($request, $booking);
        $data = $request->validate(['scheduled_start' => ['required', 'date', 'after:now']]);

        return response()->json(['data' => $this->bookings->reschedule($booking, $data['scheduled_start'], $request->user()), 'message' => 'Booking rescheduled.']);
    }

    /** Slots for rescheduling — excludes this booking's own hold so its current slot appears free. */
    public function rescheduleSlots(Request $request, Booking $booking, AvailabilityService $availability): JsonResponse
    {
        $this->own($request, $booking);
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']]);

        return response()->json(['data' => $availability->slotsForDate($data['date'], $booking->duration_minutes, $this->bookings->categoryIdsFor($booking), $booking->id)]);
    }

    public function pay(Request $request, Booking $booking): JsonResponse
    {
        $this->own($request, $booking);

        return response()->json(['data' => $this->payments->initiate($booking, $request->user())]);
    }

    public function verifyPayment(Request $request, Booking $booking): JsonResponse
    {
        $this->own($request, $booking);
        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:80'],
            'razorpay_payment_id' => ['required', 'string', 'max:80'],
            'razorpay_signature' => ['required', 'string', 'max:255'],
        ]);
        $payment = $this->payments->verify($booking, $data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']);

        return response()->json(['data' => $payment, 'message' => 'Payment successful.']);
    }

    public function invoice(Request $request, Booking $booking, InvoiceService $invoices): Response
    {
        $this->own($request, $booking);
        $invoice = $booking->invoice;
        if (! $invoice) {
            throw new BusinessRuleException('An invoice is generated once the booking is paid or completed.', 404);
        }

        return $invoices->pdf($invoice)->download($invoice->number.'.pdf');
    }

    private function validateItems(Request $request): array
    {
        return $request->validate([
            'vehicle_id' => ['required', 'integer'],
            'service_ids' => ['array', 'max:15'], 'service_ids.*' => ['integer', 'distinct'],
            'package_ids' => ['array', 'max:5'], 'package_ids.*' => ['integer', 'distinct'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ]);
    }

    private function ownVehicle(Request $request, int $id): Vehicle
    {
        return Vehicle::with('vehicleType')->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function own(Request $request, Booking $booking): void
    {
        abort_unless($booking->user_id === $request->user()->id, 404);
    }
}
