<?php

namespace App\Http\Requests\SupplierPayment;

use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use Illuminate\Foundation\Http\FormRequest;

class StoreSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! ($this->user()?->can('create', SupplierPayment::class) ?? false)) {
            return false;
        }

        return ! $this->filled('supplier_invoice_id')
            || SupplierInvoice::query()->whereKey($this->integer('supplier_invoice_id'))->exists();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'payment_number' => str((string) $this->input('payment_number'))->trim()->upper()->toString() ?: null,
            'payment_method' => str((string) $this->input('payment_method'))->trim()->lower()->toString(),
            'reference_number' => str((string) $this->input('reference_number'))->trim()->upper()->toString() ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'payment_number' => ['nullable', 'string', 'max:120', 'unique:supplier_payments,payment_number'],
            'supplier_invoice_id' => ['required', 'integer', 'exists:supplier_invoices,id'],
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'payment_method' => ['required', 'in:transfer,cash,giro,virtual_account'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function attributes(): array
    {
        return [
            'payment_number' => 'nomor pembayaran',
            'supplier_invoice_id' => 'invoice supplier',
            'payment_date' => 'tanggal pembayaran',
            'amount' => 'nominal pembayaran',
            'payment_method' => 'metode pembayaran',
            'reference_number' => 'nomor referensi',
            'attachments.*' => 'bukti pembayaran',
        ];
    }
}
