<?php

namespace App\Http\Requests\ReturnOrder;

use App\Models\ReturnOrder;
use Illuminate\Foundation\Http\FormRequest;

class ApproveReturnOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $returnOrder = $this->route('returnOrder');

        return $returnOrder instanceof ReturnOrder
            && ($this->user()?->can('approve', $returnOrder) ?? false);
    }

    public function rules(): array
    {
        return [
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
