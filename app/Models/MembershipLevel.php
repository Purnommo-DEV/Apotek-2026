<?php

namespace App\Models;

use Database\Factories\MembershipLevelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MembershipLevel extends Model
{
    /** @use HasFactory<MembershipLevelFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'min_points',
        'discount_percent',
        'is_default',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'min_points' => 'integer',
            'discount_percent' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<PatientMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(PatientMembership::class);
    }

    /**
     * @return HasMany<MembershipHistory, $this>
     */
    public function histories(): HasMany
    {
        return $this->hasMany(MembershipHistory::class);
    }
}
