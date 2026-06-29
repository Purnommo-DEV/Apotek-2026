<?php

namespace Database\Seeders;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;

class StockSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branch = Branch::query()->where('code', 'PST-001')->first();
        $medicine = Medicine::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $medicine === null) {
            return;
        }

        $stock = MedicineStock::query()->updateOrCreate([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-SEED-001',
            'expired_at' => now()->addYear()->toDateString(),
        ], [
            'received_at' => now()->subMonth()->toDateString(),
            'quantity' => 100,
        ]);

        StockMovement::query()->updateOrCreate([
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Initial,
            'reference_number' => 'SEED-STOCK',
        ], [
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'created_by' => $user?->id,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => 0,
            'quantity_change' => 100,
            'quantity_after' => 100,
            'movement_at' => now(),
            'notes' => 'Saldo awal stok seed.',
        ]);
    }
}
