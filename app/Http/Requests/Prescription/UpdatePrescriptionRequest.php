<?php

namespace App\Http\Requests\Prescription;

use App\Enums\PrescriptionStatus;
use App\Models\Prescription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePrescriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('prescription')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Prescription $prescription */
        $prescription = $this->route('prescription');

        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'patient_visit_id' => ['nullable', 'integer', Rule::exists('patient_visits', 'id')->whereNull('deleted_at')],
            'medical_examination_id' => ['nullable', 'integer', Rule::exists('medical_examinations', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'pharmacist_id' => ['nullable', 'integer', Rule::exists('pharmacists', 'id')->whereNull('deleted_at')],
            'prescription_number' => ['nullable', 'string', 'max:100', Rule::unique('prescriptions', 'prescription_number')->ignore($prescription->id)],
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
            'prescription_number' => $this->input('prescription_number') ? str($this->input('prescription_number'))->upper()->replace(' ', '-')->toString() : null,
            'patient_visit_id' => $this->input('patient_visit_id') ?: null,
            'medical_examination_id' => $this->input('medical_examination_id') ?: null,
            'doctor_id' => $this->input('doctor_id') ?: null,
            'pharmacist_id' => $this->input('pharmacist_id') ?: null,
            'status' => $this->input('status') ?: PrescriptionStatus::PendingVerification->value,
        ]);
    }
}
