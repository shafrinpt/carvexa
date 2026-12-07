<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\ReportExporter;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function types(): JsonResponse
    {
        return response()->json(['data' => collect(ReportService::TYPES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()]);
    }

    public function show(Request $request, string $type): JsonResponse
    {
        [$from, $to] = $this->range($request);

        return response()->json(['data' => $this->reports->build($type, $from, $to)]);
    }

    public function export(Request $request, string $type, ReportExporter $exporter, AuditLogger $audit): Response
    {
        $request->validate(['format' => ['required', 'in:pdf,xlsx,csv']]);
        [$from, $to] = $this->range($request);
        $report = $this->reports->build($type, $from, $to);
        $audit->log('report.exported', null, [], ['type' => $type, 'format' => $request->format, 'from' => $report['from'], 'to' => $report['to']]);

        return $exporter->export($report, $request->format);
    }

    private function range(Request $request): array
    {
        $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return [Carbon::parse($request->from), Carbon::parse($request->to)];
    }
}
