<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Patient;
use App\Models\ReportRegistry;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\ImportExportService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Tests\TestCase;

class ImportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_import_export(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.index'))
            ->assertForbidden();
    }

    public function test_supplier_csv_can_be_imported(): void
    {
        $actor = $this->superAdmin();
        $csv = "code,name,pic_name,phone,email,city,payment_term_days,status\nSUP-CSV,Supplier CSV,Budi,0812,csv@example.test,Jakarta,14,active\n";

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('import-export.import'), [
                'target' => 'suppliers',
                'file' => UploadedFile::fake()->createWithContent('suppliers.csv', $csv),
            ])
            ->assertOk()
            ->assertJsonPath('data.success', 1)
            ->assertJsonPath('data.failed', 0);

        $this->assertDatabaseHas('suppliers', [
            'code' => 'SUP-CSV',
            'name' => 'Supplier CSV',
            'city' => 'Jakarta',
        ]);
    }

    public function test_exports_return_csv_excel_and_pdf(): void
    {
        $actor = $this->superAdmin();
        Patient::factory()->create([
            'patient_number' => 'PX-CSV',
            'name' => 'Pasien Export',
        ]);

        $csvResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['patients', 'csv']))
            ->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $csvResponse->headers->get('Content-Type'));

        $excelResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['patients', 'excel']))
            ->assertOk();
        $this->assertStringStartsWith(ImportExportService::EXCEL_MIME_TYPE, (string) $excelResponse->headers->get('Content-Type'));
        $spreadsheet = $this->spreadsheetFromBinary((string) $excelResponse->getContent());
        $this->assertSame('Pasien', $spreadsheet->getActiveSheet()->getCell('A2')->getValue());
        $this->assertSame('PX-CSV', $spreadsheet->getActiveSheet()->getCell('A7')->getValue());
        $spreadsheet->disconnectWorksheets();

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['patients', 'pdf']))
            ->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdfResponse->getContent()));
    }

    public function test_import_export_page_loads(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.index'))
            ->assertOk();
    }

    public function test_universal_export_targets_are_available(): void
    {
        $actor = $this->superAdmin();

        $csvResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['document-registry', 'csv']))
            ->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $csvResponse->headers->get('Content-Type'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['dashboard', 'excel']))
            ->assertOk();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['business-intelligence', 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $customerReturnExcel = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['customer-return-reports', 'excel']))
            ->assertOk()
            ->assertHeader('content-type', ImportExportService::EXCEL_MIME_TYPE);
        $customerReturnSpreadsheet = $this->spreadsheetFromBinary((string) $customerReturnExcel->getContent());
        $customerReturnCells = collect($customerReturnSpreadsheet->getActiveSheet()->toArray())->flatten()->all();
        $this->assertContains('Aging Summary', $customerReturnCells);
        $customerReturnSpreadsheet->disconnectWorksheets();

        $customerReturnPdf = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['customer-return-reports', 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $customerReturnPdf->getContent());
        $this->assertGreaterThan(5000, strlen((string) $customerReturnPdf->getContent()));
    }

    public function test_universal_detail_export_returns_excel_and_pdf(): void
    {
        $actor = $this->superAdmin();
        $registry = ReportRegistry::query()->create([
            'report_key' => 'reports.detail-export-test',
            'report_name' => 'Detail Export Test',
            'report_category' => 'governance',
            'source_module' => 'reports',
            'available_filters' => ['from', 'to'],
            'export_formats' => ['excel', 'pdf'],
            'permission' => 'reports.view',
        ]);

        $excelResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export.detail', ['reports', $registry->id, 'excel']))
            ->assertOk();
        $this->assertStringStartsWith(ImportExportService::EXCEL_MIME_TYPE, (string) $excelResponse->headers->get('Content-Type'));
        $detailSpreadsheet = $this->spreadsheetFromBinary((string) $excelResponse->getContent());
        $detailCells = collect($detailSpreadsheet->getActiveSheet()->toArray())->flatten()->all();
        $this->assertContains('Detail Export Test', $detailCells);
        $detailSpreadsheet->disconnectWorksheets();

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export.detail', ['reports', $registry->id, 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $pdfResponse->getContent());
        $this->assertGreaterThan(5000, strlen((string) $pdfResponse->getContent()));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export.detail', ['patients', $registry->id, 'excel']))
            ->assertNotFound();
    }

    public function test_spreadsheet_writer_keeps_layout_formats_and_all_rows(): void
    {
        $service = $this->app->make(ImportExportService::class);
        $rows = collect(range(1, 250))->map(fn (int $index): array => [
            'DOC-'.str_pad((string) $index, 4, '0', STR_PAD_LEFT),
            '2026-07-13',
            125000.50 + $index,
            $index,
        ])->all();

        $excel = $service->excelHtml(
            ['document_number', 'tanggal', 'nilai', 'qty'],
            $rows,
            ['title' => 'Regression Export', 'filters' => ['branch' => 'Pusat']]
        );
        $this->assertStringStartsWith("PK\x03\x04", $excel);

        $spreadsheet = $this->spreadsheetFromBinary($excel);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('Regression Export', $sheet->getCell('A2')->getValue());
        $this->assertSame('Filter: Branch: Pusat', $sheet->getCell('A4')->getValue());
        $this->assertSame('Document Number', $sheet->getCell('A6')->getValue());
        $this->assertSame('DOC-0250', $sheet->getCell('A256')->getValue());
        $this->assertSame('A7', $sheet->getFreezePane());
        $this->assertSame('A6:D256', $sheet->getAutoFilter()->getRange());
        $this->assertSame(PageSetup::ORIENTATION_PORTRAIT, $sheet->getPageSetup()->getOrientation());
        $this->assertSame([1, 6], $sheet->getPageSetup()->getRowsToRepeatAtTop());
        $this->assertSame('0F766E', $sheet->getStyle('A6')->getFill()->getStartColor()->getRGB());
        $this->assertSame('dd/mm/yyyy', $sheet->getStyle('B7')->getNumberFormat()->getFormatCode());
        $this->assertStringContainsString('Rp', $sheet->getStyle('C7')->getNumberFormat()->getFormatCode());
        $this->assertSame(31281500.0, (float) $sheet->getCell('C257')->getValue());
        $this->assertSame(31375.0, (float) $sheet->getCell('D257')->getValue());
        $this->assertStringContainsString('Halaman &P dari &N', $sheet->getHeaderFooter()->getOddFooter());
        $spreadsheet->disconnectWorksheets();

        $pdf = $service->pdf(
            ['document_number', 'tanggal', 'nilai', 'qty'],
            $rows,
            ['title' => 'Regression Export', 'filters' => ['branch' => 'Pusat']]
        );
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertGreaterThan(10000, strlen($pdf));
    }

    public function test_large_spreadsheet_keeps_last_row_with_bounded_column_widths(): void
    {
        $service = $this->app->make(ImportExportService::class);
        $rows = collect(range(1, 1001))->map(fn (int $index): array => [
            'DOC-'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
            'Produk '.$index,
            '2026-07-13',
            12500.50 + $index,
        ])->all();

        $excel = $service->excelHtml(
            ['document_number', 'product_name', 'tanggal', 'nilai'],
            $rows,
            ['title' => 'Large Dataset Regression']
        );

        $spreadsheet = $this->spreadsheetFromBinary($excel);
        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('DOC-001001', $sheet->getCell('A1007')->getValue());
        $this->assertSame('TOTAL / 1001 DATA', $sheet->getCell('A1008')->getValue());
        $this->assertFalse($sheet->getColumnDimension('A')->getAutoSize());
        $this->assertLessThanOrEqual(42.0, $sheet->getColumnDimension('B')->getWidth());
        $this->assertSame('dd/mm/yyyy', $sheet->getStyle('C7')->getNumberFormat()->getFormatCode());
        $this->assertStringContainsString('Rp', $sheet->getStyle('D7')->getNumberFormat()->getFormatCode());
        $spreadsheet->disconnectWorksheets();
    }

    public function test_purchase_request_export_does_not_silently_truncate_large_dataset(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);

        collect(range(1, 5001))->chunk(500)->each(function ($indexes) use ($branch, $warehouse): void {
            DB::table('purchase_requests')->insert($indexes->map(fn (int $index): array => [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'request_number' => 'PR-EXPORT-'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
                'request_date' => now()->toDateString(),
                'priority' => 'normal',
                'status' => 'draft',
                'product_count' => 1,
                'total_quantity' => 1,
                'estimated_value' => 10000,
                'created_at' => now(),
                'updated_at' => now(),
            ])->all());
        });

        $this->actingAs($actor);
        $export = $this->app->make(ImportExportService::class)->exportRows('purchase-requests');
        $numbers = collect($export['rows'])->pluck(0);

        $this->assertCount(5001, $export['rows']);
        $this->assertTrue($numbers->contains('PR-EXPORT-000001'));
        $this->assertTrue($numbers->contains('PR-EXPORT-005001'));
    }

    private function spreadsheetFromBinary(string $contents): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'export-test-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);

        try {
            return IOFactory::load($path);
        } finally {
            @unlink($path);
        }
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
