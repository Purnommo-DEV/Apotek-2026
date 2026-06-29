<?php

namespace Tests\Feature;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_purchase_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_purchase_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('purchases.index'))
            ->assertOk();
    }

    public function test_purchase_draft_can_be_created_updated_and_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated()
            ->assertJsonPath('data.purchase_number', 'PO-000001')
            ->assertJsonPath('data.status', PurchaseStatus::Draft->value)
            ->assertJsonPath('data.grand_total', '99900.00');

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->assertDatabaseHas('purchase_orders', [
            'id' => $purchase->id,
            'subtotal' => 100000,
            'discount_total' => 10000,
            'tax_total' => 9900,
            'grand_total' => 99900,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchases.update', $purchase), $this->purchasePayload($references, [
                'purchase_number' => 'PO-000002',
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 5,
                        'discount_percent' => 0,
                        'tax_percent' => 11,
                    ]),
                ],
            ]))
            ->assertOk()
            ->assertJsonPath('data.purchase_number', 'PO-000002')
            ->assertJsonPath('data.grand_total', '55500.00');

        $purchase->refresh();

        $this->assertSame('PO-000002', $purchase->purchase_number);
        $this->assertSame('55500.00', $purchase->grand_total);
        $this->assertSame(1, $purchase->items()->count());

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('purchases.destroy', $purchase))
            ->assertOk();

        $this->assertSoftDeleted('purchase_orders', ['id' => $purchase->id]);
    }

    public function test_purchase_receive_adds_stock_and_stock_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references))
            ->assertCreated();

        $purchase = PurchaseOrder::query()->where('purchase_number', 'PO-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Barang diterima lengkap.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseStatus::Received->value);

        $purchase->refresh();

        $this->assertSame(PurchaseStatus::Received, $purchase->status);
        $this->assertNotNull($purchase->received_at);
        $this->assertSame($actor->id, $purchase->received_by);

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-001')
            ->firstOrFail();

        $this->assertSame('10.00', $stock->quantity);

        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Purchase->value,
            'reference_number' => 'PO-000001',
            'quantity_before' => 0,
            'quantity_change' => 10,
            'quantity_after' => 10,
        ]);

        $item = $purchase->items()->firstOrFail();
        $this->assertSame('10.00', $item->received_quantity);
        $this->assertSame($stock->id, $item->medicine_stock_id);
    }

    public function test_purchase_cannot_be_received_twice(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $purchase = PurchaseOrder::factory()->create([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'status' => PurchaseStatus::Received,
        ]);
        PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $references['medicine']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.receive', $purchase), [
                'notes' => 'Receive ulang.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('notes');
    }

    public function test_purchase_requires_at_least_one_item(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchases.store'), $this->purchasePayload($references, [
                'items' => [],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_purchase_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        PurchaseOrder::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('purchases.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
     * @return array<string, mixed>
     */
    private function references(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'supplier' => Supplier::factory()->create(),
            'medicine' => Medicine::factory()->create([
                'purchase_price' => 10000,
                'tax_percent' => 11,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function purchasePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'supplier_id' => $references['supplier']->id,
            'purchase_number' => 'PO-000001',
            'purchase_date' => '2026-06-29',
            'notes' => 'Draft pembelian.',
            'items' => [
                $this->itemPayload($references),
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function itemPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'quantity' => 10,
            'unit_price' => 10000,
            'discount_percent' => 10,
            'tax_percent' => 11,
            'notes' => 'Item pembelian.',
        ], $overrides);
    }
}
