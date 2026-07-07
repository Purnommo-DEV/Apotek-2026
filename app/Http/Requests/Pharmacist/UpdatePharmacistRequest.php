<?php

namespace App\Http\Requests\Pharmacist;

use App\Enums\PharmacistStatus;
use App\Models\Pharmacist;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePharmacistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('pharmacist')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Pharmacist $pharmacist */
        $pharmacist = $this->route('pharmacist');

        return [
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id'), Rule::unique('pharmacists', 'user_id')->ignore($pharmacist->id)],
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('pharmacists', 'code')->ignore($pharmacist->id)],
            'name' => ['required', 'string', 'max:150'],
            'sip_number' => ['required', 'string', 'max:100', Rule::unique('pharmacists', 'sip_number')->ignore($pharmacist->id)],
            'str_number' => ['nullable', 'string', 'max:100', Rule::unique('pharmacists', 'str_number')->ignore($pharmacist->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', Rule::enum(PharmacistStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'sip_histories' => ['required', 'array', 'min:1'],
            'sip_histories.*.sip_number' => ['required', 'string', 'max:100'],
            'sip_histories.*.issued_at' => ['nullable', 'date_format:Y-m-d'],
            'sip_histories.*.expired_at' => ['nullable', 'date_format:Y-m-d'],
            'sip_histories.*.is_active' => ['nullable', 'boolean'],
            'sip_histories.*.notes' => ['nullable', 'string', 'max:500'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            collect($this->input('sip_histories', []))->each(function (array $history, int $index) use ($validator): void {
                $issuedAt = $history['issued_at'] ?? null;
                $expiredAt = $history['expired_at'] ?? null;

                if ($issuedAt !== null && $expiredAt !== null && $expiredAt < $issuedAt) {
                    $validator->errors()->add("sip_histories.{$index}.expired_at", 'Tanggal akhir SIP harus setelah tanggal terbit.');
                }
            });
        });
    }

    protected function prepareForValidation(): void
    {
        $sipHistories = collect((array) $this->input('sip_histories', []))
            ->map(function (array $history): array {
                $history['sip_number'] = str($history['sip_number'] ?? '')->upper()->replace(' ', '-')->toString();

                return $history;
            })
            ->values()
            ->all();

        $this->merge([
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'sip_number' => str($this->input('sip_number'))->upper()->replace(' ', '-')->toString(),
            'str_number' => $this->input('str_number')
                ? str($this->input('str_number'))->upper()->replace(' ', '-')->toString()
                : null,
            'user_id' => $this->input('user_id') ?: null,
            'sip_histories' => $sipHistories,
        ]);
    }
}
