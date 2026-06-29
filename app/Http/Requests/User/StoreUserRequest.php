<?php

namespace App\Http\Requests\User;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults()],
            'status' => ['required', Rule::enum(UserStatus::class)],
            'force_password_change' => ['nullable', 'boolean'],
            'role_ids' => ['nullable', 'array'],
            'role_ids.*' => ['integer', Rule::exists('roles', 'id')->whereNull('deleted_at')],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
            'primary_branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->whereNull('deleted_at')],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $branchIds = collect($this->input('branch_ids', []))->map(fn ($id): int => (int) $id);
            $primaryBranchId = $this->input('primary_branch_id');

            if ($primaryBranchId !== null && ! $branchIds->contains((int) $primaryBranchId)) {
                $validator->errors()->add('primary_branch_id', 'Cabang utama harus termasuk dalam mapping cabang user.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower((string) $this->input('email')),
            'force_password_change' => $this->boolean('force_password_change'),
            'role_ids' => array_values(array_unique(array_filter((array) $this->input('role_ids', [])))),
            'branch_ids' => array_values(array_unique(array_filter((array) $this->input('branch_ids', [])))),
        ]);
    }
}
