<?php

namespace Tests\Feature;

use App\Enums\ProductType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ProductSupplier;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\SystemSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiredProductMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_stock_permission_cannot_access_expired_product_monitoring(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('expired-products.index'))
            ->assertForbidden();
    }

    public function test_expired_product_monitoring_summary_and_datatable_use_system_setting_threshold(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $supplier = Supplier::factory()->create([
            'name' => 'PT Supplier Near ED',
        ]);

        $this->setNearExpiredDays(30);

        $normalMedicine = Medicine::factory()->create([
            'name' => 'Produk Normal',
            'product_type' => ProductType::Medicine,
            'purchase_price' => 10000,
        ]);
        $nearMedicine = Medicine::factory()->create([
            'name' => 'Produk Near ED',
            'product_type' => ProductType::Vitamin,
            'purchase_price' => 20000,
        ]);
        $expiredMedicine = Medicine::factory()->create([
            'name' => 'Produk Expired',
            'product_type' => ProductType::Medicine,
            'purchase_price' => 15000,
        ]);

        ProductSupplier::query()->create([
            'medicine_id' => $nearMedicine->id,
            'supplier_id' => $supplier->id,
            'last_purchase_price' => 20000,
            'average_purchase_price' => 20000,
            'lowest_purchase_price' => 20000,
            'last_purchase_date' => now()->subDay()->toDateString(),
            'is_favorite' => true,
            'priority_score' => 100,
            'status' => 'active',
        ]);

        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $normalMedicine->id,
            'batch_number' => 'NORMAL-001',
            'expired_at' => now()->addDays(120)->toDateString(),
            'quantity' => 2,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $nearMedicine->id,
            'batch_number' => 'NEAR-001',
            'expired_at' => now()->addDays(15)->toDateString(),
            'quantity' => 5,
        ]);
        MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $expiredMedicine->id,
            'batch_number' => 'EXP-001',
            'expired_at' => now()->subDays(2)->toDateString(),
            'quantity' => 3,
        ]);

        $summary = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('expired-products.summary', ['branch_id' => $branch->id]))
            ->assertOk()
            ->assertJsonPath('data.threshold_days', 30)
            ->assertJsonPath('data.normal_count', 1)
            ->assertJsonPath('data.near_expired_count', 1)
            ->assertJsonPath('data.expired_count', 1);

        $this->assertSame(100000.0, (float) $summary->json('data.near_expired_value'));
        $this->assertSame(45000.0, (float) $summary->json('data.expired_value'));

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('expired-products.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'supplier_id' => $supplier->id,
                'status_ed' => 'near_expired',
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.medicine_name', 'Produk Near ED')
            ->assertJsonPath('data.0.status_ed', 'near_expired')
            ->assertJsonPath('data.0.status_label', 'Mendekati Kedaluwarsa')
            ->assertJsonPath('data.0.supplier_name', 'PT Supplier Near ED')
            ->assertJsonPath('data.0.return_status', 'Retur Tidak Tersedia');

        $this->assertContains('Prioritaskan Penjualan', $response->json('data.0.recommendations'));
        $this->assertContains('Retur Tidak Tersedia', $response->json('data.0.recommendations'));
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    private function setNearExpiredDays(int $days): void
    {
        app(SystemSettingService::class)->seedDefaults();

        SystemSetting::query()
            ->where('key', 'expired_warning_days')
            ->update(['value' => (string) $days]);
    }
}
