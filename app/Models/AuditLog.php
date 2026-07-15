<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::addGlobalScope('accessible_audit', function (Builder $builder): void {
            $user = Auth::user();

            if (! $user instanceof User || $user->canAccessAllBranches()) {
                return;
            }

            $builder->where(function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id)
                    ->orWhereHasMorph('auditable', '*', function (Builder $auditable, string $type) use ($user): void {
                        if (! class_exists($type) || ! method_exists(new $type, 'scopeAccessibleTo')) {
                            $auditable->whereRaw('1 = 0');

                            return;
                        }

                        $auditable->accessibleTo($user);
                    });
            });
        });
    }

    protected $fillable = [
        'user_id',
        'event',
        'module',
        'auditable_type',
        'auditable_id',
        'action',
        'description',
        'before',
        'after',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}
