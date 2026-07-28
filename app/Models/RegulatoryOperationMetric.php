<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RegulatoryOperationMetric extends Model
{
    protected $fillable = [
        'operation',
        'result',
        'duration_ms',
        'source_type',
        'source_id',
        'package_uid',
        'document_type_code',
        'error_code',
        'correlation_id',
        'actor_type',
        'document_count',
        'line_count',
        'measured_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'document_count' => 'integer',
            'line_count' => 'integer',
            'measured_at' => 'datetime',
            'metadata' => 'array',
        ];
    }
}
