<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportRegistry extends Model
{
    protected $fillable = [
        'report_key',
        'report_name',
        'report_category',
        'source_module',
        'available_filters',
        'export_formats',
        'permission',
        'last_generated_at',
        'last_exported_at',
        'generated_by',
        'last_exported_by',
    ];

    protected function casts(): array
    {
        return [
            'available_filters' => 'array',
            'export_formats' => 'array',
            'last_generated_at' => 'datetime',
            'last_exported_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function lastExporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_exported_by');
    }
}
