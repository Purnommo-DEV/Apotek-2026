<?php

namespace App\Http\Requests\ReturnReason;

use App\Models\ReturnReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReturnReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ReturnReason::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:80', Rule::unique('return_reasons', 'code')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->normalizeCode((string) $this->input('code')),
            'is_active' => $this->boolean('is_active', true),
            'sort_order' => $this->input('sort_order') ?? 0,
        ]);
    }

    private function normalizeCode(string $value): string
    {
        return str($value)
            ->trim()
            ->lower()
            ->replaceMatches('/\s+/', '_')
            ->replaceMatches('/[^a-z0-9_\-]/', '')
            ->toString();
    }
}
