<?php

namespace App\Models;

use App\Enums\BranchStatus;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'phone',
        'address',
        'city',
        'province',
        'postal_code',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'status' => BranchStatus::class,
        ];
    }

    /**
     * @return HasMany<BranchOperatingHour, $this>
     */
    public function operatingHours(): HasMany
    {
        return $this->hasMany(BranchOperatingHour::class);
    }

    /**
     * @return HasMany<MedicineStock, $this>
     */
    public function medicineStocks(): HasMany
    {
        return $this->hasMany(MedicineStock::class);
    }

    /**
     * @return HasMany<Warehouse, $this>
     */
    public function warehouses(): HasMany
    {
        return $this->hasMany(Warehouse::class);
    }

    /**
     * @return HasMany<WarehouseMapping, $this>
     */
    public function warehouseMappings(): HasMany
    {
        return $this->hasMany(WarehouseMapping::class);
    }

    /**
     * @return HasMany<RegulatoryFacilityProfile, $this>
     */
    public function regulatoryFacilityProfiles(): HasMany
    {
        return $this->hasMany(RegulatoryFacilityProfile::class);
    }

    /**
     * @return HasMany<RegulatoryAuthorityAssignment, $this>
     */
    public function regulatoryAuthorityAssignments(): HasMany
    {
        return $this->hasMany(RegulatoryAuthorityAssignment::class);
    }

    /**
     * @return HasMany<SupplierDebt, $this>
     */
    public function supplierDebts(): HasMany
    {
        return $this->hasMany(SupplierDebt::class);
    }

    /**
     * @return HasMany<PatientReceivable, $this>
     */
    public function patientReceivables(): HasMany
    {
        return $this->hasMany(PatientReceivable::class);
    }

    /**
     * @return HasMany<PatientQueue, $this>
     */
    public function patientQueues(): HasMany
    {
        return $this->hasMany(PatientQueue::class);
    }

    /**
     * @return HasMany<MedicalExamination, $this>
     */
    public function medicalExaminations(): HasMany
    {
        return $this->hasMany(MedicalExamination::class);
    }

    /**
     * @return HasMany<MedicalRecordAttachment, $this>
     */
    public function medicalRecordAttachments(): HasMany
    {
        return $this->hasMany(MedicalRecordAttachment::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot(['is_primary', 'status'])
            ->withTimestamps();
    }

    public function isActive(): bool
    {
        return $this->status === BranchStatus::Active;
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        return $user->canAccessAllBranches()
            ? $builder
            : $builder->whereIn($builder->getModel()->qualifyColumn('id'), $user->accessibleBranchIds());
    }

    public function isAccessibleTo(User $user): bool
    {
        return $user->canAccessBranch($this->getKey());
    }
}
