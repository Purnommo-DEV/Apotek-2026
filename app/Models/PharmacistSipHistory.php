<?php

namespace App\Models;

use Database\Factories\PharmacistSipHistoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacistSipHistory extends Model
{
    /** @use HasFactory<PharmacistSipHistoryFactory> */
    use HasFactory;

    protected $fillable = [
        'pharmacist_id',
        'sip_number',
        'issued_at',
        'expired_at',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'expired_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Pharmacist, $this>
     */
    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
    }
}
