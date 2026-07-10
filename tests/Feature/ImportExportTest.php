<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\ReportRegistry;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        $this->assertStringStartsWith('application/vnd.ms-excel', (string) $excelResponse->headers->get('Content-Type'));

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['patients', 'pdf']))
            ->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $pdfResponse->headers->get('Content-Type'));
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
        $this->assertStringStartsWith('application/vnd.ms-excel', (string) $excelResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('Detail Export Test', $excelResponse->getContent());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export.detail', ['reports', $registry->id, 'pdf']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export.detail', ['patients', $registry->id, 'excel']))
            ->assertNotFound();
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
