<?php

namespace App\Http\Requests\SupplierInvoice;

use App\Models\GoodsReceipt;
use App\Models\SupplierInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $supplierInvoice = $this->route('supplierInvoice');

        return $supplierInvoice instanceof SupplierInvoice
            && ($this->user()?->can('update', $supplierInvoice) ?? false)
            && (! $this->filled('goods_receipt_id')
                || GoodsReceipt::query()->whereKey($this->integer('goods_receipt_id'))->exists());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'invoice_number' => str((string) $this->input('invoice_number'))->trim()->upper()->toString(),
        ]);
    }

    public function rules(): array
    {
        $supplierInvoice = $this->route('supplierInvoice');

        return [
            'invoice_number' => ['required', 'string', 'max:120', Rule::unique('supplier_invoices', 'invoice_number')->ignore($supplierInvoice?->id)],
            'goods_receipt_id' => ['required', 'integer', 'exists:goods_receipts,id', Rule::unique('supplier_invoices', 'goods_receipt_id')->ignore($supplierInvoice?->id)],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'other_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.goods_receipt_item_id' => ['required', 'integer', 'distinct', 'exists:goods_receipt_items,id'],
            'items.*.invoice_quantity' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'remove_attachment_ids' => ['nullable', 'array'],
            'remove_attachment_ids.*' => ['integer', 'exists:supplier_invoice_attachments,id'],
        ];
    }
}
