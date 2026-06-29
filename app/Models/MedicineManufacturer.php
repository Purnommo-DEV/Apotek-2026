<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use Database\Factories\MedicineManufacturerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MedicineManufacturer extends Model
{
    /** @use HasFactory<MedicineManufacturerFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'phone',
        'email',
        'address',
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
