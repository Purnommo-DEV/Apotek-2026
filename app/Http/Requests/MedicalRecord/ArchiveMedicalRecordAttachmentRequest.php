<?php

namespace App\Http\Requests\MedicalRecord;

use App\Models\MedicalRecordAttachment;
use Illuminate\Foundation\Http\FormRequest;

class ArchiveMedicalRecordAttachmentRequest extends FormRequest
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
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
