<?php

namespace Tests\Feature;

use App\Enums\PromotionType;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_promotion_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('promotions.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_promotion_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('promotions.index'))
            ->assertOk();
    }

    public function test_promotion_can_be_created_updated_and_deleted(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('promotions.store'), $this->promotionPayload([
                'branch_id' => $branch->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.code', 'PROMO10')
            ->assertJsonPath('data.type', PromotionType::Percent->value);

        $promotion = Promotion::query()->where('code', 'PROMO10')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('promotions.update', $promotion), $this->promotionPayload([
                'code' => 'PROMO25K',
                'name' => 'Diskon 25 Ribu',
                'type' => PromotionType::Nominal->value,
                'discount_percent' => 0,
                'discount_amount' => 25000,
            ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'PROMO25K')
            ->assertJsonPath('data.type', PromotionType::Nominal->value);

        $promotion->refresh();
        $this->assertSame('Diskon 25 Ribu', $promotion->name);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('promotions.destroy', $promotion))
            ->assertOk();

        $this->assertSoftDeleted('promotions', ['id' => $promotion->id]);
    }

    public function test_percent_promotion_is_applied_to_sale_total(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        $promotion = Promotion::factory()->create([
            'branch_id' => $branch->id,
            'type' => PromotionType::Percent,
            'discount_percent' => 10,
            'discount_amount' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'usage_count' => 0,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($branch, $medicine, [
                'promotion_id' => $promotion->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.promotion_id', $promotion->id)
            ->assertJsonPath('data.promo_discount_amount', '2000.00')
            ->assertJsonPath('data.discount_total', '2000.00')
            ->assertJsonPath('data.grand_total', '18000.00');

        $promotion->refresh();
        $this->assertSame(1, $promotion->usage_count);
    }

    public function test_buy_x_get_y_promotion_is_applied_to_sale_total(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'selling_price' => 10000,
            'tax_percent' => 0,
            'tax_class' => TaxClass::NonTaxable->value,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'expired_at' => now()->addYear()->toDateString(),
        ]);
        $promotion = Promotion::factory()->create([
            'branch_id' => $branch->id,
            'type' => PromotionType::BuyXGetY,
            'buy_medicine_id' => $medicine->id,
            'get_medicine_id' => $medicine->id,
            'buy_quantity' => 2,
            'get_quantity' => 1,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->salePayload($branch, $medicine, [
                'sale_number' => 'SL-BXGY-001',
                'promotion_id' => $promotion->id,
                'paid_amount' => 30000,
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'quantity' => 3,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.promo_discount_amount', '10000.00')
            ->assertJsonPath('data.grand_total', '20000.00');
    }

    public function test_promotion_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        Promotion::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('promotions.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function promotionPayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'PROMO10',
            'name' => 'Diskon 10 Persen',
            'type' => PromotionType::Percent->value,
            'discount_percent' => 10,
            'discount_amount' => 0,
            'minimum_purchase' => 0,
            'buy_quantity' => 0,
            'get_quantity' => 0,
            'starts_at' => now()->subDay()->format('Y-m-d H:i:s'),
            'ends_at' => now()->addWeek()->format('Y-m-d H:i:s'),
            'usage_limit' => null,
            'is_active' => true,
            'notes' => 'Promo test.',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function salePayload(Branch $branch, Medicine $medicine, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $branch->id,
            'patient_id' => null,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-PROMO-001',
            'sale_date' => '2026-06-30 10:00:00',
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 20000,
            'items' => [[
                'medicine_id' => $medicine->id,
                'quantity' => 2,
                'unit_price' => 10000,
                'discount_percent' => 0,
                'tax_percent' => 0,
            ]],
        ], $overrides);
    }
}
