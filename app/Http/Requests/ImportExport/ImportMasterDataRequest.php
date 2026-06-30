<?php

namespace App\Http\Requests\ImportExport;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportMasterDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('import-export.import') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target' => ['required', Rule::in(['patients', 'medicines', 'suppliers'])],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ];
    }
}
