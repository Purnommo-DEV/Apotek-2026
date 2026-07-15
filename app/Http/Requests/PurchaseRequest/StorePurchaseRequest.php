<?php

namespace App\Http\Requests\PurchaseRequest;

use App\Enums\MedicineStatus;
use App\Enums\PurchaseRequestPriority;
use App\Models\PurchaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return ($user?->can('create', PurchaseRequest::class) ?? false)
            && (! $this->filled('branch_id') || $user->canAccessBranch($this->input('branch_id')));
    }

    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'request_number' => ['nullable', 'string', 'max:100', 'unique:purchase_requests,request_number'],
            'request_date' => ['required', 'date'],
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'priority' => ['required', Rule::enum(PurchaseRequestPriority::class)],
            'estimated_needed_date' => ['nullable', 'date', 'after_or_equal:request_date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.medicine_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('medicines', 'id')
                    ->where('status', MedicineStatus::Active->value)
                    ->whereNull('deleted_at'),
            ],
            'items.*.unit_id' => ['nullable', 'integer', 'exists:medicine_units,id'],
            'items.*.requested_quantity' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,xls,xlsx,doc,docx,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'branch_id' => 'cabang',
            'warehouse_id' => 'gudang tujuan',
            'estimated_needed_date' => 'estimasi tanggal dibutuhkan',
            'items.*.medicine_id' => 'produk',
            'items.*.unit_id' => 'satuan',
            'items.*.requested_quantity' => 'jumlah permintaan',
            'attachments.*' => 'lampiran',
        ];
    }
}
