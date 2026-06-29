<?php

namespace App\Http\Requests\System;

use App\Models\SystemSetting;
use Illuminate\Foundation\Http\FormRequest;

class RestoreDatabaseBackupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('restoreBackup', SystemSetting::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'backup_file' => ['required', 'file', 'max:51200'],
        ];
    }
}
