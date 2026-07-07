<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalRequest extends Model
{
    protected $fillable = [
        'approval_matrix_id',
        'requested_by',
        'approved_by',
        'module',
        'action',
        'approvable_type',
        'approvable_id',
        'status',
        'payload',
        'reason',
        'approval_notes',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ApprovalMatrix, $this>
     */
    public function matrix(): BelongsTo
    {
        return $this->belongsTo(ApprovalMatrix::class, 'approval_matrix_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }
}
