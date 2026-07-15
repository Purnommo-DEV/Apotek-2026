<?php

namespace App\Http\Requests\ReturnOrder;

use App\Enums\ReturnOrderType;
use App\Models\GoodsReceipt;
use App\Models\ReturnOrder;
use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class StoreReturnOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->can('create', ReturnOrder::class) ?? false)) {
            return false;
        }

        if ($this->input('type') === ReturnOrderType::Purchase->value) {
            return ! $this->filled('goods_receipt_id')
                || GoodsReceipt::query()->whereKey($this->integer('goods_receipt_id'))->exists();
        }

        if ($this->input('type') === ReturnOrderType::Sale->value && $this->filled('sale_id')) {
            $branchId = Sale::query()->whereKey($this->integer('sale_id'))->value('branch_id');

            return $this->user()->canAccessBranch($branchId);
        }

        return true;
    }

    public function rules(): array
    {
        $type = (string) $this->input('type');
        $isSaleReturn = $type === ReturnOrderType::Sale->value;
        $isPurchaseReturn = $type === ReturnOrderType::Purchase->value;

        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'return_number' => ['nullable', 'string', 'max:100', Rule::unique('return_orders', 'return_number')],
            'type' => ['required', new Enum(ReturnOrderType::class)],
            'sale_id' => ['nullable', Rule::requiredIf($isSaleReturn), 'integer', 'exists:sales,id'],
            'exchange_sale_id' => ['nullable', Rule::requiredIf($isSaleReturn), 'integer', 'exists:sales,id', 'different:sale_id'],
            'purchase_order_id' => ['nullable', 'integer', 'exists:purchase_orders,id'],
            'goods_receipt_id' => ['nullable', 'required_if:type,purchase', 'integer', 'exists:goods_receipts,id'],
            'return_note_number' => ['nullable', 'string', 'max:120'],
            'return_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'settlement_notes' => ['nullable', 'string', 'max:1000'],
            'document_notes' => ['nullable', 'string', 'max:2000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf,mp4,mov,webm', 'max:20480'],
            'customer_checklist' => ['nullable', 'array'],
            'customer_checklist.invoice' => ['nullable', 'boolean'],
            'customer_checklist.receipt' => ['nullable', 'boolean'],
            'customer_checklist.packaging' => ['nullable', 'boolean'],
            'customer_checklist.seal' => ['nullable', 'boolean'],
            'customer_checklist.box' => ['nullable', 'boolean'],
            'customer_checklist.accessories' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['nullable', Rule::requiredIf($isSaleReturn), 'integer', 'exists:sale_items,id'],
            'items.*.purchase_order_item_id' => ['nullable', 'integer', 'exists:purchase_order_items,id'],
            'items.*.goods_receipt_item_id' => ['nullable', 'required_if:type,purchase', 'integer', 'exists:goods_receipt_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.reason_code' => [
                'nullable',
                Rule::requiredIf($isPurchaseReturn || $isSaleReturn),
                Rule::exists('return_reasons', 'code')->where('is_active', true)->whereNull('deleted_at'),
            ],
            'items.*.reason' => ['nullable', 'string', 'max:1000'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sale_id.required' => 'Customer return wajib memilih invoice penjualan.',
            'sale_id.exists' => 'Invoice tidak ditemukan.',
            'exchange_sale_id.required' => 'Retur penjualan wajib memilih transaksi exchange pengganti.',
            'exchange_sale_id.exists' => 'Transaksi exchange tidak ditemukan.',
            'exchange_sale_id.different' => 'Transaksi exchange tidak boleh sama dengan invoice sumber.',
            'items.*.sale_item_id.required' => 'Customer return wajib memilih sale item.',
            'items.*.sale_item_id.exists' => 'Sale item tidak ditemukan.',
            'items.*.quantity.required' => 'Qty retur wajib diisi.',
            'items.*.quantity.min' => 'Qty retur minimal 0.01.',
            'items.*.reason_code.required' => 'Customer return wajib memiliki alasan retur.',
            'items.*.reason_code.exists' => 'Alasan retur tidak ditemukan atau tidak aktif.',
            'customer_checklist.array' => 'Checklist customer return tidak valid.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $checklist = [];
        foreach (['invoice', 'receipt', 'packaging', 'seal', 'box', 'accessories'] as $key) {
            $checklist[$key] = $this->boolean('customer_checklist.'.$key);
        }

        $this->merge([
            'return_number' => $this->input('return_number') ? str($this->input('return_number'))->upper()->replace(' ', '-')->toString() : null,
            'return_note_number' => $this->input('return_note_number') ? str($this->input('return_note_number'))->upper()->replace(' ', '-')->toString() : null,
            'sale_id' => $this->input('sale_id') ?: null,
            'exchange_sale_id' => $this->input('exchange_sale_id') ?: null,
            'purchase_order_id' => $this->input('purchase_order_id') ?: null,
            'goods_receipt_id' => $this->input('goods_receipt_id') ?: null,
            'customer_checklist' => $checklist,
        ]);
    }
}
