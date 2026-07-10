<?php

namespace App\Http\Requests\DocumentSignature;

use App\Models\DocumentSignature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDocumentSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('documentSignature')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'role_label' => ['nullable', 'string', 'max:120'],
            'signature_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'user_id' => $this->input('user_id') ?: null,
            'is_active' => $this->boolean('is_active', false),
            'valid_from' => $this->input('valid_from') ?: null,
            'valid_until' => $this->input('valid_until') ?: null,
        ]);
    }
}
