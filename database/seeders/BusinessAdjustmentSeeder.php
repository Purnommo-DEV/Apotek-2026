<?php

namespace Database\Seeders;

use App\Models\ApprovalMatrix;
use App\Models\CustomerType;
use App\Models\ReturnReason;
use App\Models\Role;
use App\Services\System\SystemSettingService;
use Illuminate\Database\Seeder;

class BusinessAdjustmentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(bool $includeBusinessData = true): void
    {
        app(SystemSettingService::class)->seedDefaults();
        $this->approvalMatrices();

        if (! $includeBusinessData) {
            return;
        }

        $this->customerTypes();
        $this->returnReasons();
    }

    private function customerTypes(): void
    {
        $settings = app(SystemSettingService::class)->values();
        $healthWorkerDiscount = (float) ($settings['health_worker_default_discount_percent'] ?? 5);

        $types = [
            ['code' => 'UMUM', 'name' => 'Umum', 'default_discount_percent' => 0, 'is_default' => true],
            ['code' => 'MEMBER', 'name' => 'Member', 'default_discount_percent' => 3, 'is_default' => false],
            ['code' => 'NAKES', 'name' => 'Tenaga Kesehatan', 'default_discount_percent' => $healthWorkerDiscount, 'is_default' => false],
            ['code' => 'KLINIK', 'name' => 'Klinik', 'default_discount_percent' => 7.5, 'is_default' => false],
            ['code' => 'RESELLER', 'name' => 'Reseller', 'default_discount_percent' => 10, 'is_default' => false],
        ];

        foreach ($types as $type) {
            $customerType = CustomerType::withTrashed()->updateOrCreate([
                'code' => $type['code'],
            ], [
                'name' => $type['name'],
                'default_discount_percent' => $type['default_discount_percent'],
                'is_default' => $type['is_default'],
                'is_active' => true,
                'notes' => 'Customer type standar untuk pricing engine.',
            ]);

            if ($customerType->trashed()) {
                $customerType->restore();
            }
        }
    }

    private function approvalMatrices(): void
    {
        $supervisorRoleId = Role::query()->where('name', 'supervisor')->value('id');
        $pharmacistRoleId = Role::query()->where('name', 'apoteker')->value('id');
        $ownerRoleId = Role::query()->where('name', 'owner')->value('id');

        $matrices = [
            ['stock-minus', 'Stock Minus', 'inventory', 'stock-minus', $supervisorRoleId, 'stocks.approve'],
            ['price-change', 'Perubahan Harga', 'pricing', 'price-change', $ownerRoleId, 'medicines.approve'],
            ['large-discount', 'Diskon Besar', 'sales', 'large-discount', $supervisorRoleId, 'sales.approve'],
            ['void-sale', 'Void Transaksi', 'sales', 'void', $supervisorRoleId, 'sales.approve'],
            ['purchase-return', 'Retur Pembelian', 'returns', 'purchase-return', $supervisorRoleId, 'returns.approve'],
            ['purchase-request', 'Permintaan Pembelian', 'procurement', 'purchase-request', $supervisorRoleId, 'purchase-requests.approve'],
            ['customer-return-pharmacist', 'Customer Return Approval Apoteker', 'returns', 'customer-return-pharmacist', $pharmacistRoleId, null],
            ['customer-return-owner', 'Customer Return Approval Owner', 'returns', 'customer-return-owner', $ownerRoleId, null],
            ['exchange', 'Exchange Transaksi', 'sales', 'exchange', $supervisorRoleId, 'sales.approve'],
            ['prescription-product-sale', 'Penjualan Produk Wajib Resep', 'sales', 'prescription-product', $supervisorRoleId, 'sales.approve'],
            ['stock-adjustment', 'Stock Adjustment', 'inventory', 'stock-adjustment', $supervisorRoleId, 'stocks.approve'],
            ['delete-data', 'Hapus Data', 'master', 'delete', $ownerRoleId, null],
        ];

        foreach ($matrices as [$code, $name, $module, $action, $roleId, $permission]) {
            ApprovalMatrix::query()->updateOrCreate([
                'code' => $code,
            ], [
                'name' => $name,
                'module' => $module,
                'action' => $action,
                'role_id' => $roleId,
                'permission_name' => $permission,
                'method' => 'user_session',
                'is_active' => true,
                'notes' => 'Approval matrix default business adjustment.',
            ]);
        }
    }

    private function returnReasons(): void
    {
        $reasons = [
            [
                'code' => 'wrong_quantity',
                'name' => 'Salah Qty / Over Delivery',
                'description' => 'Barang dikirim melebihi atau tidak sesuai jumlah Purchase Order.',
                'sort_order' => 40,
            ],
        ];

        foreach ($reasons as $reason) {
            $returnReason = ReturnReason::withTrashed()->updateOrCreate([
                'code' => $reason['code'],
            ], [
                'name' => $reason['name'],
                'description' => $reason['description'],
                'is_active' => true,
                'sort_order' => $reason['sort_order'],
            ]);

            if ($returnReason->trashed()) {
                $returnReason->restore();
            }
        }
    }
}
