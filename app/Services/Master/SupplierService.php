<?php

namespace App\Services\Master;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;

class SupplierService
{
    /**
     * @return Builder<Supplier>
     */
    public function query(?string $status = null, ?string $city = null): Builder
    {
        return Supplier::query()
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($city !== null && $city !== '', fn (Builder $query) => $query->where('city', 'like', "%{$city}%"))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Supplier
    {
        return Supplier::query()->create($this->supplierAttributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->fill($this->supplierAttributes($data))->save();

        return $supplier;
    }

    public function delete(Supplier $supplier): void
    {
        $supplier->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function supplierAttributes(array $data): array
    {
        return [
            'code' => $data['code'],
            'name' => $data['name'],
            'pic_name' => $data['pic_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'payment_term_days' => $data['payment_term_days'] ?? 0,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
