<?php

namespace App\Http\Requests\Queue;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientQueueRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('queues.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'doctor_id' => ['nullable', 'integer', Rule::exists('doctors', 'id')->whereNull('deleted_at')],
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')->whereNull('deleted_at')],
            'patient_visit_id' => ['nullable', 'integer', Rule::exists('patient_visits', 'id')->whereNull('deleted_at')],
            'shift_session_id' => ['nullable', 'integer', Rule::exists('shift_sessions', 'id')],
            'queue_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'doctor_id' => $this->input('doctor_id') ?: null,
            'patient_visit_id' => $this->input('patient_visit_id') ?: null,
            'shift_session_id' => $this->input('shift_session_id') ?: null,
            'queue_date' => $this->input('queue_date') ?: now()->toDateString(),
        ]);
    }
}
