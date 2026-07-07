<?php

namespace App\Http\Requests\Branch;

use App\Enums\BranchStatus;
use App\Models\Branch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('branch')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Branch $branch */
        $branch = $this->route('branch');

        return [
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('branches', 'code')->ignore($branch->id)],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'status' => ['required', Rule::enum(BranchStatus::class)],
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', Rule::exists('users', 'id')],
            'primary_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'operating_hours' => ['required', 'array', 'size:7'],
            'operating_hours.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'operating_hours.*.open_time' => ['nullable', 'date_format:H:i'],
            'operating_hours.*.close_time' => ['nullable', 'date_format:H:i'],
            'operating_hours.*.is_closed' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $userIds = collect($this->input('user_ids', []))->map(fn ($id): int => (int) $id);
            $primaryUserId = $this->input('primary_user_id');

            if ($primaryUserId !== null && ! $userIds->contains((int) $primaryUserId)) {
                $validator->errors()->add('primary_user_id', 'User utama harus termasuk dalam mapping user cabang.');
            }

            collect($this->input('operating_hours', []))->each(function (array $hour, int $index) use ($validator): void {
                $isClosed = filter_var($hour['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $openTime = $hour['open_time'] ?? null;
                $closeTime = $hour['close_time'] ?? null;

                if (! $isClosed && ($openTime === null || $closeTime === null)) {
                    $validator->errors()->add("operating_hours.{$index}.open_time", 'Jam buka dan tutup wajib diisi jika cabang buka.');
                }

                if (! $isClosed && $openTime !== null && $closeTime !== null && $closeTime <= $openTime) {
                    $validator->errors()->add("operating_hours.{$index}.close_time", 'Jam tutup harus setelah jam buka.');
                }
            });
        });
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'user_ids' => array_values(array_unique(array_filter((array) $this->input('user_ids', [])))),
        ]);
    }
}
