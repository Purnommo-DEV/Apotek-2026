<?php

namespace App\Http\Requests\WarehouseTransfer;

use Illuminate\Foundation\Http\FormRequest;

class RejectWarehouseTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('warehouse-transfers.approve') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rejection_notes' => ['required', 'string', 'max:1000'],
        ];
    }
}
