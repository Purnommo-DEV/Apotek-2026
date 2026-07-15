<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\LoyaltyPointTransactionType;
use App\Enums\StockMovementType;
use App\Enums\UserStatus;
use App\Models\ApiToken;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Doctor;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\LoyaltyPointTransaction;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\MedicalRecordAudit;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Pharmacist;
use App\Models\PharmacistSipHistory;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Access\RoleService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\DoctorService;
use App\Services\Master\DocumentSignatureService;
use App\Services\Master\DocumentTemplateService;
use App\Services\Master\MedicineService;
use App\Services\Master\MedicineSupportService;
use App\Services\Master\PharmacistService;
use App\Services\Master\ProcurementLetterService;
use App\Services\Master\SaleService;
use App\Services\Master\SupplierService;
use App\Services\Master\UserService;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SystemSettingService;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ErpSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    public function test_api_requires_both_token_ability_and_user_permission_before_exposing_pii(): void
    {
        $patient = Patient::factory()->create([
            'name' => 'Pasien Sangat Rahasia',
            'phone' => '081234567890',
        ]);
        $userWithoutPermission = User::factory()->create();
        $permissionToken = $this->tokenFor($userWithoutPermission, ['patients.view']);

        $response = $this->withToken($permissionToken)->getJson('/api/v1/patients/'.$patient->id);

        $response->assertForbidden()
            ->assertJsonPath('message', 'Permission API tidak diizinkan.');
        $this->assertStringNotContainsString($patient->name, $response->getContent());
        $this->assertStringNotContainsString($patient->phone, $response->getContent());

        $branchUser = $this->branchUser(Branch::factory()->create());
        $tokenWithoutAbility = $this->tokenFor($branchUser, ['docs.view']);

        $this->withToken($tokenWithoutAbility)
            ->getJson('/api/v1/patients/'.$patient->id)
            ->assertForbidden()
            ->assertJsonPath('message', 'Ability API tidak diizinkan.');
    }

    public function test_api_lists_only_accessible_branch_and_rejects_foreign_ids_and_filters(): void
    {
        $branchA = Branch::factory()->create(['name' => 'Cabang API A']);
        $branchB = Branch::factory()->create(['name' => 'Cabang API B']);
        $actor = $this->branchUser($branchA);
        $token = $this->tokenFor($actor, ['patients.view', 'sales.view', 'stocks.view']);
        $patientA = Patient::factory()->create(['name' => 'Pasien Cabang A']);
        $patientB = Patient::factory()->create(['name' => 'Pasien Cabang B']);
        $saleA = Sale::factory()->create(['branch_id' => $branchA->id, 'patient_id' => $patientA->id]);
        $saleB = Sale::factory()->create(['branch_id' => $branchB->id, 'patient_id' => $patientB->id]);
        $stockA = MedicineStock::factory()->create(['branch_id' => $branchA->id]);
        $stockB = MedicineStock::factory()->create(['branch_id' => $branchB->id]);

        $this->withToken($token)
            ->getJson('/api/v1/sales')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $saleA->id);

        $this->withToken($token)
            ->getJson('/api/v1/stocks')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $stockA->id);

        $this->withToken($token)
            ->getJson('/api/v1/patients')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $patientA->id);

        $this->withToken($token)->getJson('/api/v1/patients/'.$patientB->id)->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/sales/'.$saleB->id)->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/stocks/'.$stockB->id)->assertForbidden();
        $this->withToken($token)
            ->getJson('/api/v1/sales?filter[branch_id]='.$branchB->id)
            ->assertForbidden();
    }

    public function test_api_login_lifecycle_is_finite_audited_and_blocks_forced_password_change(): void
    {
        $blocked = User::factory()->create([
            'email' => 'forced@example.test',
            'password' => 'secret-password',
            'force_password_change' => true,
        ]);

        $this->withHeader('User-Agent', 'ERP Security Test')
            ->postJson('/api/v1/auth/login', [
                'email' => $blocked->email,
                'password' => 'secret-password',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('api_tokens', ['user_id' => $blocked->id]);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $blocked->id,
            'status' => 'failed',
            'failure_reason' => 'Password wajib diubah.',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $blocked->id,
            'event' => 'auth.api_login_failed',
        ]);

        $active = User::factory()->create([
            'email' => 'api.lifecycle@example.test',
            'password' => 'secret-password',
            'force_password_change' => false,
        ]);
        $login = $this->withHeader('User-Agent', 'ERP Security Test')
            ->postJson('/api/v1/auth/login', [
                'email' => $active->email,
                'password' => 'secret-password',
                'device_name' => 'Security Device',
            ])
            ->assertOk();

        $plainToken = $login->json('data.access_token');
        $token = ApiToken::query()->where('user_id', $active->id)->firstOrFail();
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isFuture());
        $this->assertNotContains('*', $token->abilities);
        $this->assertDatabaseHas('login_histories', ['user_id' => $active->id, 'status' => 'success']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $active->id, 'event' => 'auth.api_login']);

        $this->withHeader('User-Agent', 'ERP Security Test')
            ->withToken($plainToken)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertNotNull($token->refresh()->revoked_at);
        $this->assertDatabaseHas('login_histories', ['user_id' => $active->id, 'status' => 'api_logout']);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $active->id, 'event' => 'auth.api_logout']);

        AuditLog::query()->where('module', 'auth')->get()->each(function (AuditLog $log): void {
            $this->assertStringNotContainsString('aptk_', json_encode($log->after, JSON_THROW_ON_ERROR));
            $this->assertStringNotContainsString('token_hash', json_encode($log->after, JSON_THROW_ON_ERROR));
        });
    }

    public function test_expired_revoked_non_expiring_and_wildcard_tokens_are_rejected(): void
    {
        $user = User::factory()->create(['force_password_change' => false]);
        $tokens = [
            $this->tokenFor($user, ['docs.view'], ['expires_at' => now()->subMinute()]),
            $this->tokenFor($user, ['docs.view'], ['expires_at' => null]),
            $this->tokenFor($user, ['docs.view', '*']),
            $this->tokenFor($user, ['docs.view'], ['revoked_at' => now()]),
        ];

        foreach ($tokens as $token) {
            $this->withToken($token)
                ->getJson('/api/v1/docs')
                ->assertUnauthorized()
                ->assertJsonPath('message', 'Token API tidak valid atau sudah kedaluwarsa.');
        }
    }

    public function test_direct_service_mutations_cannot_create_cross_branch_side_effects(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $counts = [Sale::count(), StockMovement::count(), FinancialRecord::count()];

        $this->assertAuthorizationDenied(
            fn () => app(SaleService::class)->create(['branch_id' => $branchB->id], $actor)
        );
        $this->assertAuthorizationDenied(fn () => app(InventoryEngine::class)->increase([
            'branch_id' => $branchB->id,
            'quantity' => 1,
        ], StockMovementType::AdjustmentIn, $actor));

        $this->assertSame($counts, [Sale::count(), StockMovement::count(), FinancialRecord::count()]);
    }

    public function test_direct_master_service_mutations_require_permission(): void
    {
        Storage::fake('local');
        $actor = User::factory()->create();
        $spreadsheet = UploadedFile::fake()->create(
            'template.xlsx',
            10,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $this->assertAuthorizationDenied(fn () => app(MedicineService::class)->create([], $actor));
        $this->assertAuthorizationDenied(fn () => app(MedicineSupportService::class)->create('categories', [], $actor));
        $this->assertAuthorizationDenied(fn () => app(SupplierService::class)->create([], $actor));
        $this->assertAuthorizationDenied(fn () => app(ProcurementLetterService::class)->create([], $actor));
        $this->assertAuthorizationDenied(fn () => app(DocumentSignatureService::class)->create([], null, $actor));
        $this->assertAuthorizationDenied(fn () => app(DocumentTemplateService::class)->upload([], $spreadsheet, $actor));
        $this->assertAuthorizationDenied(fn () => app(SystemSettingService::class)->update([], $actor));
        $this->assertAuthorizationDenied(fn () => app(DatabaseBackupService::class)->create($actor));

        $this->assertSame(0, AuditLog::query()->where('user_id', $actor->id)->count());
    }

    public function test_approval_policies_and_child_queries_enforce_branch_ownership(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $foreignSale = Sale::factory()->create(['branch_id' => $branchB->id]);
        $foreignStock = MedicineStock::factory()->create(['branch_id' => $branchB->id]);
        $foreignCash = CashSession::factory()->create(['branch_id' => $branchB->id]);
        $approval = ApprovalRequest::query()->create([
            'requested_by' => $actor->id,
            'module' => 'inventory',
            'action' => 'stock-adjustment',
            'status' => 'pending',
            'payload' => ['branch_id' => $branchB->id],
            'reason' => 'Foreign branch approval.',
        ]);
        $saleA = Sale::factory()->create(['branch_id' => $branchA->id]);
        $itemA = SaleItem::factory()->create(['sale_id' => $saleA->id]);
        SaleItem::factory()->create(['sale_id' => $foreignSale->id]);

        $this->assertFalse($actor->can('view', $foreignSale));
        $this->assertFalse($actor->can('view', $foreignStock));
        $this->assertFalse($actor->can('view', $foreignCash));

        $this->actingAs($actor)->withSession(['auth_last_activity' => now()->timestamp]);
        $this->getJson(route('approvals.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('recordsTotal', 0);
        $this->getJson(route('approvals.show', $approval))->assertForbidden();

        $this->assertSame([$itemA->id], SaleItem::query()->pluck('id')->all());
    }

    public function test_branch_admin_cannot_escalate_user_or_role_privileges(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $localTarget = $this->branchUser($branchA, 'purchasing');
        $foreignTarget = $this->branchUser($branchB, 'purchasing');
        $superAdminRole = Role::query()->where('name', 'super-admin')->firstOrFail();

        $this->assertAuthorizationDenied(fn () => app(UserService::class)->update($localTarget, [
            'name' => $localTarget->name,
            'email' => $localTarget->email,
            'status' => UserStatus::Active->value,
            'force_password_change' => false,
            'role_ids' => [$superAdminRole->id],
            'branch_ids' => [$branchA->id],
            'primary_branch_id' => $branchA->id,
        ], $actor));

        $this->assertAuthorizationDenied(fn () => app(UserService::class)->update($foreignTarget, [
            'name' => $foreignTarget->name,
            'email' => $foreignTarget->email,
            'status' => UserStatus::Active->value,
            'role_ids' => [$foreignTarget->roles->firstOrFail()->id],
            'branch_ids' => [$branchB->id],
        ], $actor));

        $this->assertAuthorizationDenied(fn () => app(RoleService::class)->create([
            'name' => 'privilege-escalation',
            'display_name' => 'Privilege Escalation',
            'permission_ids' => [],
        ], $actor));

        $this->assertFalse($localTarget->fresh()->roles()->where('roles.id', $superAdminRole->id)->exists());
        $this->assertDatabaseMissing('roles', ['name' => 'privilege-escalation']);
    }

    public function test_audit_and_derived_records_follow_their_parent_branch(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $auditActor = User::factory()->create();
        $patientA = Patient::factory()->create();
        $patientB = Patient::factory()->create();
        $saleA = Sale::factory()->create(['branch_id' => $branchA->id, 'patient_id' => $patientA->id]);
        $saleB = Sale::factory()->create(['branch_id' => $branchB->id, 'patient_id' => $patientB->id]);
        $examinationA = MedicalExamination::factory()->create(['branch_id' => $branchA->id, 'patient_id' => $patientA->id]);
        $examinationB = MedicalExamination::factory()->create(['branch_id' => $branchB->id, 'patient_id' => $patientB->id]);

        foreach ([$saleA, $saleB] as $sale) {
            AuditLog::query()->create([
                'user_id' => $auditActor->id,
                'event' => 'security.branch.audit',
                'module' => 'sales',
                'auditable_type' => Sale::class,
                'auditable_id' => $sale->id,
                'action' => 'viewed',
                'after' => ['sale_number' => $sale->sale_number],
                'created_at' => now(),
            ]);
        }

        foreach ([[$patientA, $examinationA], [$patientB, $examinationB]] as [$patient, $examination]) {
            MedicalRecordAudit::query()->create([
                'patient_id' => $patient->id,
                'actor_id' => $auditActor->id,
                'medical_examination_id' => $examination->id,
                'action' => 'security.branch.audit',
                'created_at' => now(),
            ]);
        }

        $loyaltyA = LoyaltyPointTransaction::query()->create([
            'patient_id' => $patientA->id,
            'sale_id' => $saleA->id,
            'created_by' => $auditActor->id,
            'type' => LoyaltyPointTransactionType::Earn,
            'points' => 10,
            'balance_before' => 0,
            'balance_after' => 10,
            'occurred_at' => now(),
        ]);
        LoyaltyPointTransaction::query()->create([
            'patient_id' => $patientB->id,
            'sale_id' => $saleB->id,
            'created_by' => $auditActor->id,
            'type' => LoyaltyPointTransactionType::Earn,
            'points' => 20,
            'balance_before' => 0,
            'balance_after' => 20,
            'occurred_at' => now(),
        ]);

        $this->actingAs($actor);

        $this->assertSame([$saleA->id], AuditLog::query()->pluck('auditable_id')->all());
        $this->assertSame([$examinationA->id], MedicalRecordAudit::query()->pluck('medical_examination_id')->all());
        $this->assertSame([$loyaltyA->id], LoyaltyPointTransaction::query()->pluck('id')->all());
    }

    public function test_clinical_professional_records_and_api_follow_branch_ownership(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $doctorA = Doctor::factory()->create(['name' => 'Dokter Cabang A']);
        $doctorB = Doctor::factory()->create(['name' => 'Dokter Cabang B']);
        $doctorA->schedules()->create([
            'branch_id' => $branchA->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);
        $doctorB->schedules()->create([
            'branch_id' => $branchB->id,
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);
        $pharmacistUserA = $this->branchUser($branchA, 'apoteker');
        $pharmacistUserB = $this->branchUser($branchB, 'apoteker');
        $pharmacistA = Pharmacist::factory()->create(['user_id' => $pharmacistUserA->id]);
        $pharmacistB = Pharmacist::factory()->create(['user_id' => $pharmacistUserB->id]);
        $historyA = PharmacistSipHistory::factory()->create(['pharmacist_id' => $pharmacistA->id]);
        PharmacistSipHistory::factory()->create(['pharmacist_id' => $pharmacistB->id]);
        $token = $this->tokenFor($actor, ['doctors.view']);

        $this->withToken($token)
            ->getJson('/api/v1/doctors')
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $doctorA->id);
        $this->withToken($token)->getJson('/api/v1/doctors/'.$doctorB->id)->assertForbidden();

        $this->actingAs($actor);
        $this->assertSame([$doctorA->id], Doctor::query()->pluck('id')->all());
        $this->assertSame([$pharmacistA->id], Pharmacist::query()->pluck('id')->all());
        $this->assertSame([$historyA->id], PharmacistSipHistory::query()->pluck('id')->all());
        $this->assertFalse($actor->can('view', $doctorB));
        $this->assertFalse($actor->can('view', $pharmacistB));
        $this->assertAuthorizationDenied(fn () => app(DoctorService::class)->delete($doctorB, $actor));
        $this->assertAuthorizationDenied(fn () => app(PharmacistService::class)->delete($pharmacistB, $actor));
    }

    public function test_sensitive_legacy_attachments_are_relocated_to_private_storage(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $paths = [
            'medical-records/1/lab.pdf',
            'purchase-receipts/GR-001/delivery.pdf',
            'supplier-returns/RET-001/proof.pdf',
            'customer-return-inspections/RET-002/photo.jpg',
        ];

        foreach ($paths as $path) {
            Storage::disk('public')->put($path, 'classified-content');
        }

        $this->artisan('security:private-attachments')->assertExitCode(0);

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
            Storage::disk('local')->assertExists($path);
        }
    }

    public function test_cross_branch_attachment_idor_returns_forbidden(): void
    {
        Storage::fake('local');
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        $actor = $this->branchUser($branchA);
        $medicalPath = 'medical-records/foreign/lab.pdf';
        $receiptPath = 'purchase-receipts/foreign/delivery.pdf';
        $returnPath = 'supplier-returns/foreign/proof.pdf';
        $medical = MedicalRecordAttachment::factory()->create([
            'branch_id' => $branchB->id,
            'file_path' => $medicalPath,
            'file_name' => 'lab.pdf',
        ]);
        $purchase = PurchaseOrder::factory()->create(['branch_id' => $branchB->id]);
        $receipt = GoodsReceipt::query()->create([
            'purchase_order_id' => $purchase->id,
            'branch_id' => $branchB->id,
            'supplier_id' => $purchase->supplier_id,
            'receipt_number' => 'GR-SEC-FOREIGN',
            'receipt_date' => now()->toDateString(),
            'attachments' => [[
                'path' => $receiptPath,
                'original_name' => 'delivery.pdf',
            ]],
        ]);
        $return = ReturnOrder::factory()->create([
            'branch_id' => $branchB->id,
            'attachments' => [[
                'path' => $returnPath,
                'original_name' => 'proof.pdf',
            ]],
        ]);

        foreach ([$medicalPath, $receiptPath, $returnPath] as $path) {
            Storage::disk('local')->put($path, 'classified-content');
        }

        $this->actingAs($actor)->withSession(['auth_last_activity' => now()->timestamp]);
        $this->get(route('medical-records.attachments.download', $medical->id))->assertForbidden();
        $this->get(route('purchases.receipts.attachments.download', [$purchase->id, $receipt->id, 0]))->assertForbidden();
        $this->get(route('returns.attachments.download', [$return->id, 'general', 0]))->assertForbidden();
    }

    public function test_branchless_user_defaults_to_no_branch_data_while_super_admin_retains_visibility(): void
    {
        $branchA = Branch::factory()->create();
        $branchB = Branch::factory()->create();
        Sale::factory()->create(['branch_id' => $branchA->id]);
        Sale::factory()->create(['branch_id' => $branchB->id]);
        $branchless = $this->branchUser(null);

        $this->actingAs($branchless);
        $this->assertSame(0, Sale::query()->count());

        $superAdmin = User::factory()->create();
        $superAdmin->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $superAdmin->load('roles.permissions');
        $this->actingAs($superAdmin);
        $this->assertSame(2, Sale::query()->count());
    }

    private function branchUser(?Branch $branch, string $role = 'admin-cabang'): User
    {
        $user = User::factory()->create(['force_password_change' => false]);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        if ($branch instanceof Branch) {
            $user->branches()->attach($branch->id, [
                'is_primary' => true,
                'status' => BranchStatus::Active->value,
            ]);
        }

        return $user->load(['roles.permissions', 'branches']);
    }

    /** @param list<string> $abilities @param array<string, mixed> $overrides */
    private function tokenFor(User $user, array $abilities, array $overrides = []): string
    {
        $plainToken = 'security_'.Str::random(48);

        ApiToken::query()->create(array_replace([
            'user_id' => $user->id,
            'name' => 'ERP Security Test',
            'token_hash' => hash('sha256', $plainToken),
            'abilities' => $abilities,
            'expires_at' => now()->addDay(),
        ], $overrides));

        return $plainToken;
    }

    private function assertAuthorizationDenied(callable $callback): void
    {
        try {
            $callback();
            $this->fail('AuthorizationException was not thrown.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }
}
