<?php

namespace App\Models;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\MedicalRecordAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MedicalRecordAttachment extends Model
{
    /** @use HasFactory<MedicalRecordAttachmentFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'patient_id',
        'branch_id',
        'medical_examination_id',
        'patient_visit_id',
        'prescription_id',
        'uploaded_by',
        'title',
        'category',
        'file_path',
        'file_name',
        'mime_type',
        'file_size',
        'notes',
        'is_active',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'category' => MedicalRecordAttachmentCategory::class,
            'file_size' => 'integer',
            'is_active' => 'boolean',
            'archived_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<MedicalRecordAudit, $this>
     */
    public function audits(): HasMany
    {
        return $this->hasMany(MedicalRecordAudit::class);
    }

    public function fileUrl(): string
    {
        return route('medical-records.attachments.download', $this);
    }

    public function canBeEdited(): bool
    {
        return $this->is_active;
    }
}
