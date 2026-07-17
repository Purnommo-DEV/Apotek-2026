<?php

namespace Tests\Feature;

use App\Enums\AttendanceRecordStatus;
use App\Enums\CashSessionStatus;
use App\Enums\CostReferenceSource;
use App\Enums\CreditNoteStatus;
use App\Enums\DocumentRegistryStatus;
use App\Enums\MedicalExaminationStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierReturnReason;
use App\Enums\TaxClass;
use App\Models\DatabaseBackup;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\DatabaseBackupService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_liveness_endpoint_is_public_and_has_security_headers(): void
    {
        $this->getJson(route('health.live'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertJsonPath('status', 'ok');
    }

    public function test_readiness_endpoint_checks_runtime_dependencies(): void
    {
        $this->getJson(route('health.ready'))
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.storage.status', 'ok');
    }

    public function test_production_environment_template_exposes_business_timezone_and_recovery_tuning(): void
    {
        $appConfig = file_get_contents(config_path('app.php'));
        $environmentTemplate = file_get_contents(base_path('.env.example'));

        $this->assertIsString($appConfig);
        $this->assertIsString($environmentTemplate);
        $this->assertStringContainsString("'timezone' => env('APP_TIMEZONE', 'UTC')", $appConfig);
        $this->assertStringContainsString('APP_TIMEZONE=Asia/Jakarta', $environmentTemplate);
        $this->assertStringContainsString('RECOVERY_ACTIVE_TRANSACTION_WAIT_SECONDS=30', $environmentTemplate);
        $this->assertStringContainsString('RECOVERY_ACTIVE_TRANSACTION_POLL_MILLISECONDS=100', $environmentTemplate);
        $this->assertStringContainsString('RECOVERY_ACTIVE_TRANSACTION_QUIET_MILLISECONDS=500', $environmentTemplate);
    }

    public function test_login_endpoint_is_rate_limited(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postJson(route('login.store'), [
                'email' => 'unknown@example.test',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->postJson(route('login.store'), [
            'email' => 'unknown@example.test',
            'password' => 'wrong-password',
        ])->assertTooManyRequests();
    }

    public function test_backup_command_creates_verified_backup_file(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $this->artisan('system:backup-create')
            ->assertExitCode(0);

        $backup = DatabaseBackup::query()->firstOrFail();

        $this->assertSame('completed', $backup->status);
        $this->assertStringContainsString('Checksum SHA256:', (string) $backup->notes);
        $this->assertTrue(app(DatabaseBackupService::class)->verify($backup));
        Storage::disk('local')->assertExists($backup->path);
    }

    public function test_full_backup_can_restore_database_state(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $service = app(DatabaseBackupService::class);
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $actor->load('roles.permissions');
        $setting = SystemSetting::query()->where('key', 'company_name')->firstOrFail();
        $originalValue = $setting->value;
        $backup = $service->createSystemBackup('Production restore rehearsal.');
        $path = Storage::disk('local')->path($backup->path);

        $setting->forceFill(['value' => 'Mutated Before Restore'])->save();
        $service->restore(new UploadedFile($path, $backup->file_name, 'application/zip', null, true), $actor);

        $this->assertDatabaseHas('system_settings', [
            'key' => 'company_name',
            'value' => $originalValue,
        ]);
    }

    public function test_friendly_error_pages_are_rendered_for_operational_failures(): void
    {
        $this->get('/halaman-yang-tidak-tersedia')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('Buka halaman utama');

        $user = User::factory()->create();
        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('roles.index'))
            ->assertForbidden()
            ->assertSee('Akses tidak diizinkan');

        $this->assertStringContainsString('Sesi Anda telah berakhir', view('errors.419')->render());
        $this->assertStringContainsString('Sistem sedang mengalami kendala', view('errors.500')->render());
    }

    public function test_default_validation_messages_are_available_in_simple_indonesian(): void
    {
        $previousLocale = app()->getLocale();
        app()->setLocale('id');

        $validator = Validator::make([], ['purchase_date' => ['required', 'date']]);

        $this->assertSame('Tanggal pembelian wajib diisi.', $validator->errors()->first('purchase_date'));

        app()->setLocale($previousLocale);
    }

    public function test_authenticated_shell_exposes_progress_and_notification_states(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession([
                'auth_last_activity' => now()->timestamp,
                'status' => 'Data berhasil diperbarui.',
            ])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-app-progress', false)
            ->assertSee('data-notification-center', false)
            ->assertSee('Data berhasil diperbarui.');
    }

    public function test_dashboard_exposes_read_only_operational_summary_and_notifications(): void
    {
        $user = $this->superAdmin();
        $medicine = Medicine::factory()->create(['minimum_stock' => 10]);
        $stock = MedicineStock::factory()->create([
            'medicine_id' => $medicine->id,
            'quantity' => 2,
            'expired_at' => now()->addDays(10)->toDateString(),
        ]);
        $purchase = PurchaseOrder::factory()->create([
            'status' => PurchaseStatus::Ordered,
            'purchase_date' => now()->toDateString(),
        ]);
        $item = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $purchase->id,
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'received_quantity' => 2,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Ringkasan Hari Ini')
            ->assertSee('Purchase Hari Ini')
            ->assertSee('Outstanding Receive')
            ->assertSee('8,00 unit')
            ->assertSee('Stok minimum tercapai')
            ->assertSee('Produk mendekati kedaluwarsa')
            ->assertSee('Pembelian belum diterima penuh');

        $this->assertSame('2.00', $stock->fresh()->quantity);
        $this->assertSame('2.00', $item->fresh()->received_quantity);
        $this->assertSame(PurchaseStatus::Ordered, $purchase->fresh()->status);
    }

    public function test_operational_status_labels_are_localized_without_changing_values(): void
    {
        $this->assertSame('ordered', PurchaseStatus::Ordered->value);
        $this->assertSame('Dipesan', PurchaseStatus::Ordered->label());
        $this->assertSame('waiting_credit_note', ReturnOrderStatus::WaitingCreditNote->value);
        $this->assertSame('Menunggu Nota Kredit', ReturnOrderStatus::WaitingCreditNote->label());
        $this->assertSame('expired', CreditNoteStatus::Expired->value);
        $this->assertSame('Kedaluwarsa', CreditNoteStatus::Expired->label());
    }

    public function test_operational_language_is_consistently_localized_without_changing_internal_values(): void
    {
        $expectations = [
            [AttendanceRecordStatus::CheckedIn, 'checked_in', 'Absen Masuk'],
            [CashSessionStatus::PendingApproval, 'pending_approval', 'Menunggu Persetujuan'],
            [CostReferenceSource::PurchaseHistory, 'purchase_history', 'Riwayat Pembelian'],
            [DocumentRegistryStatus::Published, 'published', 'Diterbitkan'],
            [MedicalExaminationStatus::Draft, 'draft', 'Draf'],
            [PrescriptionStatus::Draft, 'draft', 'Draf'],
            [StockMovementType::SaleVoid, 'sale_void', 'Pembatalan Penjualan'],
            [SupplierReturnReason::NearExpired, 'near_expired', 'Mendekati Kedaluwarsa'],
            [TaxClass::Taxable, 'taxable', 'Kena Pajak'],
        ];

        foreach ($expectations as [$status, $value, $label]) {
            $this->assertSame($value, $status->value);
            $this->assertSame($label, $status->label());
        }
    }

    public function test_authenticated_navigation_uses_clear_indonesian_business_labels(): void
    {
        $user = $this->superAdmin();

        $response = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('dashboard'))
            ->assertOk();

        foreach ([
            'Pengguna',
            'Surat Pengadaan',
            'Dashboard Pengadaan',
            'Pesanan Pembelian (PO)',
            'Penerimaan Barang',
            'Faktur Supplier',
            'Retur Supplier',
            'Nota Kredit Supplier',
            'Registri Dokumen',
            'Hak Akses',
            'Pengaturan Sistem',
            'Jejak Audit',
        ] as $label) {
            $response->assertSee($label);
        }
    }

    public function test_import_workspace_has_accessible_labels_and_operational_guidance(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('import-export.index'))
            ->assertOk()
            ->assertSee('for="import-target"', false)
            ->assertSee('for="import-file"', false)
            ->assertSee('aria-describedby="import-file-help"', false)
            ->assertSee('Data yang tidak valid akan dilaporkan tanpa disembunyikan.');
    }

    public function test_frontend_safeguards_cover_cancel_consequence_numeric_entry_and_mobile_pos(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));
        $style = file_get_contents(resource_path('css/app.css'));

        $this->assertIsString($script);
        $this->assertIsString($style);
        $this->assertStringContainsString("overrideMinMaxLimits: 'invalid'", $script);
        $this->assertStringContainsString('tanpa mengubah data atau status proses', $script);
        $this->assertStringContainsString('padding-bottom: calc(13rem + env(safe-area-inset-bottom))', $style);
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
