<?php

namespace App\Http\Requests\Cash;

use App\Models\CashSession;
use Illuminate\Foundation\Http\FormRequest;

class CloseCashSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('close', $this->route('cashSession')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expected_cash' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'actual_cash' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        /** @var CashSession|null $cashSession */
        $cashSession = $this->route('cashSession');

        if ($cashSession instanceof CashSession) {
            $this->merge([
                'expected_cash' => $this->input('expected_cash', $cashSession->opening_cash),
            ]);
        }
    }
}
