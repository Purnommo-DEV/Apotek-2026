<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\PatientMembershipFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientMembership extends Model
{
    /** @use HasFactory<PatientMembershipFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory, SoftDeletes;

    protected const ACCESSIBLE_BRANCH_RELATION = 'patient';

    protected $fillable = [
        'patient_id',
        'membership_level_id',
        'member_number',
        'registered_at',
        'expired_at',
        'status',
        'point_balance',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'date',
            'expired_at' => 'date',
            'status' => MembershipStatus::class,
            'point_balance' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<MembershipLevel, $this>
     */
    public function level(): BelongsTo
    {
        return $this->belongsTo(MembershipLevel::class, 'membership_level_id');
    }

    /**
     * @return HasMany<LoyaltyPointTransaction, $this>
     */
    public function pointTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyPointTransaction::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active
            && ($this->expired_at === null || $this->expired_at->isToday() || $this->expired_at->isFuture());
    }
}
