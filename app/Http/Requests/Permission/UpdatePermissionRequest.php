<?php

namespace App\Http\Requests\Permission;

use App\Models\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('permission')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Permission $permission */
        $permission = $this->route('permission');

        return [
            'module' => ['required', 'string', 'max:100', 'alpha_dash'],
            'action' => [
                'required',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('permissions', 'action')
                    ->where(fn ($query) => $query->where('module', $this->input('module')))
                    ->ignore($permission->id),
            ],
            'display_name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'module' => str($this->input('module'))->lower()->slug('-')->replace('-', '_')->toString(),
            'action' => str($this->input('action'))->lower()->slug('-')->replace('-', '_')->toString(),
        ]);
    }
}
