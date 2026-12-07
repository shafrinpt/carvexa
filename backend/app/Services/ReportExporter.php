<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExporter
{
    public function export(array $report, string $format): Response
    {
        $name = 'carvexa-'.$report['type'].'-'.$report['from'].'-to-'.$report['to'];

        return match ($format) {
            'csv' => $this->csv($report, $name.'.csv'),
            'xlsx' => $this->xlsx($report, $name.'.xlsx'),
            'pdf' => Pdf::loadView('pdf.report', ['report' => $report])->setPaper('a4', count($report['columns']) > 6 ? 'landscape' : 'portrait')->download($name.'.pdf'),
        };
    }

    private function csv(array $report, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($report) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel renders ₹ correctly
            fputcsv($out, array_values($report['columns']));
            foreach ($report['rows'] as $row) {
                fputcsv($out, array_map(fn ($k) => $this->safeCell($row[$k] ?? ''), array_keys($report['columns'])));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function xlsx(array $report, string $filename): StreamedResponse
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Report');
        $sheet->setCellValue('A1', 'Carvexa — '.$report['title']);
        $sheet->setCellValue('A2', "Period: {$report['from']} to {$report['to']}");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $sheet->fromArray(array_values($report['columns']), null, 'A4');
        $lastCol = $sheet->getHighestColumn(4);
        $sheet->getStyle("A4:{$lastCol}4")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A4:{$lastCol}4")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0B1628');

        $r = 5;
        foreach ($report['rows'] as $row) {
            $sheet->fromArray(array_map(fn ($k) => $this->safeCell($row[$k] ?? null), array_keys($report['columns'])), null, "A{$r}", true);
            $r++;
        }
        $r++;
        foreach ($report['summary'] as $label => $value) {
            $sheet->setCellValue("A{$r}", $label)->setCellValue("B{$r}", $value);
            $sheet->getStyle("A{$r}")->getFont()->setBold(true);
            $r++;
        }
        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Neutralise spreadsheet formula injection. */
    private function safeCell(mixed $v): mixed
    {
        return is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'".$v : $v;
    }
}
