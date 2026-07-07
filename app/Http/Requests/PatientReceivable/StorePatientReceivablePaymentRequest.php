<?php

namespace App\Http\Requests\PatientReceivable;

use Illuminate\Foundation\Http\FormRequest;

class StorePatientReceivablePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('patient-receivables.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'payment_method' => ['required', 'string', 'max:50'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'payment_date' => $this->input('payment_date') ?: now()->toDateString(),
            'payment_method' => $this->input('payment_method') ?: 'cash',
            'reference_number' => $this->input('reference_number')
                ? str($this->input('reference_number'))->upper()->replace(' ', '-')->toString()
                : null,
        ]);
    }
}
