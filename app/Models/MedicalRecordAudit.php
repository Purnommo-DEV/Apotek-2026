<?php

namespace App\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class MedicalRecordAudit extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope('accessible_branch', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });

        static::saving(function (MedicalRecordAudit $audit): void {
            $user = Auth::user();

            if ($user instanceof User && ! $audit->isAccessibleTo($user)) {
                throw new AuthorizationException('Audit rekam medis berada di luar cabang yang dapat diakses.');
            }
        });
    }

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

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        return $builder->where(function (Builder $query) use ($user): void {
            foreach ($this->branchRelations() as $relation) {
                $query->orWhereHas($relation, fn (Builder $parent): Builder => $parent->accessibleTo($user));
            }
        });
    }

    public function isAccessibleTo(User $user): bool
    {
        if ($user->canAccessAllBranches()) {
            return true;
        }

        foreach ($this->branchRelations() as $relation) {
            $parent = $this->{$relation}()->first();

            if ($parent !== null && method_exists($parent, 'isAccessibleTo') && $parent->isAccessibleTo($user)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function branchRelations(): array
    {
        return ['examination', 'visit', 'prescription', 'attachment'];
    }
}
