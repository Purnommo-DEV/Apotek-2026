<?php

namespace App\Http\Requests\Membership;

use App\Enums\MembershipStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('memberships.create') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'patient_id' => [
                'required',
                'integer',
                Rule::exists('patients', 'id')->whereNull('deleted_at'),
                Rule::unique('patient_memberships', 'patient_id')->whereNull('deleted_at'),
            ],
            'membership_level_id' => ['required', 'integer', Rule::exists('membership_levels', 'id')->whereNull('deleted_at')],
            'member_number' => ['nullable', 'string', 'max:100', Rule::unique('patient_memberships', 'member_number')],
            'registered_at' => ['required', 'date'],
            'expired_at' => ['nullable', 'date', 'after_or_equal:registered_at'],
            'status' => ['required', Rule::enum(MembershipStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'member_number' => $this->input('member_number')
                ? str($this->input('member_number'))->upper()->replace(' ', '-')->toString()
                : null,
            'registered_at' => $this->input('registered_at') ?: now()->toDateString(),
            'status' => $this->input('status') ?: MembershipStatus::Active->value,
        ]);
    }
}
