<?php

namespace App\Http\Requests\Patient;

use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Models\Patient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('patient')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Patient $patient */
        $patient = $this->route('patient');

        return [
            'patient_number' => ['nullable', 'string', 'max:100', Rule::unique('patients', 'patient_number')->ignore($patient->id)],
            'name' => ['required', 'string', 'max:180'],
            'gender' => ['required', Rule::enum(PatientGender::class)],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today'],
            'identity_number' => ['nullable', 'string', 'max:100', Rule::unique('patients', 'identity_number')->ignore($patient->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'emergency_contact_name' => ['nullable', 'string', 'max:180'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:50'],
            'allergy_notes' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::enum(PatientStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'patient_number' => $this->input('patient_number') ? str($this->input('patient_number'))->upper()->replace(' ', '-')->toString() : null,
            'identity_number' => $this->input('identity_number') ?: null,
        ]);
    }
}
