<?php

namespace Tests\Feature;

use App\Models\ApprovalMatrix;
use App\Models\DocumentNumberSetting;
use App\Models\DocumentPlatformTemplate;
use App\Models\Permission;
use App\Models\RegulatoryRule;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederFoundationTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_EMAIL = 'foundation.admin@example.test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('production.bootstrap_admin', [
            'name' => 'Foundation Administrator',
            'email' => self::ADMIN_EMAIL,
            'password' => 'Foundation!2026Secure',
        ]);
    }

    public function test_default_database_seeder_creates_only_system_master_foundation(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, Permission::query()->count());
        $this->assertGreaterThan(0, Role::query()->count());
        $this->assertDatabaseHas('users', ['email' => self::ADMIN_EMAIL]);
        $this->assertDatabaseHas('role_user', [
            'user_id' => User::query()->where('email', self::ADMIN_EMAIL)->value('id'),
            'role_id' => Role::query()->where('name', 'super-admin')->value('id'),
        ]);
        $this->assertGreaterThan(0, SystemSetting::query()->count());
        $this->assertDatabaseHas('system_settings', ['key' => 'currency', 'value' => 'IDR']);
        $this->assertDatabaseHas('system_settings', ['key' => 'default_tax_rate', 'value' => '11']);
        $this->assertGreaterThan(0, DocumentNumberSetting::query()->count());
        $this->assertGreaterThan(0, RegulatoryRule::query()->count());
        $this->assertGreaterThan(0, DocumentPlatformTemplate::query()->count());
        $this->assertGreaterThan(0, ApprovalMatrix::query()->count());

        $this->assertBusinessTablesAreEmpty();
    }

    public function test_default_database_seeder_is_idempotent_and_preserves_existing_values_and_business_data(): void
    {
        $supplier = Supplier::factory()->create([
            'code' => 'EXISTING-SUPPLIER',
            'name' => 'Existing Supplier',
        ]);

        $this->seed(DatabaseSeeder::class);

        $systemCounts = $this->systemCounts();
        SystemSetting::query()->where('key', 'currency')->update(['value' => 'USD']);
        $supplierSnapshot = $supplier->fresh();
        $supplierUpdatedAt = $supplierSnapshot->updated_at?->format('Y-m-d H:i:s.u');

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($systemCounts, $this->systemCounts());
        $this->assertDatabaseHas('system_settings', ['key' => 'currency', 'value' => 'USD']);
        $supplier->refresh();
        $this->assertSame('EXISTING-SUPPLIER', $supplier->code);
        $this->assertSame('Existing Supplier', $supplier->name);
        $this->assertSame($supplierUpdatedAt, $supplier->updated_at?->format('Y-m-d H:i:s.u'));
        $this->assertDatabaseCount('suppliers', 1);

        foreach ($this->businessTables() as $table) {
            $expected = $table === 'suppliers' ? 1 : 0;
            $this->assertDatabaseCount($table, $expected);
        }
    }

    /** @return array<string, int> */
    private function systemCounts(): array
    {
        return [
            'permissions' => Permission::query()->count(),
            'roles' => Role::query()->count(),
            'users' => User::query()->count(),
            'settings' => SystemSetting::query()->count(),
            'number_settings' => DocumentNumberSetting::query()->count(),
            'regulatory_rules' => RegulatoryRule::query()->count(),
            'document_templates' => DocumentPlatformTemplate::query()->count(),
            'approval_matrices' => ApprovalMatrix::query()->count(),
        ];
    }

    private function assertBusinessTablesAreEmpty(): void
    {
        foreach ($this->businessTables() as $table) {
            $this->assertSame(0, DB::table($table)->count(), "Business table {$table} was seeded by default.");
        }
    }

    /** @return list<string> */
    private function businessTables(): array
    {
        return [
            'branches',
            'suppliers',
            'customer_types',
            'medicine_categories',
            'medicine_groups',
            'dosage_forms',
            'medicine_units',
            'medicine_manufacturers',
            'medicines',
            'warehouses',
            'medicine_stocks',
            'stock_movements',
            'purchase_requests',
            'purchase_orders',
            'supplier_invoices',
            'supplier_payments',
            'sales',
            'return_orders',
            'credit_notes',
            'financial_records',
            'patients',
            'prescriptions',
            'shifts',
            'attendance_records',
            'audit_logs',
        ];
    }
}
