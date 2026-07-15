<?php

namespace App\Models;

use App\Enums\PatientVisitStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\PatientVisitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientVisit extends Model
{
    /** @use HasFactory<PatientVisitFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'patient_id',
        'branch_id',
        'doctor_id',
        'created_by',
        'visit_number',
        'visit_date',
        'complaint',
        'diagnosis',
        'treatment_notes',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'visit_date' => 'datetime',
            'status' => PatientVisitStatus::class,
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * @return HasMany<MedicalRecordAttachment, $this>
     */
    public function medicalRecordAttachments(): HasMany
    {
        return $this->hasMany(MedicalRecordAttachment::class);
    }

    /**
     * @return HasMany<MedicalRecordAudit, $this>
     */
    public function medicalRecordAudits(): HasMany
    {
        return $this->hasMany(MedicalRecordAudit::class);
    }
}
