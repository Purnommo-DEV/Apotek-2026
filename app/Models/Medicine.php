<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use Database\Factories\MedicineFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Medicine extends Model
{
    /** @use HasFactory<MedicineFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'barcode',
        'name',
        'generic_name',
        'medicine_category_id',
        'medicine_group_id',
        'dosage_form_id',
        'medicine_unit_id',
        'medicine_manufacturer_id',
        'purchase_price',
        'selling_price',
        'margin_percent',
        'tax_percent',
        'rack',
        'minimum_stock',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'margin_percent' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'minimum_stock' => 'integer',
            'status' => MedicineStatus::class,
        ];
    }

    /**
     * @return BelongsTo<MedicineCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MedicineCategory::class, 'medicine_category_id');
    }

    /**
     * @return BelongsTo<MedicineGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MedicineGroup::class, 'medicine_group_id');
    }

    /**
     * @return BelongsTo<DosageForm, $this>
     */
    public function dosageForm(): BelongsTo
    {
        return $this->belongsTo(DosageForm::class);
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'medicine_unit_id');
    }

    /**
     * @return BelongsTo<MedicineManufacturer, $this>
     */
    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(MedicineManufacturer::class, 'medicine_manufacturer_id');
    }

    /**
     * @return HasMany<MedicineStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(MedicineStock::class);
    }
}
