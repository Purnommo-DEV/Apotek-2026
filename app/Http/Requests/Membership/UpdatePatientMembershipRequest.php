<?php

namespace App\Http\Requests\Membership;

use App\Enums\MembershipStatus;
use App\Models\PatientMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePatientMembershipRequest extends FormRequest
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
        /** @var PatientMembership|null $membership */
        $membership = $this->route('membership');

        return [
            'patient_id' => [
                'required',
                'integer',
                Rule::exists('patients', 'id')->whereNull('deleted_at'),
                Rule::unique('patient_memberships', 'patient_id')->whereNull('deleted_at')->ignore($membership?->id),
            ],
            'membership_level_id' => ['required', 'integer', Rule::exists('membership_levels', 'id')->whereNull('deleted_at')],
            'member_number' => ['nullable', 'string', 'max:100', Rule::unique('patient_memberships', 'member_number')->ignore($membership?->id)],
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
