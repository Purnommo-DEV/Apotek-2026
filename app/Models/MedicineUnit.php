<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use Database\Factories\MedicineUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicineUnit extends Model
{
    /** @use HasFactory<MedicineUnitFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'symbol',
        'description',
        'status',
    ];

    protected function casts(): array
    {
        return [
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
