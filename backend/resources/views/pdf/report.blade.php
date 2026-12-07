<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $report['title'] }}</title>@include('pdf._styles')</head>
<body>
<table><tr>
    <td style="border:none"><div class="brand">CAR<span>VEXA</span></div><div class="tag">Everything your car needs.</div></td>
    <td style="border:none" class="right"><div style="font-size:16px;font-weight:bold">{{ $report['title'] }}</div>
        <div class="muted">{{ $report['from'] }} → {{ $report['to'] }} · generated {{ now()->format('d M Y H:i') }}</div></td>
</tr></table>
<div class="bar"></div>
<table style="margin-bottom:12px"><tr>
@foreach($report['summary'] as $label => $value)
    <td class="box" style="border:2px solid #fff"><div class="muted" style="font-size:9px">{{ $label }}</div><div style="font-size:13px;font-weight:bold">{{ is_float($value) ? number_format($value, 2) : $value }}</div></td>
@endforeach
</tr></table>
<table>
    <thead><tr>@foreach($report['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse($report['rows'] as $row)
        <tr>@foreach(array_keys($report['columns']) as $k)<td class="{{ is_numeric($row[$k] ?? null) ? 'right' : '' }}">{{ is_float($row[$k] ?? null) ? number_format($row[$k], 2) : ($row[$k] ?? '') }}</td>@endforeach</tr>
    @empty
        <tr><td colspan="{{ count($report['columns']) }}" class="muted">No data for this period.</td></tr>
    @endforelse
    </tbody>
</table>
<div class="footer">Carvexa · Confidential business report</div>
</body></html>
