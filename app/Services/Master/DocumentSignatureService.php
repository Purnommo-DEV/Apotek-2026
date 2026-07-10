<?php

namespace App\Services\Master;

use App\Models\DocumentSignature;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class DocumentSignatureService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService
    ) {}

    /**
     * @return Builder<DocumentSignature>
     */
    public function query(?string $active = null): Builder
    {
        return DocumentSignature::query()
            ->with('user:id,name,email')
            ->when($active === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($active === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('name');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, ?UploadedFile $file, User $actor): DocumentSignature
    {
        return DB::transaction(function () use ($data, $file, $actor): DocumentSignature {
            $signature = DocumentSignature::query()->create($this->attributes($data, $file));

            $this->audit($signature, 'document-signature.created', 'created', $actor, null, $signature->only(['name', 'role_label', 'is_active']));

            return $signature->load('user');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentSignature $signature, array $data, ?UploadedFile $file, User $actor): DocumentSignature
    {
        return DB::transaction(function () use ($signature, $data, $file, $actor): DocumentSignature {
            $signature = DocumentSignature::query()->lockForUpdate()->findOrFail($signature->id);
            $before = $signature->only(['user_id', 'name', 'role_label', 'signature_path', 'is_active', 'valid_from', 'valid_until', 'notes']);

            $signature->fill($this->attributes($data, $file, $signature))->save();

            $this->audit($signature, 'document-signature.updated', 'updated', $actor, $before, $signature->only(['user_id', 'name', 'role_label', 'signature_path', 'is_active', 'valid_from', 'valid_until', 'notes']));

            return $signature->refresh()->load('user');
        });
    }

    public function deactivate(DocumentSignature $signature, User $actor): DocumentSignature
    {
        return DB::transaction(function () use ($signature, $actor): DocumentSignature {
            $signature = DocumentSignature::query()->lockForUpdate()->findOrFail($signature->id);
            $before = ['is_active' => $signature->is_active];
            $signature->forceFill(['is_active' => false])->save();

            $this->audit($signature, 'document-signature.deactivated', 'deactivated', $actor, $before, ['is_active' => false]);

            return $signature->refresh()->load('user');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?UploadedFile $file, ?DocumentSignature $signature = null): array
    {
        $attributes = [
            'user_id' => $data['user_id'] ?? null,
            'name' => trim((string) $data['name']),
            'role_label' => filled($data['role_label'] ?? null) ? trim((string) $data['role_label']) : null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'valid_from' => $data['valid_from'] ?? null,
            'valid_until' => $data['valid_until'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        if ($file instanceof UploadedFile) {
            $attributes['signature_path'] = $file->store('document-signatures', 'public');
        } elseif ($signature instanceof DocumentSignature) {
            $attributes['signature_path'] = $signature->signature_path;
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(DocumentSignature $signature, string $event, string $action, User $actor, ?array $before, ?array $after): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor->id,
            'documents',
            $signature,
            $before,
            $after,
            'Document signature management diperbarui.'
        );
    }
}
