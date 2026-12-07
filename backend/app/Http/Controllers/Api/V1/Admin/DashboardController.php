<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Expense;
use App\Models\InsuranceClaim;
use App\Models\InsuranceEnquiry;
use App\Models\InsurancePolicy;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Review;
use App\Models\ServiceBay;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $today = today();
        $monthStart = now()->startOfMonth();
        $paidStatuses = ['paid', 'partially_refunded', 'refunded'];

        $revenueToday = (float) Payment::whereIn('status', $paidStatuses)->whereDate('paid_at', $today)->sum('amount');
        $revenueMonth = (float) Payment::whereIn('status', $paidStatuses)->where('paid_at', '>=', $monthStart)->sum('amount');
        $refundsMonth = (float) Refund::where('status', 'processed')->where('processed_at', '>=', $monthStart)->sum('amount');
        $expensesMonth = (float) Expense::where('expense_date', '>=', $monthStart->toDateString())->sum('amount');
        $lastMonthRevenue = (float) Payment::whereIn('status', $paidStatuses)
            ->whereBetween('paid_at', [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()])->sum('amount');

        // 30-day revenue & bookings trend (aggregated in PHP for DB portability)
        $since = today()->subDays(29);
        $payments = Payment::whereIn('status', $paidStatuses)->where('paid_at', '>=', $since)->get(['amount', 'paid_at']);
        $bookings30 = Booking::where('scheduled_start', '>=', $since)->where('scheduled_start', '<', today()->addDay())->get(['scheduled_start', 'status']);
        $trend = collect(range(0, 29))->map(function ($i) use ($since, $payments, $bookings30) {
            $d = $since->copy()->addDays($i)->toDateString();

            return [
                'date' => $d,
                'revenue' => Money::round((float) $payments->filter(fn ($p) => $p->paid_at->toDateString() === $d)->sum('amount')),
                'bookings' => $bookings30->filter(fn ($b) => $b->scheduled_start->toDateString() === $d && $b->status !== 'cancelled')->count(),
            ];
        });

        $todayBookings = Booking::with(['user:id,name,phone', 'vehicle:id,make,model,registration_number', 'bay:id,code,name', 'items:id,booking_id,name'])
            ->whereDate('scheduled_start', $today)->orderBy('scheduled_start')->get();

        $bays = ServiceBay::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'code']);
        $now = now();
        $bayStatus = $bays->map(fn ($bay) => [
            'id' => $bay->id, 'name' => $bay->name, 'code' => $bay->code,
            'current' => $todayBookings->first(fn ($b) => $b->service_bay_id === $bay->id && $b->status === 'in_progress')?->only(['id', 'reference', 'scheduled_end']),
            'next' => $todayBookings->first(fn ($b) => $b->service_bay_id === $bay->id && in_array($b->status, ['pending', 'confirmed'], true) && $b->scheduled_start->gte($now))?->only(['id', 'reference', 'scheduled_start']),
            'booked_minutes' => (int) $todayBookings->where('service_bay_id', $bay->id)->whereNotIn('status', ['cancelled', 'no_show'])->sum('duration_minutes'),
        ]);

        return response()->json(['data' => [
            'kpis' => [
                'revenue_today' => Money::round($revenueToday),
                'revenue_month' => Money::round($revenueMonth),
                'revenue_growth_pct' => $lastMonthRevenue > 0 ? round(($revenueMonth - $lastMonthRevenue) / $lastMonthRevenue * 100, 1) : null,
                'net_month' => Money::round($revenueMonth - $refundsMonth - $expensesMonth),
                'expenses_month' => Money::round($expensesMonth),
                'bookings_today' => $todayBookings->whereNotIn('status', ['cancelled'])->count(),
                'in_progress' => $todayBookings->where('status', 'in_progress')->count(),
                'pending_bookings' => Booking::where('status', 'pending')->count(),
                'customers_total' => User::where('role', 'customer')->count(),
                'customers_new_month' => User::where('role', 'customer')->where('created_at', '>=', $monthStart)->count(),
                'avg_rating' => round((float) Review::where('status', 'approved')->avg('rating'), 2),
                'reviews_pending' => Review::where('status', 'pending')->count(),
                'insurance_open_enquiries' => InsuranceEnquiry::whereIn('status', ['new', 'assigned', 'quoted', 'accepted'])->count(),
                'insurance_expiring_30d' => InsurancePolicy::where('status', 'active')->whereBetween('end_date', [today(), today()->addDays(30)])->count(),
                'insurance_open_claims' => InsuranceClaim::whereNotIn('status', ['settled', 'rejected'])->count(),
            ],
            'trend' => $trend,
            'status_breakdown' => Booking::where('scheduled_start', '>=', $monthStart)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'source_breakdown' => Booking::where('scheduled_start', '>=', $monthStart)->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source'),
            'top_services' => BookingItem::whereHas('booking', fn ($q) => $q->where('scheduled_start', '>=', $monthStart)->whereNotIn('status', ['cancelled', 'no_show']))
                ->selectRaw('name, count(*) as total, sum(line_total) as revenue')->groupBy('name')->orderByDesc('total')->limit(6)->get(),
            'today' => $todayBookings,
            'bays' => $bayStatus,
            'generated_at' => now()->toIso8601String(),
        ]]);
    }
}
