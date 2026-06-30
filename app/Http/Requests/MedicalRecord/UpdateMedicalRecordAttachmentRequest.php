<?php

namespace App\Http\Requests\MedicalRecord;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\MedicalRecordAttachment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateMedicalRecordAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attachment = $this->route('attachment');

        return $attachment instanceof MedicalRecordAttachment
            && ($this->user()?->can('update', $attachment) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'medical_examination_id' => ['nullable', 'integer', 'exists:medical_examinations,id'],
            'patient_visit_id' => ['nullable', 'integer', 'exists:patient_visits,id'],
            'prescription_id' => ['nullable', 'integer', 'exists:prescriptions,id'],
            'title' => ['required', 'string', 'max:160'],
            'category' => ['required', new Enum(MedicalRecordAttachmentCategory::class)],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
