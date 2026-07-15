<?php

namespace App\Models;

use App\Enums\AttendanceRecordStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\AttendanceRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceRecord extends Model
{
    /** @use HasFactory<AttendanceRecordFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'user_id',
        'branch_id',
        'shift_id',
        'shift_session_id',
        'attendance_date',
        'status',
        'check_in_at',
        'break_started_at',
        'break_ended_at',
        'break_minutes',
        'check_out_at',
        'overtime_minutes',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'attendance_date' => 'date',
            'status' => AttendanceRecordStatus::class,
            'check_in_at' => 'datetime',
            'break_started_at' => 'datetime',
            'break_ended_at' => 'datetime',
            'break_minutes' => 'integer',
            'check_out_at' => 'datetime',
            'overtime_minutes' => 'integer',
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
     * @return BelongsTo<Shift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /**
     * @return BelongsTo<ShiftSession, $this>
     */
    public function shiftSession(): BelongsTo
    {
        return $this->belongsTo(ShiftSession::class);
    }

    public function canStartBreak(): bool
    {
        return $this->status === AttendanceRecordStatus::CheckedIn;
    }

    public function canEndBreak(): bool
    {
        return $this->status === AttendanceRecordStatus::OnBreak;
    }

    public function canCheckOut(): bool
    {
        return $this->status === AttendanceRecordStatus::CheckedIn;
    }
}
