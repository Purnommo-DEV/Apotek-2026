<?php

namespace Tests\Feature;

use App\Enums\ProductType;
use App\Models\AuditLog;
use App\Models\ProcurementLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcurementLetterTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_procurement_letter_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('procurement-letters.index'))
            ->assertForbidden();
    }

    public function test_procurement_letter_can_be_created_updated_and_deleted_with_audit_trail(): void
    {
        $user = $this->superAdmin();

        $response = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('procurement-letters.store'), [
                'code' => 'po pre',
                'name' => 'Surat Pemesanan Prekursor',
                'letter_category' => 'prekursor',
                'description' => 'Untuk produk prekursor.',
                'is_active' => true,
                'template_document' => 'Template surat prekursor.',
                'number_prefix' => 'po pre',
                'number_format' => '{prefix}-{date}-{number}',
                'number_reset_period' => 'daily',
                'number_length' => 5,
                'product_types' => [ProductType::Medicine->value, ProductType::Bmhp->value],
                'default_product_types' => [ProductType::Medicine->value],
                'notes' => 'Wajib lampiran legal.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'PO-PRE');

        $this->assertContains(ProductType::Medicine->value, $response->json('data.product_types'));
        $this->assertContains(ProductType::Bmhp->value, $response->json('data.product_types'));
        $this->assertContains(ProductType::Medicine->value, $response->json('data.default_product_types'));

        $letter = ProcurementLetter::query()->findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('procurement_letters', [
            'id' => $letter->id,
            'code' => 'PO-PRE',
            'number_prefix' => 'PO-PRE',
            'document_number_type' => 'purchase-letter-po-pre',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('procurement_letter_product_types', [
            'procurement_letter_id' => $letter->id,
            'product_type' => ProductType::Medicine->value,
            'is_default' => true,
        ]);
        $this->assertDatabaseHas('document_number_settings', [
            'type' => 'purchase-letter-po-pre',
            'prefix' => 'PO-PRE',
            'number_length' => 5,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'model.created',
            'action' => 'created',
            'auditable_type' => ProcurementLetter::class,
            'auditable_id' => $letter->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('procurement-letters.update', ['procurementLetter' => $letter]), [
                'code' => 'po pre update',
                'name' => 'Surat Pemesanan Prekursor Update',
                'letter_category' => 'prekursor',
                'description' => 'Update.',
                'is_active' => true,
                'template_document' => 'Template update.',
                'number_prefix' => 'po-prx',
                'number_format' => '{prefix}-{date}-{number}',
                'number_reset_period' => 'monthly',
                'number_length' => 6,
                'product_types' => [ProductType::Medicine->value],
                'default_product_types' => [ProductType::Medicine->value],
                'notes' => 'Update notes.',
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'PO-PRE-UPDATE')
            ->assertJsonPath('data.number_prefix', 'PO-PRX');

        $this->assertDatabaseHas('audit_logs', [
            'event' => 'model.updated',
            'action' => 'updated',
            'auditable_type' => ProcurementLetter::class,
            'auditable_id' => $letter->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('procurement-letters.destroy', ['procurementLetter' => $letter]))
            ->assertOk();

        $this->assertSoftDeleted('procurement_letters', [
            'id' => $letter->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'model.deleted',
            'action' => 'deleted',
            'auditable_type' => ProcurementLetter::class,
            'auditable_id' => $letter->id,
        ]);

        $this->assertGreaterThanOrEqual(3, AuditLog::query()
            ->where('auditable_type', ProcurementLetter::class)
            ->where('auditable_id', $letter->id)
            ->count());
    }

    public function test_procurement_letter_datatable_returns_json(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('procurement-letters.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
