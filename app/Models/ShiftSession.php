<?php

namespace App\Models;

use App\Enums\ShiftSessionStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\ShiftSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ShiftSession extends Model
{
    /** @use HasFactory<ShiftSessionFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'branch_id',
        'shift_id',
        'user_id',
        'pharmacist_id',
        'shift_date',
        'status',
        'opened_at',
        'closed_at',
        'opening_notes',
        'closing_notes',
    ];

    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'status' => ShiftSessionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Pharmacist, $this>
     */
    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
    }

    /**
     * @return HasOne<CashSession, $this>
     */
    public function cashSession(): HasOne
    {
        return $this->hasOne(CashSession::class);
    }

    /**
     * @return HasMany<PatientQueue, $this>
     */
    public function patientQueues(): HasMany
    {
        return $this->hasMany(PatientQueue::class);
    }

    public function isOpen(): bool
    {
        return $this->status === ShiftSessionStatus::Open;
    }
}
