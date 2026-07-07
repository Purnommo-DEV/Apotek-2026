<?php

namespace App\Http\Requests\Patient;

use App\Enums\PatientVisitStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('patients.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'visit_number' => ['nullable', 'string', 'max:100', Rule::unique('patient_visits', 'visit_number')],
            'visit_date' => ['required', 'date'],
            'complaint' => ['nullable', 'string', 'max:2000'],
            'diagnosis' => ['nullable', 'string', 'max:2000'],
            'treatment_notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(PatientVisitStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'doctor_id' => $this->input('doctor_id') ?: null,
            'visit_number' => $this->input('visit_number') ? str($this->input('visit_number'))->upper()->replace(' ', '-')->toString() : null,
        ]);
    }
}
