<?php

namespace App\Models;

use App\Enums\PatientQueueStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\PatientQueueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientQueue extends Model
{
    /** @use HasFactory<PatientQueueFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'doctor_id',
        'patient_id',
        'patient_visit_id',
        'shift_session_id',
        'created_by',
        'called_by',
        'queue_number',
        'queue_date',
        'sequence',
        'status',
        'called_at',
        'serving_at',
        'finished_at',
        'skipped_at',
        'cancelled_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'queue_date' => 'date',
            'sequence' => 'integer',
            'status' => PatientQueueStatus::class,
            'called_at' => 'datetime',
            'serving_at' => 'datetime',
            'finished_at' => 'datetime',
            'skipped_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_by');
    }

    public function canBeCalled(): bool
    {
        return in_array($this->status, [PatientQueueStatus::Waiting, PatientQueueStatus::Skipped], true);
    }

    public function canBeRecalled(): bool
    {
        return in_array($this->status, [PatientQueueStatus::Called, PatientQueueStatus::Serving, PatientQueueStatus::Skipped], true);
    }

    public function canBeServed(): bool
    {
        return $this->status === PatientQueueStatus::Called;
    }

    public function canBeSkipped(): bool
    {
        return in_array($this->status, [PatientQueueStatus::Waiting, PatientQueueStatus::Called, PatientQueueStatus::Serving], true);
    }

    public function canBeFinished(): bool
    {
        return in_array($this->status, [PatientQueueStatus::Called, PatientQueueStatus::Serving], true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, [PatientQueueStatus::Waiting, PatientQueueStatus::Called, PatientQueueStatus::Skipped], true);
    }
}
