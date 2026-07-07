<?php

namespace Database\Seeders;

use App\Enums\PurchaseStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Foundation\TaxEngine;
use Illuminate\Database\Seeder;

class PurchaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branch = Branch::query()->where('code', 'PST-001')->first();
        $supplier = Supplier::query()->first();
        $medicine = Medicine::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $supplier === null || $medicine === null) {
            return;
        }

        $purchase = PurchaseOrder::withTrashed()->firstOrNew([
            'purchase_number' => 'PO-000001',
        ]);

        $quantity = 5;
        $unitPrice = 10000;
        $subtotal = $quantity * $unitPrice;
        $tax = app(TaxEngine::class)->purchaseLine($medicine, $supplier, $subtotal);

        $purchase->fill([
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'created_by' => $user?->id,
            'received_by' => null,
            'purchase_date' => now()->toDateString(),
            'received_at' => null,
            'subtotal' => $subtotal,
            'discount_total' => 0,
            'tax_total' => $tax['tax_amount'],
            'grand_total' => $tax['line_total'],
            'status' => PurchaseStatus::Draft,
            'notes' => 'Draft pembelian seed awal.',
        ])->save();

        if ($purchase->trashed()) {
            $purchase->restore();
        }

        $purchase->items()->delete();
        $purchase->items()->create([
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-PO-001',
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => $quantity,
            'received_quantity' => 0,
            'unit_price' => $unitPrice,
            'discount_percent' => 0,
            'discount_amount' => 0,
            'tax_base' => $tax['tax_base'],
            'tax_percent' => $tax['tax_percent'],
            'tax_mode' => $tax['tax_mode'],
            'tax_amount' => $tax['tax_amount'],
            'line_total' => $tax['line_total'],
            'notes' => 'Item pembelian seed.',
        ]);
    }
}
