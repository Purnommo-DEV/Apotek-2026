<?php

namespace App\Models;

use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'patient_number',
        'name',
        'gender',
        'birth_date',
        'identity_number',
        'phone',
        'email',
        'address',
        'city',
        'province',
        'postal_code',
        'emergency_contact_name',
        'emergency_contact_phone',
        'allergy_notes',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'gender' => PatientGender::class,
            'status' => PatientStatus::class,
        ];
    }

    /**
     * @return HasMany<PatientVisit, $this>
     */
    public function visits(): HasMany
    {
        return $this->hasMany(PatientVisit::class);
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }

    /**
     * @return HasMany<PatientQueue, $this>
     */
    public function queues(): HasMany
    {
        return $this->hasMany(PatientQueue::class);
    }

    /**
     * @return HasMany<MedicalExamination, $this>
     */
    public function examinations(): HasMany
    {
        return $this->hasMany(MedicalExamination::class);
    }

    /**
     * @return HasOne<PatientMembership, $this>
     */
    public function membership(): HasOne
    {
        return $this->hasOne(PatientMembership::class);
    }

    /**
     * @return HasMany<MembershipHistory, $this>
     */
    public function membershipHistories(): HasMany
    {
        return $this->hasMany(MembershipHistory::class);
    }

    /**
     * @return HasMany<LoyaltyPointTransaction, $this>
     */
    public function loyaltyPointTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyPointTransaction::class);
    }

    /**
     * @return HasMany<PatientReceivable, $this>
     */
    public function receivables(): HasMany
    {
        return $this->hasMany(PatientReceivable::class);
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
