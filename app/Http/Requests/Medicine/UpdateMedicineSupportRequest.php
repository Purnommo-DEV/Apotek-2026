<?php

namespace App\Http\Requests\Medicine;

use App\Enums\MedicineStatus;
use App\Services\Master\MedicineSupportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMedicineSupportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('medicines.edit') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(MedicineSupportService $medicineSupportService): array
    {
        $type = (string) $this->route('type');
        $table = $medicineSupportService->definition($type)['table'];
        $id = (int) $this->route('id');

        $rules = [
            'code' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique($table, 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::enum(MedicineStatus::class)],
        ];

        if ($type === 'groups') {
            $rules['requires_prescription'] = ['nullable', 'boolean'];
        }

        if ($type === 'units') {
            $rules['symbol'] = ['required', 'string', 'max:30'];
        }

        if ($type === 'manufacturers') {
            $rules['phone'] = ['nullable', 'string', 'max:50'];
            $rules['email'] = ['nullable', 'email', 'max:150'];
            $rules['address'] = ['nullable', 'string', 'max:1000'];
        }

        return $rules;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => str($this->input('code'))->upper()->replace(' ', '-')->toString(),
            'requires_prescription' => $this->boolean('requires_prescription'),
        ]);
    }
}
