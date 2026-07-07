<?php

namespace Tests\Feature;

use App\Enums\LoyaltyPointTransactionType;
use App\Enums\MembershipStatus;
use App\Enums\SalePaymentMethod;
use App\Models\Branch;
use App\Models\LoyaltyPointTransaction;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyPointTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_loyalty_point_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('loyalty-points.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_loyalty_point_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('loyalty-points.index'))
            ->assertOk();
    }

    public function test_loyalty_point_can_be_earned_and_redeemed_manually(): void
    {
        $actor = $this->superAdmin();
        $membership = PatientMembership::factory()->create(['point_balance' => 20]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('loyalty-points.store'), [
                'patient_membership_id' => $membership->id,
                'type' => LoyaltyPointTransactionType::Redeem->value,
                'points' => 5,
                'reference_number' => 'redeem-001',
                'description' => 'Tukar poin voucher.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.points', -5)
            ->assertJsonPath('data.balance_after', 15);

        $membership->refresh();
        $this->assertSame(15, $membership->point_balance);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('loyalty-points.store'), [
                'patient_membership_id' => $membership->id,
                'type' => LoyaltyPointTransactionType::Earn->value,
                'points' => 10,
                'expires_at' => now()->addYear()->toDateString(),
                'reference_number' => 'earn-001',
                'description' => 'Bonus campaign.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.points', 10)
            ->assertJsonPath('data.balance_after', 25);

        $membership->refresh();
        $this->assertSame(25, $membership->point_balance);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('loyalty-points.store'), [
                'patient_membership_id' => $membership->id,
                'type' => LoyaltyPointTransactionType::Redeem->value,
                'points' => 99,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('points');
    }

    public function test_sale_for_active_member_earns_loyalty_points(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $patient = Patient::factory()->create();
        $silver = MembershipLevel::factory()->create([
            'code' => 'SILVER',
            'min_points' => 0,
            'is_active' => true,
        ]);
        $gold = MembershipLevel::factory()->create([
            'code' => 'GOLD',
            'min_points' => 10,
            'is_active' => true,
        ]);
        $membership = PatientMembership::factory()->create([
            'patient_id' => $patient->id,
            'membership_level_id' => $silver->id,
            'point_balance' => 0,
            'status' => MembershipStatus::Active,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 11,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 5,
            'expired_at' => now()->addYear()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $branch->id,
                'patient_id' => $patient->id,
                'sale_number' => 'SL-LOYALTY-001',
                'sale_date' => '2026-06-30 10:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 20000,
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 2,
                    'unit_price' => 10000,
                    'discount_percent' => 10,
                    'tax_percent' => 11,
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '20000.00');

        $membership->refresh();

        $this->assertSame(20, $membership->point_balance);
        $this->assertSame($gold->id, $membership->membership_level_id);
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'patient_id' => $patient->id,
            'patient_membership_id' => $membership->id,
            'type' => LoyaltyPointTransactionType::Earn->value,
            'points' => 20,
            'balance_before' => 0,
            'balance_after' => 20,
            'reference_number' => 'SL-LOYALTY-001',
        ]);
    }

    public function test_due_points_can_be_expired(): void
    {
        $actor = $this->superAdmin();
        $membership = PatientMembership::factory()->create(['point_balance' => 30]);

        LoyaltyPointTransaction::factory()->create([
            'patient_id' => $membership->patient_id,
            'patient_membership_id' => $membership->id,
            'created_by' => $actor->id,
            'type' => LoyaltyPointTransactionType::Earn,
            'points' => 30,
            'balance_before' => 0,
            'balance_after' => 30,
            'expires_at' => now()->subDay()->toDateString(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('loyalty-points.expire'))
            ->assertOk()
            ->assertJsonPath('expired_points', 30);

        $membership->refresh();

        $this->assertSame(0, $membership->point_balance);
        $this->assertDatabaseHas('loyalty_point_transactions', [
            'patient_membership_id' => $membership->id,
            'type' => LoyaltyPointTransactionType::Expired->value,
            'points' => -30,
        ]);
    }

    public function test_loyalty_point_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        LoyaltyPointTransaction::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('loyalty-points.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
}
