<?php

namespace Tests\Feature;

use App\Enums\FinancialRecordType;
use App\Enums\MedicineStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierStatus;
use App\Models\ApiToken;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\CreditNoteService;
use App\Services\Master\ImportExportService;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\SaleService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

class ErpPatch002BusinessQualityTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_product_import_ui_direct_request_and_readonly_api_are_guarded(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $supplier = Supplier::factory()->create();
        $patient = Patient::factory()->create();
        $csv = "code,barcode,name,status,selling_price\nMED-INACTIVE,899999000001,Produk Import Nonaktif,inactive,10000\n";

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->post(route('import-export.import'), [
                'target' => 'medicines',
                'file' => UploadedFile::fake()->createWithContent('medicines.csv', $csv),
            ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.success', 1);

        $medicine = Medicine::query()->where('barcode', '899999000001')->firstOrFail();
        $this->assertSame(MedicineStatus::Inactive, $medicine->status);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 20,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $purchaseRequestPayload = $this->purchaseRequestPayload($branch, $warehouse, $medicine);
        $purchasePayload = $this->purchasePayload($branch, $supplier, $medicine, 'PO-PATCH-INACTIVE-PRODUCT');
        $salePayload = $this->salePayload($branch, $patient, $medicine);

        $this->actingAs($actor)->postJson(route('purchase-requests.store'), $purchaseRequestPayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.medicine_id');
        $this->actingAs($actor)->postJson(route('purchases.store'), $purchasePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.medicine_id');
        $this->actingAs($actor)->postJson(route('sales.store'), $salePayload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.medicine_id');

        $this->actingAs($actor)->get(route('purchase-requests.index'))->assertOk()->assertDontSee($medicine->name);
        $this->actingAs($actor)->get(route('purchases.index'))->assertOk()->assertDontSee($medicine->name);
        $this->actingAs($actor)->get(route('sales.index'))->assertOk()->assertDontSee($medicine->name);

        $token = $this->tokenFor($actor);
        $this->withToken($token)
            ->getJson('/api/v1/medicines?search='.urlencode($medicine->name))
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->withToken($token)
            ->getJson('/api/v1/medicines/'.$medicine->id)
            ->assertOk()
            ->assertJsonPath('data.id', $medicine->id)
            ->assertJsonPath('data.status.value', MedicineStatus::Inactive->value);

        $this->assertDatabaseCount('purchase_requests', 0);
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_service_guards_reject_inactive_products_and_suppliers_without_partial_transactions(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $patient = Patient::factory()->create();
        $activeSupplier = Supplier::factory()->create();
        $inactiveSupplier = Supplier::factory()->create(['status' => SupplierStatus::Inactive]);
        $activeMedicine = Medicine::factory()->create();
        $inactiveMedicine = Medicine::factory()->create(['status' => MedicineStatus::Inactive]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $inactiveMedicine->id,
            'quantity' => 20,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->assertValidationFailure(
            fn () => app(PurchaseRequestService::class)->create(
                $this->purchaseRequestPayload($branch, $warehouse, $inactiveMedicine),
                $actor
            ),
            'items.0.medicine_id'
        );
        $this->assertValidationFailure(
            fn () => app(PurchaseService::class)->create(
                $this->purchasePayload($branch, $inactiveSupplier, $activeMedicine, 'PO-PATCH-INACTIVE-SUPPLIER'),
                $actor
            ),
            'supplier_id'
        );
        $this->assertValidationFailure(
            fn () => app(PurchaseService::class)->create(
                $this->purchasePayload($branch, $activeSupplier, $inactiveMedicine, 'PO-PATCH-INACTIVE-MEDICINE'),
                $actor
            ),
            'items.0.medicine_id'
        );
        $this->assertValidationFailure(
            fn () => app(SaleService::class)->create($this->salePayload($branch, $patient, $inactiveMedicine), $actor),
            'items.0.medicine_id'
        );

        $this->actingAs($actor)
            ->postJson(
                route('purchases.store'),
                $this->purchasePayload($branch, $inactiveSupplier, $activeMedicine, 'PO-PATCH-INACTIVE-SUPPLIER-HTTP')
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_id');
        $this->actingAs($actor)->get(route('purchases.index'))->assertOk()->assertDontSee($inactiveSupplier->name);

        $this->assertDatabaseCount('purchase_requests', 0);
        $this->assertDatabaseCount('purchase_orders', 0);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_non_good_and_expired_receiving_is_rejected_before_inventory_posting(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $medicine = Medicine::factory()->create(['uses_expiry' => true]);
        $service = app(PurchaseService::class);
        $purchase = $service->create(
            $this->purchasePayload($branch, $supplier, $medicine, 'PO-PATCH-RECEIVE'),
            $actor
        );
        $item = $purchase->items()->firstOrFail();
        $receiptDate = now()->toDateString();
        $baseItem = [
            'purchase_order_item_id' => $item->id,
            'received_quantity' => 10,
            'batch_number' => 'PATCH-BATCH-001',
            'expired_at' => now()->addYear()->toDateString(),
            'item_condition' => 'good',
        ];

        $this->actingAs($actor)
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($receiptDate, [
                ...$baseItem,
                'item_condition' => 'damaged',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.item_condition');

        foreach (['hold', 'damaged', 'quarantine'] as $condition) {
            $this->assertValidationFailure(
                fn () => $service->receive($purchase->fresh(), [
                    'receipt_date' => $receiptDate,
                    'items' => [[...$baseItem, 'item_condition' => $condition]],
                ], $actor),
                'items.0.item_condition'
            );
        }

        $this->assertValidationFailure(
            fn () => $service->receive($purchase->fresh(), [
                'receipt_date' => $receiptDate,
                'items' => [[...$baseItem, 'expired_at' => now()->subDay()->toDateString()]],
            ], $actor),
            'items.0.expired_at'
        );

        $this->assertSame(PurchaseStatus::Draft, $purchase->fresh()->status);
        $this->assertDatabaseCount('goods_receipts', 0);
        $this->assertDatabaseCount('goods_receipt_items', 0);
        $this->assertDatabaseCount('medicine_stocks', 0);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->actingAs($actor)
            ->postJson(route('purchases.receive', $purchase), $this->receivePayload($receiptDate, $baseItem))
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::FullyReceived->value);

        $this->assertSame(10.0, (float) MedicineStock::query()->where('medicine_id', $medicine->id)->sum('quantity'));
        $this->assertSame(10.0, (float) StockMovement::query()->where('medicine_id', $medicine->id)->sum('quantity_change'));
        $this->assertDatabaseCount('goods_receipts', 1);
    }

    public function test_credit_note_cannot_exceed_return_and_partial_value_stays_consistent(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create();
        $returnOrder = $this->waitingCreditNoteReturn($branch, $supplier, 100000);

        $this->actingAs($actor)
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'issued_date' => now()->toDateString(),
                'effective_date' => now()->toDateString(),
                'credit_note_amount' => 150000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('credit_note_amount');

        $this->assertValidationFailure(
            fn () => app(CreditNoteService::class)->registerFromReturn($returnOrder->fresh(), $actor, [
                'credit_note_amount' => 150000,
            ]),
            'credit_note_amount'
        );
        $this->assertValidationFailure(
            fn () => app(ReturnOrderService::class)->recordCreditNoteReference($returnOrder->fresh(), $actor, [
                'credit_note_amount' => 150000,
            ]),
            'credit_note_amount'
        );

        $this->assertDatabaseCount('credit_notes', 0);
        $this->assertDatabaseCount('credit_note_ledgers', 0);
        $this->assertDatabaseCount('financial_records', 0);
        $this->assertSame('100000.00', $returnOrder->fresh()->credit_note_amount);

        $this->actingAs($actor)
            ->postJson(route('credit-notes.store'), [
                'return_order_id' => $returnOrder->id,
                'issued_date' => now()->toDateString(),
                'effective_date' => now()->toDateString(),
                'credit_note_amount' => 60000,
            ])
            ->assertOk()
            ->assertJsonPath('data.initial_amount', '60000.00')
            ->assertJsonPath('data.balance', 60000);

        $creditNote = CreditNote::query()->where('return_order_id', $returnOrder->id)->firstOrFail();
        $service = app(CreditNoteService::class);
        $this->assertSame(60000.0, $service->balance($creditNote));
        $this->assertSame(60000.0, $service->supplierCreditSummary($supplier->id)['balance']);
        $this->assertSame(60000.0, $service->dashboard((string) $branch->id)['cards']['total_credit_balance']);
        $this->assertDatabaseHas('credit_note_ledgers', [
            'credit_note_id' => $creditNote->id,
            'credit_amount' => 60000,
            'balance_after' => 60000,
        ]);
        $this->assertDatabaseHas('financial_records', [
            'transaction_type' => FinancialRecordType::CreditNoteRegistered->value,
            'grand_total' => 60000,
            'outstanding_amount' => 60000,
        ]);
    }

    public function test_operational_dashboard_and_insight_exclude_expired_stock(): void
    {
        $this->superAdmin();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $medicine = Medicine::factory()->create([
            'status' => MedicineStatus::Active,
            'uses_expiry' => true,
            'minimum_stock' => 10,
            'maximum_stock' => 50,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'medicine_id' => $medicine->id,
            'quantity' => 100,
            'expired_at' => now()->subDay()->toDateString(),
        ]);

        $dashboard = app(ProcurementDashboardService::class)->summary(['branch_id' => $branch->id]);
        $stock = collect($dashboard['stock']['items'])->firstWhere('medicine_id', $medicine->id);
        $this->assertNotNull($stock);
        $this->assertSame(5.0, $stock['quantity']);
        $this->assertSame('minimum', $stock['status']);
        $this->assertSame(1, $dashboard['stock']['minimum_count']);

        $insight = app(PurchaseRequestService::class)->productInsight($medicine, $branch->id, $warehouse->id);
        $this->assertSame(5.0, $insight['stock']['current']);
        $this->assertSame(5.0, $insight['stock']['available']);
    }

    #[RunInSeparateProcess]
    public function test_large_pdf_is_rejected_explicitly_while_excel_keeps_all_5001_rows(): void
    {
        $service = app(ImportExportService::class);
        $rows = collect(range(1, 5001))->map(fn (int $index): array => [
            'DOC-'.str_pad((string) $index, 6, '0', STR_PAD_LEFT),
            'Produk '.$index,
            now()->toDateString(),
            10000 + $index,
        ])->all();

        $this->assertValidationFailure(
            fn () => $service->pdf(['document_number', 'product_name', 'tanggal', 'nilai'], $rows),
            'export'
        );

        $excel = $service->excelHtml(
            ['document_number', 'product_name', 'tanggal', 'nilai'],
            $rows,
            ['title' => 'ERP-PATCH-002 Large Dataset']
        );
        $path = tempnam(sys_get_temp_dir(), 'erp-patch-002-');
        $this->assertNotFalse($path);
        file_put_contents($path, $excel);

        try {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $this->assertSame('DOC-005001', $sheet->getCell('A5007')->getValue());
            $this->assertSame('TOTAL / 5001 DATA', $sheet->getCell('A5008')->getValue());
            $spreadsheet->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    private function tokenFor(User $user): string
    {
        $plainToken = 'patch_'.Str::random(48);
        ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => 'ERP-PATCH-002 Test',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => ['medicines.view'],
            'expires_at' => now()->addDay(),
        ]);

        return $plainToken;
    }

    private function assertValidationFailure(callable $callback, string $field): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());

            return;
        }

        $this->fail("Expected validation failure for {$field}.");
    }

    /** @return array<string, mixed> */
    private function purchaseRequestPayload(Branch $branch, Warehouse $warehouse, Medicine $medicine): array
    {
        return [
            'request_number' => null,
            'request_date' => now()->toDateString(),
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'priority' => 'normal',
            'estimated_needed_date' => now()->addWeek()->toDateString(),
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->purchase_unit_id ?? $medicine->medicine_unit_id,
                'requested_quantity' => 5,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function purchasePayload(Branch $branch, Supplier $supplier, Medicine $medicine, string $number): array
    {
        return [
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => $number,
            'purchase_date' => now()->toDateString(),
            'invoice_date' => now()->toDateString(),
            'order_method' => 'email',
            'payment_method' => 'credit',
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->purchase_unit_id ?? $medicine->medicine_unit_id,
                'batch_number' => 'PATCH-BATCH-001',
                'expired_at' => now()->addYear()->toDateString(),
                'quantity' => 10,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function salePayload(Branch $branch, Patient $patient, Medicine $medicine): array
    {
        return [
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'sale_number' => null,
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => 'cash',
            'paid_amount' => 10000,
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $medicine->selling_unit_id ?? $medicine->medicine_unit_id,
                'quantity' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function receivePayload(string $receiptDate, array $item): array
    {
        return [
            'receipt_date' => $receiptDate,
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [$item],
        ];
    }

    private function waitingCreditNoteReturn(Branch $branch, Supplier $supplier, float $amount): ReturnOrder
    {
        return ReturnOrder::factory()->create([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'type' => ReturnOrderType::Purchase,
            'status' => ReturnOrderStatus::WaitingCreditNote,
            'return_date' => now()->toDateString(),
            'subtotal' => $amount,
            'credit_note_amount' => $amount,
            'credit_note_date' => now()->toDateString(),
        ]);
    }
}
