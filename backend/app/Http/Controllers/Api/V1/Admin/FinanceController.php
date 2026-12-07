<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Coupon;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\AuditLogger;
use App\Services\InvoiceService;
use App\Services\RefundService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Payments, refunds, invoices, expenses and coupons. */
class FinanceController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function payments(Request $request): JsonResponse
    {
        $q = Payment::with(['booking:id,reference', 'user:id,name,phone'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->method, fn ($q, $m) => $q->where('method', $m))
            ->when($request->from, fn ($q, $d) => $q->where('created_at', '>=', Carbon::parse($d)->startOfDay()))
            ->when($request->to, fn ($q, $d) => $q->where('created_at', '<=', Carbon::parse($d)->endOfDay()))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('gateway_payment_id', 'like', "%{$s}%")->orWhere('gateway_order_id', 'like', "%{$s}%")
                ->orWhereHas('booking', fn ($b) => $b->where('reference', 'like', "%{$s}%"))))
            ->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function refunds(Request $request): JsonResponse
    {
        $q = Refund::with(['booking:id,reference,user_id', 'booking.user:id,name', 'payment:id,method,gateway_payment_id'])
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))->latest();

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function storeRefund(Request $request, RefundService $refunds): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'exists:bookings,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        $booking = Booking::findOrFail($data['booking_id']);

        return response()->json(['data' => $refunds->refundBooking($booking, (float) $data['amount'], $data['reason'], $request->user()), 'message' => 'Refund initiated.'], 201);
    }

    public function retryRefund(Request $request, Refund $refund, RefundService $refunds): JsonResponse
    {
        return response()->json(['data' => $refunds->retry($refund, $request->user())]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $q = Invoice::with(['booking:id,reference,payment_status', 'user:id,name,email'])
            ->when($request->search, fn ($q, $s) => $q->where('number', 'like', "%{$s}%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$s}%")))
            ->latest('issued_on')->latest('id');

        return response()->json($q->paginate(min((int) $request->input('per_page', 20), 100)));
    }

    public function downloadInvoice(Invoice $invoice, InvoiceService $invoices): Response
    {
        return $invoices->pdf($invoice)->download($invoice->number.'.pdf');
    }

    public function generateInvoice(Booking $booking, InvoiceService $invoices): JsonResponse
    {
        abort_if(in_array($booking->status, ['cancelled', 'no_show'], true), 422, 'Cannot invoice a cancelled booking.');

        return response()->json(['data' => $invoices->ensureFor($booking)], 201);
    }

    // ---------- Expenses ----------
    public function expenses(Request $request): JsonResponse
    {
        $q = Expense::with(['receipt', 'creator'])
            ->when($request->category, fn ($q, $c) => $q->where('category', $c))
            ->when($request->from, fn ($q, $d) => $q->where('expense_date', '>=', $d))
            ->when($request->to, fn ($q, $d) => $q->where('expense_date', '<=', $d))
            ->latest('expense_date')->latest('id');
        $page = $q->paginate(min((int) $request->input('per_page', 20), 100));

        return response()->json($page->toArray() + [
            'categories' => Expense::distinct()->orderBy('category')->pluck('category'),
            'total' => (float) (clone $q)->reorder()->sum('amount'),
        ]);
    }

    public function saveExpense(Request $request, ?Expense $expense = null): JsonResponse
    {
        $data = $request->validate([
            'category' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:cash,card,upi,bank_transfer,cheque'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt_id' => ['nullable', Rule::exists('media', 'id')->where('collection', 'expense_receipt')],
        ]);
        $expense ??= new Expense;
        $expense->fill($data + ['created_by' => $expense->created_by ?? $request->user()->id])->save();
        $this->audit->changes('expense.saved', $expense);

        return response()->json(['data' => $expense->load('receipt')], $expense->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteExpense(Expense $expense): JsonResponse
    {
        $expense->delete();
        $this->audit->log('expense.deleted', $expense);

        return response()->json(['message' => 'Expense deleted.']);
    }

    // ---------- Coupons ----------
    public function coupons(): JsonResponse
    {
        return response()->json(['data' => Coupon::with('image')->withCount('redemptions')->latest()->get()]);
    }

    public function saveCoupon(Request $request, ?Coupon $coupon = null): JsonResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->code))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('coupons', 'code')->ignore($coupon?->id)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'discount_type' => ['required', 'in:percent,fixed'],
            'discount_value' => ['required', 'numeric', 'min:0.01', Rule::when($request->discount_type === 'percent', ['max:100'])],
            'max_discount' => ['nullable', 'numeric', 'min:0'],
            'min_order_amount' => ['nullable', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'is_public' => ['boolean'],
            'is_active' => ['boolean'],
            'image_id' => ['nullable', Rule::exists('media', 'id')->where('visibility', 'public')],
        ]);
        $data['min_order_amount'] ??= 0;
        $coupon ??= new Coupon;
        $coupon->fill($data)->save();
        $this->audit->changes('coupon.saved', $coupon);

        return response()->json(['data' => $coupon->load('image')], $coupon->wasRecentlyCreated ? 201 : 200);
    }

    public function deleteCoupon(Coupon $coupon): JsonResponse
    {
        $coupon->update(['is_active' => false]);
        $coupon->delete();
        $this->audit->log('coupon.deleted', $coupon);

        return response()->json(['message' => 'Coupon deleted.']);
    }
}
