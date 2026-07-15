<?php

namespace App\Services\Master;

use App\Models\Pharmacist;
use App\Models\PharmacistSipHistory;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PharmacistService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return Builder<Pharmacist>
     */
    public function query(?string $status = null, ?string $sipNumber = null): Builder
    {
        return Pharmacist::query()
            ->with(['user:id,name,email'])
            ->withCount(['sipHistories', 'documents'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($sipNumber !== null && $sipNumber !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($sipNumber): void {
                $query
                    ->where('sip_number', 'like', "%{$sipNumber}%")
                    ->orWhere('str_number', 'like', "%{$sipNumber}%");
            }))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Pharmacist
    {
        $this->authorizePayload($data, $actor, 'pharmacists.create');

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($data, $actor, &$pendingFiles): Pharmacist {
                $pharmacist = Pharmacist::query()->create($this->pharmacistAttributes($data));

                $this->syncSipHistories($pharmacist, $data['sip_histories']);
                $this->storeDocuments($pharmacist, $data['documents'] ?? [], $actor, $pendingFiles);

                return $pharmacist->load(['user', 'sipHistories', 'documents.uploader']);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh()->load(['user', 'sipHistories', 'documents.uploader']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Pharmacist $pharmacist, array $data, User $actor): Pharmacist
    {
        $this->authorizePharmacist($pharmacist, $actor, 'pharmacists.edit');
        $this->authorizePayload($data, $actor, 'pharmacists.edit');

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($pharmacist, $data, $actor, &$pendingFiles): Pharmacist {
                $pharmacist->fill($this->pharmacistAttributes($data, $pharmacist))->save();

                $this->syncSipHistories($pharmacist, $data['sip_histories']);
                $this->storeDocuments($pharmacist, $data['documents'] ?? [], $actor, $pendingFiles);

                return $pharmacist->load(['user', 'sipHistories', 'documents.uploader']);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh()->load(['user', 'sipHistories', 'documents.uploader']);
    }

    public function delete(Pharmacist $pharmacist, User $actor): void
    {
        $this->authorizePharmacist($pharmacist, $actor, 'pharmacists.delete');
        $pharmacist->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function pharmacistAttributes(array $data, ?Pharmacist $pharmacist = null): array
    {
        return [
            'user_id' => $data['user_id'] ?? null,
            'code' => $this->codeGenerator->resolve('pharmacist', $data['code'] ?? null, 'pharmacists', 'code', $pharmacist?->id),
            'name' => $data['name'],
            'sip_number' => $data['sip_number'],
            'str_number' => $data['str_number'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $sipHistories
     */
    private function syncSipHistories(Pharmacist $pharmacist, array $sipHistories): void
    {
        $pharmacist->sipHistories()->delete();

        collect($sipHistories)
            ->map(fn (array $history): array => [
                'sip_number' => $history['sip_number'],
                'issued_at' => $history['issued_at'] ?? null,
                'expired_at' => $history['expired_at'] ?? null,
                'is_active' => filter_var($history['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'notes' => $history['notes'] ?? null,
            ])
            ->each(fn (array $history): PharmacistSipHistory => $pharmacist->sipHistories()->create($history));
    }

    /**
     * @param  array<int, UploadedFile>  $documents
     */
    private function storeDocuments(Pharmacist $pharmacist, array $documents, User $actor, array &$pendingFiles): void
    {
        if (count($documents) > 10) {
            throw ValidationException::withMessages(['documents' => 'Maksimal 10 dokumen dapat diunggah.']);
        }

        foreach ($documents as $document) {
            if (! $document instanceof UploadedFile) {
                continue;
            }

            $extension = strtolower($document->getClientOriginalExtension());
            if (! $document->isValid()
                || ! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'webp'], true)
                || $document->getSize() > 5 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'documents' => 'Dokumen apoteker harus berupa PDF atau gambar maksimal 5 MB.',
                ]);
            }

            $pending = $this->attachmentLifecycleService->stage(
                $document,
                "pharmacist-documents/{$pharmacist->id}",
                'local',
                'documents'
            );
            $fileName = basename($pending['final_path']);

            $storedDocument = $pharmacist->documents()->create([
                'uploaded_by' => $actor->id,
                'document_type' => 'legal',
                'file_name' => $fileName,
                'original_name' => $document->getClientOriginalName(),
                'path' => $pending['temporary_path'],
                'mime_type' => $document->getMimeType(),
                'size' => $document->getSize(),
            ]);
            $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $storedDocument, 'path');
        }
    }

    /** @param array<string, mixed> $data */
    private function authorizePayload(array $data, User $actor, string $permission): void
    {
        $this->authorizePermission($actor, $permission);

        if ($actor->canAccessAllBranches()) {
            return;
        }

        $userId = $data['user_id'] ?? null;
        $targetUser = $userId === null ? null : User::query()->find($userId);

        if ($targetUser === null || ! $actor->canAccessUser($targetUser)) {
            throw new AuthorizationException('Akun apoteker berada di luar cabang yang dapat diakses.');
        }
    }

    private function authorizePharmacist(Pharmacist $pharmacist, User $actor, string $permission): void
    {
        $this->authorizePermission($actor, $permission);

        if (! $pharmacist->isAccessibleTo($actor)) {
            throw new AuthorizationException('Apoteker berada di luar cabang yang dapat diakses.');
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola apoteker.');
        }
    }
}
