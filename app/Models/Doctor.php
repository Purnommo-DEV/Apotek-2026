<?php

namespace App\Models;

use App\Enums\DoctorStatus;
use Database\Factories\DoctorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Doctor extends Model
{
    /** @use HasFactory<DoctorFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'code',
        'name',
        'specialization',
        'sip_number',
        'str_number',
        'phone',
        'email',
        'service_fee',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'service_fee' => 'decimal:2',
            'status' => DoctorStatus::class,
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<DoctorSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class);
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

    public function isActive(): bool
    {
        return $this->status === DoctorStatus::Active;
    }
}
