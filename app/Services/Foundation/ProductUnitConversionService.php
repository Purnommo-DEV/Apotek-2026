<?php

namespace App\Services\Foundation;

use App\Enums\MedicineStatus;
use App\Models\Medicine;
use App\Models\MedicineUnitConversion;
use Illuminate\Validation\ValidationException;

class ProductUnitConversionService
{
    /**
     * @param  array<int, array<string, mixed>>  $conversions
     */
    public function sync(Medicine $medicine, array $conversions = []): void
    {
        $baseUnitId = $medicine->base_unit_id ?? $medicine->medicine_unit_id;

        if ($baseUnitId === null) {
            return;
        }

        $activeUnitIds = [(int) $baseUnitId];
        $purchaseUnitId = (int) ($medicine->purchase_unit_id ?? $baseUnitId);
        $sellingUnitId = (int) ($medicine->selling_unit_id ?? $baseUnitId);

        MedicineUnitConversion::query()->updateOrCreate([
            'medicine_id' => $medicine->id,
            'unit_id' => $baseUnitId,
        ], [
            'base_unit_id' => $baseUnitId,
            'conversion_factor' => 1,
            'is_base' => true,
            'is_purchase_unit' => $purchaseUnitId === (int) $baseUnitId,
            'is_selling_unit' => $sellingUnitId === (int) $baseUnitId,
            'status' => MedicineStatus::Active,
        ]);

        foreach ($conversions as $conversion) {
            if (($conversion['unit_id'] ?? null) === null) {
                continue;
            }

            $unitId = (int) $conversion['unit_id'];

            if ($unitId === (int) $baseUnitId) {
                continue;
            }

            $factor = round((float) ($conversion['conversion_factor'] ?? 1), 6);

            if ($factor <= 0) {
                throw ValidationException::withMessages([
                    'unit_conversions' => 'Faktor konversi satuan harus lebih besar dari 0.',
                ]);
            }

            $activeUnitIds[] = $unitId;
            $status = $unitId === $purchaseUnitId || $unitId === $sellingUnitId
                ? MedicineStatus::Active
                : ($conversion['status'] ?? MedicineStatus::Active);

            MedicineUnitConversion::query()->updateOrCreate([
                'medicine_id' => $medicine->id,
                'unit_id' => $unitId,
            ], [
                'base_unit_id' => $baseUnitId,
                'conversion_factor' => $factor,
                'is_base' => $unitId === (int) $baseUnitId,
                'is_purchase_unit' => $unitId === $purchaseUnitId,
                'is_selling_unit' => $unitId === $sellingUnitId,
                'status' => $status,
                'notes' => $conversion['notes'] ?? null,
            ]);
        }

        MedicineUnitConversion::query()
            ->where('medicine_id', $medicine->id)
            ->whereNotIn('unit_id', array_values(array_unique($activeUnitIds)))
            ->update([
                'is_base' => false,
                'is_purchase_unit' => false,
                'is_selling_unit' => false,
                'status' => MedicineStatus::Inactive->value,
            ]);
    }

    /**
     * @return array{unit_id: int|null, conversion_factor: float, base_quantity: float}
     */
    public function toBase(Medicine $medicine, mixed $quantity, mixed $unitId = null, string $context = 'sale'): array
    {
        $quantity = round((float) $quantity, 2);
        $unitId = $this->effectiveUnitId($medicine, $unitId, $context);
        $factor = $this->factor($medicine, $unitId);

        return [
            'unit_id' => $unitId,
            'conversion_factor' => $factor,
            'base_quantity' => round($quantity * $factor, 2),
        ];
    }

    public function factor(Medicine $medicine, ?int $unitId): float
    {
        $unitId ??= $medicine->base_unit_id ?? $medicine->medicine_unit_id;
        $baseUnitId = $medicine->base_unit_id ?? $medicine->medicine_unit_id;

        if ($unitId === null || $baseUnitId === null || (int) $unitId === (int) $baseUnitId) {
            return 1.0;
        }

        $conversion = MedicineUnitConversion::query()
            ->where('medicine_id', $medicine->id)
            ->where('unit_id', $unitId)
            ->where('status', MedicineStatus::Active->value)
            ->first();

        if ($conversion === null) {
            throw ValidationException::withMessages([
                'unit_id' => "Konversi satuan untuk {$medicine->name} belum diatur.",
            ]);
        }

        return round((float) $conversion->conversion_factor, 6);
    }

    private function effectiveUnitId(Medicine $medicine, mixed $unitId, string $context): ?int
    {
        if ($unitId !== null && $unitId !== '') {
            return (int) $unitId;
        }

        $default = match ($context) {
            'purchase' => $medicine->purchase_unit_id,
            'sale' => $medicine->selling_unit_id,
            default => $medicine->base_unit_id,
        };

        return $default ?? $medicine->base_unit_id ?? $medicine->medicine_unit_id;
    }
}
