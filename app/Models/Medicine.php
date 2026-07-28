<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\TaxClass;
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
        'code',
        'barcode',
        'internal_barcode',
        'manufacturer_barcode',
        'product_type',
        'name',
        'generic_name',
        'brand',
        'sub_category',
        'classification',
        'photo_path',
        'description',
        'medicine_category_id',
        'medicine_group_id',
        'dosage_form_id',
        'medicine_unit_id',
        'base_unit_id',
        'purchase_unit_id',
        'selling_unit_id',
        'allow_fraction_sale',
        'medicine_manufacturer_id',
        'purchase_price',
        'manual_cost_reference',
        'manual_cost_reference_notes',
        'selling_price',
        'margin_percent',
        'margin_mode',
        'tax_percent',
        'tax_class',
        'rack',
        'minimum_stock',
        'maximum_stock',
        'uses_batch',
        'uses_expiry',
        'requires_prescription',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:2',
            'manual_cost_reference' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'margin_percent' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_class' => TaxClass::class,
            'minimum_stock' => 'integer',
            'maximum_stock' => 'integer',
            'uses_batch' => 'boolean',
            'uses_expiry' => 'boolean',
            'requires_prescription' => 'boolean',
            'status' => MedicineStatus::class,
            'product_type' => ProductType::class,
            'allow_fraction_sale' => 'boolean',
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
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'base_unit_id');
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'purchase_unit_id');
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function sellingUnit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'selling_unit_id');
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

    /**
     * @return HasMany<MedicineUnitConversion, $this>
     */
    public function unitConversions(): HasMany
    {
        return $this->hasMany(MedicineUnitConversion::class);
    }

    /**
     * @return HasMany<ProductSupplier, $this>
     */
    public function productSuppliers(): HasMany
    {
        return $this->hasMany(ProductSupplier::class);
    }

    /**
     * @return HasMany<ProductPriceHistory, $this>
     */
    public function priceHistories(): HasMany
    {
        return $this->hasMany(ProductPriceHistory::class);
    }

    /**
     * @return HasMany<ProductPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(ProductPrice::class);
    }

    /**
     * @return HasMany<RegulatoryProductProfile, $this>
     */
    public function regulatoryProfiles(): HasMany
    {
        return $this->hasMany(RegulatoryProductProfile::class);
    }

    /**
     * @return HasMany<RegulatoryAssignment, $this>
     */
    public function regulatoryAssignments(): HasMany
    {
        return $this->hasMany(RegulatoryAssignment::class);
    }
}
