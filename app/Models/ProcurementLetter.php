<?php

namespace App\Models;

use Database\Factories\ProcurementLetterFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProcurementLetter extends Model
{
    /** @use HasFactory<ProcurementLetterFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'letter_category',
        'description',
        'is_active',
        'template_document',
        'document_number_type',
        'number_prefix',
        'number_format',
        'number_reset_period',
        'number_length',
        'include_date',
        'date_format',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'include_date' => 'boolean',
            'number_length' => 'integer',
        ];
    }

    /**
     * @return HasMany<ProcurementLetterProductType, $this>
     */
    public function productTypes(): HasMany
    {
        return $this->hasMany(ProcurementLetterProductType::class);
    }

    /**
     * @return HasMany<PurchaseOrder, $this>
     */
    public function purchases(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function supportsProductType(string $productType): bool
    {
        if (! $this->relationLoaded('productTypes')) {
            $this->load('productTypes');
        }

        return $this->productTypes->contains(
            fn (ProcurementLetterProductType $row): bool => $row->product_type === $productType
        );
    }
}
