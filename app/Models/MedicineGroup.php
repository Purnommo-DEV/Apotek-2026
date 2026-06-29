<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use Database\Factories\MedicineGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicineGroup extends Model
{
    /** @use HasFactory<MedicineGroupFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'requires_prescription',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'requires_prescription' => 'boolean',
            'status' => MedicineStatus::class,
        ];
    }

    /**
     * @return HasMany<Medicine, $this>
     */
    public function medicines(): HasMany
    {
        return $this->hasMany(Medicine::class);
    }
}
