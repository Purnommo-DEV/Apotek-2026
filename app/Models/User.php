<?php

namespace App\Models;

use App\Enums\BranchStatus;
use App\Enums\UserStatus;
use App\Traits\HasRoles;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, SoftDeletes;

    /** @var list<int>|null */
    private ?array $accessibleBranchIdsCache = null;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'force_password_change',
        'last_login_at',
        'password_changed_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'force_password_change' => 'boolean',
            'status' => UserStatus::class,
            'password' => 'hashed',
        ];
    }

    /**
     * @return HasMany<LoginHistory, $this>
     */
    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    /**
     * @return HasMany<ApiToken, $this>
     */
    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    /**
     * @return HasMany<MedicalRecordAttachment, $this>
     */
    public function uploadedMedicalRecordAttachments(): HasMany
    {
        return $this->hasMany(MedicalRecordAttachment::class, 'uploaded_by');
    }

    /**
     * @return HasMany<MedicalRecordAudit, $this>
     */
    public function medicalRecordAudits(): HasMany
    {
        return $this->hasMany(MedicalRecordAudit::class, 'actor_id');
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class)
            ->withPivot(['is_primary', 'status'])
            ->withTimestamps();
    }

    public function canAccessAllBranches(): bool
    {
        return $this->hasRole(['super-admin', 'admin-pusat', 'owner']);
    }

    /** @return list<int> */
    public function accessibleBranchIds(): array
    {
        if ($this->accessibleBranchIdsCache !== null) {
            return $this->accessibleBranchIdsCache;
        }

        $query = $this->canAccessAllBranches()
            ? Branch::query()->where('status', BranchStatus::Active)
            : $this->branches()
                ->wherePivot('status', BranchStatus::Active->value)
                ->where('branches.status', BranchStatus::Active);

        return $this->accessibleBranchIdsCache = $query
            ->pluck('branches.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();
    }

    public function canAccessBranch(int|string|null $branchId): bool
    {
        if ($this->canAccessAllBranches()) {
            return true;
        }

        return $branchId !== null && in_array((int) $branchId, $this->accessibleBranchIds(), true);
    }

    public function authorizeBranch(int|string|null $branchId): void
    {
        if (! $this->canAccessBranch($branchId)) {
            throw new AuthorizationException('Resource berada di luar cabang yang dapat diakses.');
        }
    }

    public function canAccessUser(User $targetUser): bool
    {
        if ($this->is($targetUser) || $this->canAccessAllBranches()) {
            return true;
        }

        if ($targetUser->canAccessAllBranches()) {
            return false;
        }

        return array_intersect($this->accessibleBranchIds(), $targetUser->accessibleBranchIds()) !== [];
    }

    public function scopeAccessibleTo(Builder $builder, User $actor): Builder
    {
        if ($actor->canAccessAllBranches()) {
            return $builder;
        }

        return $builder->where(function (Builder $query) use ($actor): void {
            $query->whereKey($actor->id)
                ->orWhereHas('branches', fn (Builder $branches): Builder => $branches
                    ->whereIn('branches.id', $actor->accessibleBranchIds())
                    ->where('branch_user.status', BranchStatus::Active->value)
                    ->where('branches.status', BranchStatus::Active->value));
        });
    }

    /** @return Collection<int, Branch> */
    public function accessibleBranches(): Collection
    {
        return Branch::query()
            ->whereIn('id', $this->accessibleBranchIds())
            ->where('status', BranchStatus::Active)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }
}
