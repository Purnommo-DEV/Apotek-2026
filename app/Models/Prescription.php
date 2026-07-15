<?php

namespace App\Models;

use App\Enums\PrescriptionStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\PrescriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Prescription extends Model
{
    /** @use HasFactory<PrescriptionFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'patient_id',
        'patient_visit_id',
        'medical_examination_id',
        'doctor_id',
        'pharmacist_id',
        'created_by',
        'verified_by',
        'prescription_number',
        'prescription_date',
        'verified_at',
        'status',
        'notes',
        'verification_notes',
    ];

    protected function casts(): array
    {
        return [
            'prescription_date' => 'date',
            'verified_at' => 'datetime',
            'status' => PrescriptionStatus::class,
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
     * @return BelongsTo<MedicalExamination, $this>
     */
    public function examination(): BelongsTo
    {
        return $this->belongsTo(MedicalExamination::class, 'medical_examination_id');
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Pharmacist, $this>
     */
    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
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
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return HasMany<PrescriptionItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PrescriptionItem::class);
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

    public function canBeEdited(): bool
    {
        return in_array($this->status, [PrescriptionStatus::Draft, PrescriptionStatus::PendingVerification], true);
    }

    public function canBeVerified(): bool
    {
        return $this->status === PrescriptionStatus::PendingVerification;
    }

    public function canBeSold(): bool
    {
        return $this->status === PrescriptionStatus::Verified;
    }
}
