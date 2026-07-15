<?php

namespace App\Http\Requests\Purchase;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReceivePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('receive', $this->route('purchase')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'receipt_number' => ['nullable', 'string', 'max:100', 'unique:goods_receipts,receipt_number'],
            'receipt_date' => ['nullable', 'date'],
            'supplier_invoice_number' => ['nullable', 'string', 'max:120'],
            'delivery_note_number' => ['nullable', 'string', 'max:120'],
            'check_product_match' => ['exclude_without:items', 'required', 'accepted'],
            'check_qty_match' => ['exclude_without:items', 'nullable', 'boolean'],
            'check_batch_match' => ['exclude_without:items', 'required', 'accepted'],
            'check_expired_match' => ['exclude_without:items', 'required', 'accepted'],
            'check_packaging_good' => ['exclude_without:items', 'required', 'accepted'],
            'check_not_damaged' => ['exclude_without:items', 'required', 'accepted'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required_with:items', 'integer', 'exists:purchase_order_items,id'],
            'items.*.received_quantity' => ['required_with:items', 'numeric', 'min:0', 'max:1000000'],
            'items.*.batch_number' => ['required_with:items', 'string', 'max:100'],
            'items.*.expired_at' => ['required_with:items', 'date', 'after_or_equal:receipt_date'],
            'items.*.item_condition' => ['nullable', 'string', Rule::in(['good'])],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
            'delivery_exception_action' => ['nullable', 'string', Rule::in(['accept_full', 'accept_po'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $payload = [
            'receipt_number' => filled($this->input('receipt_number'))
                ? str($this->input('receipt_number'))->trim()->upper()->replaceMatches('/\s+/', '-')->toString()
                : null,
        ];

        if ($this->has('items') || filled($this->input('receipt_date'))) {
            $payload['receipt_date'] = $this->input('receipt_date') ?: now()->toDateString();
        }

        $this->merge($payload);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.*.expired_at.after_or_equal' => 'Produk yang sudah kedaluwarsa pada tanggal penerimaan tidak dapat diterima ke stok.',
            'items.*.item_condition.in' => 'Hanya barang berkondisi baik yang dapat diposting sebagai penerimaan stok.',
        ];
    }
}
