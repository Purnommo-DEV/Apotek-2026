<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\ReportRegistry;
use App\Models\Role;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportGovernanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_page_registers_report_metadata_only(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Report Registry');

        $registry = ReportRegistry::query()->where('report_key', 'reports.sales')->firstOrFail();

        $this->assertSame('Laporan Penjualan', $registry->report_name);
        $this->assertSame('sales', $registry->report_category);
        $this->assertSame('sales', $registry->source_module);
        $this->assertSame('reports.view', $registry->permission);
        $this->assertContains('date_from', $registry->available_filters);
        $this->assertContains('csv', $registry->export_formats);
        $this->assertArrayNotHasKey('rows', $registry->available_filters);
        $this->assertArrayNotHasKey('data', $registry->available_filters);
    }

    public function test_report_summary_marks_generation_without_changing_transactions(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-GOV-001',
            'sale_date' => '2026-07-09 09:00:00',
            'status' => SaleStatus::Paid,
            'grand_total' => 125000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('reports.summary', [
                'date_from' => '2026-07-01',
                'date_to' => '2026-07-31',
                'branch_id' => $branch->id,
            ]))
            ->assertOk()
            ->assertJsonPath('data.sales_count', 1)
            ->assertJsonPath('data.sales_total', 125000);

        $sale->refresh();
        $this->assertSame(SaleStatus::Paid, $sale->status);
        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'reports.operational-summary',
            'generated_by' => $actor->id,
        ]);
        $this->assertNotNull(ReportRegistry::query()->where('report_key', 'reports.operational-summary')->value('last_generated_at'));
    }

    public function test_sales_export_is_recorded_with_audit_trail_and_filters(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        Sale::factory()->create([
            'branch_id' => $branch->id,
            'sale_number' => 'SL-GOV-EXP',
            'sale_date' => '2026-07-09 10:00:00',
            'status' => SaleStatus::Paid,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('reports.sales.export', [
                'date_from' => '2026-07-01',
                'date_to' => '2026-07-31',
                'branch_id' => $branch->id,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('SL-GOV-EXP', $response->streamedContent());

        $registry = ReportRegistry::query()->where('report_key', 'reports.sales')->firstOrFail();
        $this->assertSame($actor->id, $registry->last_exported_by);
        $this->assertNotNull($registry->last_exported_at);

        $audit = AuditLog::query()->where('event', 'report.exported')->firstOrFail();
        $this->assertSame('reports', $audit->module);
        $this->assertSame($actor->id, $audit->user_id);
        $this->assertSame(ReportRegistry::class, $audit->auditable_type);
        $this->assertSame($registry->id, $audit->auditable_id);
        $this->assertSame('reports.sales', $audit->after['report_key']);
        $this->assertSame('csv', $audit->after['format']);
        $this->assertSame((string) $branch->id, $audit->after['filters']['branch_id']);
    }

    public function test_audit_viewer_uses_audit_service_and_marks_registry(): void
    {
        $actor = $this->superAdmin();

        AuditLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'custom.audit',
            'module' => 'custom',
            'action' => 'viewed',
            'description' => 'Custom audit row',
            'created_at' => now(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('audit-trails.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'event' => 'custom.audit',
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.event', 'custom.audit');

        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'audit.viewer',
            'generated_by' => $actor->id,
        ]);
    }

    public function test_master_data_export_governance_records_target_and_format(): void
    {
        $actor = $this->superAdmin();
        Patient::factory()->create([
            'patient_number' => 'PX-GOV',
            'name' => 'Pasien Governance',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.export', ['patients', 'pdf']))
            ->assertOk();

        $registry = ReportRegistry::query()->where('report_key', 'master-data.patients')->firstOrFail();
        $this->assertSame($actor->id, $registry->last_exported_by);
        $this->assertContains('pdf', $registry->export_formats);

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'report.exported',
            'module' => 'reports',
            'auditable_type' => ReportRegistry::class,
            'auditable_id' => $registry->id,
        ]);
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
