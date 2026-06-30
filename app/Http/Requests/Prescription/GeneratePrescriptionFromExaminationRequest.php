<?php

namespace App\Http\Requests\Prescription;

use App\Enums\PrescriptionStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GeneratePrescriptionFromExaminationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('prescriptions.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pharmacist_id' => ['nullable', 'integer', Rule::exists('pharmacists', 'id')->whereNull('deleted_at')],
            'prescription_number' => ['required', 'string', 'max:100', Rule::unique('prescriptions', 'prescription_number')],
            'prescription_date' => ['required', 'date'],
            'status' => ['required', Rule::in([PrescriptionStatus::Draft->value, PrescriptionStatus::PendingVerification->value])],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'integer', Rule::exists('medicines', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'items.*.dose' => ['required', 'string', 'max:150'],
            'items.*.usage_rule' => ['required', 'string', 'max:255'],
            'items.*.duration' => ['nullable', 'string', 'max:150'],
            'items.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'pharmacist_id' => $this->input('pharmacist_id') ?: null,
            'prescription_number' => $this->input('prescription_number') ? str($this->input('prescription_number'))->upper()->replace(' ', '-')->toString() : null,
            'status' => $this->input('status') ?: PrescriptionStatus::PendingVerification->value,
        ]);
    }
}
