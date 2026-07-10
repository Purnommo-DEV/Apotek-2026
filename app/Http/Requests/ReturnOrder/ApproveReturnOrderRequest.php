<?php

namespace App\Http\Requests\ReturnOrder;

use App\Models\ReturnOrder;
use Illuminate\Foundation\Http\FormRequest;

class ApproveReturnOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $returnOrder = $this->route('returnOrder');
        $ability = $this->routeIs('returns.reject') ? 'reject' : 'approve';

        return $returnOrder instanceof ReturnOrder
            && ($this->user()?->can($ability, $returnOrder) ?? false);
    }

    public function rules(): array
    {
        return [
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
