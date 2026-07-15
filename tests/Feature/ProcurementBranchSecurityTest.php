<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierInvoiceStatus;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementBranchSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_branch_user_only_sees_accessible_procurement_rows_and_options(): void
    {
        $fixture = $this->fixture();
        $this->authenticate($fixture['branchUser']);

        $this->assertSame(['PR-SEC-A'], PurchaseRequest::query()->pluck('request_number')->all());
        $this->assertSame(1, PurchaseOrder::query()->count());
        $this->assertSame(1, ReturnOrder::query()->count());
        $this->assertSame(1, CreditNote::query()->count());

        $this->getJson(route('purchase-requests.datatable', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.request_number', 'PR-SEC-A');

        $this->get(route('purchase-requests.index'))
            ->assertOk()
            ->assertViewHas('branches', fn ($branches): bool => $branches->pluck('id')->all() === [$fixture['branchA']->id])
            ->assertViewHas('warehouses', fn ($warehouses): bool => $warehouses->pluck('id')->all() === [$fixture['warehouseA']->id]);

        $this->getJson(route('purchase-requests.show', $fixture['requestB']))->assertNotFound();
        $this->getJson(route('purchases.show', $fixture['purchaseB']))->assertNotFound();
        $this->getJson(route('credit-notes.show', $fixture['creditNoteB']))->assertNotFound();
    }

    public function test_policy_and_source_payloads_reject_foreign_branch_objects(): void
    {
        $fixture = $this->fixture();
        $user = $fixture['branchUser'];
        $this->authenticate($user);

        foreach ([
            PurchaseRequest::class,
            PurchaseOrder::class,
            SupplierInvoice::class,
            SupplierPayment::class,
            ReturnOrder::class,
            CreditNote::class,
        ] as $modelClass) {
            $this->assertTrue($user->can('viewAny', $modelClass), $modelClass.' viewAny should be allowed.');
            $this->assertTrue($user->can('view', new $modelClass(['branch_id' => $fixture['branchA']->id])));
            $this->assertFalse($user->can('view', new $modelClass(['branch_id' => $fixture['branchB']->id])));
        }

        $this->postJson(route('purchase-requests.store'), [
            'branch_id' => $fixture['branchB']->id,
        ])->assertForbidden();

        $this->postJson(route('purchases.store'), [
            'branch_id' => $fixture['branchB']->id,
        ])->assertForbidden();

        $this->postJson(route('supplier-invoices.store'), [
            'goods_receipt_id' => $fixture['goodsReceiptB']->id,
        ])->assertForbidden();

        $this->postJson(route('supplier-payments.store'), [
            'supplier_invoice_id' => $fixture['invoiceB']->id,
        ])->assertForbidden();

        $this->postJson(route('returns.store'), [
            'type' => ReturnOrderType::Sale->value,
            'sale_id' => $fixture['saleB']->id,
        ])->assertForbidden();

        $this->postJson(route('credit-notes.store'), [
            'return_order_id' => $fixture['returnB']->id,
        ])->assertNotFound();
    }

    public function test_credit_note_ledger_and_dashboard_inherit_parent_branch_access(): void
    {
        $fixture = $this->fixture();
        $this->authenticate($fixture['branchUser']);

        $this->getJson(route('credit-notes.ledger.datatable', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 1)
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.credit_note_number', 'CN-SEC-A');

        $this->getJson(route('credit-notes.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.cards.total_credit_balance', 100000)
            ->assertJsonPath('data.cards.active_credit_notes', 1)
            ->assertJsonCount(1, 'data.top_suppliers')
            ->assertJsonPath('data.top_suppliers.0.name', $fixture['supplierA']->name);
    }

    public function test_global_role_retains_cross_branch_visibility(): void
    {
        $fixture = $this->fixture();
        $this->authenticate($fixture['superAdmin']);

        $this->assertCount(2, $fixture['superAdmin']->accessibleBranches());
        $this->assertSame(2, PurchaseRequest::query()->count());
        $this->assertSame(2, PurchaseOrder::query()->count());
        $this->assertSame(2, ReturnOrder::query()->count());
        $this->assertSame(2, CreditNote::query()->count());

        $this->getJson(route('credit-notes.ledger.datatable', [
            'draw' => 1,
            'start' => 0,
            'length' => 10,
        ]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 2)
            ->assertJsonPath('recordsFiltered', 2);
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $branchA = Branch::factory()->create(['name' => 'Cabang Security A']);
        $branchB = Branch::factory()->create(['name' => 'Cabang Security B']);
        $warehouseA = Warehouse::factory()->create(['branch_id' => $branchA->id]);
        $warehouseB = Warehouse::factory()->create(['branch_id' => $branchB->id]);

        $branchUser = User::factory()->create();
        $branchUser->roles()->attach(Role::query()->where('name', 'admin-cabang')->firstOrFail());
        $branchUser->branches()->attach($branchA->id, [
            'is_primary' => true,
            'status' => BranchStatus::Active->value,
        ]);
        $branchUser->load('roles.permissions');

        $superAdmin = User::factory()->create();
        $superAdmin->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $superAdmin->load('roles.permissions');

        $requestA = $this->purchaseRequest($branchA, $warehouseA, $branchUser, 'PR-SEC-A');
        $requestB = $this->purchaseRequest($branchB, $warehouseB, $branchUser, 'PR-SEC-B');
        $supplierA = Supplier::factory()->create(['name' => 'Supplier Security A']);
        $supplierB = Supplier::factory()->create(['name' => 'Supplier Security B']);
        $purchaseA = PurchaseOrder::factory()->create(['branch_id' => $branchA->id, 'supplier_id' => $supplierA->id]);
        $purchaseB = PurchaseOrder::factory()->create(['branch_id' => $branchB->id, 'supplier_id' => $supplierB->id]);
        $returnA = ReturnOrder::factory()->create([
            'branch_id' => $branchA->id,
            'supplier_id' => $supplierA->id,
            'purchase_order_id' => $purchaseA->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingCreditNote,
        ]);
        $returnB = ReturnOrder::factory()->create([
            'branch_id' => $branchB->id,
            'supplier_id' => $supplierB->id,
            'purchase_order_id' => $purchaseB->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingCreditNote,
        ]);
        $creditNoteA = $this->creditNote($branchA, $supplierA, $returnA, $branchUser, 'CN-SEC-A', 100000);
        $creditNoteB = $this->creditNote($branchB, $supplierB, $returnB, $branchUser, 'CN-SEC-B', 200000);

        $goodsReceiptB = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchaseB->id,
            'branch_id' => $branchB->id,
            'supplier_id' => $supplierB->id,
            'received_by' => $branchUser->id,
            'receipt_number' => 'GR-SEC-B',
            'receipt_date' => now()->toDateString(),
            'total_ordered_qty' => 1,
            'total_previous_received_qty' => 0,
            'total_received_qty' => 1,
            'total_remaining_qty' => 0,
        ]);
        $invoiceB = SupplierInvoice::query()->create([
            'branch_id' => $branchB->id,
            'supplier_id' => $supplierB->id,
            'purchase_order_id' => $purchaseB->id,
            'goods_receipt_id' => $goodsReceiptB->id,
            'created_by' => $branchUser->id,
            'invoice_number' => 'INV-SEC-B',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 200000,
            'grand_total' => 200000,
            'outstanding_amount' => 200000,
            'status' => SupplierInvoiceStatus::Draft,
            'payment_status' => 'unpaid',
            'matching_status' => 'matched',
        ]);
        $saleB = Sale::factory()->create(['branch_id' => $branchB->id]);

        return compact(
            'branchA',
            'branchB',
            'warehouseA',
            'warehouseB',
            'branchUser',
            'superAdmin',
            'requestA',
            'requestB',
            'supplierA',
            'supplierB',
            'purchaseA',
            'purchaseB',
            'returnA',
            'returnB',
            'creditNoteA',
            'creditNoteB',
            'goodsReceiptB',
            'invoiceB',
            'saleB'
        );
    }

    private function purchaseRequest(Branch $branch, Warehouse $warehouse, User $user, string $number): PurchaseRequest
    {
        return PurchaseRequest::query()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'requested_by' => $user->id,
            'request_number' => $number,
            'request_date' => now()->toDateString(),
            'status' => PurchaseRequestStatus::Draft,
            'product_count' => 1,
            'total_quantity' => 1,
            'estimated_value' => 10000,
        ]);
    }

    private function creditNote(Branch $branch, Supplier $supplier, ReturnOrder $returnOrder, User $user, string $number, float $amount): CreditNote
    {
        $creditNote = CreditNote::query()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $returnOrder->id,
            'purchase_order_id' => $returnOrder->purchase_order_id,
            'registered_by' => $user->id,
            'credit_note_number' => $number,
            'issued_date' => now()->toDateString(),
            'effective_date' => now()->toDateString(),
            'initial_amount' => $amount,
            'status' => CreditNoteStatus::Active,
            'registered_at' => now(),
        ]);

        CreditNoteLedger::query()->create([
            'credit_note_id' => $creditNote->id,
            'supplier_id' => $supplier->id,
            'return_order_id' => $returnOrder->id,
            'purchase_order_id' => $returnOrder->purchase_order_id,
            'created_by' => $user->id,
            'entry_type' => CreditNoteLedgerType::Registration,
            'entry_date' => now(),
            'credit_amount' => $amount,
            'debit_amount' => 0,
            'balance_after' => $amount,
            'reference_number' => $number,
        ]);

        return $creditNote;
    }

    private function authenticate(User $user): void
    {
        $this->actingAs($user)->withSession(['auth_last_activity' => now()->timestamp]);
    }
}
