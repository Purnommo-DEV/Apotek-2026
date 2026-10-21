<?php

namespace Tests\Feature;

use App\Enums\CreditNoteLedgerType;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierDebtStatus;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SupplierDebtTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_supplier_debt_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-debts.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_supplier_debt_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('supplier-debts.index'))
            ->assertOk();
    }

    public function test_supplier_debt_can_be_created_updated_paid_and_preserves_settlement_history(): void
    {
        $this->travelTo('2026-07-19 12:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.store'), $this->debtPayload($branch, $supplier))
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-SUP-001')
            ->assertJsonPath('data.status', SupplierDebtStatus::Unpaid->value);

        $debt = SupplierDebt::query()->where('invoice_number', 'INV-SUP-001')->firstOrFail();

        $this->assertSame('1000000.00', $debt->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-debts.update', $debt), $this->debtPayload($branch, $supplier, [
                'invoice_number' => 'INV-SUP-002',
                'amount' => 1200000,
            ]))
            ->assertOk()
            ->assertJsonPath('data.invoice_number', 'INV-SUP-002');

        $debt->refresh();
        $this->assertSame('1200000.00', $debt->amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-01',
                'amount' => 500000,
                'payment_method' => 'transfer',
                'reference_number' => 'PAY-SUP-001',
                'notes' => 'Pembayaran pertama.',
            ])
            ->assertCreated();

        $debt->refresh();
        $this->assertSame(SupplierDebtStatus::Partial, $debt->status);
        $this->assertSame('500000.00', $debt->paid_amount);
        $this->assertSame('700000.00', $debt->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-02',
                'amount' => 100000,
                'payment_method' => 'transfer',
                'reference_number' => 'PAY-SUP-001',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reference_number');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-02',
                'amount' => 700000,
                'payment_method' => 'transfer',
                'reference_number' => 'PAY-SUP-002',
            ])
            ->assertCreated();

        $debt->refresh();
        $this->assertSame(SupplierDebtStatus::Paid, $debt->status);
        $this->assertSame('0.00', $debt->remaining_amount);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('supplier-debts.destroy', $debt))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_number');

        $this->assertDatabaseHas('supplier_debts', ['id' => $debt->id, 'deleted_at' => null]);
        $this->assertSame(2, $debt->payments()->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.store'), $this->debtPayload($branch, $supplier, [
                'invoice_number' => 'INV-SUP-UNPAID',
                'amount' => 100000,
            ]))
            ->assertCreated();

        $unpaidDebt = SupplierDebt::query()->where('invoice_number', 'INV-SUP-UNPAID')->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('supplier-debts.destroy', $unpaidDebt))
            ->assertOk();

        $this->assertSoftDeleted('supplier_debts', ['id' => $unpaidDebt->id]);
    }

    public function test_supplier_debt_rejects_payment_above_remaining_amount(): void
    {
        $actor = $this->superAdmin();
        $debt = SupplierDebt::factory()->create([
            'amount' => 100000,
            'remaining_amount' => 100000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-01',
                'amount' => 150000,
                'payment_method' => 'transfer',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('amount');
    }

    public function test_purchase_linked_supplier_debt_preserves_source_ownership(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.store'), $this->debtPayload($branch, $supplier, [
                'purchase_order_id' => $purchase->id,
                'invoice_number' => 'INV-SUP-SOURCE',
            ]))
            ->assertCreated();

        $debt = SupplierDebt::query()->where('invoice_number', 'INV-SUP-SOURCE')->firstOrFail();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('supplier-debts.update', $debt), $this->debtPayload($branch, $supplier, [
                'purchase_order_id' => null,
                'invoice_number' => 'INV-SUP-SOURCE',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('purchase_order_id');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('supplier-debts.destroy', $debt))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('invoice_number');

        $this->assertDatabaseHas('supplier_debts', [
            'id' => $debt->id,
            'purchase_order_id' => $purchase->id,
            'deleted_at' => null,
        ]);
    }

    public function test_supplier_debt_can_be_paid_with_supplier_credit_note(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $debt = SupplierDebt::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'status' => SupplierDebtStatus::Unpaid,
        ]);
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingCreditNote,
            'return_date' => '2026-07-09',
            'subtotal' => 60000,
            'credit_note_amount' => 60000,
            'credit_note_date' => '2026-07-09',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'credit_note_number' => 'CN-DEBT-001',
                'issued_date' => '2026-07-09',
                'effective_date' => '2026-07-09',
                'credit_note_amount' => 60000,
            ])
            ->assertOk();

        $creditNote = CreditNote::query()->where('credit_note_number', 'CN-DEBT-001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('supplier-debts.payments.store', $debt), [
                'payment_date' => '2026-07-09',
                'amount' => 40000,
                'payment_method' => 'credit_note',
                'credit_note_usage_mode' => 'partial',
                'credit_note_usage_amount' => 40000,
                'reference_number' => 'PAY-CN-001',
            ])
            ->assertCreated()
            ->assertJsonPath('data.payment_method', 'credit_note');

        $debt->refresh();
        $this->assertSame(SupplierDebtStatus::Partial, $debt->status);
        $this->assertSame('40000.00', $debt->paid_amount);
        $this->assertSame('60000.00', $debt->remaining_amount);

        $this->assertDatabaseHas('supplier_debt_payments', [
            'supplier_debt_id' => $debt->id,
            'payment_method' => 'credit_note',
            'amount' => 40000,
        ]);
        $this->assertDatabaseHas('credit_note_ledgers', [
            'credit_note_id' => $creditNote->id,
            'entry_type' => CreditNoteLedgerType::Usage->value,
            'debit_amount' => 40000,
            'reference_number' => $debt->invoice_number,
        ]);
        $this->assertSame(20000.0, round((float) CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->sum(DB::raw('credit_amount - debit_amount')), 2));
    }

    public function test_supplier_debt_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        SupplierDebt::factory()->count(2)->create();
        SupplierDebtPayment::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-debts.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('supplier-debts.payments.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function debtPayload(Branch $branch, Supplier $supplier, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'invoice_number' => 'INV-SUP-001',
            'invoice_date' => '2026-06-30',
            'term_days' => 30,
            'due_date' => '2026-07-30',
            'amount' => 1000000,
            'notes' => 'Invoice supplier.',
        ], $overrides);
    }
}
