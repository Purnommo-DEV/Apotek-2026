<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicalRecordAudit extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'patient_id',
        'actor_id',
        'medical_examination_id',
        'patient_visit_id',
        'prescription_id',
        'medical_record_attachment_id',
        'action',
        'source_type',
        'source_id',
        'before',
        'after',
        'notes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * @return BelongsTo<MedicalExamination, $this>
     */
    public function examination(): BelongsTo
    {
        return $this->belongsTo(MedicalExamination::class, 'medical_examination_id');
    }

    /**
     * @return BelongsTo<PatientVisit, $this>
     */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(PatientVisit::class, 'patient_visit_id');
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<MedicalRecordAttachment, $this>
     */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MedicalRecordAttachment::class, 'medical_record_attachment_id');
    }
}
