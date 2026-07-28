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

        $regulatoryPermissions = [
            'regulatory.view' => ['view', 'Lihat Regulatory Package dan Document'],
            'regulatory.resolve' => ['resolve', 'Jalankan Regulatory Resolution'],
            'regulatory.generate' => ['generate', 'Buat Regulatory Draft'],
            'regulatory.issue' => ['issue', 'Terbitkan Regulatory Document'],
            'regulatory.download' => ['download', 'Unduh Regulatory Artifact'],
            'regulatory.print' => ['print', 'Cetak Regulatory Document'],
            'regulatory.reprint' => ['reprint', 'Cetak Ulang Regulatory Document'],
            'regulatory.regenerate' => ['regenerate', 'Render Ulang Regulatory Artifact'],
            'regulatory.archive' => ['archive', 'Arsipkan Regulatory Document'],
            'regulatory.supersede' => ['supersede', 'Gantikan Regulatory Document'],
            'regulatory.cancel' => ['cancel', 'Batalkan Regulatory Document'],
            'regulatory.sign' => ['sign', 'Tandatangani Regulatory Document'],
            'regulatory.rules.manage' => ['rules.manage', 'Kelola Regulatory Rule'],
            'regulatory.templates.manage' => ['templates.manage', 'Kelola Regulatory Template'],
            'regulatory.audit.view' => ['audit.view', 'Lihat Regulatory Audit dan Evidence'],
        ];

        foreach ($regulatoryPermissions as $name => [$action, $label]) {
            $permission = Permission::withTrashed()->firstOrNew(['name' => $name]);
            $permission->fill([
                'module' => 'regulatory',
                'action' => $action,
                'display_name' => $label,
                'description' => $label.'.',
                'is_system' => true,
            ])->save();

            if ($permission->trashed()) {
                $permission->restore();
            }
        }
    }
}
