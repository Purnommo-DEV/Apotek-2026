<?php

namespace App\Services\Master;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;

class AuditTrailService
{
    /**
     * @return Builder<AuditLog>
     */
    public function query(?string $event = null, ?string $module = null, ?string $userId = null, ?string $from = null, ?string $to = null): Builder
    {
        return AuditLog::query()
            ->with('user:id,name,email')
            ->when($event !== null && $event !== '', fn (Builder $query) => $query->where('event', $event))
            ->when($module !== null && $module !== '', fn (Builder $query) => $query->where('module', $module))
            ->when($userId !== null && $userId !== '', fn (Builder $query) => $query->where('user_id', $userId))
            ->when($from !== null && $from !== '', fn (Builder $query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== null && $to !== '', fn (Builder $query) => $query->whereDate('created_at', '<=', $to))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $event,
        string $action,
        ?int $userId,
        ?string $module = null,
        ?Model $auditable = null,
        ?array $before = null,
        ?array $after = null,
        ?string $description = null
    ): ?AuditLog {
        if (! $this->tableReady()) {
            return null;
        }

        return AuditLog::query()->create([
            'user_id' => $userId,
            'event' => $event,
            'module' => $module,
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'action' => $action,
            'description' => $description,
            'before' => $before,
            'after' => $after,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
            'created_at' => now(),
        ]);
    }

    public function recordModelEvent(string $eventName, Model $model): void
    {
        if ($model instanceof AuditLog || ! str_starts_with($model::class, 'App\\Models\\')) {
            return;
        }

        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $action = str_contains($eventName, 'created')
            ? 'created'
            : (str_contains($eventName, 'deleted') ? 'deleted' : 'updated');

        $this->record(
            'model.'.$action,
            $action,
            (int) $user->id,
            $this->moduleFromModel($model),
            $model,
            $action === 'created' ? null : $this->safeAttributes($model->getOriginal()),
            $action === 'deleted' ? null : $this->safeAttributes($model->getAttributes()),
            class_basename($model).' '.$action
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function safeAttributes(array $attributes): array
    {
        return Arr::except($attributes, ['password', 'remember_token', 'token_hash']);
    }

    private function moduleFromModel(Model $model): string
    {
        return str($model::class)
            ->afterLast('\\')
            ->snake('-')
            ->plural()
            ->toString();
    }

    private function tableReady(): bool
    {
        try {
            return Schema::hasTable('audit_logs');
        } catch (\Throwable) {
            return false;
        }
    }
}
