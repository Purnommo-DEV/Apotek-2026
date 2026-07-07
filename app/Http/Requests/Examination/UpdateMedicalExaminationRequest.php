<?php

namespace App\Http\Requests\Examination;

use App\Enums\MedicalExaminationStatus;
use App\Models\MedicalExamination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicalExaminationRequest extends StoreMedicalExaminationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('examination')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var MedicalExamination $examination */
        $examination = $this->route('examination');

        return $this->baseRules([
            'examination_number' => ['nullable', 'string', 'max:100', Rule::unique('medical_examinations', 'examination_number')->ignore($examination->id)],
            'status' => ['required', Rule::in([MedicalExaminationStatus::Draft->value])],
        ]);
    }
}
