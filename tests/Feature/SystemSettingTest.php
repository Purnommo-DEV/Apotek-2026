<?php

namespace Tests\Feature;

use App\Models\DatabaseBackup;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SystemSettingTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_system_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('settings.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_system_settings_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('settings.index'))
            ->assertOk();
    }

    public function test_settings_can_be_updated(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.update'), $this->settingPayload([
                'company_name' => 'PT Sehat Sentosa',
                'pharmacy_clinic_name' => 'Apotek Sentosa',
                'timezone' => 'Asia/Makassar',
                'currency' => 'idr',
                'default_fefo' => false,
                'allow_minus_stock' => true,
            ]))
            ->assertOk()
            ->assertJsonPath('message', 'Pengaturan sistem berhasil disimpan.');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'company_name',
            'value' => 'PT Sehat Sentosa',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'timezone',
            'value' => 'Asia/Makassar',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'currency',
            'value' => 'IDR',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'default_fefo',
            'value' => '0',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'allow_minus_stock',
            'value' => '1',
        ]);
    }

    public function test_setting_image_upload_is_stored(): void
    {
        Storage::fake('public');

        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.update'), $this->settingPayload([
                'logo' => UploadedFile::fake()->image('logo.png', 120, 120),
            ]))
            ->assertOk();

        $logo = SystemSetting::query()->where('key', 'logo')->firstOrFail();

        $this->assertNotNull($logo->value);
        Storage::disk('public')->assertExists($logo->value);
    }

    public function test_database_backup_can_be_created(): void
    {
        Storage::fake('local');

        $user = $this->superAdmin();
        $this->seed(SystemSettingSeeder::class);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.backups.store'))
            ->assertCreated()
            ->assertJsonPath('message', 'Backup database berhasil dibuat.')
            ->assertJsonStructure([
                'data' => ['id', 'file_name', 'size', 'status', 'creator', 'completed_at', 'download_url'],
            ]);

        $backup = DatabaseBackup::query()->firstOrFail();

        $this->assertSame('completed', $backup->status);
        Storage::disk('local')->assertExists($backup->path);
    }

    public function test_database_backup_file_can_be_restored(): void
    {
        $user = $this->superAdmin();
        $this->seed(SystemSettingSeeder::class);

        SystemSetting::query()
            ->where('key', 'company_name')
            ->firstOrFail()
            ->forceFill(['value' => 'Before Restore'])
            ->save();

        $rows = SystemSetting::query()
            ->get()
            ->map(function (SystemSetting $setting): array {
                $row = $setting->getAttributes();

                if ($row['key'] === 'company_name') {
                    $row['value'] = 'After Restore';
                }

                return $row;
            })
            ->values()
            ->all();

        $backupPath = tempnam(sys_get_temp_dir(), 'settings-backup-');
        file_put_contents($backupPath, json_encode([
            'version' => 1,
            'created_at' => now()->toISOString(),
            'connection' => config('database.default'),
            'tables' => [
                'system_settings' => $rows,
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $file = new UploadedFile($backupPath, 'settings-backup.json', 'application/json', null, true);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.restore'), [
                'backup_file' => $file,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Restore database berhasil diproses.');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'company_name',
            'value' => 'After Restore',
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function settingPayload(array $overrides = []): array
    {
        return array_replace([
            'company_name' => 'PT Apotek Klinik Nusantara',
            'pharmacy_clinic_name' => 'Apotek Klinik',
            'company_address' => 'Jl. Sehat No. 1',
            'company_city' => 'Jakarta',
            'company_province' => 'DKI Jakarta',
            'company_postal_code' => '10110',
            'company_phone' => '021-111111',
            'company_email' => 'admin@apotek.test',
            'company_website' => 'https://apotek.test',
            'company_tax_number' => '01.234.567.8-999.000',
            'timezone' => 'Asia/Jakarta',
            'date_format' => 'd/m/Y',
            'time_format' => 'H:i',
            'currency' => 'IDR',
            'sales_invoice_prefix' => 'INVJ',
            'purchase_invoice_prefix' => 'INVB',
            'prescription_prefix' => 'RSP',
            'patient_prefix' => 'PSN',
            'doctor_prefix' => 'DR',
            'pharmacist_prefix' => 'APT',
            'supplier_prefix' => 'SUP',
            'auto_number' => true,
            'default_ppn' => '11',
            'tax_calculation' => 'exclude',
            'default_cash_name' => 'Kas Utama',
            'transaction_rounding' => 'nearest_100',
            'default_minimum_stock' => 10,
            'default_fefo' => true,
            'allow_minus_stock' => false,
            'block_expired_medicine' => true,
            'medical_record_prefix' => 'RM',
            'default_exam_duration' => 15,
            'receipt_footer' => 'Terima kasih atas kunjungan Anda.',
            'thermal_paper_size' => '80mm',
            'max_upload_size' => 2048,
            'image_formats' => 'jpg,jpeg,png,webp',
            'document_formats' => 'pdf,doc,docx,xls,xlsx',
            'backup_retention_days' => 30,
        ], $overrides);
    }
}
