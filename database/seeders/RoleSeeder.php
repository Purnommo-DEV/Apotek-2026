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
        $this->syncPermissions('owner', $this->permissionsForActions($permissions, ['view', 'report', 'export']));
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
                'medicines',
                'stocks',
                'purchases',
                'sales',
                'cash',
                'shifts',
                'queues',
                'examinations',
                'medical-records',
                'attendance',
                'analytics',
                'import-export',
                'returns',
                'patients',
                'prescriptions',
                'reports',
            ], true)
        ));
        $this->syncPermissions('dokter', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'patients.view',
                'patients.create',
                'patients.edit',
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
                'medical-records.view',
                'attendance.view',
                'attendance.create',
                'prescriptions.view',
                'prescriptions.edit',
                'prescriptions.approve',
            ], true)
        ));
        $this->syncPermissions('kasir', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->name, [
                'dashboard.view',
                'sales.view',
                'sales.create',
                'returns.view',
                'returns.create',
                'cash.view',
                'cash.create',
                'cash.edit',
                'shifts.view',
                'attendance.view',
                'attendance.create',
            ], true)
        ));
        $this->syncPermissions('supervisor', $permissions->filter(
            fn (Permission $permission): bool => in_array($permission->action, ['view', 'approve', 'report', 'export'], true)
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
