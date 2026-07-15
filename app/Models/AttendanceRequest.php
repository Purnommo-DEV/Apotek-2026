<?php

namespace App\Models;

use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\AttendanceRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceRequest extends Model
{
    /** @use HasFactory<AttendanceRequestFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'branch_id',
        'shift_session_id',
        'approved_by',
        'type',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'total_minutes',
        'reason',
        'status',
        'approved_at',
        'approval_notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => AttendanceRequestType::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'total_minutes' => 'integer',
            'status' => AttendanceRequestStatus::class,
            'approved_at' => 'datetime',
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
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<ShiftSession, $this>
     */
    public function shiftSession(): BelongsTo
    {
        return $this->belongsTo(ShiftSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isPending(): bool
    {
        return $this->status === AttendanceRequestStatus::Pending;
    }
}
