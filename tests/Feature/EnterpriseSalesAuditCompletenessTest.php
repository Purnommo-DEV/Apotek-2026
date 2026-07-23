<?php

namespace Tests\Feature;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\ProductType;
use App\Enums\SalePaymentMethod;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\FinancialRecord;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Services\Master\SaleService;
use App\Services\System\SalesAuditReconciliationService;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnterpriseSalesAuditCompletenessTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_schema_readiness_retries_false_and_caches_success_for_long_running_workers(): void
    {
        $this->assertSame(
            app(AuditTrailService::class),
            app(AuditTrailService::class),
            'AuditTrailService must retain readiness state within one request or worker scope.'
        );

        Schema::shouldReceive('hasTable')
            ->twice()
            ->with('audit_logs')
            ->andReturn(false, true);

        $service = app(AuditTrailService::class);
        $context = app(EnterpriseActorContext::class);
        $records = $context->run(
            EnterpriseActor::system(
                'AUDIT_SCHEMA_CACHE_TEST',
                'Audit schema readiness cache regression',
                'audit-schema-cache-regression'
            ),
            fn (): array => [
                $service->record('audit.cache.first', 'tested', null, 'audit'),
                $service->record('audit.cache.second', 'tested', null, 'audit'),
                $service->record('audit.cache.third', 'tested', null, 'audit'),
            ]
        );

        $this->assertNull($records[0]);
        $this->assertInstanceOf(AuditLog::class, $records[1]);
        $this->assertInstanceOf(AuditLog::class, $records[2]);
    }

    public function test_actor_context_records_human_system_simulation_automation_replay_and_background_sources(): void
    {
        $context = app(EnterpriseActorContext::class);
        $user = User::factory()->create();
        $unattributed = Branch::factory()->create();

        $this->assertDatabaseMissing('audit_logs', [
            'auditable_type' => Branch::class,
            'auditable_id' => $unattributed->id,
        ]);

        $human = $context->runAsUser($user, fn (): Branch => Branch::factory()->create());
        $this->assertActor($human, 'human', 'authenticated-service', $user->id);

        $system = $context->run(
            EnterpriseActor::system('SYSTEM_PROCESS', 'System process test', 'system-process'),
            fn (): Branch => Branch::factory()->create()
        );
        $this->assertActor($system, 'system', 'system-process', null);

        $simulation = $context->run(
            EnterpriseActor::simulation('SIMULATION_TEST', 'Simulation process test'),
            fn (): Branch => $context->runAsUser($user, fn (): Branch => Branch::factory()->create())
        );
        $this->assertActor($simulation, 'simulation', 'simulation', $user->id);

        $automation = $context->run(
            EnterpriseActor::automation('AUTOMATION_TEST', 'Automation process test'),
            fn (): Branch => Branch::factory()->create()
        );
        $this->assertActor($automation, 'automation', 'automation', null);

        $replay = $context->run(
            EnterpriseActor::replay('REPLAY_TEST', 'Replay process test'),
            fn (): Branch => Branch::factory()->create()
        );
        $this->assertActor($replay, 'replay', 'replay', null);

        $background = $context->run(
            EnterpriseActor::system('BACKGROUND_JOB_TEST', 'Background process test', 'background-job'),
            fn (): Branch => Branch::factory()->create()
        );
        $this->assertActor($background, 'system', 'background-job', null);
    }

    public function test_sale_service_preserves_simulation_actor_and_audits_idempotent_replay_without_side_effects(): void
    {
        $fixture = $this->saleFixture();
        $context = app(EnterpriseActorContext::class);
        $service = app(SaleService::class);
        $payload = [
            'idempotency_key' => 'enterprise-sales-audit-replay-001',
            'branch_id' => $fixture['branch']->id,
            'patient_id' => null,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'cash_session_id' => null,
            'sale_number' => 'SL-AUDIT-CONTEXT-001',
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 10000,
            'notes' => 'Enterprise Sales audit actor context test.',
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ];

        $sale = $context->run(
            EnterpriseActor::simulation('SIMULATION_SALE_TEST', 'Simulation-created Sales transaction'),
            fn (): Sale => $service->create($payload, $fixture['actor'])
        );
        $createdAudit = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', 'model.created')
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->firstOrFail();

        $this->assertSame($fixture['actor']->id, $createdAudit->user_id);
        $this->assertSame('simulation', $createdAudit->after[AuditTrailService::ACTOR_METADATA_KEY]['type']);
        $this->assertSame('SIMULATION_SALE_TEST', $createdAudit->after[AuditTrailService::ACTOR_METADATA_KEY]['identifier']);

        $businessCounts = [
            Sale::query()->count(),
            StockMovement::query()->where('reference_number', $sale->sale_number)->count(),
            FinancialRecord::query()->where('reference_type', Sale::class)->where('reference_id', $sale->id)->count(),
            (float) $fixture['stock']->refresh()->quantity,
        ];
        $replayed = $context->run(
            EnterpriseActor::replay('SALE_IDEMPOTENCY_REPLAY', 'Idempotent Sales request replay'),
            fn (): Sale => $service->create($payload, $fixture['actor'])
        );

        $this->assertTrue($sale->is($replayed));
        $this->assertSame($businessCounts, [
            Sale::query()->count(),
            StockMovement::query()->where('reference_number', $sale->sale_number)->count(),
            FinancialRecord::query()->where('reference_type', Sale::class)->where('reference_id', $sale->id)->count(),
            (float) $fixture['stock']->refresh()->quantity,
        ]);

        $replayAudit = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', 'transaction.idempotency_replayed')
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->firstOrFail();
        $this->assertSame('replay', $replayAudit->after[AuditTrailService::ACTOR_METADATA_KEY]['type']);
        $this->assertSame('SALE_IDEMPOTENCY_REPLAY', $replayAudit->after[AuditTrailService::ACTOR_METADATA_KEY]['identifier']);
    }

    public function test_historical_reconciliation_is_transparent_idempotent_and_does_not_change_business_data(): void
    {
        $sale = $this->historicalSaleWithEvidence();
        $service = app(SalesAuditReconciliationService::class);
        $before = $this->businessRows($sale);

        $dryRun = $service->reconcile();
        $this->assertSame('PASS', $dryRun['status']);
        $this->assertSame('dry-run', $dryRun['mode']);
        $this->assertSame(1, $dryRun['selected']);
        $this->assertSame(0, $dryRun['reconciled']);
        $this->assertSame(1, $dryRun['missing_after']);
        $this->assertSame($before, $this->businessRows($sale));

        $result = $service->reconcile(true);
        $this->assertSame('PASS', $result['status']);
        $this->assertTrue($result['complete']);
        $this->assertTrue($result['business_data_unchanged']);
        $this->assertSame(1, $result['reconciled']);
        $this->assertSame(0, $result['missing_after']);
        $this->assertSame(0, $result['duplicate_reconciliations']);
        $this->assertSame($before, $this->businessRows($sale));

        $audit = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', SalesAuditReconciliationService::EVENT)
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->firstOrFail();
        $this->assertNull($audit->user_id);
        $this->assertSame('system', $audit->after[AuditTrailService::ACTOR_METADATA_KEY]['type']);
        $this->assertSame('SYSTEM_RECONCILIATION', $audit->after[AuditTrailService::ACTOR_METADATA_KEY]['identifier']);
        $this->assertSame(
            SalesAuditReconciliationService::REASON,
            $audit->after['reconciliation']['reason']
        );
        $this->assertSame($sale->sale_date->toIso8601String(), $audit->after['reconciliation']['original_transaction_date']);
        $this->assertTrue($audit->created_at->greaterThan($sale->sale_date));

        $secondRun = $service->reconcile(true);
        $this->assertSame('PASS', $secondRun['status']);
        $this->assertSame(0, $secondRun['selected']);
        $this->assertSame(0, $secondRun['reconciled']);
        $this->assertSame(1, AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', SalesAuditReconciliationService::EVENT)
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->count());
        $this->assertSame($before, $this->businessRows($sale));
    }

    public function test_reconciliation_rejects_unverifiable_sales_without_creating_audit(): void
    {
        $sale = Sale::factory()->create([
            'patient_id' => null,
            'sale_number' => 'SL-AUDIT-INVALID-001',
            'sale_date' => now()->subMonth(),
        ]);
        AuditLog::query()->withoutGlobalScopes()
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->delete();

        $result = app(SalesAuditReconciliationService::class)->reconcile(true);

        $this->assertSame('FAIL', $result['status']);
        $this->assertSame(1, $result['failed']);
        $this->assertSame(0, $result['reconciled']);
        $this->assertDatabaseMissing('audit_logs', [
            'event' => SalesAuditReconciliationService::EVENT,
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    private function assertActor(Branch $branch, string $type, string $source, ?int $userId): void
    {
        $audit = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', 'model.created')
            ->where('auditable_type', Branch::class)
            ->where('auditable_id', $branch->id)
            ->firstOrFail();
        $metadata = $audit->after[AuditTrailService::ACTOR_METADATA_KEY];

        $this->assertSame($type, $metadata['type']);
        $this->assertSame($source, $metadata['source']);
        $this->assertSame($userId, $audit->user_id);
        $this->assertSame($userId, $metadata['user_id']);
    }

    /** @return array{actor: User, branch: Branch, medicine: Medicine, stock: MedicineStock} */
    private function saleFixture(): array
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $actor->load('roles.permissions');
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'product_type' => ProductType::Medicine,
            'selling_price' => 10000,
            'manual_cost_reference' => null,
            'tax_class' => TaxClass::NonTaxable,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'AUDIT-CONTEXT-BATCH',
            'expired_at' => now()->addMonths(6)->toDateString(),
            'received_at' => now()->subDay()->toDateString(),
            'quantity' => 5,
        ]);
        $this->setting('dynamic_pricing_enabled', '0', 'boolean');
        $this->setting('dynamic_pricing_mode', 'shadow', 'select');
        $this->setting('transaction_rounding', 'none', 'select');
        $this->setting('enable_sales_tax', '0', 'boolean');
        $this->setting('stock_minus_policy', 'deny', 'select');
        $this->setting('prescription_policy', 'approval', 'select');

        return compact('actor', 'branch', 'medicine', 'stock');
    }

    private function historicalSaleWithEvidence(): Sale
    {
        $branch = Branch::factory()->create();
        $actor = User::factory()->create();
        $medicine = Medicine::factory()->create();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => null,
            'cashier_id' => $actor->id,
            'sale_number' => 'SL-AUDIT-HISTORICAL-001',
            'sale_date' => now()->subMonth(),
            'subtotal' => 25000,
            'discount_total' => 0,
            'promo_discount_amount' => 0,
            'tax_total' => 0,
            'grand_total' => 25000,
            'paid_amount' => 25000,
        ]);
        SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $medicine->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'conversion_factor' => 1,
            'base_quantity' => 2,
            'unit_price' => 12500,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_base' => 25000,
            'tax_percent' => 0,
            'tax_amount' => 0,
            'line_total' => 25000,
        ]);
        StockMovement::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => StockMovementType::Sale,
            'reference_number' => $sale->sale_number,
            'quantity_before' => 10,
            'quantity_change' => -2,
            'unit_quantity' => 2,
            'conversion_factor' => 1,
            'quantity_after' => 8,
        ]);
        FinancialRecord::query()->create([
            'branch_id' => $branch->id,
            'created_by' => $actor->id,
            'record_number' => 'FIN-AUDIT-HISTORICAL-001',
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'reference_number' => $sale->sale_number,
            'transaction_type' => FinancialRecordType::SalePaid,
            'direction' => FinancialRecordDirection::Income,
            'account_type' => FinancialAccountType::Cash,
            'payment_method' => SalePaymentMethod::Cash->value,
            'payment_status' => FinancialPaymentStatus::Paid,
            'status' => FinancialRecordStatus::Posted,
            'transaction_date' => $sale->sale_date,
            'subtotal' => 25000,
            'discount_total' => 0,
            'tax_base_total' => 25000,
            'tax_total' => 0,
            'grand_total' => 25000,
            'paid_amount' => 25000,
            'cash_amount' => 25000,
        ]);
        AuditLog::query()->withoutGlobalScopes()
            ->where('auditable_type', Sale::class)
            ->where('auditable_id', $sale->id)
            ->delete();

        return $sale->fresh();
    }

    /** @return array<string, mixed> */
    private function businessRows(Sale $sale): array
    {
        return [
            'sale' => (array) DB::table('sales')->where('id', $sale->id)->first(),
            'items' => DB::table('sale_items')->where('sale_id', $sale->id)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(),
            'financial' => DB::table('financial_records')->where('reference_type', Sale::class)->where('reference_id', $sale->id)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(),
            'movements' => DB::table('stock_movements')->where('reference_number', $sale->sale_number)->orderBy('id')->get()->map(fn ($row): array => (array) $row)->all(),
        ];
    }

    private function setting(string $key, string $value, string $type): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => 'pricing_policy',
                'label' => $key,
                'type' => $type,
                'value' => $value,
                'options' => null,
                'sort_order' => 1,
            ]
        );
    }
}
