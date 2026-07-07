<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReturnOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_returns(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('returns.index'))
            ->assertForbidden();
    }

    public function test_sale_return_approval_increases_stock(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'unit_price' => 10000,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-SL-001',
                'type' => ReturnOrderType::Sale->value,
                'sale_id' => $sale->id,
                'exchange_sale_id' => $exchangeSale->id,
                'return_date' => '2026-06-30',
                'items' => [
                    [
                        'sale_item_id' => $saleItem->id,
                        'quantity' => 1,
                        'reason' => 'Barang dikembalikan pasien.',
                    ],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', ReturnOrderStatus::Pending->value)
            ->assertJsonPath('data.exchange_sale_number', $exchangeSale->sale_number);

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder), [
                'approval_notes' => 'Setuju.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Approved->value);

        $stock->refresh();
        $this->assertSame('4.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::SaleReturn->value,
            'reference_number' => 'RT-SL-001',
            'quantity_change' => 1,
        ]);
    }

    public function test_purchase_return_approval_decreases_stock(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 5,
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $refs['branch']->id,
            'supplier_id' => $refs['supplier']->id,
            'status' => PurchaseStatus::Received,
        ]);
        $purchaseItem = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'received_quantity' => 5,
            'unit_price' => 10000,
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-PO-001',
                'type' => ReturnOrderType::Purchase->value,
                'purchase_order_id' => $purchase->id,
                'return_date' => '2026-06-30',
                'items' => [
                    [
                        'purchase_order_item_id' => $purchaseItem->id,
                        'quantity' => 2,
                        'reason' => 'Barang rusak dari supplier.',
                    ],
                ],
            ])
            ->assertCreated();

        $returnOrder = ReturnOrder::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.approve', $returnOrder))
            ->assertOk()
            ->assertJsonPath('data.status', ReturnOrderStatus::Approved->value);

        $stock->refresh();
        $this->assertSame('3.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::PurchaseReturn->value,
            'reference_number' => 'RT-PO-001',
            'quantity_change' => -2,
        ]);
    }

    public function test_sale_return_cannot_exceed_remaining_returnable_quantity(): void
    {
        $actor = $this->superAdmin();
        $refs = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $refs['branch']->id,
            'medicine_id' => $refs['medicine']->id,
            'quantity' => 3,
        ]);
        $sale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'status' => SaleStatus::Paid,
        ]);
        $exchangeSale = Sale::factory()->create([
            'branch_id' => $refs['branch']->id,
            'patient_id' => $refs['patient']->id,
            'status' => SaleStatus::Paid,
        ]);
        $saleItem = SaleItem::factory()->create([
            'sale_id' => $sale->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 2,
            'unit_price' => 10000,
        ]);
        $existingReturn = ReturnOrder::factory()->create([
            'branch_id' => $refs['branch']->id,
            'sale_id' => $sale->id,
            'exchange_sale_id' => $exchangeSale->id,
            'patient_id' => $refs['patient']->id,
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Pending,
        ]);
        ReturnOrderItem::factory()->create([
            'return_order_id' => $existingReturn->id,
            'sale_item_id' => $saleItem->id,
            'medicine_id' => $refs['medicine']->id,
            'medicine_stock_id' => $stock->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('returns.store'), [
                'return_number' => 'RT-SL-002',
                'type' => ReturnOrderType::Sale->value,
                'sale_id' => $sale->id,
                'exchange_sale_id' => $exchangeSale->id,
                'return_date' => '2026-06-30',
                'items' => [
                    [
                        'sale_item_id' => $saleItem->id,
                        'quantity' => 2,
                        'reason' => 'Retur melebihi sisa.',
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_return_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        ReturnOrder::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('returns.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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

    private function references(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'patient' => Patient::factory()->create(),
            'supplier' => Supplier::factory()->create(),
            'medicine' => Medicine::factory()->create(),
        ];
    }
}
