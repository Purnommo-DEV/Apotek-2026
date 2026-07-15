<?php

namespace App\Services\Master;

use App\Enums\ProductType;
use App\Models\Medicine;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Support\ProductGenericSupport;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

class MedicineService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly PricingEngine $pricingEngine
    ) {}

    /**
     * @return Builder<Medicine>
     */
    public function query(?string $status = null, ?string $categoryId = null, ?string $groupId = null): Builder
    {
        return Medicine::query()
            ->with([
                'category:id,name',
                'group:id,name,requires_prescription',
                'dosageForm:id,name',
                'unit:id,name,symbol',
                'baseUnit:id,name,symbol',
                'purchaseUnit:id,name,symbol',
                'sellingUnit:id,name,symbol',
                'manufacturer:id,name',
            ])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($categoryId !== null && $categoryId !== '', fn (Builder $query) => $query->where('medicine_category_id', $categoryId))
            ->when($groupId !== null && $groupId !== '', fn (Builder $query) => $query->where('medicine_group_id', $groupId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Medicine
    {
        $this->authorizePermission($actor, 'medicines.create');
        $medicine = Medicine::query()->create($this->medicineAttributes($data));
        $this->unitConversionService->sync($medicine, $data['unit_conversions'] ?? []);
        $this->pricingEngine->syncSellingPriceFromCostReference($medicine->refresh());

        return $medicine->load(['category', 'group', 'dosageForm', 'unit', 'baseUnit', 'purchaseUnit', 'sellingUnit', 'manufacturer', 'unitConversions.unit']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Medicine $medicine, array $data, User $actor): Medicine
    {
        $this->authorizePermission($actor, 'medicines.edit');
        $medicine->fill($this->medicineAttributes($data, $medicine))->save();
        $this->unitConversionService->sync($medicine->refresh(), $data['unit_conversions'] ?? []);
        $this->pricingEngine->syncSellingPriceFromCostReference($medicine->refresh());

        return $medicine->load(['category', 'group', 'dosageForm', 'unit', 'baseUnit', 'purchaseUnit', 'sellingUnit', 'manufacturer', 'unitConversions.unit']);
    }

    public function delete(Medicine $medicine, User $actor): void
    {
        $this->authorizePermission($actor, 'medicines.delete');
        $medicine->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function medicineAttributes(array $data, ?Medicine $medicine = null): array
    {
        $code = $this->codeGenerator->resolve('product', $data['code'] ?? null, 'medicines', 'code', $medicine?->id);
        $internalBarcode = $this->codeGenerator->barcode(
            'product',
            $data['internal_barcode'] ?? ($data['barcode'] ?? null),
            'medicines',
            'internal_barcode',
            $medicine?->id
        );
        $productType = $data['product_type'] ?? $medicine?->product_type?->value ?? ProductType::Medicine->value;
        $isMedicine = ProductGenericSupport::isMedicineType($productType);
        $medicineGroupId = $isMedicine
            ? $data['medicine_group_id']
            : (filled($data['medicine_group_id'] ?? null) ? $data['medicine_group_id'] : ProductGenericSupport::defaultGroupId());
        $dosageFormId = $isMedicine
            ? $data['dosage_form_id']
            : (filled($data['dosage_form_id'] ?? null) ? $data['dosage_form_id'] : ProductGenericSupport::defaultDosageFormId());

        return [
            'code' => $code,
            'barcode' => $data['barcode'] ?? $internalBarcode,
            'internal_barcode' => $internalBarcode,
            'manufacturer_barcode' => $data['manufacturer_barcode'] ?? null,
            'product_type' => $productType,
            'name' => $data['name'],
            'generic_name' => $isMedicine ? ($data['generic_name'] ?? null) : null,
            'brand' => $data['brand'] ?? null,
            'sub_category' => $data['sub_category'] ?? null,
            'classification' => $data['classification'] ?? 'produk_lainnya',
            'photo_path' => $data['photo_path'] ?? null,
            'description' => $data['description'] ?? null,
            'medicine_category_id' => $data['medicine_category_id'],
            'medicine_group_id' => $medicineGroupId,
            'dosage_form_id' => $dosageFormId,
            'medicine_unit_id' => $data['medicine_unit_id'],
            'base_unit_id' => $data['base_unit_id'] ?? $data['medicine_unit_id'],
            'purchase_unit_id' => $data['purchase_unit_id'] ?? $data['medicine_unit_id'],
            'selling_unit_id' => $data['selling_unit_id'] ?? $data['medicine_unit_id'],
            'allow_fraction_sale' => $data['allow_fraction_sale'] ?? true,
            'medicine_manufacturer_id' => $data['medicine_manufacturer_id'] ?? null,
            'purchase_price' => $medicine?->purchase_price ?? 0,
            'manual_cost_reference' => $data['manual_cost_reference'] ?? null,
            'manual_cost_reference_notes' => $data['manual_cost_reference_notes'] ?? null,
            'selling_price' => $data['selling_price'],
            'margin_percent' => $data['margin_percent'],
            'margin_mode' => $data['margin_mode'] ?? $medicine?->margin_mode ?? 'override',
            'tax_percent' => 0,
            'tax_class' => $data['tax_class'] ?? $medicine?->tax_class?->value ?? 'taxable',
            'rack' => $data['rack'] ?? null,
            'minimum_stock' => $data['minimum_stock'],
            'maximum_stock' => $data['maximum_stock'] ?? null,
            'uses_batch' => $data['uses_batch'] ?? true,
            'uses_expiry' => $data['uses_expiry'] ?? true,
            'requires_prescription' => $isMedicine ? ($data['requires_prescription'] ?? false) : false,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola obat.');
        }
    }
}
