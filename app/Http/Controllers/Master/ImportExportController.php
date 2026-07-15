<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportExport\ImportMasterDataRequest;
use App\Services\Master\ImportExportService;
use App\Services\Master\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImportExportController extends Controller
{
    public function index(ImportExportService $service): View
    {
        return view('master.import-export.index', [
            'targets' => $service->exportTargets(),
        ]);
    }

    public function import(ImportMasterDataRequest $request, ImportExportService $service): JsonResponse
    {
        $result = $service->import($request->validated('target'), $request->file('file'));

        return response()->json([
            'message' => 'Import selesai.',
            'data' => $result,
        ]);
    }

    public function export(Request $request, string $target, string $format, ImportExportService $service, ReportService $reportService)
    {
        abort_unless($request->user()?->hasPermission('import-export.export'), 403);
        abort_unless(array_key_exists($target, $service->exportTargets()), 404);
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $export = $service->exportRows($target, $request->query());
        $filename = $export['filename'].'-'.now()->format('YmdHis');
        $reportService->recordExport($service->reportKeyForTarget($target), $format, $request->user(), [
            'target' => $target,
            'format' => $format,
        ] + $request->query());

        if ($format === 'csv') {
            return response($service->csv($export['headers'], $export['rows']), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        if ($format === 'excel') {
            return response($service->excelHtml($export['headers'], $export['rows'], $service->exportOptions($target, $request->query())), 200, [
                'Content-Type' => ImportExportService::EXCEL_MIME_TYPE,
                'Content-Disposition' => "attachment; filename=\"{$filename}.".ImportExportService::EXCEL_EXTENSION.'"',
            ]);
        }

        return response($service->pdf($export['headers'], $export['rows'], $service->exportOptions($target, $request->query())), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
        ]);
    }

    public function exportDetail(Request $request, string $target, string $id, string $format, ImportExportService $service, ReportService $reportService)
    {
        abort_unless($request->user()?->hasPermission('import-export.export'), 403);
        abort_unless(array_key_exists($target, $service->exportTargets()), 404);
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        try {
            $export = $service->exportDetailRows($target, $id);
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        $filename = $export['filename'].'-detail-'.now()->format('YmdHis');
        $reportService->recordExport($service->reportKeyForTarget($target), $format, $request->user(), [
            'target' => $target,
            'scope' => 'detail',
            'id' => $id,
            'format' => $format,
        ]);

        if ($format === 'csv') {
            return response($service->csv($export['headers'], $export['rows']), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        if ($format === 'excel') {
            return response($service->excelHtml($export['headers'], $export['rows'], [
                'title' => ($service->exportTargets()[$target] ?? $target).' Detail',
                'filters' => ['scope' => 'detail', 'id' => $id],
            ]), 200, [
                'Content-Type' => ImportExportService::EXCEL_MIME_TYPE,
                'Content-Disposition' => "attachment; filename=\"{$filename}.".ImportExportService::EXCEL_EXTENSION.'"',
            ]);
        }

        return response($service->pdf($export['headers'], $export['rows'], [
            'title' => ($service->exportTargets()[$target] ?? $target).' Detail',
            'filters' => ['scope' => 'detail', 'id' => $id],
        ]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
        ]);
    }
}
