<?php

namespace App\Services\Master;

use App\Models\DocumentSignature;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class DocumentSignatureService
{
    public function __construct(
        private readonly AuditTrailService $auditTrailService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return Builder<DocumentSignature>
     */
    public function query(?string $active = null, ?User $actor = null): Builder
    {
        return DocumentSignature::query()
            ->with('user:id,name,email')
            ->when($actor instanceof User && ! $actor->canAccessAllBranches(), fn (Builder $query): Builder => $query
                ->whereHas('user', fn (Builder $user): Builder => $user->accessibleTo($actor)))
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
        $this->authorizePermission($actor, 'documents.create');
        $this->authorizeTarget($actor, $data['user_id'] ?? null);
        $this->validateSignatureFile($file);

        $pendingFiles = [];
        try {
            if ($file instanceof UploadedFile) {
                $pendingFiles[] = $this->attachmentLifecycleService->stage(
                    $file,
                    'document-signatures',
                    'public',
                    'signature_file'
                );
            }

            $result = DB::transaction(function () use ($data, $actor, &$pendingFiles): DocumentSignature {
                $signature = DocumentSignature::query()->create($this->attributes(
                    $data,
                    null,
                    $pendingFiles[0]['temporary_path'] ?? null
                ));
                if ($pendingFiles !== []) {
                    $pendingFiles[0] = $this->attachmentLifecycleService->bind($pendingFiles[0], $signature, 'signature_path');
                }

                $this->audit($signature, 'document-signature.created', 'created', $actor, null, $signature->only(['name', 'role_label', 'is_active']));

                return $signature->load('user');
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh()->load('user');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(DocumentSignature $signature, array $data, ?UploadedFile $file, User $actor): DocumentSignature
    {
        $this->authorizePermission($actor, 'documents.edit');
        $this->authorizeTarget($actor, $signature->user_id);
        $this->authorizeTarget($actor, $data['user_id'] ?? null);
        $this->validateSignatureFile($file);

        $pendingFiles = [];
        $deletions = [];
        try {
            if ($file instanceof UploadedFile) {
                $pendingFiles[] = $this->attachmentLifecycleService->stage(
                    $file,
                    'document-signatures',
                    'public',
                    'signature_file'
                );
            }

            $result = DB::transaction(function () use ($signature, $data, $actor, &$pendingFiles, &$deletions): DocumentSignature {
                $signature = DocumentSignature::query()->lockForUpdate()->findOrFail($signature->id);
                $before = $signature->only(['user_id', 'name', 'role_label', 'signature_path', 'is_active', 'valid_from', 'valid_until', 'notes']);
                $oldPath = $signature->signature_path;

                $signature->fill($this->attributes(
                    $data,
                    $signature,
                    $pendingFiles[0]['temporary_path'] ?? null
                ))->save();
                if ($pendingFiles !== []) {
                    $pendingFiles[0] = $this->attachmentLifecycleService->bind($pendingFiles[0], $signature, 'signature_path');
                    if (is_string($oldPath) && $oldPath !== '') {
                        $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                            $signature,
                            'signature_path',
                            'public',
                            $oldPath,
                            false,
                            'signature_file'
                        );
                    }
                }

                $this->audit($signature, 'document-signature.updated', 'updated', $actor, $before, $signature->only(['user_id', 'name', 'role_label', 'signature_path', 'is_active', 'valid_from', 'valid_until', 'notes']));

                return $signature->refresh()->load('user');
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);
        $this->attachmentLifecycleService->commitDeletions($deletions);

        return $result->refresh()->load('user');
    }

    public function deactivate(DocumentSignature $signature, User $actor): DocumentSignature
    {
        $this->authorizePermission($actor, 'documents.delete');
        $this->authorizeTarget($actor, $signature->user_id);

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
    private function attributes(array $data, ?DocumentSignature $signature = null, ?string $signaturePath = null): array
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

        if ($signaturePath !== null) {
            $attributes['signature_path'] = $signaturePath;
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

    private function authorizeTarget(User $actor, mixed $userId): void
    {
        if ($actor->canAccessAllBranches()) {
            return;
        }

        $target = is_numeric($userId) ? User::query()->find((int) $userId) : null;

        if (! $target instanceof User || ! $actor->canAccessUser($target)) {
            throw new AuthorizationException('Pemilik signature berada di luar cakupan akses.');
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola signature dokumen.');
        }
    }

    private function validateSignatureFile(?UploadedFile $file): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = strtolower((string) $file->getMimeType());

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)
            || ! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)
            || $file->getSize() > 2 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'signature_file' => 'File signature harus berupa JPG, PNG, atau WEBP dengan ukuran maksimal 2 MB.',
            ]);
        }
    }
}
