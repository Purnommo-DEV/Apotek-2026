<?php

namespace App\Support;

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineGroup;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

final class ProductGenericSupport
{
    public const DEFAULT_BATCH_NUMBER = 'NO-BATCH';

    public const DEFAULT_EXPIRY_DATE = '2099-12-31';

    public const DEFAULT_GROUP_CODE = 'PRODUCT-GENERAL';

    public const DEFAULT_DOSAGE_FORM_CODE = 'N/A';

    public static function isMedicineType(mixed $productType): bool
    {
        if ($productType instanceof ProductType) {
            return $productType === ProductType::Medicine;
        }

        return (string) ($productType ?: ProductType::Medicine->value) === ProductType::Medicine->value;
    }

    public static function isMedicineProduct(Medicine $medicine): bool
    {
        return self::isMedicineType($medicine->product_type);
    }

    public static function usesBatch(Medicine $medicine): bool
    {
        return (bool) ($medicine->uses_batch ?? true);
    }

    public static function usesExpiry(Medicine $medicine): bool
    {
        return (bool) ($medicine->uses_expiry ?? true);
    }

    public static function defaultGroupId(): int
    {
        $group = MedicineGroup::query()
            ->withTrashed()
            ->firstOrNew(['code' => self::DEFAULT_GROUP_CODE]);

        if ($group->exists && $group->trashed()) {
            $group->restore();
        }

        $group->fill([
            'name' => 'Produk Umum',
            'requires_prescription' => false,
            'description' => 'Fallback internal untuk produk non-obat agar schema lama tetap kompatibel.',
            'status' => MedicineStatus::Active,
        ])->save();

        return (int) $group->id;
    }

    public static function defaultDosageFormId(): int
    {
        $dosageForm = DosageForm::query()
            ->withTrashed()
            ->firstOrNew(['code' => self::DEFAULT_DOSAGE_FORM_CODE]);

        if ($dosageForm->exists && $dosageForm->trashed()) {
            $dosageForm->restore();
        }

        $dosageForm->fill([
            'name' => 'Tidak Berlaku',
            'description' => 'Fallback internal untuk produk non-obat.',
            'status' => MedicineStatus::Active,
        ])->save();

        return (int) $dosageForm->id;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, mixed>
     */
    public static function normalizeInventoryRows(array $rows, string $medicineKey = 'medicine_id'): array
    {
        $medicines = self::medicinesForRows($rows, $medicineKey);

        return collect($rows)
            ->map(function (mixed $row) use ($medicines, $medicineKey): mixed {
                if (! is_array($row)) {
                    return $row;
                }

                $row['batch_number'] = self::cleanBatch($row['batch_number'] ?? null);
                $medicine = self::medicineFromRow($medicines, $row, $medicineKey);

                if ($medicine instanceof Medicine) {
                    $row = self::applyInventoryDefaults($row, $medicine);
                }

                return $row;
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalizeInventoryPayload(array $data, string $medicineKey = 'medicine_id'): array
    {
        $data['batch_number'] = self::cleanBatch($data['batch_number'] ?? null);

        if (! filled($data[$medicineKey] ?? null)) {
            return $data;
        }

        $medicine = Medicine::query()->find((int) $data[$medicineKey]);

        return $medicine instanceof Medicine ? self::applyInventoryDefaults($data, $medicine) : $data;
    }

    /**
     * @param  array<int, mixed>  $rows
     */
    public static function addInventoryRowErrors(Validator $validator, array $rows, string $fieldPrefix = 'items', string $medicineKey = 'medicine_id'): void
    {
        $medicines = self::medicinesForRows($rows, $medicineKey);

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $medicine = self::medicineFromRow($medicines, $row, $medicineKey);

            if (! $medicine instanceof Medicine) {
                continue;
            }

            self::addInventoryErrors($validator, $row, "{$fieldPrefix}.{$index}", $medicine);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function addInventoryPayloadErrors(Validator $validator, array $data, string $medicineKey = 'medicine_id'): void
    {
        if (! filled($data[$medicineKey] ?? null)) {
            return;
        }

        $medicine = Medicine::query()->find((int) $data[$medicineKey]);

        if ($medicine instanceof Medicine) {
            self::addInventoryErrors($validator, $data, '', $medicine);
        }
    }

    public static function cleanBatch(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return str($value)->upper()->replace(' ', '-')->toString();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function applyInventoryDefaults(array $data, Medicine $medicine): array
    {
        if (! self::usesBatch($medicine) && blank($data['batch_number'] ?? null)) {
            $data['batch_number'] = self::DEFAULT_BATCH_NUMBER;
        }

        if (! self::usesExpiry($medicine) && blank($data['expired_at'] ?? null)) {
            $data['expired_at'] = self::DEFAULT_EXPIRY_DATE;
        }

        return $data;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return Collection<int, Medicine>
     */
    private static function medicinesForRows(array $rows, string $medicineKey): Collection
    {
        $ids = collect($rows)
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row[$medicineKey] ?? null))
            ->pluck($medicineKey)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        return Medicine::query()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, Medicine>  $medicines
     * @param  array<string, mixed>  $row
     */
    private static function medicineFromRow(Collection $medicines, array $row, string $medicineKey): ?Medicine
    {
        if (! filled($row[$medicineKey] ?? null)) {
            return null;
        }

        $medicine = $medicines->get((int) $row[$medicineKey]);

        return $medicine instanceof Medicine ? $medicine : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function addInventoryErrors(Validator $validator, array $data, string $prefix, Medicine $medicine): void
    {
        $field = fn (string $name): string => $prefix === '' ? $name : "{$prefix}.{$name}";

        if (self::usesBatch($medicine) && blank($data['batch_number'] ?? null)) {
            $validator->errors()->add($field('batch_number'), 'Batch wajib diisi untuk produk yang menggunakan batch.');
        }

        if (self::usesExpiry($medicine) && blank($data['expired_at'] ?? null)) {
            $validator->errors()->add($field('expired_at'), 'Tanggal expired wajib diisi untuk produk yang menggunakan expired.');
        }
    }
}
