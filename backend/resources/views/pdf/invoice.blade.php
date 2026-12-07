@php($s = $invoice->snapshot)
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $invoice->number }}</title>@include('pdf._styles')</head>
<body>
<table><tr>
    <td style="border:none;width:55%">
        <div class="brand">CAR<span>VEXA</span></div>
        <div class="tag">Everything your car needs.</div>
        <div class="muted" style="margin-top:8px">{{ $s['business']['address'] ?? '' }}<br>{{ $s['business']['phone'] ?? '' }} · {{ $s['business']['email'] ?? '' }}
            @if(!empty($s['business']['gstin']))<br>GSTIN: {{ $s['business']['gstin'] }}@endif</div>
    </td>
    <td style="border:none" class="right">
        <div style="font-size:18px;font-weight:bold">TAX INVOICE</div>
        <div>{{ $invoice->number }}</div>
        <div class="muted">Issued {{ $invoice->issued_on->format('d M Y') }}</div>
        <div class="muted">Booking {{ $s['booking']['reference'] }}</div>
        <div style="margin-top:6px"><span class="pill">{{ str_replace('_', ' ', $booking->payment_status) }}</span></div>
    </td>
</tr></table>
<div class="bar"></div>
<table><tr>
    <td style="border:none;width:50%" class="box"><strong>Billed to</strong><br>{{ $s['customer']['name'] }}<br>{{ $s['customer']['email'] }}<br>{{ $s['customer']['phone'] }}
        @if(!empty($s['customer']['address_line']))<br>{{ $s['customer']['address_line'] }}, {{ $s['customer']['city'] }} {{ $s['customer']['postal_code'] }}@endif</td>
    <td style="border:none;width:4%"></td>
    <td style="border:none" class="box"><strong>Vehicle</strong><br>{{ $s['vehicle']['name'] }} ({{ $s['vehicle']['type'] }})<br>{{ $s['vehicle']['registration_number'] }}<br>
        Service date: {{ \Illuminate\Support\Carbon::parse($s['booking']['scheduled_start'])->format('d M Y, h:i A') }}</td>
</tr></table>
<br>
<table>
    <thead><tr><th>#</th><th>Item</th><th class="right">Qty</th><th class="right">Rate</th><th class="right">Discount</th><th class="right">GST</th><th class="right">Amount</th></tr></thead>
    <tbody>
    @foreach($s['items'] as $i => $item)
        <tr><td>{{ $i + 1 }}</td><td>{{ $item['name'] }}</td><td class="right">{{ $item['quantity'] }}</td>
            <td class="right">₹{{ number_format($item['unit_price'], 2) }}</td><td class="right">₹{{ number_format($item['discount_amount'], 2) }}</td>
            <td class="right">₹{{ number_format($item['tax_amount'], 2) }} <span class="muted">({{ rtrim(rtrim(number_format($item['tax_rate'], 2), '0'), '.') }}%)</span></td>
            <td class="right">₹{{ number_format($item['line_total'], 2) }}</td></tr>
    @endforeach
    </tbody>
</table>
<table class="totals" style="width:45%;margin-left:55%;margin-top:10px">
    <tr><td>Subtotal</td><td class="right">₹{{ number_format($invoice->subtotal, 2) }}</td></tr>
    <tr><td>Discount</td><td class="right">− ₹{{ number_format($invoice->discount_amount, 2) }}</td></tr>
    <tr><td>GST (CGST + SGST)</td><td class="right">₹{{ number_format($invoice->tax_amount, 2) }}</td></tr>
    <tr class="grand"><td>Total</td><td class="right">₹{{ number_format($invoice->total_amount, 2) }}</td></tr>
    @if((float) $booking->refunded_amount > 0)
        <tr><td>Refunded</td><td class="right">− ₹{{ number_format($booking->refunded_amount, 2) }}</td></tr>
    @endif
</table>
@if($booking->payments->where('status', '!=', 'created')->count())
<br><strong>Payments</strong>
<table style="margin-top:4px">
    <thead><tr><th>Date</th><th>Method</th><th>Reference</th><th class="right">Amount</th></tr></thead>
    @foreach($booking->payments->where('status', '!=', 'created') as $p)
        <tr><td>{{ $p->paid_at?->format('d M Y h:i A') }}</td><td>{{ strtoupper($p->method) }}</td><td>{{ $p->gateway_payment_id ?? '—' }}</td><td class="right">₹{{ number_format($p->amount, 2) }}</td></tr>
    @endforeach
</table>
@endif
<div class="footer">This is a computer-generated invoice. Thank you for choosing Carvexa.</div>
</body></html>
