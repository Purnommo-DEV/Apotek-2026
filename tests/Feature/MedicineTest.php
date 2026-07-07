<?php

namespace Tests\Feature;

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicineTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_medicine_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('medicines.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_medicine_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('medicines.index'))
            ->assertOk();
    }

    public function test_medicine_support_master_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('medicine-supports.store', ['type' => 'categories']), [
                'code' => 'KAT-VIT',
                'name' => 'Vitamin',
                'description' => 'Kategori vitamin.',
                'status' => MedicineStatus::Active->value,
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'KAT-VIT');

        $category = MedicineCategory::query()->where('code', 'KAT-VIT')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('medicine-supports.update', ['type' => 'categories', 'id' => $category->id]), [
                'code' => 'KAT-VIT-UPD',
                'name' => 'Vitamin Updated',
                'description' => 'Updated.',
                'status' => MedicineStatus::Inactive->value,
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'KAT-VIT-UPD')
            ->assertJsonPath('data.status', MedicineStatus::Inactive->value);

        $this->assertDatabaseHas('medicine_categories', [
            'id' => $category->id,
            'name' => 'Vitamin Updated',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('medicine-supports.destroy', ['type' => 'categories', 'id' => $category->id]))
            ->assertOk();

        $this->assertSoftDeleted('medicine_categories', ['id' => $category->id]);
    }

    public function test_medicine_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('medicines.store'), $this->medicinePayload($references, [
                'manual_cost_reference' => '15.000',
                'manual_cost_reference_notes' => 'Harga acuan sebelum pembelian pertama.',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.barcode', '899000000010')
            ->assertJsonPath('data.name', 'Amoxicillin 500 mg')
            ->assertJsonPath('data.purchase_price', 0)
            ->assertJsonPath('data.manual_cost_reference', 15000)
            ->assertJsonPath('data.cost_reference.source', 'manual')
            ->assertJsonPath('data.cost_reference.value', 15000)
            ->assertJsonPath('data.selling_price', 15000)
            ->assertJsonPath('data.margin_percent', 25)
            ->assertJsonPath('data.tax_percent', 0);

        $medicine = Medicine::query()->where('barcode', '899000000010')->firstOrFail();

        $this->assertDatabaseHas('medicines', [
            'id' => $medicine->id,
            'generic_name' => 'Amoxicillin',
            'minimum_stock' => 20,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('medicines.update', $medicine), $this->medicinePayload($references, [
                'barcode' => '899000000011',
                'name' => 'Amoxicillin Updated',
                'purchase_price' => 18000,
                'manual_cost_reference' => '18.000',
                'manual_cost_reference_notes' => 'Harga acuan manual diperbarui.',
                'selling_price' => 25000,
                'margin_percent' => 38.89,
                'tax_percent' => 11,
                'status' => MedicineStatus::Inactive->value,
            ]))
            ->assertOk()
            ->assertJsonPath('data.barcode', '899000000011')
            ->assertJsonPath('data.status', MedicineStatus::Inactive->value)
            ->assertJsonPath('data.purchase_price', 0)
            ->assertJsonPath('data.manual_cost_reference', 18000)
            ->assertJsonPath('data.cost_reference.source', 'manual')
            ->assertJsonPath('data.cost_reference.value', 18000)
            ->assertJsonPath('data.selling_price', 25000)
            ->assertJsonPath('data.margin_percent', 38.89)
            ->assertJsonPath('data.tax_percent', 0);

        $medicine->refresh();

        $this->assertSame('Amoxicillin Updated', $medicine->name);
        $this->assertSame('0.00', $medicine->purchase_price);
        $this->assertSame('18000.00', $medicine->manual_cost_reference);
        $this->assertSame('25000.00', $medicine->selling_price);
        $this->assertSame('38.89', $medicine->margin_percent);
        $this->assertSame('0.00', $medicine->tax_percent);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medicines.show', $medicine))
            ->assertOk()
            ->assertJsonPath('data.purchase_price', 0)
            ->assertJsonPath('data.manual_cost_reference', 18000)
            ->assertJsonPath('data.cost_reference.source', 'manual')
            ->assertJsonPath('data.cost_reference.value', 18000)
            ->assertJsonPath('data.selling_price', 25000)
            ->assertJsonPath('data.margin_percent', 38.89)
            ->assertJsonPath('data.tax_percent', 0);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('medicines.destroy', $medicine))
            ->assertOk();

        $this->assertSoftDeleted('medicines', ['id' => $medicine->id]);
    }

    public function test_medicine_barcode_must_be_unique(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        Medicine::factory()->create([
            'barcode' => '899000000010',
            'medicine_category_id' => $references['category']->id,
            'medicine_group_id' => $references['group']->id,
            'dosage_form_id' => $references['dosage_form']->id,
            'medicine_unit_id' => $references['unit']->id,
            'medicine_manufacturer_id' => $references['manufacturer']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('medicines.store'), $this->medicinePayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('barcode');
    }

    public function test_non_medicine_product_can_be_created_without_medicine_specific_fields(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $payload = $this->medicinePayload($references, [
            'barcode' => '899000000020',
            'name' => 'Tensimeter Digital',
            'product_type' => ProductType::MedicalDevice->value,
            'classification' => 'alkes',
            'generic_name' => 'Tidak relevan',
            'uses_batch' => false,
            'uses_expiry' => false,
            'requires_prescription' => true,
        ]);

        unset($payload['medicine_group_id'], $payload['dosage_form_id']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('medicines.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.product_type', ProductType::MedicalDevice->value)
            ->assertJsonPath('data.generic_name', null)
            ->assertJsonPath('data.requires_prescription', false)
            ->assertJsonPath('data.uses_batch', false)
            ->assertJsonPath('data.uses_expiry', false);

        $product = Medicine::query()->where('barcode', '899000000020')->firstOrFail();

        $this->assertSame(ProductType::MedicalDevice, $product->product_type);
        $this->assertNull($product->generic_name);
        $this->assertFalse($product->requires_prescription);
        $this->assertNotNull($product->medicine_group_id);
        $this->assertNotNull($product->dosage_form_id);
        $this->assertDatabaseHas('medicine_groups', [
            'id' => $product->medicine_group_id,
            'code' => 'PRODUCT-GENERAL',
            'requires_prescription' => false,
        ]);
        $this->assertDatabaseHas('dosage_forms', [
            'id' => $product->dosage_form_id,
            'code' => 'N/A',
        ]);
    }

    public function test_medicine_datatables_return_json(): void
    {
        $actor = $this->superAdmin();
        Medicine::factory()->count(3)->create();
        MedicineCategory::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medicines.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medicine-supports.datatable', [
                'type' => 'categories',
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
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
            'category' => MedicineCategory::factory()->create(),
            'group' => MedicineGroup::factory()->create([
                'requires_prescription' => true,
            ]),
            'dosage_form' => DosageForm::factory()->create(),
            'unit' => MedicineUnit::factory()->create(),
            'manufacturer' => MedicineManufacturer::factory()->create(),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function medicinePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'barcode' => '899000000010',
            'name' => 'Amoxicillin 500 mg',
            'generic_name' => 'Amoxicillin',
            'medicine_category_id' => $references['category']->id,
            'medicine_group_id' => $references['group']->id,
            'dosage_form_id' => $references['dosage_form']->id,
            'medicine_unit_id' => $references['unit']->id,
            'medicine_manufacturer_id' => $references['manufacturer']->id,
            'purchase_price' => 12000,
            'selling_price' => 15000,
            'margin_percent' => 25,
            'tax_percent' => 11,
            'rack' => 'A1',
            'minimum_stock' => 20,
            'status' => MedicineStatus::Active->value,
            'notes' => 'Antibiotik.',
        ], $overrides);
    }
}
