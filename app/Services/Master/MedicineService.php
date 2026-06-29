<?php

namespace App\Services\Master;

use App\Models\Medicine;
use Illuminate\Database\Eloquent\Builder;

class MedicineService
{
    /**
     * @return Builder<Medicine>
     */
    public function query(?string $status = null, ?string $categoryId = null, ?string $groupId = null): Builder
    {
        return Medicine::query()
            ->with(['category:id,name', 'group:id,name,requires_prescription', 'dosageForm:id,name', 'unit:id,name,symbol', 'manufacturer:id,name'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($categoryId !== null && $categoryId !== '', fn (Builder $query) => $query->where('medicine_category_id', $categoryId))
            ->when($groupId !== null && $groupId !== '', fn (Builder $query) => $query->where('medicine_group_id', $groupId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Medicine
    {
        return Medicine::query()
            ->create($this->medicineAttributes($data))
            ->load(['category', 'group', 'dosageForm', 'unit', 'manufacturer']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Medicine $medicine, array $data): Medicine
    {
        $medicine->fill($this->medicineAttributes($data))->save();

        return $medicine->load(['category', 'group', 'dosageForm', 'unit', 'manufacturer']);
    }

    public function delete(Medicine $medicine): void
    {
        $medicine->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function medicineAttributes(array $data): array
    {
        return [
            'barcode' => $data['barcode'] ?? null,
            'name' => $data['name'],
            'generic_name' => $data['generic_name'] ?? null,
            'medicine_category_id' => $data['medicine_category_id'],
            'medicine_group_id' => $data['medicine_group_id'],
            'dosage_form_id' => $data['dosage_form_id'],
            'medicine_unit_id' => $data['medicine_unit_id'],
            'medicine_manufacturer_id' => $data['medicine_manufacturer_id'] ?? null,
            'purchase_price' => $data['purchase_price'],
            'selling_price' => $data['selling_price'],
            'margin_percent' => $data['margin_percent'],
            'tax_percent' => $data['tax_percent'],
            'rack' => $data['rack'] ?? null,
            'minimum_stock' => $data['minimum_stock'],
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
