<?php

namespace Tests\Feature;

use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_approval_permission_cannot_access_approval_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('approvals.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_approval_page_and_datatable(): void
    {
        $actor = $this->superAdmin();
        $approval = $this->stockMinusApproval($actor);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('approvals.index'))
            ->assertOk()
            ->assertSee('Approval Operasional');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('approvals.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $approval->id)
            ->assertJsonPath('data.0.module', 'inventory')
            ->assertJsonPath('data.0.action', 'stock-minus')
            ->assertJsonPath('data.0.can_process', true);
    }

    public function test_stock_minus_approval_can_be_rejected(): void
    {
        $actor = $this->superAdmin();
        $approval = $this->stockMinusApproval($actor);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('approvals.reject', $approval), [
                'approval_notes' => 'Stok fisik perlu dicek ulang.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'rejected',
            'approved_by' => $actor->id,
            'approval_notes' => 'Stok fisik perlu dicek ulang.',
        ]);
    }

    public function test_stock_minus_approval_can_be_approved_from_approval_page(): void
    {
        $actor = $this->superAdmin();
        $approval = $this->stockMinusApproval($actor);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('approvals.approve', $approval), [
                'approval_notes' => 'Stock minus disetujui supervisor.',
            ])
            ->assertOk()
            ->assertJsonPath('data.sale_number', 'INV-20260629-000001');

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'approved_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('sales', [
            'sale_number' => 'INV-20260629-000001',
            'status' => SaleStatus::Paid->value,
        ]);
        $this->assertDatabaseHas('medicine_stocks', [
            'batch_number' => 'STOCK-MINUS',
            'quantity' => -2,
        ]);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    private function stockMinusApproval(User $actor): ApprovalRequest
    {
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
            'allow_fraction_sale' => true,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-APPROVAL',
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 1,
        ]);

        return ApprovalRequest::query()->create([
            'requested_by' => $actor->id,
            'module' => 'inventory',
            'action' => 'stock-minus',
            'status' => 'pending',
            'payload' => [
                'branch_id' => $branch->id,
                'patient_id' => null,
                'customer_type_id' => null,
                'prescription_id' => null,
                'cash_session_id' => null,
                'sale_number' => null,
                'sale_date' => '2026-06-29 09:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 30000,
                'transaction_type' => 'non_prescription',
                'items' => [
                    [
                        'medicine_id' => $medicine->id,
                        'unit_id' => null,
                        'quantity' => 3,
                        'unit_price' => 10000,
                        'discount_percent' => 0,
                        'tax_percent' => 0,
                        'notes' => 'UAT stock minus.',
                    ],
                ],
            ],
            'reason' => 'Item membutuhkan approval stock minus.',
        ]);
    }
}
