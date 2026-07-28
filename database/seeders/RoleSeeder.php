<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = [
            'super-admin' => ['Super Admin', 'Akses penuh seluruh sistem.'],
            'admin-pusat' => ['Admin Pusat', 'Mengelola data pusat dan lintas cabang.'],
            'admin-cabang' => ['Admin Cabang', 'Mengelola operasional cabang.'],
            'dokter' => ['Dokter', 'Mengelola layanan klinik dan resep.'],
            'apoteker' => ['Apoteker', 'Mengelola farmasi dan verifikasi resep.'],
            'kasir' => ['Kasir', 'Mengelola penjualan dan kas harian.'],
            'purchasing' => ['Purchasing', 'Mengelola proses operasional procurement tanpa akses konfigurasi dan keuangan.'],
            'supervisor' => ['Supervisor', 'Mengawasi operasional dan approval.'],
            'owner' => ['Owner', 'Melihat laporan dan performa bisnis.'],
        ];

        foreach ($roles as $name => [$displayName, $description]) {
            $role = Role::withTrashed()->firstOrNew(['name' => $name]);

            $role->fill([
                'display_name' => $displayName,
                'description' => $description,
                'is_system' => true,
            ])->save();

            if ($role->trashed()) {
                $role->restore();
            }
        }

        $permissions = Permission::query()->get();

        $this->syncPermissions('super-admin', $permissions);
        $this->syncPermissions('owner', $this->permissionsForActions($permissions, ['view', 'report', 'export'])
            ->merge($permissions->filter(fn (Permission $permission): bool => in_array($permission->name, [
                'returns.approve',
                'regulatory.view',
                'regulatory.audit.view',
            ], true))));
        $this->syncPermissions('admin-pusat', $permissions->reject(
            fn (Permission $permission): bool => in_array($permission->name, ['roles.delete', 'permissions.delete'], true)
        ));
        $this->syncPermissions('admin-cabang', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->module, [
                'dashboard',
                'users',
                'doctors',
                'pharmacists',
                'suppliers',
                'procurement-letters',
                'return-reasons',
                'medicines',
                'stocks',
                'warehouses',
                'warehouse-transfers',
                'purchases',
                'purchase-requests',
                'supplier-invoices',
                'supplier-payments',
                'supplier-debts',
                'credit-notes',
                'documents',
                'sales',
                'patient-receivables',
                'cash',
                'financial-records',
                'shifts',
                'queues',
                'examinations',
                'medical-records',
                'attendance',
                'analytics',
                'import-export',
                'returns',
                'memberships',
                'loyalty-points',
                'promotions',
                'patients',
                'prescriptions',
                'reports',
                'regulatory',
            ], true)
            && ! in_array($permission->name, [
                'regulatory.issue',
                'regulatory.archive',
                'regulatory.supersede',
                'regulatory.cancel',
                'regulatory.sign',
                'regulatory.rules.manage',
                'regulatory.templates.manage',
            ], true)
        ));
        $this->syncPermissions('purchasing', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'suppliers.view',
                'procurement-letters.view',
                'return-reasons.view',
                'medicines.view',
                'stocks.view',
                'warehouses.view',
                'purchase-requests.view',
                'purchase-requests.create',
                'purchase-requests.edit',
                'purchase-requests.delete',
                'purchase-requests.export',
                'purchases.view',
                'purchases.create',
                'purchases.edit',
                'purchases.delete',
                'purchases.export',
                'supplier-invoices.view',
                'supplier-invoices.create',
                'supplier-invoices.edit',
                'supplier-invoices.delete',
                'supplier-invoices.export',
                'returns.view',
                'returns.create',
                'returns.edit',
                'returns.delete',
                'returns.export',
                'regulatory.view',
                'regulatory.resolve',
                'regulatory.generate',
                'regulatory.download',
                'regulatory.print',
            ], true)
        ));
        $this->syncPermissions('dokter', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'patients.view',
                'patients.create',
                'patients.edit',
                'memberships.view',
                'loyalty-points.view',
                'promotions.view',
                'queues.view',
                'queues.edit',
                'examinations.view',
                'examinations.create',
                'examinations.edit',
                'medical-records.view',
                'medical-records.create',
                'medical-records.edit',
                'attendance.view',
                'attendance.create',
                'prescriptions.view',
                'prescriptions.create',
                'prescriptions.edit',
            ], true)
        ));
        $this->syncPermissions('apoteker', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'medicines.view',
                'stocks.view',
                'returns.view',
                'returns.approve',
                'medical-records.view',
                'attendance.view',
                'attendance.create',
                'prescriptions.view',
                'prescriptions.edit',
                'prescriptions.approve',
                'regulatory.view',
                'regulatory.resolve',
                'regulatory.generate',
                'regulatory.issue',
                'regulatory.download',
                'regulatory.print',
                'regulatory.reprint',
                'regulatory.sign',
                'regulatory.audit.view',
            ], true)
        ));
        $this->syncPermissions('kasir', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'sales.view',
                'sales.create',
                'prescriptions.view',
                'queues.view',
                'cash.view',
                'cash.create',
                'cash.edit',
                'shifts.view',
            ], true)
        ));
        $this->syncPermissions('supervisor', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->action, ['view', 'approve', 'report', 'export'], true)
                || in_array($permission->name, [
                    'regulatory.resolve',
                    'regulatory.download',
                    'regulatory.audit.view',
                ], true)
        ));
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     */
    private function syncPermissions(string $roleName, Collection $permissions): void
    {
        Role::query()
            ->where('name', $roleName)
            ->firstOrFail()
            ->permissions()
            ->sync($permissions->pluck('id')->all());
    }

    /**
     * @param  Collection<int, Permission>  $permissions
     * @return Collection<int, Permission>
     */
    private function permissionsForActions(Collection $permissions, array $actions): Collection
    {
        return $permissions->filter(fn (Permission $permission): bool => in_array($permission->action, $actions, true));
    }
}
