<?php

namespace App\Services\Foundation;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class AttachmentLifecycleService
{
    public const RECOVERY_POINT_LOCK = 'system:attachment-recovery-point';

    private const JOURNAL_DIRECTORY = '.recovery/attachment-journals';

    private const PENDING_DIRECTORY = '.recovery/pending-attachments';

    private const MUTATION_LOCK_SECONDS = 300;

    private const SNAPSHOT_LOCK_SECONDS = 21600;

    private ?Lock $recoveryPointLock = null;

    private int $recoveryPointLockDepth = 0;

    /** @var array<string, true> */
    private array $operationLeases = [];

    public function withRecoveryPointConsistency(callable $callback, string $errorKey = 'backup'): mixed
    {
        $this->acquireRecoveryPointLock(
            self::SNAPSHOT_LOCK_SECONDS,
            max(1, (int) config('production.backup.recovery_point_lock_wait_seconds', 30)),
            $errorKey,
            'Recovery Point belum dapat dibentuk karena perubahan attachment masih berlangsung. Coba ulangi proses.'
        );

        try {
            return $callback();
        } finally {
            $this->releaseRecoveryPointLock();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function stage(
        UploadedFile $file,
        string $finalDirectory,
        string $disk = 'local',
        string $errorKey = 'attachments',
        ?string $preferredFileName = null
    ): array {
        $id = (string) Str::uuid();
        $extension = strtolower($file->getClientOriginalExtension());
        $fileName = $preferredFileName ?? $id.($extension !== '' ? '.'.$extension : '');
        if (basename($fileName) !== $fileName || in_array($fileName, ['', '.', '..'], true)) {
            throw ValidationException::withMessages([$errorKey => 'Nama file attachment tidak valid.']);
        }
        $finalDirectory = trim(str_replace('\\', '/', $finalDirectory), '/');
        $temporaryPath = self::PENDING_DIRECTORY.'/'.$id.'/'.$fileName;
        $finalPath = ($finalDirectory !== '' ? $finalDirectory.'/' : '').$fileName;
        $journalPath = self::JOURNAL_DIRECTORY.'/publish-'.$id.'.json';

        try {
            $this->acquireOperationLease($id, $errorKey);

            if (! $file->isValid() || ! is_string($file->getRealPath())) {
                throw new RuntimeException('Uploaded file tidak valid.');
            }

            $sourceHash = hash_file('sha256', $file->getRealPath());
            $sourceSize = filesize($file->getRealPath());
            if (! is_string($sourceHash) || ! is_int($sourceSize)) {
                throw new RuntimeException('Metadata uploaded file tidak dapat dibaca.');
            }

            $source = fopen($file->getRealPath(), 'rb');
            if (! is_resource($source)) {
                throw new RuntimeException('Uploaded file tidak dapat dibaca.');
            }
            try {
                if (! Storage::disk($disk)->writeStream($temporaryPath, $source)) {
                    throw new RuntimeException('Storage menolak write stream attachment.');
                }
            } finally {
                fclose($source);
            }

            [$storedHash, $storedSize] = $this->storageFingerprint($disk, $temporaryPath);
            if ($storedSize !== $sourceSize || ! hash_equals($sourceHash, $storedHash)) {
                throw new RuntimeException('Attachment berubah saat staging.');
            }

            $pending = [
                'version' => 1,
                'type' => 'publish',
                'id' => $id,
                'disk' => $disk,
                'temporary_path' => $temporaryPath,
                'final_path' => $finalPath,
                'sha256' => $sourceHash,
                'size' => $sourceSize,
                'model_class' => null,
                'model_id' => null,
                'column' => null,
                'json_reference' => false,
                'created_at' => now()->toISOString(),
                'journal_path' => $journalPath,
            ];
            $this->writeJournal($journalPath, $pending);

            return $pending;
        } catch (ValidationException $exception) {
            $this->deleteQuietly($disk, $temporaryPath);
            $this->deleteJournalQuietly($journalPath);
            $this->releaseOperationLease(['id' => $id]);

            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteQuietly($disk, $temporaryPath);
            $this->deleteJournalQuietly($journalPath);
            $this->releaseOperationLease(['id' => $id]);
            Log::warning('Attachment staging failed.', [
                'disk' => $disk,
                'directory' => $finalDirectory,
                'exception' => $exception,
            ]);

            throw ValidationException::withMessages([
                $errorKey => 'Lampiran tidak dapat disimpan karena storage sedang bermasalah. Tidak ada perubahan transaksi yang dipertahankan.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function stageContents(
        string $contents,
        string $finalPath,
        string $disk = 'local',
        string $errorKey = 'document'
    ): array {
        $id = (string) Str::uuid();
        $temporaryPath = self::PENDING_DIRECTORY.'/'.$id.'/'.basename(str_replace('\\', '/', $finalPath));
        $journalPath = self::JOURNAL_DIRECTORY.'/publish-'.$id.'.json';
        $finalPath = trim(str_replace('\\', '/', $finalPath), '/');

        try {
            $this->acquireOperationLease($id, $errorKey);

            if ($finalPath === '' || str_contains($finalPath, '../')) {
                throw new RuntimeException('Final storage path tidak valid.');
            }
            if (! Storage::disk($disk)->put($temporaryPath, $contents)) {
                throw new RuntimeException('Storage menolak content attachment.');
            }

            $hash = hash('sha256', $contents);
            [$storedHash, $storedSize] = $this->storageFingerprint($disk, $temporaryPath);
            if ($storedSize !== strlen($contents) || ! hash_equals($hash, $storedHash)) {
                throw new RuntimeException('Content berubah saat staging.');
            }

            $pending = [
                'version' => 1,
                'type' => 'publish',
                'id' => $id,
                'disk' => $disk,
                'temporary_path' => $temporaryPath,
                'final_path' => $finalPath,
                'sha256' => $hash,
                'size' => strlen($contents),
                'model_class' => null,
                'model_id' => null,
                'column' => null,
                'json_reference' => false,
                'created_at' => now()->toISOString(),
                'journal_path' => $journalPath,
            ];
            $this->writeJournal($journalPath, $pending);

            return $pending;
        } catch (ValidationException $exception) {
            $this->deleteQuietly($disk, $temporaryPath);
            $this->deleteJournalQuietly($journalPath);
            $this->releaseOperationLease(['id' => $id]);

            throw $exception;
        } catch (Throwable $exception) {
            $this->deleteQuietly($disk, $temporaryPath);
            $this->deleteJournalQuietly($journalPath);
            $this->releaseOperationLease(['id' => $id]);
            Log::warning('Content staging failed.', [
                'disk' => $disk,
                'path' => $finalPath,
                'exception' => $exception,
            ]);

            throw ValidationException::withMessages([
                $errorKey => 'Dokumen tidak dapat disimpan karena storage sedang bermasalah. Transaksi tetap berada pada state yang konsisten.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $pending
     * @return array<string, mixed>
     */
    public function bind(array $pending, Model $model, string|array $column, bool $jsonReference = false): array
    {
        try {
            $columns = is_array($column) ? array_values($column) : [$column];
            if ($columns === [] || collect($columns)->contains(fn (mixed $value): bool => ! is_string($value) || $value === '')) {
                throw new RuntimeException('Kolom reference attachment tidak valid.');
            }
            $pending['model_class'] = $model::class;
            $pending['model_id'] = $model->getKey();
            $pending['column'] = $columns[0];
            $pending['columns'] = $columns;
            $pending['json_reference'] = $jsonReference;
            $this->writeJournal($pending['journal_path'], $pending);

            return $pending;
        } catch (Throwable $exception) {
            $this->releaseOperationLease($pending);

            throw $exception;
        }
    }

    /** @param list<array<string, mixed>> $pendingFiles */
    public function publishAll(array $pendingFiles): int
    {
        if ($pendingFiles !== [] && DB::transactionLevel() > 0) {
            DB::afterCommit(function () use ($pendingFiles): void {
                foreach ($pendingFiles as $pending) {
                    $this->publish($pending);
                }
            });

            return 0;
        }

        $published = 0;
        foreach ($pendingFiles as $pending) {
            if ($this->publish($pending)) {
                $published++;
            }
        }

        return $published;
    }

    /** @param list<array<string, mixed>> $pendingFiles */
    public function discardAll(array $pendingFiles): void
    {
        foreach ($pendingFiles as $pending) {
            try {
                $deleted = $this->deleteQuietly((string) $pending['disk'], (string) $pending['temporary_path']);
                if ($deleted) {
                    $this->deleteJournalQuietly((string) $pending['journal_path']);
                }
            } finally {
                $this->releaseOperationLease($pending);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function prepareDeletion(
        Model $model,
        string $column,
        string $disk,
        string $path,
        bool $jsonReference = false,
        string $errorKey = 'attachment'
    ): array {
        $id = (string) Str::uuid();
        $journal = [
            'version' => 1,
            'type' => 'delete',
            'id' => $id,
            'disk' => $disk,
            'path' => $path,
            'model_class' => $model::class,
            'model_id' => $model->getKey(),
            'column' => $column,
            'json_reference' => $jsonReference,
            'created_at' => now()->toISOString(),
            'journal_path' => self::JOURNAL_DIRECTORY.'/delete-'.$id.'.json',
        ];

        try {
            $this->acquireOperationLease($id, $errorKey);
            $this->writeJournal($journal['journal_path'], $journal);
        } catch (ValidationException $exception) {
            $this->releaseOperationLease($journal);

            throw $exception;
        } catch (Throwable $exception) {
            $this->releaseOperationLease($journal);
            Log::warning('Attachment deletion journal failed.', ['exception' => $exception, 'path' => $path]);
            throw ValidationException::withMessages([
                $errorKey => 'Lampiran belum dapat dihapus karena recovery journal tidak tersedia.',
            ]);
        }

        return $journal;
    }

    /** @param list<array<string, mixed>> $deletions */
    public function commitDeletions(array $deletions): int
    {
        if ($deletions !== [] && DB::transactionLevel() > 0) {
            DB::afterCommit(function () use ($deletions): void {
                foreach ($deletions as $journal) {
                    $this->processDeletion($journal);
                }
            });

            return 0;
        }

        $deleted = 0;
        foreach ($deletions as $journal) {
            if ($this->processDeletion($journal)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @param list<array<string, mixed>> $deletions */
    public function cancelDeletions(array $deletions): void
    {
        foreach ($deletions as $journal) {
            try {
                $this->deleteJournalQuietly((string) $journal['journal_path']);
            } finally {
                $this->releaseOperationLease($journal);
            }
        }
    }

    public function reconcile(bool $quiesced = false): array
    {
        return $this->withRecoveryPointConsistency(
            fn (): array => $this->reconcileLocked($quiesced),
            'backup'
        );
    }

    private function reconcileLocked(bool $quiesced): array
    {
        $result = ['published' => 0, 'deleted' => 0, 'relocated' => 0, 'discarded' => 0, 'pending' => 0];
        $disk = Storage::disk('local');
        foreach ($disk->files(self::JOURNAL_DIRECTORY) as $journalPath) {
            try {
                $journal = $this->readJournal($journalPath);
                if (($journal['type'] ?? null) === 'publish') {
                    if (! filled($journal['model_class'] ?? null) || ! filled($journal['model_id'] ?? null)) {
                        if ($quiesced || $this->journalIsOlderThan($journal, 60)) {
                            if ($this->deleteQuietly((string) $journal['disk'], (string) $journal['temporary_path'])) {
                                if ($this->deleteJournalQuietly((string) $journal['journal_path'])) {
                                    $result['discarded']++;
                                } else {
                                    $result['pending']++;
                                }
                            } else {
                                $result['pending']++;
                            }
                        } else {
                            $result['pending']++;
                        }

                        continue;
                    }
                    if (! $quiesced
                        && ! $this->findModel($journal) instanceof Model
                        && ! $this->journalIsOlderThan($journal, 5)) {
                        $result['pending']++;

                        continue;
                    }
                    if ($this->publish($journal)) {
                        $result['published']++;
                    } else {
                        $result['pending']++;
                    }

                    continue;
                }

                if (($journal['type'] ?? null) === 'delete') {
                    if (! $quiesced && ! $this->journalIsOlderThan($journal, 5)) {
                        $result['pending']++;

                        continue;
                    }
                    if ($this->processDeletion($journal)) {
                        $result['deleted']++;
                    } else {
                        $result['pending']++;
                    }

                    continue;
                }

                if (($journal['type'] ?? null) === 'relocate') {
                    if ($this->processRelocation($journal)) {
                        $result['relocated']++;
                    } else {
                        $result['pending']++;
                    }

                    continue;
                }

                $result['pending']++;
            } catch (Throwable $exception) {
                $result['pending']++;
                Log::warning('Attachment recovery journal could not be reconciled.', [
                    'journal' => $journalPath,
                    'exception' => $exception,
                ]);
            }
        }

        return $result;
    }

    /** @param array<string, mixed> $journal */
    private function journalIsOlderThan(array $journal, int $minutes): bool
    {
        $createdAt = strtotime((string) ($journal['created_at'] ?? ''));

        return $createdAt === false || $createdAt <= now()->subMinutes($minutes)->timestamp;
    }

    public function relocateVerified(string $sourceDisk, string $targetDisk, string $path): bool
    {
        $lease = ['id' => (string) Str::uuid()];
        try {
            $this->acquireOperationLease($lease['id'], 'attachment');
            [$sourceHash, $sourceSize] = $this->storageFingerprint($sourceDisk, $path);
            $journal = [
                'version' => 1,
                'type' => 'relocate',
                'id' => $lease['id'],
                'source_disk' => $sourceDisk,
                'target_disk' => $targetDisk,
                'path' => $path,
                'sha256' => $sourceHash,
                'size' => $sourceSize,
                'target_existed' => Storage::disk($targetDisk)->exists($path),
                'created_at' => now()->toISOString(),
                'journal_path' => self::JOURNAL_DIRECTORY.'/relocate-'.$lease['id'].'.json',
            ];
            $this->writeJournal($journal['journal_path'], $journal);

            return $this->processRelocation($journal);
        } catch (Throwable $exception) {
            Log::warning('Legacy attachment relocation failed safely.', [
                'source_disk' => $sourceDisk,
                'target_disk' => $targetDisk,
                'path' => $path,
                'exception' => $exception,
            ]);

            return false;
        } finally {
            $this->releaseOperationLease($lease);
        }
    }

    /** @param array<string, mixed> $journal */
    private function processRelocation(array $journal): bool
    {
        try {
            $sourceDisk = (string) $journal['source_disk'];
            $targetDisk = (string) $journal['target_disk'];
            $path = (string) $journal['path'];
            $expectedHash = (string) $journal['sha256'];
            $expectedSize = (int) $journal['size'];
            $source = Storage::disk($sourceDisk);
            $target = Storage::disk($targetDisk);
            $sourceExists = $source->exists($path);
            $targetExists = $target->exists($path);

            if (! $sourceExists && ! $targetExists) {
                throw new RuntimeException('Source dan target legacy attachment tidak ditemukan.');
            }

            if ($sourceExists) {
                [$sourceHash, $sourceSize] = $this->storageFingerprint($sourceDisk, $path);
                if ($sourceSize !== $expectedSize || ! hash_equals($expectedHash, $sourceHash)) {
                    throw new RuntimeException('Source legacy attachment berubah saat relokasi.');
                }
            }

            if ($targetExists) {
                [$targetHash, $targetSize] = $this->storageFingerprint($targetDisk, $path);
                if ($targetSize !== $expectedSize || ! hash_equals($expectedHash, $targetHash)) {
                    if ((bool) ($journal['target_existed'] ?? true) || ! $sourceExists || ! $target->delete($path)) {
                        throw new RuntimeException('Target legacy attachment berbeda dari source relokasi.');
                    }
                    $targetExists = false;
                }
            }

            if (! $targetExists) {
                if (! $sourceExists) {
                    throw new RuntimeException('Source legacy attachment tidak tersedia untuk relokasi.');
                }
                $sourceStream = $source->readStream($path);
                if (! is_resource($sourceStream)) {
                    throw new RuntimeException('Legacy attachment tidak dapat dibaca.');
                }
                try {
                    if (! $target->writeStream($path, $sourceStream)) {
                        throw new RuntimeException('Legacy attachment tidak dapat disalin ke private storage.');
                    }
                } finally {
                    fclose($sourceStream);
                }
            }

            [$targetHash, $targetSize] = $this->storageFingerprint($targetDisk, $path);
            if ($targetSize !== $expectedSize || ! hash_equals($expectedHash, $targetHash)) {
                throw new RuntimeException('Checksum legacy attachment berubah saat relokasi.');
            }

            if ($source->exists($path)) {
                if (! $source->delete($path) || $source->exists($path)) {
                    throw new RuntimeException('Source legacy attachment belum dapat dibersihkan.');
                }
            }
            if (! $this->deleteJournalQuietly((string) $journal['journal_path'])) {
                throw new RuntimeException('Journal relokasi legacy attachment belum dapat dibersihkan.');
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Legacy attachment relocation deferred for reconciliation.', [
                'source_disk' => $journal['source_disk'] ?? null,
                'target_disk' => $journal['target_disk'] ?? null,
                'path' => $journal['path'] ?? null,
                'journal' => $journal['journal_path'] ?? null,
                'exception' => $exception,
            ]);

            return false;
        }
    }

    /** @param array<string, mixed> $pending */
    private function publish(array $pending): bool
    {
        $createdFinal = false;
        $referencePublished = false;
        try {
            $model = $this->findModel($pending);
            if (! $model instanceof Model) {
                if (! $this->deleteQuietly((string) $pending['disk'], (string) $pending['temporary_path'])) {
                    throw new RuntimeException('Pending attachment tanpa model belum dapat dibersihkan.');
                }
                if (! $this->deleteJournalQuietly((string) $pending['journal_path'])) {
                    throw new RuntimeException('Journal pending attachment belum dapat dibersihkan.');
                }

                return true;
            }

            $columns = $this->referenceColumns($pending);
            $hasTemporaryReference = collect($columns)->contains(
                fn (string $column): bool => $this->referenceContains(
                    $model->getAttribute($column),
                    (string) $pending['temporary_path'],
                    (bool) $pending['json_reference']
                )
            );
            if (! $hasTemporaryReference) {
                $allFinal = collect($columns)->every(
                    fn (string $column): bool => $this->referenceContains(
                        $model->getAttribute($column),
                        (string) $pending['final_path'],
                        (bool) $pending['json_reference']
                    )
                );
                if ($allFinal) {
                    if (! $this->deleteQuietly((string) $pending['disk'], (string) $pending['temporary_path'])) {
                        throw new RuntimeException('Pending attachment yang sudah final belum dapat dibersihkan.');
                    }
                    if (! $this->deleteJournalQuietly((string) $pending['journal_path'])) {
                        throw new RuntimeException('Journal attachment final belum dapat dibersihkan.');
                    }

                    return true;
                }

                if (! $this->deleteQuietly((string) $pending['disk'], (string) $pending['temporary_path'])) {
                    throw new RuntimeException('Pending attachment hasil rollback belum dapat dibersihkan.');
                }
                if (! $this->deleteJournalQuietly((string) $pending['journal_path'])) {
                    throw new RuntimeException('Journal rollback attachment belum dapat dibersihkan.');
                }

                return true;
            }

            $disk = Storage::disk((string) $pending['disk']);
            if ($disk->exists((string) $pending['final_path'])) {
                [$hash, $size] = $this->storageFingerprint((string) $pending['disk'], (string) $pending['final_path']);
                if ($size !== (int) $pending['size'] || ! hash_equals((string) $pending['sha256'], $hash)) {
                    throw new RuntimeException('Final attachment path telah digunakan content lain.');
                }
            } else {
                $source = $disk->readStream((string) $pending['temporary_path']);
                if (! is_resource($source)) {
                    throw new RuntimeException('Pending attachment tidak dapat dibaca.');
                }
                try {
                    if (! $disk->writeStream((string) $pending['final_path'], $source)) {
                        throw new RuntimeException('Attachment tidak dapat dipublikasikan.');
                    }
                } finally {
                    fclose($source);
                }
                $createdFinal = true;
            }

            [$hash, $size] = $this->storageFingerprint((string) $pending['disk'], (string) $pending['final_path']);
            if ($size !== (int) $pending['size'] || ! hash_equals((string) $pending['sha256'], $hash)) {
                throw new RuntimeException('Attachment publish checksum tidak valid.');
            }

            DB::transaction(function () use ($model, $pending): void {
                $fresh = $model->newQueryWithoutScopes()->lockForUpdate()->find($pending['model_id']);
                if (! $fresh instanceof Model) {
                    throw new RuntimeException('Reference model attachment tidak ditemukan.');
                }
                foreach ($this->referenceColumns($pending) as $column) {
                    $current = $fresh->getAttribute($column);
                    if ((bool) $pending['json_reference']) {
                        [$updated, $replaced] = $this->replaceNestedReference($current, (string) $pending['temporary_path'], (string) $pending['final_path']);
                        if (! $replaced && ! $this->referenceContains($current, (string) $pending['final_path'], true)) {
                            throw new RuntimeException('Pending path tidak ditemukan pada JSON attachment.');
                        }
                        if ($replaced) {
                            $fresh->setAttribute($column, $updated);
                        }
                    } else {
                        if ($current !== $pending['temporary_path'] && $current !== $pending['final_path']) {
                            throw new RuntimeException('Pending path model berubah sebelum publish.');
                        }
                        if ($current === $pending['temporary_path']) {
                            $fresh->setAttribute($column, $pending['final_path']);
                        }
                    }
                }
                $fresh->save();
            });
            $referencePublished = true;

            if (! $this->deleteQuietly((string) $pending['disk'], (string) $pending['temporary_path'])) {
                throw new RuntimeException('Pending attachment sudah dipublikasikan tetapi belum dapat dibersihkan.');
            }
            if (! $this->deleteJournalQuietly((string) $pending['journal_path'])) {
                throw new RuntimeException('Journal attachment publish belum dapat dibersihkan.');
            }

            return true;
        } catch (Throwable $exception) {
            if ($createdFinal && ! $referencePublished) {
                $this->deleteQuietly((string) $pending['disk'], (string) $pending['final_path']);
            }
            Log::warning('Attachment publish deferred for reconciliation.', [
                'journal' => $pending['journal_path'] ?? null,
                'exception' => $exception,
            ]);

            return false;
        } finally {
            $this->releaseOperationLease($pending);
        }
    }

    /** @param array<string, mixed> $journal */
    private function processDeletion(array $journal): bool
    {
        try {
            $model = $this->findModel($journal);
            if ($model instanceof Model && collect($this->referenceColumns($journal))->contains(
                fn (string $column): bool => $this->referenceContains(
                    $model->getAttribute($column),
                    (string) $journal['path'],
                    (bool) $journal['json_reference']
                )
            )) {
                if (! $this->deleteJournalQuietly((string) $journal['journal_path'])) {
                    throw new RuntimeException('Journal pembatalan delete attachment belum dapat dibersihkan.');
                }

                return true;
            }

            if (! $this->deleteQuietly((string) $journal['disk'], (string) $journal['path'])) {
                throw new RuntimeException('Storage menolak penghapusan attachment.');
            }
            if (! $this->deleteJournalQuietly((string) $journal['journal_path'])) {
                throw new RuntimeException('Journal delete attachment belum dapat dibersihkan.');
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Attachment deletion deferred for reconciliation.', [
                'journal' => $journal['journal_path'] ?? null,
                'exception' => $exception,
            ]);

            return false;
        } finally {
            $this->releaseOperationLease($journal);
        }
    }

    /** @param array<string, mixed> $journal */
    private function findModel(array $journal): ?Model
    {
        $class = $journal['model_class'] ?? null;
        if (! is_string($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        /** @var Model $instance */
        $instance = new $class;

        return $instance->newQueryWithoutScopes()->find($journal['model_id']);
    }

    private function referenceContains(mixed $value, string $path, bool $jsonReference): bool
    {
        if (! $jsonReference) {
            return $value === $path;
        }
        if (is_array($value)) {
            foreach ($value as $nested) {
                if ($this->referenceContains($nested, $path, true)) {
                    return true;
                }
            }
        }

        return $value === $path;
    }

    /** @param array<string, mixed> $journal @return list<string> */
    private function referenceColumns(array $journal): array
    {
        $columns = $journal['columns'] ?? [$journal['column'] ?? null];

        return array_values(array_filter($columns, fn (mixed $column): bool => is_string($column) && $column !== ''));
    }

    /** @return array{0: mixed, 1: bool} */
    private function replaceNestedReference(mixed $value, string $from, string $to): array
    {
        if ($value === $from) {
            return [$to, true];
        }
        if (! is_array($value)) {
            return [$value, false];
        }

        $replaced = false;
        foreach ($value as $key => $nested) {
            [$value[$key], $nestedReplaced] = $this->replaceNestedReference($nested, $from, $to);
            $replaced = $replaced || $nestedReplaced;
        }

        return [$value, $replaced];
    }

    private function acquireOperationLease(string $operationId, string $errorKey): void
    {
        if (isset($this->operationLeases[$operationId])) {
            return;
        }

        $this->acquireRecoveryPointLock(
            self::MUTATION_LOCK_SECONDS,
            max(1, (int) config('production.backup.attachment_lock_wait_seconds', 3)),
            $errorKey,
            'Lampiran belum dapat diubah karena backup atau restore sedang berlangsung. Coba ulangi proses.'
        );
        $this->operationLeases[$operationId] = true;
    }

    /** @param array<string, mixed> $operation */
    private function releaseOperationLease(array $operation): void
    {
        $operationId = $operation['id'] ?? null;
        if (! is_string($operationId) || ! isset($this->operationLeases[$operationId])) {
            return;
        }

        unset($this->operationLeases[$operationId]);
        $this->releaseRecoveryPointLock();
    }

    private function acquireRecoveryPointLock(
        int $seconds,
        int $waitSeconds,
        string $errorKey,
        string $message
    ): void {
        if ($this->recoveryPointLock instanceof Lock) {
            $this->recoveryPointLockDepth++;

            return;
        }

        $lock = Cache::store('recovery')->lock(self::RECOVERY_POINT_LOCK, $seconds);
        try {
            $lock->block($waitSeconds);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([$errorKey => $message]);
        }

        $this->recoveryPointLock = $lock;
        $this->recoveryPointLockDepth = 1;
    }

    private function releaseRecoveryPointLock(): void
    {
        if (! $this->recoveryPointLock instanceof Lock || $this->recoveryPointLockDepth === 0) {
            return;
        }

        $this->recoveryPointLockDepth--;
        if ($this->recoveryPointLockDepth > 0) {
            return;
        }

        $lock = $this->recoveryPointLock;
        $this->recoveryPointLock = null;
        try {
            if (! $lock->release()) {
                Log::warning('Recovery Point attachment lock release was deferred.');
            }
        } catch (Throwable $exception) {
            Log::warning('Recovery Point attachment lock release failed.', ['exception' => $exception]);
        }
    }

    /** @return array{0: string, 1: int} */
    private function storageFingerprint(string $diskName, string $path): array
    {
        $disk = Storage::disk($diskName);
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            throw new RuntimeException("File {$diskName}:{$path} tidak dapat dibaca.");
        }
        $hash = hash_init('sha256');
        $size = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw new RuntimeException("File {$diskName}:{$path} gagal dibaca.");
                }
                $size += strlen($chunk);
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($stream);
        }

        return [hash_final($hash), $size];
    }

    /** @param array<string, mixed> $journal */
    private function writeJournal(string $path, array $journal): void
    {
        $disk = Storage::disk('local');
        $temporary = $path.'.tmp-'.Str::random(8);
        $json = json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (! $disk->put($temporary, $json) || ! $disk->move($temporary, $path)) {
            $disk->delete($temporary);
            throw new RuntimeException('Attachment recovery journal tidak dapat ditulis.');
        }
    }

    /** @return array<string, mixed> */
    private function readJournal(string $path): array
    {
        try {
            $journal = json_decode(Storage::disk('local')->get($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new RuntimeException('Attachment recovery journal tidak valid.');
        }
        if (! is_array($journal) || ($journal['version'] ?? null) !== 1) {
            throw new RuntimeException('Attachment recovery journal tidak valid.');
        }

        return $journal;
    }

    private function deleteQuietly(string $diskName, string $path): bool
    {
        try {
            $disk = Storage::disk($diskName);

            return ! $disk->exists($path) || $disk->delete($path);
        } catch (Throwable $exception) {
            Log::warning('Storage cleanup deferred.', [
                'disk' => $diskName,
                'path' => $path,
                'exception' => $exception,
            ]);

            return false;
        }
    }

    private function deleteJournalQuietly(string $path): bool
    {
        try {
            $disk = Storage::disk('local');
            $deleted = ! $disk->exists($path) || $disk->delete($path);
            if (! $deleted) {
                Log::warning('Attachment journal cleanup deferred.', ['path' => $path]);
            }

            return $deleted;
        } catch (Throwable $exception) {
            Log::warning('Attachment journal cleanup deferred.', ['path' => $path, 'exception' => $exception]);

            return false;
        }
    }
}
