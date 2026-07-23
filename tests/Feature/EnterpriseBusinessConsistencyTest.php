<?php

namespace Tests\Feature;

use App\Enums\CreditNoteLedgerType;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\SupplierInvoiceStatus;
use App\Models\GoodsReceipt;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseBusinessConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_goods_receiving_workspace_only_lists_ordered_or_partial_purchase_with_outstanding_quantity(): void
    {
        $actor = $this->superAdmin();
        $ordered = PurchaseOrder::factory()->create(['status' => PurchaseStatus::Ordered]);
        $partial = PurchaseOrder::factory()->create(['status' => PurchaseStatus::PartiallyReceived]);
        $fullyReceivedButStale = PurchaseOrder::factory()->create(['status' => PurchaseStatus::Ordered]);
        $approved = PurchaseOrder::factory()->create(['status' => PurchaseStatus::Approved]);

        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $ordered->id,
            'quantity' => 10,
            'received_quantity' => 2,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $partial->id,
            'quantity' => 10,
            'received_quantity' => 7,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $fullyReceivedButStale->id,
            'quantity' => 10,
            'received_quantity' => 10,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $approved->id,
            'quantity' => 10,
            'received_quantity' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index', ['workspace' => 'receiving']))
            ->assertOk()
            ->assertSee('Daftar kerja otomatis untuk Purchase Order')
            ->assertSee('Dipesan / Diterima Sebagian, outstanding &gt; 0', false)
            ->assertSee(route('purchases.index', ['workspace' => 'receiving']), false);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 20,
                'receiving_ready' => 1,
            ]))
            ->assertOk();

        $this->assertEqualsCanonicalizing(
            [$ordered->id, $partial->id],
            collect($response->json('data'))->pluck('id')->all()
        );

        $operationalRows = collect($this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 20,
            ]))
            ->assertOk()
            ->json('data'))
            ->keyBy('id');

        $this->assertTrue($operationalRows->get($ordered->id)['can_receive']);
        $this->assertTrue($operationalRows->get($partial->id)['can_receive']);
        $this->assertFalse($operationalRows->get($approved->id)['can_receive']);
        $this->assertFalse($operationalRows->get($fullyReceivedButStale->id)['can_receive']);
    }

    public function test_procurement_presentation_uses_consistent_indonesian_status_labels(): void
    {
        $this->assertSame('Draf', PurchaseStatus::Draft->label());
        $this->assertSame('Draf', ReturnOrderStatus::Draft->label());
        $this->assertSame('Registrasi', CreditNoteLedgerType::Registration->label());
        $this->assertSame('Pemakaian', CreditNoteLedgerType::Usage->label());
        $this->assertSame('Penyesuaian', CreditNoteLedgerType::Adjustment->label());
        $this->assertSame('Kedaluwarsa', CreditNoteLedgerType::Expired->label());
        $this->assertSame('Dibatalkan', CreditNoteLedgerType::Cancelled->label());
        $this->assertSame('Saldo Awal', CreditNoteLedgerType::OpeningBalance->label());

        $this->actingAs($this->superAdmin())
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index', ['workspace' => 'receiving']))
            ->assertOk()
            ->assertSee('Isi hanya qty berkondisi baik yang diterima ke stok.')
            ->assertSee('Barang rusak, hold, quarantine, kedaluwarsa, atau ditolak tidak diposting ke stok')
            ->assertSee('No. Penerimaan')
            ->assertSee('Catatan Penerimaan');
    }

    public function test_goods_receiving_rejects_non_sellable_conditions_and_posts_only_good_near_expiry_quantity(): void
    {
        $actor = $this->superAdmin();
        $purchase = PurchaseOrder::factory()->create(['status' => PurchaseStatus::Ordered]);
        $item = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'quantity' => 10,
            'received_quantity' => 0,
        ]);

        $payload = [
            'receipt_date' => now()->toDateString(),
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $item->id,
                'received_quantity' => 2,
                'batch_number' => 'BATCH-EXCEPTION-001',
                'expired_at' => now()->addMonth()->toDateString(),
                'item_condition' => 'good',
            ]],
        ];

        foreach (['damaged', 'hold', 'quarantine', 'rejected'] as $condition) {
            $payload['items'][0]['item_condition'] = $condition;

            $this->actingAs($actor)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('purchases.receive', $purchase), $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items.0.item_condition');
        }

        $payload['items'][0]['item_condition'] = 'good';
        $payload['items'][0]['expired_at'] = now()->subDay()->toDateString();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.expired_at');

        $this->assertDatabaseMissing('goods_receipts', ['purchase_order_id' => $purchase->id]);

        $payload['check_qty_match'] = false;
        $payload['notes'] = 'Diterima baik 8 unit; 2 unit rusak ditolak dan dikembalikan ke supplier.';
        $payload['items'][0]['received_quantity'] = 8;
        $payload['items'][0]['expired_at'] = now()->addDays(4)->toDateString();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), $payload)
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::PartiallyReceived->value)
            ->assertJsonPath('data.receive_summary.total_qty_received', 8)
            ->assertJsonPath('data.receive_summary.total_qty_remaining', 2)
            ->assertJsonPath('data.receive_summary.delivery_status_label', 'Diterima Sebagian');

        $this->assertDatabaseHas('goods_receipts', [
            'purchase_order_id' => $purchase->id,
            'total_received_qty' => 8,
            'total_remaining_qty' => 2,
        ]);
        $this->assertDatabaseHas('medicine_stocks', [
            'branch_id' => $purchase->branch_id,
            'medicine_id' => $item->medicine_id,
            'batch_number' => 'BATCH-EXCEPTION-001',
            'quantity' => 8,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'purchase.delivery_exception.under_delivery',
            'auditable_id' => $purchase->id,
        ]);
    }

    public function test_supplier_return_workspace_locks_the_list_to_purchase_returns(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('returns.index', ['type' => 'purchase']))
            ->assertOk()
            ->assertSee('Daftar kerja khusus retur pembelian')
            ->assertSee('fixedType: "purchase"', false)
            ->assertSee(route('returns.index', ['type' => 'purchase']), false)
            ->assertDontSee('Peringkat Retur Supplier');
    }

    public function test_purchase_list_uses_official_supplier_invoice_as_payment_status_source(): void
    {
        $actor = $this->superAdmin();
        $purchase = PurchaseOrder::factory()->create([
            'status' => PurchaseStatus::Ordered,
            'payment_status' => 'unpaid',
            'paid_amount' => 0,
            'grand_total' => 125000,
        ]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $purchase->branch_id,
            'supplier_id' => $purchase->supplier_id,
            'received_by' => $actor->id,
            'receipt_number' => 'GRN-SSOT-001',
            'receipt_date' => now()->toDateString(),
        ]);
        SupplierInvoice::query()->create([
            'branch_id' => $purchase->branch_id,
            'supplier_id' => $purchase->supplier_id,
            'purchase_order_id' => $purchase->id,
            'goods_receipt_id' => $receipt->id,
            'created_by' => $actor->id,
            'invoice_number' => 'INV-SSOT-001',
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'status' => SupplierInvoiceStatus::Paid,
            'payment_status' => 'paid',
            'matching_status' => 'matched',
            'grand_total' => 125000,
            'paid_amount' => 125000,
            'outstanding_amount' => 0,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $purchase->id);
        $this->assertSame('Lunas', $row['payment_status_label']);
        $this->assertSame('supplier_invoice', $row['payment_source']);
    }

    public function test_operational_near_expiry_notification_uses_configured_threshold(): void
    {
        $actor = $this->superAdmin();
        SystemSetting::query()->updateOrCreate(['key' => 'expired_warning_days'], [
            'group' => 'inventory',
            'label' => 'Peringatan Expired (hari)',
            'type' => 'number',
            'value' => '5',
            'sort_order' => 90,
        ]);
        $medicine = Medicine::factory()->create(['minimum_stock' => 0]);
        MedicineStock::factory()->create([
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'expired_at' => now()->addDays(10)->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('Produk mendekati kedaluwarsa');

        MedicineStock::factory()->create([
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'expired_at' => now()->addDays(4)->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Produk mendekati kedaluwarsa')
            ->assertSee('dalam 5 hari');
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
