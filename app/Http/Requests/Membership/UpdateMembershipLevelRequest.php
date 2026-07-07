<?php

namespace App\Http\Requests\Membership;

use App\Models\MembershipLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMembershipLevelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('memberships.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var MembershipLevel|null $level */
        $level = $this->route('level');

        return [
            'code' => ['nullable', 'string', 'max:50', Rule::unique('membership_levels', 'code')->ignore($level?->id)],
            'name' => ['required', 'string', 'max:255'],
            'min_points' => ['required', 'integer', 'min:0', 'max:100000000'],
            'discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_default' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'is_default' => $this->boolean('is_default'),
            'is_active' => $this->has('is_active') ? $this->boolean('is_active') : true,
        ]);
    }
}
