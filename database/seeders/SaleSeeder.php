<?php

namespace Database\Seeders;

use App\Enums\SalePaymentMethod;
use App\Models\Branch;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Sale;
use App\Models\User;
use App\Services\Master\SaleService;
use Illuminate\Database\Seeder;

class SaleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (Sale::query()->where('sale_number', 'SL-000001')->exists()) {
            return;
        }

        $branch = Branch::query()->where('code', 'PST-001')->first();
        $stock = MedicineStock::query()
            ->where('quantity', '>', 0)
            ->whereDate('expired_at', '>=', now()->toDateString())
            ->first();
        $patient = Patient::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $stock === null || $user === null) {
            return;
        }

        app(SaleService::class)->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient?->id,
            'prescription_id' => null,
            'cash_session_id' => null,
            'sale_number' => 'SL-000001',
            'sale_date' => now()->format('Y-m-d H:i:s'),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 15000,
            'notes' => 'Penjualan seed awal.',
            'items' => [
                [
                    'medicine_id' => $stock->medicine_id,
                    'quantity' => 1,
                    'unit_price' => 12500,
                    'discount_percent' => 0,
                    'tax_percent' => 0,
                    'notes' => 'Item penjualan seed.',
                ],
            ],
        ], $user);
    }
}
