<?php

namespace App\Services\Master;

use App\Enums\ProductType;
use App\Models\DocumentNumberSetting;
use App\Models\Medicine;
use App\Models\ProcurementLetter;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcurementLetterService
{
    /**
     * @return Builder<ProcurementLetter>
     */
    public function query(?string $active = null, ?string $category = null): Builder
    {
        return ProcurementLetter::query()
            ->with('productTypes')
            ->withCount('purchases')
            ->when($active === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($active === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($category !== null && $category !== '', fn (Builder $query) => $query->where('letter_category', 'like', "%{$category}%"))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): ProcurementLetter
    {
        $this->authorizePermission($actor, 'procurement-letters.create');

        return DB::transaction(function () use ($data): ProcurementLetter {
            $letter = ProcurementLetter::query()->create($this->attributes($data));
            $this->syncProductTypes($letter, $data['product_types'], $data['default_product_types'] ?? []);
            $this->syncDocumentNumberSetting($letter->refresh());

            return $letter->load('productTypes');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ProcurementLetter $letter, array $data, User $actor): ProcurementLetter
    {
        $this->authorizePermission($actor, 'procurement-letters.edit');

        return DB::transaction(function () use ($letter, $data): ProcurementLetter {
            $letter->fill($this->attributes($data, $letter))->save();
            $this->syncProductTypes($letter, $data['product_types'], $data['default_product_types'] ?? []);
            $this->syncDocumentNumberSetting($letter->refresh());

            return $letter->load('productTypes');
        });
    }

    public function delete(ProcurementLetter $letter, User $actor): void
    {
        $this->authorizePermission($actor, 'procurement-letters.delete');

        if ($letter->purchases()->exists()) {
            throw ValidationException::withMessages([
                'procurement_letter' => 'Procurement Letter sudah digunakan pada pembelian dan tidak dapat dihapus.',
            ]);
        }

        $letter->delete();
    }

    /**
     * @return Collection<int, ProcurementLetter>
     */
    public function activeOptions(): Collection
    {
        return ProcurementLetter::query()
            ->with('productTypes')
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    public function defaultMap(): array
    {
        return $this->activeOptions()
            ->flatMap(fn (ProcurementLetter $letter): array => $letter->productTypes
                ->filter(fn ($row): bool => (bool) $row->is_default)
                ->mapWithKeys(fn ($row): array => [$row->product_type => $letter->id])
                ->all())
            ->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function resolveForPurchase(mixed $selectedLetterId, array $items): ProcurementLetter
    {
        $productTypes = $this->productTypesForItems($items);

        if ($selectedLetterId !== null && $selectedLetterId !== '') {
            $letter = ProcurementLetter::query()
                ->with('productTypes')
                ->where('is_active', true)
                ->findOrFail((int) $selectedLetterId);

            $this->ensureSupportsProductTypes($letter, $productTypes);

            return $letter;
        }

        $letter = $this->defaultForProductTypes($productTypes)
            ?? $this->activeOptions()->first();

        if (! $letter instanceof ProcurementLetter) {
            throw ValidationException::withMessages([
                'procurement_letter_id' => 'Procurement Letter aktif belum tersedia.',
            ]);
        }

        return $letter->loadMissing('productTypes');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?ProcurementLetter $letter = null): array
    {
        $code = $this->normalizeCode($data['code']);

        return [
            'code' => $code,
            'name' => $data['name'],
            'letter_category' => $this->normalizeCategory($data['letter_category']),
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'template_document' => $data['template_document'] ?? null,
            'document_number_type' => $letter?->document_number_type ?: $this->documentNumberType($code),
            'number_prefix' => $this->normalizeCode($data['number_prefix']),
            'number_format' => $data['number_format'] ?? '{prefix}-{date}-{number}',
            'number_reset_period' => $data['number_reset_period'] ?? 'daily',
            'number_length' => (int) ($data['number_length'] ?? 6),
            'include_date' => str_contains((string) ($data['number_format'] ?? ''), '{date}'),
            'date_format' => $data['date_format'] ?? 'Ymd',
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<int, string>  $productTypes
     * @param  array<int, string>  $defaultProductTypes
     */
    private function syncProductTypes(ProcurementLetter $letter, array $productTypes, array $defaultProductTypes): void
    {
        $productTypes = collect($productTypes)
            ->map(fn (mixed $type): string => (string) $type)
            ->unique()
            ->values()
            ->all();
        $defaultProductTypes = collect($defaultProductTypes)
            ->map(fn (mixed $type): string => (string) $type)
            ->intersect($productTypes)
            ->unique()
            ->values()
            ->all();

        if ($defaultProductTypes !== []) {
            $letter->productTypes()
                ->whereIn('product_type', $defaultProductTypes)
                ->update(['is_default' => false]);

            DB::table('procurement_letter_product_types')
                ->whereIn('product_type', $defaultProductTypes)
                ->update(['is_default' => false, 'updated_at' => now()]);
        }

        $letter->productTypes()
            ->whereNotIn('product_type', $productTypes)
            ->delete();

        foreach ($productTypes as $type) {
            $letter->productTypes()->updateOrCreate([
                'product_type' => $type,
            ], [
                'is_default' => in_array($type, $defaultProductTypes, true),
            ]);
        }
    }

    private function syncDocumentNumberSetting(ProcurementLetter $letter): void
    {
        DocumentNumberSetting::query()->updateOrCreate([
            'type' => $letter->document_number_type,
        ], [
            'label' => $letter->name,
            'prefix' => $letter->number_prefix,
            'separator' => '-',
            'number_length' => $letter->number_length,
            'reset_period' => $letter->number_reset_period,
            'include_date' => $letter->include_date,
            'date_format' => $letter->date_format,
            'auto_generate' => true,
            'notes' => 'Konfigurasi dari Master Procurement Letter '.$letter->code.'.',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, string>
     */
    private function productTypesForItems(array $items): array
    {
        $medicineIds = collect($items)
            ->pluck('medicine_id')
            ->filter()
            ->unique()
            ->values();

        if ($medicineIds->isEmpty()) {
            return [];
        }

        return Medicine::query()
            ->whereIn('id', $medicineIds)
            ->get(['id', 'product_type'])
            ->map(fn (Medicine $medicine): string => $medicine->product_type instanceof ProductType
                ? $medicine->product_type->value
                : (string) $medicine->product_type)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $productTypes
     */
    private function defaultForProductTypes(array $productTypes): ?ProcurementLetter
    {
        if ($productTypes === []) {
            return ProcurementLetter::query()
                ->with('productTypes')
                ->where('is_active', true)
                ->whereHas('productTypes', fn (Builder $query) => $query->where('is_default', true))
                ->orderBy('id')
                ->first();
        }

        $letters = ProcurementLetter::query()
            ->with('productTypes')
            ->where('is_active', true)
            ->whereHas('productTypes', fn (Builder $query) => $query
                ->whereIn('product_type', $productTypes)
                ->where('is_default', true))
            ->orderBy('id')
            ->get();

        return $letters->first(fn (ProcurementLetter $letter): bool => $this->supportsAll($letter, $productTypes))
            ?? $letters->first();
    }

    /**
     * @param  array<int, string>  $productTypes
     */
    private function ensureSupportsProductTypes(ProcurementLetter $letter, array $productTypes): void
    {
        if ($productTypes === [] || $this->supportsAll($letter, $productTypes)) {
            return;
        }

        throw ValidationException::withMessages([
            'procurement_letter_id' => 'Procurement Letter tidak mendukung kategori produk pada pembelian ini.',
        ]);
    }

    /**
     * @param  array<int, string>  $productTypes
     */
    private function supportsAll(ProcurementLetter $letter, array $productTypes): bool
    {
        return collect($productTypes)->every(fn (string $type): bool => $letter->supportsProductType($type));
    }

    private function normalizeCode(mixed $value): string
    {
        return Str::of((string) $value)
            ->trim()
            ->upper()
            ->replaceMatches('/\s+/', '-')
            ->toString();
    }

    private function normalizeCategory(mixed $value): string
    {
        return Str::of((string) $value)
            ->trim()
            ->lower()
            ->replaceMatches('/\s+/', '-')
            ->toString();
    }

    private function documentNumberType(string $code): string
    {
        return 'purchase-letter-'.Str::slug(Str::lower($code));
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola procurement letter.');
        }
    }
}
