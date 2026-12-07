<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Expense;
use App\Models\InsurancePolicy;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;

/**
 * Report definitions. Every report returns the same shape so it can be rendered on screen and
 * exported to PDF/XLSX/CSV by ReportExporter.
 */
class ReportService
{
    public const TYPES = [
        'revenue' => 'Revenue (daily)',
        'bookings' => 'Bookings register',
        'services' => 'Service performance',
        'expenses' => 'Expenses',
        'profit_loss' => 'Profit & loss (daily)',
        'insurance' => 'Insurance policies',
        'customers' => 'New customers',
    ];

    /** @return array{type:string,title:string,from:string,to:string,columns:array<string,string>,rows:array,summary:array<string,mixed>} */
    public function build(string $type, Carbon $from, Carbon $to): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new BusinessRuleException('Unknown report type.');
        }
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        if ($from->gt($to) || $from->diffInDays($to) > 366) {
            throw new BusinessRuleException('Choose a valid date range of up to one year.');
        }

        [$columns, $rows, $summary] = $this->{'build'.str_replace('_', '', ucwords($type, '_'))}($from, $to);

        return ['type' => $type, 'title' => self::TYPES[$type], 'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'columns' => $columns, 'rows' => $rows, 'summary' => $summary];
    }

    private function buildRevenue(Carbon $from, Carbon $to): array
    {
        $payments = Payment::whereIn('status', ['paid', 'partially_refunded', 'refunded'])->whereBetween('paid_at', [$from, $to])->get(['amount', 'paid_at', 'method']);
        $refunds = Refund::where('status', 'processed')->whereBetween('processed_at', [$from, $to])->get(['amount', 'processed_at']);
        $rows = [];
        foreach (CarbonPeriod::create($from, $to->copy()->startOfDay()) as $day) {
            $d = $day->toDateString();
            $dayPayments = $payments->filter(fn ($p) => $p->paid_at->toDateString() === $d);
            $gross = (float) $dayPayments->sum('amount');
            $ref = (float) $refunds->filter(fn ($r) => $r->processed_at->toDateString() === $d)->sum('amount');
            $rows[] = [
                'date' => $d,
                'transactions' => $dayPayments->count(),
                'online' => Money::round((float) $dayPayments->where('method', 'razorpay')->sum('amount')),
                'counter' => Money::round((float) $dayPayments->where('method', '!=', 'razorpay')->sum('amount')),
                'gross' => Money::round($gross),
                'refunds' => Money::round($ref),
                'net' => Money::round($gross - $ref),
            ];
        }
        $cols = ['date' => 'Date', 'transactions' => 'Txns', 'online' => 'Online (₹)', 'counter' => 'Counter (₹)', 'gross' => 'Gross (₹)', 'refunds' => 'Refunds (₹)', 'net' => 'Net (₹)'];

        return [$cols, $rows, [
            'Gross collections' => Money::round(array_sum(array_column($rows, 'gross'))),
            'Refunds' => Money::round(array_sum(array_column($rows, 'refunds'))),
            'Net revenue' => Money::round(array_sum(array_column($rows, 'net'))),
        ]];
    }

    private function buildBookings(Carbon $from, Carbon $to): array
    {
        $bookings = Booking::with(['user:id,name,phone', 'vehicle:id,registration_number,make,model', 'items:id,booking_id,name'])
            ->whereBetween('scheduled_start', [$from, $to])->orderBy('scheduled_start')->get();
        $rows = $bookings->map(fn (Booking $b) => [
            'reference' => $b->reference,
            'scheduled' => $b->scheduled_start->format('Y-m-d H:i'),
            'customer' => $b->user?->name,
            'phone' => $b->user?->phone,
            'vehicle' => $b->vehicle?->registration_number,
            'items' => $b->items->pluck('name')->join(', '),
            'source' => $b->source,
            'status' => $b->status,
            'payment' => $b->payment_status,
            'total' => (float) $b->total_amount,
        ])->all();
        $cols = ['reference' => 'Reference', 'scheduled' => 'Scheduled', 'customer' => 'Customer', 'phone' => 'Phone', 'vehicle' => 'Vehicle',
            'items' => 'Services', 'source' => 'Source', 'status' => 'Status', 'payment' => 'Payment', 'total' => 'Total (₹)'];

        return [$cols, $rows, [
            'Total bookings' => $bookings->count(),
            'Completed' => $bookings->where('status', 'completed')->count(),
            'Cancelled' => $bookings->where('status', 'cancelled')->count(),
            'Walk-ins' => $bookings->where('source', 'walk_in')->count(),
            'Booked value' => Money::round((float) $bookings->whereNotIn('status', ['cancelled', 'no_show'])->sum('total_amount')),
        ]];
    }

    private function buildServices(Carbon $from, Carbon $to): array
    {
        $items = BookingItem::whereHas('booking', fn ($q) => $q->whereBetween('scheduled_start', [$from, $to])->whereNotIn('status', ['cancelled', 'no_show']))
            ->get(['name', 'item_type', 'quantity', 'line_total', 'tax_amount']);
        $rows = $items->groupBy(fn ($i) => $i->item_type.'|'.$i->name)->map(fn ($g, $k) => [
            'name' => explode('|', $k, 2)[1],
            'type' => explode('|', $k, 2)[0],
            'count' => (int) $g->sum('quantity'),
            'revenue' => Money::round((float) $g->sum('line_total')),
            'tax' => Money::round((float) $g->sum('tax_amount')),
        ])->sortByDesc('revenue')->values()->all();

        return [['name' => 'Service / package', 'type' => 'Type', 'count' => 'Bookings', 'revenue' => 'Revenue incl. tax (₹)', 'tax' => 'GST (₹)'], $rows, [
            'Line items sold' => array_sum(array_column($rows, 'count')),
            'Revenue' => Money::round(array_sum(array_column($rows, 'revenue'))),
        ]];
    }

    private function buildExpenses(Carbon $from, Carbon $to): array
    {
        $expenses = Expense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->orderBy('expense_date')->get();
        $rows = $expenses->map(fn (Expense $e) => [
            'date' => $e->expense_date->toDateString(), 'category' => $e->category, 'title' => $e->title,
            'vendor' => $e->vendor, 'method' => $e->payment_method, 'amount' => (float) $e->amount,
        ])->all();
        $summary = $expenses->groupBy('category')->map(fn ($g) => Money::round((float) $g->sum('amount')))->all();
        $summary['Total'] = Money::round((float) $expenses->sum('amount'));

        return [['date' => 'Date', 'category' => 'Category', 'title' => 'Title', 'vendor' => 'Vendor', 'method' => 'Paid via', 'amount' => 'Amount (₹)'], $rows, $summary];
    }

    private function buildProfitLoss(Carbon $from, Carbon $to): array
    {
        [, $revenue] = $this->buildRevenue($from, $to);
        $expenses = Expense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->get(['amount', 'expense_date']);
        $rows = array_map(function ($r) use ($expenses) {
            $exp = (float) $expenses->filter(fn ($e) => $e->expense_date->toDateString() === $r['date'])->sum('amount');

            return ['date' => $r['date'], 'income' => $r['net'], 'expenses' => Money::round($exp), 'profit' => Money::round($r['net'] - $exp)];
        }, $revenue);

        return [['date' => 'Date', 'income' => 'Net income (₹)', 'expenses' => 'Expenses (₹)', 'profit' => 'Profit (₹)'], $rows, [
            'Income' => Money::round(array_sum(array_column($rows, 'income'))),
            'Expenses' => Money::round(array_sum(array_column($rows, 'expenses'))),
            'Profit' => Money::round(array_sum(array_column($rows, 'profit'))),
        ]];
    }

    private function buildInsurance(Carbon $from, Carbon $to): array
    {
        $policies = InsurancePolicy::with(['user:id,name,phone', 'vehicle:id,registration_number'])
            ->where(fn ($q) => $q->whereBetween('end_date', [$from->toDateString(), $to->toDateString()])
                ->orWhereBetween('created_at', [$from, $to]))
            ->orderBy('end_date')->get();
        $rows = $policies->map(fn (InsurancePolicy $p) => [
            'policy_number' => $p->policy_number, 'insurer' => $p->insurer_name, 'customer' => $p->user?->name,
            'phone' => $p->user?->phone, 'vehicle' => $p->vehicle?->registration_number, 'source' => $p->source,
            'start' => $p->start_date->toDateString(), 'end' => $p->end_date->toDateString(), 'status' => $p->status,
            'premium' => (float) $p->premium_amount,
        ])->all();

        return [['policy_number' => 'Policy #', 'insurer' => 'Insurer', 'customer' => 'Customer', 'phone' => 'Phone', 'vehicle' => 'Vehicle',
            'source' => 'Source', 'start' => 'Start', 'end' => 'Expiry', 'status' => 'Status', 'premium' => 'Premium (₹)'], $rows, [
                'Policies' => $policies->count(),
                'Issued via partners' => $policies->where('source', 'issued')->count(),
                'Expiring in range' => $policies->filter(fn ($p) => $p->end_date->between($from, $to))->count(),
            ]];
    }

    private function buildCustomers(Carbon $from, Carbon $to): array
    {
        $users = User::where('role', User::ROLE_CUSTOMER)->whereBetween('created_at', [$from, $to])
            ->withCount('bookings')
            ->withSum(['bookings as spend' => fn ($q) => $q->where('status', 'completed')], 'total_amount')
            ->orderBy('created_at')->get();
        $rows = $users->map(fn (User $u) => [
            'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'city' => $u->city,
            'joined' => $u->created_at->toDateString(), 'bookings' => $u->bookings_count, 'spend' => Money::round((float) $u->spend),
        ])->all();

        return [['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'city' => 'City', 'joined' => 'Joined', 'bookings' => 'Bookings', 'spend' => 'Spend (₹)'], $rows, [
            'New customers' => $users->count(),
            'With a booking' => $users->where('bookings_count', '>', 0)->count(),
        ]];
    }
}
