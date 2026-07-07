<?php

namespace App\Models;

use App\Enums\SupplierStatus;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'pic_name',
        'phone',
        'email',
        'address',
        'city',
        'province',
        'postal_code',
        'tax_number',
        'is_pkp',
        'default_tax_mode',
        'lead_time_days',
        'is_favorite',
        'priority_score',
        'payment_term_days',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'payment_term_days' => 'integer',
            'is_pkp' => 'boolean',
            'lead_time_days' => 'integer',
            'is_favorite' => 'boolean',
            'priority_score' => 'integer',
            'status' => SupplierStatus::class,
        ];
    }

    /**
     * @return HasMany<SupplierDebt, $this>
     */
    public function debts(): HasMany
    {
        return $this->hasMany(SupplierDebt::class);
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

    public function isActive(): bool
    {
        return $this->status === SupplierStatus::Active;
    }
}
