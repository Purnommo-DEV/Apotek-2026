<?php

namespace App\Services\Master;

use App\Models\Supplier;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\PolicyEngine;
use Illuminate\Database\Eloquent\Builder;

class SupplierService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly PolicyEngine $policyEngine
    ) {}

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
        $supplier->fill($this->supplierAttributes($data, $supplier))->save();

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
    private function supplierAttributes(array $data, ?Supplier $supplier = null): array
    {
        return [
            'code' => $this->codeGenerator->resolve('supplier', $data['code'] ?? null, 'suppliers', 'code', $supplier?->id),
            'name' => $data['name'],
            'pic_name' => $data['pic_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'is_pkp' => $data['is_pkp'] ?? $supplier?->is_pkp ?? $this->policyEngine->defaultSupplierIsPkp(),
            'default_tax_mode' => $data['default_tax_mode'] ?? $supplier?->default_tax_mode,
            'supports_expired_return' => $data['supports_expired_return'] ?? false,
            'return_expired_allowed' => $data['return_expired_allowed'] ?? false,
            'minimal_remaining_ed_days' => $data['minimal_remaining_ed_days'] ?? 0,
            'return_window_days' => $data['return_window_days'] ?? 0,
            'maximum_return_days' => $data['maximum_return_days'] ?? 0,
            'required_return_documents' => $data['required_return_documents'] ?? [],
            'special_return_note' => $data['special_return_note'] ?? null,
            'lead_time_days' => $data['lead_time_days'] ?? 0,
            'is_favorite' => $data['is_favorite'] ?? false,
            'priority_score' => $data['priority_score'] ?? 100,
            'payment_term_days' => $data['payment_term_days'] ?? 0,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }
}
