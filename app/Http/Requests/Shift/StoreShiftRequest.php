<?php

namespace App\Http\Requests\Shift;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Shift::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:50', Rule::unique('shifts', 'code')],
            'name' => ['required', 'string', 'max:180'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', Rule::when(! $this->boolean('is_cross_day'), ['after:start_time'])],
            'is_cross_day' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::enum(ShiftStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'is_cross_day' => $this->boolean('is_cross_day'),
        ]);
    }
}
