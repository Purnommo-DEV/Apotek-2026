<?php

namespace App\Http\Requests\SupplierPayment;

use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $payment = $this->route('supplierPayment');

        return $payment instanceof SupplierPayment
            && ($this->user()?->can('update', $payment) ?? false)
            && (! $this->filled('supplier_invoice_id')
                || SupplierInvoice::query()->whereKey($this->integer('supplier_invoice_id'))->exists());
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
        $payment = $this->route('supplierPayment');

        return [
            'payment_number' => ['nullable', 'string', 'max:120', Rule::unique('supplier_payments', 'payment_number')->ignore($payment?->id)],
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
        return (new StoreSupplierPaymentRequest)->attributes();
    }
}
