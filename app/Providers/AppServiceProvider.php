<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Policies\BranchPolicy;
use App\Policies\CashSessionPolicy;
use App\Policies\DoctorPolicy;
use App\Policies\MedicinePolicy;
use App\Policies\MedicineStockPolicy;
use App\Policies\PatientPolicy;
use App\Policies\PermissionPolicy;
use App\Policies\PharmacistPolicy;
use App\Policies\PrescriptionPolicy;
use App\Policies\PurchaseOrderPolicy;
use App\Policies\RolePolicy;
use App\Policies\SalePolicy;
use App\Policies\ShiftPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\SystemSettingPolicy;
use App\Policies\UserPolicy;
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
        Gate::policy(Doctor::class, DoctorPolicy::class);
        Gate::policy(Pharmacist::class, PharmacistPolicy::class);
        Gate::policy(Supplier::class, SupplierPolicy::class);
        Gate::policy(Medicine::class, MedicinePolicy::class);
        Gate::policy(Shift::class, ShiftPolicy::class);
        Gate::policy(CashSession::class, CashSessionPolicy::class);
        Gate::policy(MedicineStock::class, MedicineStockPolicy::class);
        Gate::policy(Patient::class, PatientPolicy::class);
        Gate::policy(PurchaseOrder::class, PurchaseOrderPolicy::class);
        Gate::policy(Prescription::class, PrescriptionPolicy::class);
        Gate::policy(Sale::class, SalePolicy::class);

        Gate::define('permission', function (User $user, string $permission): bool {
            return $user->hasPermission($permission);
        });
    }
}
