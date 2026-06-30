<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\MedicalRecordAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreMedicalRecordAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MedicalRecordAttachment::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', 'exists:patients,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'medical_examination_id' => ['nullable', 'integer', 'exists:medical_examinations,id'],
            'patient_visit_id' => ['nullable', 'integer', 'exists:patient_visits,id'],
            'prescription_id' => ['nullable', 'integer', 'exists:prescriptions,id'],
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', new Enum(MedicalRecordAttachmentCategory::class)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
