<?php

namespace Tests\Feature;

use App\Enums\PrescriptionStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_sale_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('sales.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_sale_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('sales.index'))
            ->assertOk();
    }

    public function test_sale_can_be_created_and_reduces_stock_with_stock_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'expected_cash' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'cash_session_id' => $cashSession->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sale_number', 'SL-000001')
            ->assertJsonPath('data.status', SaleStatus::Paid->value)
            ->assertJsonPath('data.grand_total', '19980.00')
            ->assertJsonPath('data.change_amount', '20.00');

        $sale = Sale::query()->where('sale_number', 'SL-000001')->firstOrFail();
        $references['stock']->refresh();
        $cashSession->refresh();

        $this->assertSame('3.00', $references['stock']->quantity);
        $this->assertSame('19980.00', $cashSession->expected_cash);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $references['stock']->id,
            'movement_type' => StockMovementType::Sale->value,
            'reference_number' => 'SL-000001',
            'quantity_before' => 5,
            'quantity_change' => -2,
            'quantity_after' => 3,
        ]);
        $this->assertSame(1, $sale->items()->count());
    }

    public function test_sale_rejects_insufficient_stock(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'items' => [
                    $this->itemPayload($references, [
                        'quantity' => 99,
                    ]),
                ],
                'paid_amount' => 999999,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.0.quantity');

        $references['stock']->refresh();
        $this->assertSame('5.00', $references['stock']->quantity);
        $this->assertDatabaseMissing('sales', ['sale_number' => 'SL-000001']);
    }

    public function test_sale_with_prescription_requires_verified_prescription(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $prescription = Prescription::factory()->create([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'status' => PrescriptionStatus::PendingVerification,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'prescription_id' => $prescription->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prescription_id');
    }

    public function test_sale_can_be_voided_and_restores_stock(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $cashSession = CashSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'expected_cash' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($references, [
                'cash_session_id' => $cashSession->id,
            ]))
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('sales.destroy', $sale), [
                'void_notes' => 'Input dobel.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', SaleStatus::Voided->value);

        $sale->refresh();
        $references['stock']->refresh();
        $cashSession->refresh();

        $this->assertSame(SaleStatus::Voided, $sale->status);
        $this->assertSame($actor->id, $sale->voided_by);
        $this->assertSame('5.00', $references['stock']->quantity);
        $this->assertSame('0.00', $cashSession->expected_cash);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $references['stock']->id,
            'movement_type' => StockMovementType::SaleVoid->value,
            'reference_number' => 'SL-000001',
            'quantity_change' => 2,
        ]);
    }

    public function test_sale_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        Sale::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('sales.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 11,
        ]);
        $stock = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        return [
            'branch' => $branch,
            'patient' => \App\Models\Patient::factory()->create(),
            'medicine' => $medicine,
            'stock' => $stock,
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function salePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-000001',
            'sale_date' => '2026-06-29 10:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 20000,
            'notes' => 'Penjualan kasir.',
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
            'quantity' => 2,
            'unit_price' => 10000,
            'discount_percent' => 10,
            'tax_percent' => 11,
            'notes' => 'Item sale.',
        ], $overrides);
    }
}
