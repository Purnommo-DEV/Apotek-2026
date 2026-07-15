<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\SaleItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaleItem extends Model
{
    /** @use HasFactory<SaleItemFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected const ACCESSIBLE_BRANCH_RELATION = 'sale';

    protected $fillable = [
        'sale_id',
        'medicine_id',
        'unit_id',
        'medicine_stock_id',
        'prescription_item_id',
        'batch_number',
        'expired_at',
        'quantity',
        'conversion_factor',
        'base_quantity',
        'unit_price',
        'discount_percent',
        'discount_amount',
        'tax_base',
        'tax_percent',
        'tax_mode',
        'tax_amount',
        'line_total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expired_at' => 'date',
            'quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'base_quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_base' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * @return BelongsTo<MedicineStock, $this>
     */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    /**
     * @return BelongsTo<PrescriptionItem, $this>
     */
    public function prescriptionItem(): BelongsTo
    {
        return $this->belongsTo(PrescriptionItem::class);
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'unit_id');
    }
}
