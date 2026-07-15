<?php

namespace Tests\Feature;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Role;
use App\Models\User;
use App\Services\Master\ReturnOrderService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class GovernanceValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_return_governance_blocks_invalid_transition_and_records_audit(): void
    {
        $actor = $this->superAdmin();
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => Branch::factory(),
            'created_by' => User::factory(),
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Draft,
        ]);

        try {
            app(ReturnOrderService::class)->complete($returnOrder, $actor);
            $this->fail('Expected governance validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('audit_logs', [
                'event' => 'return.customer_governance_invalid_transition',
                'module' => 'returns',
                'auditable_type' => ReturnOrder::class,
                'auditable_id' => $returnOrder->id,
            ]);
            $this->assertDatabaseHas('audit_logs', [
                'event' => 'return.customer_governance_validation_failed',
                'module' => 'returns',
                'auditable_type' => ReturnOrder::class,
                'auditable_id' => $returnOrder->id,
            ]);
        }
    }

    public function test_customer_return_governance_blocks_inspection_before_approval(): void
    {
        $actor = $this->superAdmin();
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => Branch::factory(),
            'created_by' => User::factory(),
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Draft,
            'inspection_status' => null,
        ]);

        try {
            app(ReturnOrderService::class)->startInspection($returnOrder, $actor, 'Coba inspection sebelum approval.');
            $this->fail('Expected governance validation exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('audit_logs', [
                'event' => 'return.customer_governance_invalid_inspection',
                'module' => 'returns',
                'auditable_type' => ReturnOrder::class,
                'auditable_id' => $returnOrder->id,
            ]);
        }
    }

    public function test_customer_return_governance_blocks_duplicate_inventory_posting(): void
    {
        $actor = $this->superAdmin();
        $returnOrder = ReturnOrder::factory()->create([
            'branch_id' => Branch::factory(),
            'created_by' => User::factory(),
            'approved_by' => $actor->id,
            'type' => ReturnOrderType::Sale,
            'status' => ReturnOrderStatus::Approved,
            'settlement_status' => 'balanced',
            'settlement_snapshot' => ['settlement_status' => 'balanced'],
            'approval_snapshot' => ['approval_locked' => true],
            'approved_at' => now(),
            'inspection_status' => 'inspection_in_progress',
            'inspection_started_at' => now()->subMinutes(10),
            'inventory_posted_at' => now()->subMinutes(5),
        ]);
        $item = ReturnOrderItem::factory()->create([
            'return_order_id' => $returnOrder->id,
            'medicine_id' => Medicine::factory(),
            'quantity' => 1,
        ]);

        try {
            app(ReturnOrderService::class)->completeInspection($returnOrder, [
                'inspection_notes' => 'Posting ulang tidak boleh.',
                'items' => [
                    [
                        'id' => $item->id,
                        'inspection_result' => 'MUSNAH',
                        'inspection_note' => 'Tidak masuk stok.',
                    ],
                ],
            ], $actor);
            $this->fail('Expected duplicate posting governance exception.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('audit_logs', [
                'event' => 'return.customer_governance_duplicate_posting',
                'module' => 'returns',
                'auditable_type' => ReturnOrder::class,
                'auditable_id' => $returnOrder->id,
            ]);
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
}
