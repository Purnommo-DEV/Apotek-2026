<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DatabaseBackup;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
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
            ->assertOk()
            ->assertSee('accept=".zip,application/zip,.json,application/json"', false)
            ->assertSee('Gunakan recovery set ZIP dari menu Backup.');
    }

    public function test_existing_defaults_are_checked_in_bulk(): void
    {
        $service = app(SystemSettingService::class);
        $service->seedDefaults();

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $service->seedDefaults();
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
        }

        $settingQueries = $queries->filter(
            fn (string $query): bool => str_contains(strtolower($query), 'system_settings')
        );
        $this->assertLessThanOrEqual(2, $settingQueries->count());
        $this->assertSame(
            count($service->definitions()),
            SystemSetting::query()->whereIn('key', array_keys($service->definitions()))->count()
        );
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
                'default_tax_rate' => '12',
                'enable_tax_override' => false,
                'tax_decimal_precision' => '4',
                'default_margin_vitamin' => '45',
                'price_rounding_policy' => 'nearest_500',
                'price_rounding_method' => 'up',
                'default_fefo' => false,
                'allow_minus_stock' => true,
                'expired_warning_days' => 60,
                'purchase_request_requires_approval' => false,
                'credit_note_validity_days' => 730,
                'credit_note_reminder_days' => '120,60,14',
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
            'key' => 'default_tax_rate',
            'value' => '12',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'enable_tax_override',
            'value' => '0',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'tax_decimal_precision',
            'value' => '4',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'default_margin_vitamin',
            'value' => '45',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'price_rounding_policy',
            'value' => 'nearest_500',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'price_rounding_method',
            'value' => 'up',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'default_fefo',
            'value' => '0',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'allow_minus_stock',
            'value' => '1',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'expired_warning_days',
            'value' => '60',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'purchase_request_requires_approval',
            'value' => '0',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'credit_note_validity_days',
            'value' => '730',
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'credit_note_reminder_days',
            'value' => '120,60,14',
        ]);

        $audit = AuditLog::query()
            ->where('event', 'system.expired_warning_days.updated')
            ->firstOrFail();

        $this->assertSame((int) $user->id, $audit->user_id);
        $this->assertSame('system-settings', $audit->module);
        $this->assertSame('90', $audit->before['expired_warning_days']);
        $this->assertSame('60', $audit->after['expired_warning_days']);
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

    public function test_super_admin_can_open_document_configuration_with_existing_components(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('settings.documents.index'))
            ->assertOk()
            ->assertSee('Pengaturan Dokumen')
            ->assertSee('{seq}/SP/REGULER/{month_roman}/{year}', false)
            ->assertSee('Stamp belum diaktifkan');
    }

    public function test_company_profile_can_be_refined_without_full_system_setting_payload(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.company-profile.update'), [
                'company_name' => 'PT Atlas Farma Sehat',
                'pharmacy_clinic_name' => 'Apotek Atlas Farma',
                'company_address' => 'Jl. Sehat No. 24',
                'company_village' => 'Sukamaju',
                'company_district' => 'Cendana',
                'company_city' => 'Bandung',
                'company_province' => 'Jawa Barat',
                'company_postal_code' => '40123',
                'company_phone' => '022-123456',
                'company_email' => 'admin@atlas.test',
                'company_website' => 'https://atlas.test',
                'pharmacy_sia_number' => 'SIA-ATLAS-2026',
                'operational_letter_header' => 'APOTEK ATLAS FARMA',
                'operational_apj_degree' => 'S.Farm., Apt.',
                'operational_apj_position' => 'Apoteker Penanggung Jawab',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Profil apotek untuk dokumen operasional berhasil disimpan.');

        foreach ([
            'company_village' => 'Sukamaju',
            'company_district' => 'Cendana',
            'pharmacy_sia_number' => 'SIA-ATLAS-2026',
            'operational_letter_header' => 'APOTEK ATLAS FARMA',
            'operational_apj_degree' => 'S.Farm., Apt.',
            'operational_apj_position' => 'Apoteker Penanggung Jawab',
        ] as $key => $value) {
            $this->assertDatabaseHas('system_settings', ['key' => $key, 'value' => $value]);
        }
    }

    public function test_operational_letter_numbering_uses_separate_existing_sequences_and_never_moves_back(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-08-08 10:00:00'));
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.documents.numbering.update', ['letterType' => 'regular']), [
                'format' => '{seq}/SP/REGULER/{month_roman}/{year}',
                'number_length' => 1,
                'reset_period' => 'never',
                'last_number' => 10,
                'reason' => 'Migrasi nomor surat lama',
            ])
            ->assertOk()
            ->assertJsonPath('data.next_preview', '11/SP/REGULER/VIII/2026');

        $service = app(DocumentNumberService::class);
        $this->assertSame('11/SP/REGULER/VIII/2026', $service->generate('regulatory.regular-drug-order'));
        $this->assertSame('1/SP/PREKURSOR/VIII/2026', $service->preview('regulatory.precursor-order'));

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.documents.numbering.update', ['letterType' => 'regular']), [
                'format' => '{seq}/SP/REGULER/{month_roman}/{year}',
                'number_length' => 1,
                'reset_period' => 'never',
                'last_number' => 10,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('last_number');
    }

    public function test_database_backup_can_be_created(): void
    {
        $this->travelTo('2026-07-16 16:11:00');
        Storage::fake('local');
        Storage::fake('public');

        $user = $this->superAdmin();
        $this->seed(SystemSettingSeeder::class);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('settings.backups.store'))
            ->assertCreated()
            ->assertJsonPath('message', 'Backup database berhasil dibuat.')
            ->assertJsonPath('data.completed_at', '16/07/2026 23:11')
            ->assertJsonStructure([
                'data' => ['id', 'file_name', 'size', 'status', 'creator', 'completed_at', 'download_url'],
            ]);

        $backup = DatabaseBackup::query()->firstOrFail();

        $this->assertSame('completed', $backup->status);
        Storage::disk('local')->assertExists($backup->path);
    }

    public function test_unregistered_legacy_backup_is_rejected_before_database_change(): void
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
            ->assertUnprocessable()
            ->assertJsonValidationErrors('backup_file');

        $this->assertDatabaseHas('system_settings', [
            'key' => 'company_name',
            'value' => 'Before Restore',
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
            'locale' => 'id_ID',
            'timezone' => 'Asia/Jakarta',
            'date_format' => 'd/m/Y',
            'time_format' => 'H:i',
            'datetime_format' => 'd/m/Y H:i',
            'currency' => 'IDR',
            'currency_symbol' => 'Rp',
            'currency_position' => 'before',
            'decimal_digits' => 0,
            'thousands_separator' => '.',
            'decimal_separator' => ',',
            'sales_invoice_prefix' => 'INVJ',
            'purchase_invoice_prefix' => 'INVB',
            'prescription_prefix' => 'RSP',
            'patient_prefix' => 'PSN',
            'doctor_prefix' => 'DR',
            'pharmacist_prefix' => 'APT',
            'supplier_prefix' => 'SUP',
            'auto_number' => true,
            'default_tax_rate' => '11',
            'default_ppn' => '11',
            'enable_purchase_tax' => true,
            'enable_sales_tax' => true,
            'enable_tax_override' => true,
            'tax_calculation' => 'exclude',
            'default_purchase_tax_policy' => 'exclude',
            'default_purchase_tax_percent' => '11',
            'default_sales_tax_policy' => 'exclude',
            'default_sales_tax_percent' => '11',
            'tax_rounding_method' => 'round',
            'tax_decimal_precision' => '2',
            'default_supplier_is_pkp' => false,
            'default_cash_name' => 'Kas Utama',
            'transaction_rounding' => 'nearest_100',
            'default_minimum_stock' => 10,
            'default_fefo' => true,
            'allow_minus_stock' => false,
            'block_expired_medicine' => true,
            'stock_minus_policy' => 'approval',
            'require_batch' => true,
            'require_expiry' => true,
            'enable_reserved_stock' => true,
            'expired_warning_days' => 90,
            'critical_stock_percent' => 25,
            'auto_generate_product_code' => true,
            'enable_internal_barcode' => true,
            'enable_manufacturer_barcode' => true,
            'enable_fraction_sale' => true,
            'enable_multi_unit' => true,
            'enable_multi_price' => true,
            'medical_record_prefix' => 'RM',
            'default_exam_duration' => 15,
            'prescription_policy' => 'approval',
            'enable_multi_supplier' => true,
            'enable_supplier_comparison' => true,
            'enable_purchase_return' => true,
            'enable_partial_receiving' => false,
            'enable_price_history' => true,
            'purchase_request_requires_approval' => true,
            'credit_note_validity_days' => 365,
            'credit_note_reminder_days' => '90,60,30,7',
            'selling_price_policy' => 'recommendation',
            'default_markup_type' => 'percent',
            'default_markup_value' => '25',
            'default_margin_obat_bebas' => '20',
            'default_margin_obat_bebas_terbatas' => '20',
            'default_margin_antibiotik' => '25',
            'default_margin_oot' => '25',
            'default_margin_prekursor' => '25',
            'default_margin_psikotropika' => '25',
            'default_margin_narkotika' => '25',
            'default_margin_alkes' => '30',
            'default_margin_bmhp' => '30',
            'default_margin_herbal' => '35',
            'default_margin_vitamin' => '35',
            'default_margin_kosmetik' => '40',
            'default_margin_produk_lainnya' => '25',
            'price_rounding_policy' => 'nearest_100',
            'price_rounding_method' => 'math',
            'enable_multi_payment' => true,
            'enable_split_payment' => true,
            'enable_exchange_transaction' => true,
            'enable_customer_type' => true,
            'health_worker_default_discount_percent' => 5,
            'enable_sales_discount' => true,
            'enable_keyboard_shortcut' => true,
            'customer_return_same_day_only' => true,
            'customer_return_window_days' => 1,
            'customer_return_requires_invoice' => true,
            'customer_return_requires_receipt' => true,
            'customer_return_requires_packaging' => true,
            'customer_return_requires_seal' => true,
            'customer_return_requires_box' => true,
            'customer_return_requires_accessories' => true,
            'customer_return_requires_pharmacist' => true,
            'customer_return_requires_owner' => true,
            'customer_return_owner_threshold' => '1000000',
            'dashboard_show_stock_alert' => true,
            'dashboard_show_expired_alert' => true,
            'dashboard_show_sales' => true,
            'dashboard_show_purchase' => true,
            'dashboard_show_cash' => true,
            'dashboard_show_activity' => true,
            'notify_low_stock' => true,
            'notify_out_of_stock' => true,
            'notify_expired_product' => true,
            'notify_pending_approval' => true,
            'print_default_printer' => 'Browser Print',
            'receipt_header' => 'Apotek terpercaya.',
            'receipt_footer' => 'Terima kasih atas kunjungan Anda.',
            'thermal_paper_size' => '80mm',
            'receipt_template' => 'thermal-80',
            'receipt_paper_size' => '80mm',
            'print_auto_print' => false,
            'print_preview_before_print' => true,
            'receipt_margin_mm' => 4,
            'receipt_copy_count' => 1,
            'receipt_show_qr' => true,
            'receipt_show_barcode' => true,
            'network_printer_host' => null,
            'label_width_mm' => 50,
            'label_height_mm' => 30,
            'label_margin_mm' => 2,
            'max_upload_size' => 2048,
            'image_formats' => 'jpg,jpeg,png,webp',
            'document_formats' => 'pdf,doc,docx,xls,xlsx',
            'backup_retention_days' => 30,
        ], $overrides);
    }
}
