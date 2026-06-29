<?php

namespace App\Models;

use App\Enums\PharmacistStatus;
use Database\Factories\PharmacistFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pharmacist extends Model
{
    /** @use HasFactory<PharmacistFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'code',
        'name',
        'sip_number',
        'str_number',
        'phone',
        'email',
        'address',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => PharmacistStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<PharmacistSipHistory, $this>
     */
    public function sipHistories(): HasMany
    {
        return $this->hasMany(PharmacistSipHistory::class);
    }

    /**
     * @return HasMany<PharmacistDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(PharmacistDocument::class);
    }

    public function isActive(): bool
    {
        return $this->status === PharmacistStatus::Active;
    }
}
