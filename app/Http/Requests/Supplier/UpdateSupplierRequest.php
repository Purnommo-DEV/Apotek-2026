<?php

namespace App\Http\Requests\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('supplier')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Supplier $supplier */
        $supplier = $this->route('supplier');

        return [
            'code' => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('suppliers', 'code')->ignore($supplier->id)],
            'name' => ['required', 'string', 'max:150'],
            'pic_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'tax_number' => ['nullable', 'string', 'max:80'],
            'is_pkp' => ['nullable', 'boolean'],
            'default_tax_mode' => [Rule::requiredIf(fn (): bool => $this->boolean('is_pkp')), 'nullable', Rule::in(['include', 'exclude', 'none'])],
            'supports_expired_return' => ['nullable', 'boolean'],
            'return_expired_allowed' => ['nullable', 'boolean'],
            'minimal_remaining_ed_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'return_window_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'maximum_return_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'required_return_documents' => ['nullable', 'array', 'max:20'],
            'required_return_documents.*' => ['nullable', 'string', 'max:120'],
            'special_return_note' => ['nullable', 'string', 'max:2000'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'is_favorite' => ['nullable', 'boolean'],
            'priority_score' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'payment_term_days' => ['required', 'integer', 'min:0', 'max:365'],
            'status' => ['required', Rule::enum(SupplierStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $data = [
            'code' => $this->input('code') ? str($this->input('code'))->upper()->replace(' ', '-')->toString() : null,
            'payment_term_days' => $this->input('payment_term_days', 0),
            'default_tax_mode' => $this->input('default_tax_mode') ?: null,
            'lead_time_days' => $this->input('lead_time_days', 0),
            'is_favorite' => $this->boolean('is_favorite'),
            'supports_expired_return' => $this->boolean('supports_expired_return'),
            'return_expired_allowed' => $this->boolean('return_expired_allowed') || $this->boolean('supports_expired_return'),
            'minimal_remaining_ed_days' => $this->input('minimal_remaining_ed_days', 0),
            'return_window_days' => $this->input('return_window_days', 0),
            'maximum_return_days' => $this->input('maximum_return_days', 0),
            'required_return_documents' => $this->documents($this->input('required_return_documents')),
            'special_return_note' => $this->input('special_return_note') ?: null,
            'priority_score' => $this->input('priority_score', 100),
        ];

        if ($this->has('is_pkp')) {
            $data['is_pkp'] = $this->boolean('is_pkp');
        }

        $this->merge($data);
    }

    /**
     * @return array<int, string>
     */
    private function documents(mixed $value): array
    {
        if (is_array($value)) {
            return collect($value)
                ->map(fn (mixed $item): string => trim((string) $item))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $items = preg_split('/[\n,]+/', str_replace(["\r\n", "\r"], "\n", (string) $value)) ?: [];

        return collect($items)
            ->map(fn (mixed $item): string => trim((string) $item))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
