<?php

namespace App\Http\Requests\Examination;

use App\Enums\MedicalExaminationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMedicalExaminationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('examinations.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->baseRules([
            'examination_number' => ['required', 'string', 'max:100', Rule::unique('medical_examinations', 'examination_number')],
        ]);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'examination_number' => $this->input('examination_number') ? str($this->input('examination_number'))->upper()->replace(' ', '-')->toString() : null,
            'patient_visit_id' => $this->input('patient_visit_id') ?: null,
            'patient_queue_id' => $this->input('patient_queue_id') ?: null,
            'control_date' => $this->input('control_date') ?: null,
            'status' => $this->input('status') ?: MedicalExaminationStatus::Draft->value,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function baseRules(array $extra = []): array
    {
        return array_merge([
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'patient_visit_id' => ['nullable', 'integer', Rule::exists('patient_visits', 'id')->whereNull('deleted_at')],
            'patient_queue_id' => ['nullable', 'integer', Rule::exists('patient_queues', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['required', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'examination_date' => ['required', 'date'],
            'status' => ['required', Rule::in([MedicalExaminationStatus::Draft->value])],
            'subjective_complaint' => ['required', 'string', 'max:2000'],
            'subjective_disease_history' => ['nullable', 'string', 'max:2000'],
            'subjective_allergy_history' => ['nullable', 'string', 'max:2000'],
            'blood_pressure' => ['nullable', 'string', 'max:30'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'height_cm' => ['nullable', 'numeric', 'min:0', 'max:999.99'],
            'temperature_celsius' => ['nullable', 'numeric', 'min:25', 'max:45'],
            'pulse_per_minute' => ['nullable', 'integer', 'min:0', 'max:300'],
            'oxygen_saturation' => ['nullable', 'integer', 'min:0', 'max:100'],
            'respiration_per_minute' => ['nullable', 'integer', 'min:0', 'max:120'],
            'assessment_diagnosis' => ['required', 'string', 'max:2000'],
            'icd_code' => ['nullable', 'string', 'max:30'],
            'icd_name' => ['nullable', 'string', 'max:255'],
            'plan_treatment' => ['nullable', 'string', 'max:2000'],
            'plan_education' => ['nullable', 'string', 'max:2000'],
            'plan_medication' => ['nullable', 'string', 'max:2000'],
            'plan_control' => ['nullable', 'string', 'max:2000'],
            'control_date' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], $extra);
    }
}
