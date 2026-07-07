<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportExport\ImportMasterDataRequest;
use App\Services\Master\ImportExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImportExportController extends Controller
{
    public function index(): View
    {
        return view('master.import-export.index', [
            'targets' => [
                'patients' => 'Pasien',
                'medicines' => 'Produk',
                'suppliers' => 'Supplier',
            ],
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

    public function export(Request $request, string $target, string $format, ImportExportService $service)
    {
        abort_unless($request->user()?->hasPermission('import-export.export'), 403);
        abort_unless(in_array($target, ['patients', 'medicines', 'suppliers'], true), 404);
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $export = $service->exportRows($target);
        $filename = $export['filename'].'-'.now()->format('YmdHis');

        if ($format === 'csv') {
            return response($service->csv($export['headers'], $export['rows']), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        if ($format === 'excel') {
            return response($service->excelHtml($export['headers'], $export['rows']), 200, [
                'Content-Type' => 'application/vnd.ms-excel',
                'Content-Disposition' => "attachment; filename=\"{$filename}.xls\"",
            ]);
        }

        return response($service->pdf($export['headers'], $export['rows']), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
        ]);
    }
}
