<?php

namespace App\Services\Master;

use App\Enums\CashSessionStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\CashSession;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    /**
     * @return Builder<Sale>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $paymentMethod = null): Builder
    {
        return Sale::query()
            ->with([
                'branch:id,code,name',
                'patient:id,patient_number,name,phone',
                'prescription:id,prescription_number',
                'cashSession:id,cash_date,status',
                'cashier:id,name,email',
                'voider:id,name,email',
            ])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($paymentMethod !== null && $paymentMethod !== '', fn (Builder $query) => $query->where('payment_method', $paymentMethod))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Sale
    {
        return DB::transaction(function () use ($data, $actor): Sale {
            $branchId = (int) $data['branch_id'];
            $cashSession = $this->cashSession($data['cash_session_id'] ?? null, $branchId);
            $prescription = $this->prescription($data['prescription_id'] ?? null, $branchId, $data['patient_id'] ?? null);
            $patientId = $data['patient_id'] ?? $prescription?->patient_id;

            $sale = Sale::query()->create([
                'branch_id' => $branchId,
                'patient_id' => $patientId,
                'prescription_id' => $prescription?->id,
                'cash_session_id' => $cashSession?->id,
                'cashier_id' => $actor->id,
                'sale_number' => $data['sale_number'],
                'sale_date' => $data['sale_date'],
                'payment_method' => $data['payment_method'],
                'subtotal' => 0,
                'discount_total' => 0,
                'tax_total' => 0,
                'grand_total' => 0,
                'paid_amount' => $data['paid_amount'],
                'change_amount' => 0,
                'status' => SaleStatus::Paid,
                'notes' => $data['notes'] ?? null,
            ]);

            $totals = $this->createItems($sale, $branchId, $data['items'], $actor);
            $paidAmount = round((float) $data['paid_amount'], 2);

            if ($paidAmount < $totals['grand_total']) {
                throw ValidationException::withMessages([
                    'paid_amount' => 'Nominal bayar tidak boleh lebih kecil dari total penjualan.',
                ]);
            }

            $sale->fill([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'paid_amount' => $paidAmount,
                'change_amount' => round($paidAmount - $totals['grand_total'], 2),
            ])->save();

            $this->increaseExpectedCash($cashSession, SalePaymentMethod::from($data['payment_method']), $totals['grand_total']);

            return $sale->load(['branch', 'patient', 'prescription', 'cashSession', 'cashier', 'voider', 'items.medicine.unit', 'items.stock']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function void(Sale $sale, array $data, User $actor): Sale
    {
        if (! $sale->isPaid()) {
            throw ValidationException::withMessages([
                'void_notes' => 'Hanya penjualan lunas yang bisa dibatalkan.',
            ]);
        }

        return DB::transaction(function () use ($sale, $data, $actor): Sale {
            $sale = Sale::query()
                ->with(['items'])
                ->lockForUpdate()
                ->findOrFail($sale->id);

            if (! $sale->isPaid()) {
                throw ValidationException::withMessages([
                    'void_notes' => 'Hanya penjualan lunas yang bisa dibatalkan.',
                ]);
            }

            foreach ($sale->items as $item) {
                if ($item->medicine_stock_id === null) {
                    continue;
                }

                $stock = MedicineStock::query()
                    ->lockForUpdate()
                    ->findOrFail($item->medicine_stock_id);

                $before = (float) $stock->quantity;
                $change = (float) $item->quantity;
                $after = $before + $change;

                $stock->fill(['quantity' => $after])->save();
                $this->recordMovement($stock, StockMovementType::SaleVoid, $before, $change, $after, $actor, $sale->sale_number, $data['void_notes'] ?? null);
            }

            $cashSession = $sale->cash_session_id
                ? CashSession::query()->lockForUpdate()->find($sale->cash_session_id)
                : null;

            $this->decreaseExpectedCash($cashSession, $sale->payment_method, (float) $sale->grand_total);

            $sale->fill([
                'status' => SaleStatus::Voided,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_notes' => $data['void_notes'] ?? null,
            ])->save();

            return $sale->load(['branch', 'patient', 'prescription', 'cashSession', 'cashier', 'voider', 'items.medicine.unit', 'items.stock']);
        });
    }

    private function cashSession(mixed $cashSessionId, int $branchId): ?CashSession
    {
        if ($cashSessionId === null || $cashSessionId === '') {
            return null;
        }

        $cashSession = CashSession::query()
            ->lockForUpdate()
            ->findOrFail($cashSessionId);

        if ((int) $cashSession->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'cash_session_id' => 'Kas aktif harus berada di cabang yang sama dengan penjualan.',
            ]);
        }

        if ($cashSession->status !== CashSessionStatus::Open) {
            throw ValidationException::withMessages([
                'cash_session_id' => 'Kas harus dalam status aktif untuk mencatat penjualan.',
            ]);
        }

        return $cashSession;
    }

    private function prescription(mixed $prescriptionId, int $branchId, mixed $patientId): ?Prescription
    {
        if ($prescriptionId === null || $prescriptionId === '') {
            return null;
        }

        $prescription = Prescription::query()
            ->with('items')
            ->findOrFail($prescriptionId);

        if ($prescription->status !== PrescriptionStatus::Verified) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Penjualan berbasis resep hanya bisa memakai resep yang sudah diverifikasi.',
            ]);
        }

        if ((int) $prescription->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'prescription_id' => 'Cabang penjualan harus sama dengan cabang resep.',
            ]);
        }

        if ($patientId !== null && $patientId !== '' && (int) $prescription->patient_id !== (int) $patientId) {
            throw ValidationException::withMessages([
                'patient_id' => 'Pasien penjualan harus sama dengan pasien resep.',
            ]);
        }

        return $prescription;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array{subtotal: float, discount_total: float, tax_total: float, grand_total: float}
     */
    private function createItems(Sale $sale, int $branchId, array $items, User $actor): array
    {
        $totals = [
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'grand_total' => 0.0,
        ];

        foreach ($items as $index => $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $requestedQuantity = round((float) $item['quantity'], 2);
            $remaining = $requestedQuantity;
            $unitPrice = round((float) ($item['unit_price'] ?? $medicine->selling_price), 2);
            $discountPercent = round((float) ($item['discount_percent'] ?? 0), 2);
            $taxPercent = round((float) ($item['tax_percent'] ?? $medicine->tax_percent), 2);

            $stocks = MedicineStock::query()
                ->where('branch_id', $branchId)
                ->where('medicine_id', $medicine->id)
                ->where('quantity', '>', 0)
                ->whereDate('expired_at', '>=', now()->toDateString())
                ->orderBy('expired_at')
                ->orderByRaw('received_at is null')
                ->orderBy('received_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($stocks as $stock) {
                if ($remaining <= 0) {
                    break;
                }

                $available = (float) $stock->quantity;
                $taken = min($available, $remaining);
                $before = $available;
                $after = round($before - $taken, 2);

                $stock->fill(['quantity' => $after])->save();

                $line = $this->lineTotals($taken, $unitPrice, $discountPercent, $taxPercent);
                $sale->items()->create([
                    'medicine_id' => $medicine->id,
                    'medicine_stock_id' => $stock->id,
                    'prescription_item_id' => $item['prescription_item_id'] ?? null,
                    'batch_number' => $stock->batch_number,
                    'expired_at' => $stock->expired_at,
                    'quantity' => $taken,
                    'unit_price' => $unitPrice,
                    'discount_percent' => $discountPercent,
                    'discount_amount' => $line['discount_amount'],
                    'tax_percent' => $taxPercent,
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'notes' => $item['notes'] ?? null,
                ]);

                $this->recordMovement($stock, StockMovementType::Sale, $before, -$taken, $after, $actor, $sale->sale_number, $item['notes'] ?? null);

                $totals['subtotal'] += $line['subtotal'];
                $totals['discount_total'] += $line['discount_amount'];
                $totals['tax_total'] += $line['tax_amount'];
                $totals['grand_total'] += $line['line_total'];

                $remaining = round($remaining - $taken, 2);
            }

            if ($remaining > 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => "Stok {$medicine->name} tidak mencukupi. Sisa kebutuhan {$remaining}.",
                ]);
            }
        }

        return [
            'subtotal' => round($totals['subtotal'], 2),
            'discount_total' => round($totals['discount_total'], 2),
            'tax_total' => round($totals['tax_total'], 2),
            'grand_total' => round($totals['grand_total'], 2),
        ];
    }

    /**
     * @return array{subtotal: float, discount_amount: float, tax_amount: float, line_total: float}
     */
    private function lineTotals(float $quantity, float $unitPrice, float $discountPercent, float $taxPercent): array
    {
        $subtotal = round($quantity * $unitPrice, 2);
        $discountAmount = round($subtotal * $discountPercent / 100, 2);
        $taxBase = max($subtotal - $discountAmount, 0);
        $taxAmount = round($taxBase * $taxPercent / 100, 2);

        return [
            'subtotal' => $subtotal,
            'discount_amount' => $discountAmount,
            'tax_amount' => $taxAmount,
            'line_total' => round($taxBase + $taxAmount, 2),
        ];
    }

    private function recordMovement(
        MedicineStock $stock,
        StockMovementType $movementType,
        float $before,
        float $change,
        float $after,
        User $actor,
        ?string $referenceNumber = null,
        ?string $notes = null
    ): StockMovement {
        return StockMovement::query()->create([
            'branch_id' => $stock->branch_id,
            'medicine_id' => $stock->medicine_id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => $movementType,
            'reference_number' => $referenceNumber,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => $before,
            'quantity_change' => $change,
            'quantity_after' => $after,
            'movement_at' => now(),
            'notes' => $notes,
        ]);
    }

    private function increaseExpectedCash(?CashSession $cashSession, SalePaymentMethod $paymentMethod, float $amount): void
    {
        if ($cashSession === null || ! in_array($paymentMethod, [SalePaymentMethod::Cash, SalePaymentMethod::Mixed], true)) {
            return;
        }

        $cashSession->fill([
            'expected_cash' => round((float) $cashSession->expected_cash + $amount, 2),
        ])->save();
    }

    private function decreaseExpectedCash(?CashSession $cashSession, SalePaymentMethod $paymentMethod, float $amount): void
    {
        if ($cashSession === null || $cashSession->status !== CashSessionStatus::Open || ! in_array($paymentMethod, [SalePaymentMethod::Cash, SalePaymentMethod::Mixed], true)) {
            return;
        }

        $cashSession->fill([
            'expected_cash' => max(round((float) $cashSession->expected_cash - $amount, 2), 0),
        ])->save();
    }
}
