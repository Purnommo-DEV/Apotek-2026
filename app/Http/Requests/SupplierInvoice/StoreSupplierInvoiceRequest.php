<?php

namespace App\Http\Requests\SupplierInvoice;

use App\Models\GoodsReceipt;
use App\Models\SupplierInvoice;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->can('create', SupplierInvoice::class) ?? false)) {
            return false;
        }

        return ! $this->filled('goods_receipt_id')
            || GoodsReceipt::query()->whereKey($this->integer('goods_receipt_id'))->exists();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'invoice_number' => str((string) $this->input('invoice_number'))->trim()->upper()->toString(),
        ]);
    }

    public function rules(): array
    {
        return [
            'invoice_number' => ['required', 'string', 'max:120', 'unique:supplier_invoices,invoice_number'],
            'goods_receipt_id' => ['required', 'integer', 'exists:goods_receipts,id', 'unique:supplier_invoices,goods_receipt_id'],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'other_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.goods_receipt_item_id' => ['required', 'integer', 'distinct', 'exists:goods_receipt_items,id'],
            'items.*.invoice_quantity' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'invoice_number' => 'nomor invoice supplier',
            'goods_receipt_id' => 'Goods Receiving',
            'invoice_date' => 'tanggal invoice',
            'due_date' => 'tanggal jatuh tempo',
            'other_cost' => 'biaya lain',
            'items.*.goods_receipt_item_id' => 'produk Goods Receiving',
            'items.*.invoice_quantity' => 'Qty Invoice',
            'attachments.*' => 'lampiran invoice',
        ];
    }
}
