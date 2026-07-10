<?php

namespace Tests\Feature;

use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierDebtStatus;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\PurchaseOrder;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierAccountStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_view_supplier_account_statement_page(): void
    {
        $actor = $this->superAdmin();
        Supplier::factory()->create(['code' => 'SUP-STAT', 'name' => 'Supplier Statement']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-account-statements.index'))
            ->assertOk()
            ->assertSee('Supplier Account Statement')
            ->assertSee('SUP-STAT');
    }

    public function test_supplier_account_statement_aggregates_existing_read_only_sources(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create([
            'code' => 'SUP-STAT',
            'name' => 'Supplier Statement',
            'pic_name' => 'Ibu Procurement',
            'phone' => '08123456789',
        ]);

        $debt = SupplierDebt::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-STAT-001',
            'invoice_date' => '2026-07-01',
            'due_date' => '2026-07-31',
            'amount' => 1000000,
            'paid_amount' => 250000,
            'remaining_amount' => 750000,
            'status' => SupplierDebtStatus::Partial,
        ]);
        SupplierDebt::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-STAT-002',
            'invoice_date' => '2026-06-01',
            'due_date' => now()->subDays(45)->toDateString(),
            'amount' => 500000,
            'paid_amount' => 0,
            'remaining_amount' => 500000,
            'status' => SupplierDebtStatus::Overdue,
        ]);
        SupplierDebtPayment::factory()->create([
            'supplier_debt_id' => $debt->id,
            'paid_by' => $actor->id,
            'payment_date' => '2026-07-05',
            'amount' => 250000,
            'payment_method' => 'transfer',
        ]);
        PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => 'PO-STAT-001',
            'purchase_date' => '2026-07-02',
            'grand_total' => 2000000,
            'status' => PurchaseStatus::Received,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::Completed,
            'return_number' => 'RT-STAT-001',
            'return_date' => '2026-07-03',
            'subtotal' => 200000,
        ]);
        $creditNote = CreditNote::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $returnOrder->id,
            'registered_by' => $actor->id,
            'credit_note_number' => 'CN-STAT-001',
            'issued_date' => '2026-07-04',
            'effective_date' => '2026-07-04',
            'initial_amount' => 300000,
            'status' => CreditNoteStatus::Partial,
            'registered_at' => now(),
        ]);
        CreditNoteLedger::query()->create([
            'credit_note_id' => $creditNote->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $returnOrder->id,
            'created_by' => $actor->id,
            'entry_type' => CreditNoteLedgerType::Registration,
            'entry_date' => '2026-07-04 09:00:00',
            'credit_amount' => 300000,
            'debit_amount' => 0,
            'balance_after' => 300000,
            'reference_number' => 'RT-STAT-001',
            'notes' => 'Registration.',
        ]);
        CreditNoteLedger::query()->create([
            'credit_note_id' => $creditNote->id,
            'supplier_id' => $supplier->id,
            'created_by' => $actor->id,
            'entry_type' => CreditNoteLedgerType::Usage,
            'entry_date' => '2026-07-05 10:00:00',
            'credit_amount' => 0,
            'debit_amount' => 100000,
            'balance_after' => 200000,
            'reference_number' => 'INV-STAT-001',
            'notes' => 'Usage.',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-account-statements.summary', [
                'supplier_id' => $supplier->id,
                'date_from' => '2026-07-01',
                'date_to' => '2026-07-31',
            ]));

        $response
            ->assertOk()
            ->assertJsonPath('data.supplier.code', 'SUP-STAT')
            ->assertJsonPath('data.financial_summary.0.raw', 1250000)
            ->assertJsonPath('data.financial_summary.1.raw', 200000)
            ->assertJsonPath('data.financial_summary.2.raw', 1050000)
            ->assertJsonPath('data.financial_summary.3.raw', 2)
            ->assertJsonPath('data.purchase_summary.0.raw', 1)
            ->assertJsonPath('data.purchase_summary.1.raw', 2000000)
            ->assertJsonPath('data.return_summary.0.raw', 1)
            ->assertJsonPath('data.return_summary.1.raw', 200000)
            ->assertJsonPath('data.credit_note_summary.0.raw', 300000)
            ->assertJsonPath('data.credit_note_summary.1.raw', 200000)
            ->assertJsonPath('data.credit_note_summary.2.raw', 100000)
            ->assertJsonPath('data.credit_note_ledger.0.document', 'CN-STAT-001');

        $this->assertDatabaseHas('report_registries', [
            'report_key' => 'supplier-account-statements.report',
            'generated_by' => $actor->id,
        ]);
        $this->assertSame('750000.00', $debt->refresh()->remaining_amount);
        $this->assertSame(200000.0, round((float) CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->sum(\Illuminate\Support\Facades\DB::raw('credit_amount - debit_amount')), 2));
    }

    public function test_supplier_account_statement_preview_and_export_are_governed(): void
    {
        $actor = $this->superAdmin();
        $supplier = Supplier::factory()->create(['code' => 'SUP-EXP']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-account-statements.preview', ['supplier_id' => $supplier->id]))
            ->assertOk()
            ->assertSee('Supplier Account Statement')
            ->assertSee('SUP-EXP');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'supplier-account-statement.previewed',
            'module' => 'reports',
            'auditable_type' => Supplier::class,
            'auditable_id' => $supplier->id,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-account-statements.export.excel', ['supplier_id' => $supplier->id]));

        $response->assertOk();
        $this->assertStringContainsString('Supplier Account Statement', $response->streamedContent());

        $pdfResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-account-statements.export.pdf', ['supplier_id' => $supplier->id]));

        $pdfResponse->assertOk();
        $this->assertSame('application/pdf', $pdfResponse->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdfResponse->getContent());

        $registry = ReportRegistry::query()->where('report_key', 'supplier-account-statements.report')->firstOrFail();
        $this->assertSame($actor->id, $registry->last_exported_by);
        $this->assertNotNull($registry->last_exported_at);

        $audit = AuditLog::query()->where('event', 'report.exported')->latest('id')->firstOrFail();
        $this->assertSame('supplier-account-statements.report', $audit->after['report_key']);
        $this->assertSame('pdf', $audit->after['format']);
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
