<?php

namespace App\Models;

use App\Enums\MedicalExaminationStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\MedicalExaminationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicalExamination extends Model
{
    /** @use HasFactory<MedicalExaminationFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'patient_id',
        'patient_visit_id',
        'patient_queue_id',
        'doctor_id',
        'created_by',
        'examination_number',
        'examination_date',
        'status',
        'subjective_complaint',
        'subjective_disease_history',
        'subjective_allergy_history',
        'blood_pressure',
        'weight_kg',
        'height_cm',
        'temperature_celsius',
        'pulse_per_minute',
        'oxygen_saturation',
        'respiration_per_minute',
        'assessment_diagnosis',
        'icd_code',
        'icd_name',
        'plan_treatment',
        'plan_education',
        'plan_medication',
        'plan_control',
        'control_date',
        'notes',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'examination_date' => 'datetime',
            'status' => MedicalExaminationStatus::class,
            'weight_kg' => 'decimal:2',
            'height_cm' => 'decimal:2',
            'temperature_celsius' => 'decimal:2',
            'pulse_per_minute' => 'integer',
            'oxygen_saturation' => 'integer',
            'respiration_per_minute' => 'integer',
            'control_date' => 'date',
            'completed_at' => 'datetime',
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
     * @return BelongsTo<PatientQueue, $this>
     */
    public function queue(): BelongsTo
    {
        return $this->belongsTo(PatientQueue::class, 'patient_queue_id');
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

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    public function canBeEdited(): bool
    {
        return $this->status === MedicalExaminationStatus::Draft;
    }

    public function canBeCompleted(): bool
    {
        return $this->status === MedicalExaminationStatus::Draft;
    }

    public function canBeCancelled(): bool
    {
        return $this->status === MedicalExaminationStatus::Draft;
    }
}
