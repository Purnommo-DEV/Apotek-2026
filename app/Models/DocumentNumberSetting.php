<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentNumberSetting extends Model
{
    protected $fillable = [
        'type',
        'label',
        'prefix',
        'suffix',
        'separator',
        'number_length',
        'start_number',
        'reset_period',
        'include_date',
        'date_format',
        'auto_generate',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'number_length' => 'integer',
            'start_number' => 'integer',
            'include_date' => 'boolean',
            'auto_generate' => 'boolean',
        ];
    }
}
