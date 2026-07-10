<?php

namespace App\Providers;

use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\DocumentRegistry;
use App\Models\DocumentSignature;
use App\Models\DocumentTemplate;
use App\Models\Doctor;
use App\Models\LoyaltyPointTransaction;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\PatientQueue;
use App\Models\PatientReceivable;
use App\Models\Permission;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\ProcurementLetter;
use App\Models\Promotion;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use App\Models\WarehouseTransfer;
use App\Policies\AttendanceRecordPolicy;
use App\Policies\AttendanceRequestPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\BranchPolicy;
use App\Policies\CashSessionPolicy;
use App\Policies\CreditNotePolicy;
use App\Policies\DocumentRegistryPolicy;
use App\Policies\DocumentSignaturePolicy;
use App\Policies\DocumentTemplatePolicy;
use App\Policies\DoctorPolicy;
use App\Policies\LoyaltyPointTransactionPolicy;
use App\Policies\MedicalExaminationPolicy;
use App\Policies\MedicalRecordAttachmentPolicy;
use App\Policies\MedicinePolicy;
use App\Policies\MedicineStockPolicy;
use App\Policies\MembershipLevelPolicy;
use App\Policies\PatientMembershipPolicy;
use App\Policies\PatientPolicy;
use App\Policies\PatientQueuePolicy;
use App\Policies\PatientReceivablePolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PharmacistPolicy;
use App\Policies\PrescriptionPolicy;
use App\Policies\ProcurementLetterPolicy;
use App\Policies\PromotionPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\ReturnOrderPolicy;
use App\Policies\ReturnReasonPolicy;
use App\Policies\RolePolicy;
use App\Policies\SalePolicy;
use App\Policies\ShiftPolicy;
use App\Policies\SupplierDebtPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\SystemSettingPolicy;
use App\Policies\UserPolicy;
use App\Policies\WarehouseMappingPolicy;
use App\Policies\WarehousePolicy;
use App\Policies\WarehouseTransferPolicy;
use App\Services\Master\AuditTrailService;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Permission::class, PermissionPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(SystemSetting::class, SystemSettingPolicy::class);
        Gate::policy(SupplierDebt::class, SupplierDebtPolicy::class);
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(LoyaltyPointTransaction::class, LoyaltyPointTransactionPolicy::class);
        Gate::policy(Pharmacist::class, PharmacistPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Medicine::class, MedicinePolicy::class);
        Gate::policy(MembershipLevel::class, MembershipLevelPolicy::class);
        Gate::policy(PatientMembership::class, PatientMembershipPolicy::class);
        Gate::policy(MedicalExamination::class, MedicalExaminationPolicy::class);
        Gate::policy(MedicalRecordAttachment::class, MedicalRecordAttachmentPolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(CashSession::class, CashSessionPolicy::class);
        Gate::policy(CreditNote::class, CreditNotePolicy::class);
        Gate::policy(DocumentRegistry::class, DocumentRegistryPolicy::class);
        Gate::policy(DocumentSignature::class, DocumentSignaturePolicy::class);
        Gate::policy(DocumentTemplate::class, DocumentTemplatePolicy::class);
        Gate::policy(MedicineStock::class, MedicineStockPolicy::class);
        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(PatientQueue::class, PatientQueuePolicy::class);
        Gate::policy(PatientReceivable::class, PatientReceivablePolicy::class);
        Gate::policy(ProcurementLetter::class, ProcurementLetterPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(Prescription::class, PrescriptionPolicy::class);
        Gate::policy(Promotion::class, PromotionPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);
        Gate::policy(ReturnOrder::class, ReturnOrderPolicy::class);
        Gate::policy(ReturnReason::class, ReturnReasonPolicy::class);
        Gate::policy(AttendanceRecord::class, AttendanceRecordPolicy::class);
        Gate::policy(AttendanceRequest::class, AttendanceRequestPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(WarehouseMapping::class, WarehouseMappingPolicy::class);
        Gate::policy(WarehouseTransfer::class, WarehouseTransferPolicy::class);

        Gate::define('permission', function (User $user, string $permission): bool {
            return $user->hasPermission($permission);
        });

        Event::listen(Login::class, function (Login $event): void {
            app(AuditTrailService::class)->record(
                'auth.login',
                'login',
                (int) $event->user->id,
                'auth',
                null,
                null,
                ['email' => $event->user->email],
                'User login.'
            );
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user === null) {
                return;
            }

            app(AuditTrailService::class)->record(
                'auth.logout',
                'logout',
                (int) $event->user->id,
                'auth',
                null,
                null,
                ['email' => $event->user->email],
                'User logout.'
            );
        });

        Event::listen('eloquent.created: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });

        Event::listen('eloquent.updated: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });

        Event::listen('eloquent.deleted: *', function (string $eventName, array $data): void {
            if (($data[0] ?? null) instanceof Model) {
                app(AuditTrailService::class)->recordModelEvent($eventName, $data[0]);
            }
        });
    }
}
