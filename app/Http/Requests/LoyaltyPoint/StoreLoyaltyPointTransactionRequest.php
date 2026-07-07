<?php

namespace App\Http\Requests\LoyaltyPoint;

use App\Enums\LoyaltyPointTransactionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLoyaltyPointTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('loyalty-points.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_membership_id' => ['required', 'integer', Rule::exists('patient_memberships', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::enum(LoyaltyPointTransactionType::class)],
            'points' => ['required', 'integer', 'min:1', 'max:100000000'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'type' => $this->input('type') ?: LoyaltyPointTransactionType::Adjustment->value,
            'reference_number' => $this->input('reference_number')
                ? str($this->input('reference_number'))->upper()->replace(' ', '-')->toString()
                : null,
        ]);
    }
}
