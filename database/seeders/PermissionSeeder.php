<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $modules = [
            'dashboard' => 'Dashboard',
            'roles' => 'Role',
            'permissions' => 'Permission',
            'branches' => 'Cabang',
            'users' => 'User',
            'doctors' => 'Dokter',
            'pharmacists' => 'Apoteker',
            'suppliers' => 'Supplier',
            'procurement-letters' => 'Procurement Letter',
            'return-reasons' => 'Alasan Retur',
            'medicines' => 'Obat',
            'stocks' => 'Stok',
            'warehouses' => 'Gudang',
            'warehouse-transfers' => 'Transfer Gudang',
            'purchases' => 'Pembelian',
            'purchase-requests' => 'Permintaan Pembelian',
            'supplier-invoices' => 'Invoice Supplier',
            'supplier-payments' => 'Pembayaran Supplier',
            'supplier-debts' => 'Hutang Supplier',
            'credit-notes' => 'Credit Note Supplier',
            'documents' => 'Document Registry',
            'sales' => 'Penjualan',
            'patient-receivables' => 'Piutang Pasien',
            'cash' => 'Kas',
            'financial-records' => 'Pencatatan Keuangan',
            'shifts' => 'Shift',
            'queues' => 'Antrian',
            'examinations' => 'Pemeriksaan',
            'medical-records' => 'Rekam Medis',
            'attendance' => 'Absensi',
            'audit-trails' => 'Audit Trail',
            'analytics' => 'Analitik',
            'import-export' => 'Import Export',
            'returns' => 'Retur',
            'memberships' => 'Membership',
            'loyalty-points' => 'Loyalty Point',
            'promotions' => 'Promo',
            'patients' => 'Pasien',
            'prescriptions' => 'Resep',
            'reports' => 'Laporan',
            'settings' => 'Pengaturan',
        ];

        $actions = [
            'view' => 'Lihat',
            'create' => 'Tambah',
            'edit' => 'Edit',
            'delete' => 'Hapus',
            'approve' => 'Approve',
            'export' => 'Export',
            'import' => 'Import',
            'report' => 'Report',
        ];

        foreach ($modules as $module => $moduleLabel) {
            foreach ($actions as $action => $actionLabel) {
                $permission = Permission::withTrashed()->firstOrNew([
                    'name' => "{$module}.{$action}",
                ]);

                $permission->fill([
                    'module' => $module,
                    'action' => $action,
                    'display_name' => "{$moduleLabel} - {$actionLabel}",
                    'description' => "Akses {$actionLabel} untuk modul {$moduleLabel}.",
                    'is_system' => true,
                ])->save();

                if ($permission->trashed()) {
                    $permission->restore();
                }
            }
        }
    }
}
