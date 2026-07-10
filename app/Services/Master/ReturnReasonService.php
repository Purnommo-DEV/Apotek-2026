<?php

namespace App\Services\Master;

use App\Models\ReturnReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReturnReasonService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService
    ) {}

    /**
     * @return Builder<ReturnReason>
     */
    public function query(?string $active = null): Builder
    {
        return ReturnReason::query()
            ->when($active === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($active === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): ReturnReason
    {
        return DB::transaction(function () use ($data, $actor): ReturnReason {
            $reason = ReturnReason::query()->create($this->attributes($data));

            $this->audit($reason, 'return-reason.created', 'created', $actor, null, $reason->only(['code', 'name', 'is_active']));

            return $reason;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ReturnReason $reason, array $data, User $actor): ReturnReason
    {
        return DB::transaction(function () use ($reason, $data, $actor): ReturnReason {
            $reason = ReturnReason::query()->lockForUpdate()->findOrFail($reason->id);
            $before = $reason->only(['code', 'name', 'description', 'is_active', 'sort_order']);

            $reason->fill($this->attributes($data))->save();

            $this->audit($reason, 'return-reason.updated', 'updated', $actor, $before, $reason->only(['code', 'name', 'description', 'is_active', 'sort_order']));

            return $reason->refresh();
        });
    }

    public function deactivate(ReturnReason $reason, User $actor): ReturnReason
    {
        return DB::transaction(function () use ($reason, $actor): ReturnReason {
            $reason = ReturnReason::query()->lockForUpdate()->findOrFail($reason->id);
            $before = $reason->only(['is_active']);
            $reason->forceFill(['is_active' => false])->save();

            $this->audit($reason, 'return-reason.deactivated', 'deactivated', $actor, $before, ['is_active' => false]);

            return $reason->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'code' => $this->normalizeCode((string) $data['code']),
            'name' => trim((string) $data['name']),
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }

    private function normalizeCode(string $value): string
    {
        return str($value)
            ->trim()
            ->lower()
            ->replaceMatches('/\s+/', '_')
            ->replaceMatches('/[^a-z0-9_\-]/', '')
            ->toString();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(ReturnReason $reason, string $event, string $action, User $actor, ?array $before, ?array $after): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor->id,
            'return-reasons',
            $reason,
            $before,
            $after,
            'Master alasan retur diperbarui.'
        );
    }
}
