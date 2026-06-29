<?php

namespace App\Models;

use App\Enums\ShiftStatus;
use Database\Factories\ShiftFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shift extends Model
{
    /** @use HasFactory<ShiftFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'start_time',
        'end_time',
        'is_cross_day',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_time' => 'datetime:H:i',
            'end_time' => 'datetime:H:i',
            'is_cross_day' => 'boolean',
            'status' => ShiftStatus::class,
        ];
    }

    /**
     * @return HasMany<ShiftSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ShiftSession::class);
    }

    public function isActive(): bool
    {
        return $this->status === ShiftStatus::Active;
    }
}
