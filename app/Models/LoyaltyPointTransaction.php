<?php

namespace App\Models;

use App\Enums\LoyaltyPointTransactionType;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\LoyaltyPointTransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LoyaltyPointTransaction extends Model
{
    /** @use HasFactory<LoyaltyPointTransactionFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected const ACCESSIBLE_BRANCH_RELATION = 'patient';

    protected $fillable = [
        'patient_id',
        'patient_membership_id',
        'sale_id',
        'created_by',
        'type',
        'points',
        'balance_before',
        'balance_after',
        'expires_at',
        'occurred_at',
        'reference_number',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'type' => LoyaltyPointTransactionType::class,
            'points' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'expires_at' => 'date',
            'occurred_at' => 'datetime',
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
     * @return BelongsTo<PatientMembership, $this>
     */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(PatientMembership::class, 'patient_membership_id');
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
