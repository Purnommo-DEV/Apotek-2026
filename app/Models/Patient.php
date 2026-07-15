<?php

namespace App\Models;

use App\Enums\BranchStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::addGlobalScope('accessible_patient', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });
    }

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

    /** @return HasMany<Sale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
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

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        $branchIds = $user->accessibleBranchIds();
        if ($branchIds === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->where(function (Builder $query) use ($branchIds, $user): void {
            foreach (['visits', 'prescriptions', 'queues', 'examinations', 'sales', 'receivables', 'medicalRecordAttachments'] as $relation) {
                $query->orWhereHas($relation, fn (Builder $owned): Builder => $owned->accessibleTo($user));
            }

            $query->orWhereExists(function ($audit) use ($branchIds): void {
                $audit->selectRaw('1')
                    ->from('audit_logs')
                    ->join('branch_user', 'branch_user.user_id', '=', 'audit_logs.user_id')
                    ->whereColumn('audit_logs.auditable_id', 'patients.id')
                    ->where('audit_logs.auditable_type', self::class)
                    ->whereIn('audit_logs.event', ['model.created', 'patient.owner_assigned'])
                    ->whereIn('branch_user.branch_id', $branchIds)
                    ->where('branch_user.status', BranchStatus::Active->value);
            });
        });
    }

    public function isAccessibleTo(User $user): bool
    {
        if ($user->canAccessAllBranches()) {
            return true;
        }

        return static::query()
            ->withoutGlobalScope('accessible_patient')
            ->accessibleTo($user)
            ->whereKey($this->getKey())
            ->exists();
    }
}
