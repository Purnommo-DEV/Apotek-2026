<?php

namespace App\Models;

use App\Enums\PharmacistStatus;
use Database\Factories\PharmacistFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Pharmacist extends Model
{
    /** @use HasFactory<PharmacistFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::addGlobalScope('accessible_pharmacist', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });

        static::saving(function (Pharmacist $pharmacist): void {
            $actor = Auth::user();

            if (! $actor instanceof User || $actor->canAccessAllBranches()) {
                return;
            }

            $targetUser = $pharmacist->user_id === null
                ? null
                : User::query()->find($pharmacist->user_id);

            if ($targetUser === null || ! $actor->canAccessUser($targetUser)) {
                throw new AuthorizationException('Akun apoteker berada di luar cabang yang dapat diakses.');
            }
        });
    }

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

    /**
     * @return HasMany<RegulatoryAuthorityAssignment, $this>
     */
    public function regulatoryAuthorityAssignments(): HasMany
    {
        return $this->hasMany(RegulatoryAuthorityAssignment::class);
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        if ($user->accessibleBranchIds() === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->whereHas(
            'user',
            fn (Builder $linkedUser): Builder => $linkedUser->accessibleTo($user)
        );
    }

    public function isAccessibleTo(User $user): bool
    {
        if ($user->canAccessAllBranches()) {
            return true;
        }

        return static::query()
            ->withoutGlobalScope('accessible_pharmacist')
            ->accessibleTo($user)
            ->whereKey($this->getKey())
            ->exists();
    }

    public function isActive(): bool
    {
        return $this->status === PharmacistStatus::Active;
    }
}
