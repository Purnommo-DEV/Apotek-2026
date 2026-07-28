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
        'supports_expired_return',
        'return_expired_allowed',
        'minimal_remaining_ed_days',
        'return_window_days',
        'required_return_documents',
        'maximum_return_days',
        'special_return_note',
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
            'supports_expired_return' => 'boolean',
            'return_expired_allowed' => 'boolean',
            'minimal_remaining_ed_days' => 'integer',
            'return_window_days' => 'integer',
            'required_return_documents' => 'array',
            'maximum_return_days' => 'integer',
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
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * @return HasMany<SupplierInvoice, $this>
     */
    public function supplierInvoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class);
    }

    /**
     * @return HasMany<CreditNoteLedger, $this>
     */
    public function creditNoteLedgers(): HasMany
    {
        return $this->hasMany(CreditNoteLedger::class);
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
     * @return HasMany<RegulatorySupplierQualification, $this>
     */
    public function regulatoryQualifications(): HasMany
    {
        return $this->hasMany(RegulatorySupplierQualification::class);
    }

    public function isActive(): bool
    {
        return $this->status === SupplierStatus::Active;
    }
}
