<?php

namespace App\Services\System;

use App\Models\DatabaseBackup;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DatabaseBackupService
{
    /**
     * @var list<string>
     */
    private array $excludedTables = [
        'cache',
        'cache_locks',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'sessions',
    ];

    public function create(?User $user = null, ?string $notes = null): DatabaseBackup
    {
        $fileName = 'database-backup-'.now()->format('Ymd-His').'.json';
        $path = 'backups/'.$fileName;
        $payload = [
            'version' => 1,
            'created_at' => now()->toISOString(),
            'connection' => config('database.default'),
            'tables' => $this->exportTables(),
        ];
        $encodedPayload = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        Storage::disk('local')->put($path, $encodedPayload);

        $verified = $this->verifyPayload($payload);

        return DatabaseBackup::query()->create([
            'created_by' => $user?->id,
            'disk' => 'local',
            'file_name' => $fileName,
            'path' => $path,
            'size' => Storage::disk('local')->size($path),
            'status' => $verified ? 'completed' : 'failed',
            'notes' => trim(($notes ?? 'Manual backup dari System Setting.').' Checksum SHA256: '.hash('sha256', $encodedPayload)),
            'completed_at' => now(),
        ]);
    }

    public function createSystemBackup(?string $notes = null): DatabaseBackup
    {
        return $this->create(null, $notes ?? 'Backup otomatis dari scheduler.');
    }

    public function restore(UploadedFile $file): void
    {
        $payload = json_decode($file->get(), true);

        if (! $this->verifyPayload($payload)) {
            throw ValidationException::withMessages([
                'backup_file' => 'File backup tidak valid.',
            ]);
        }

        DB::transaction(function () use ($payload): void {
            Schema::disableForeignKeyConstraints();

            try {
                foreach ($payload['tables'] as $table => $rows) {
                    if (! is_string($table) || in_array($table, $this->excludedTables, true) || ! Schema::hasTable($table)) {
                        continue;
                    }

                    DB::table($table)->delete();

                    collect($rows)
                        ->chunk(500)
                        ->each(function ($chunk) use ($table): void {
                            $records = $chunk
                                ->map(fn ($row): array => (array) $row)
                                ->values()
                                ->all();

                            if ($records !== []) {
                                DB::table($table)->insert($records);
                            }
                        });
                }
            } finally {
                Schema::enableForeignKeyConstraints();
            }
        });
    }

    public function verify(DatabaseBackup $backup): bool
    {
        if (! Storage::disk($backup->disk)->exists($backup->path)) {
            return false;
        }

        $payload = json_decode(Storage::disk($backup->disk)->get($backup->path), true);

        return $this->verifyPayload($payload);
    }

    public function prune(int $retentionDays): int
    {
        $threshold = now()->subDays(max(1, $retentionDays));
        $deleted = 0;

        DatabaseBackup::query()
            ->where('created_at', '<', $threshold)
            ->orderBy('id')
            ->chunkById(100, function (Collection $backups) use (&$deleted): void {
                $backups->each(function (DatabaseBackup $backup) use (&$deleted): void {
                    if (Storage::disk($backup->disk)->exists($backup->path)) {
                        Storage::disk($backup->disk)->delete($backup->path);
                    }

                    $backup->delete();
                    $deleted++;
                });
            });

        return $deleted;
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function exportTables(): array
    {
        return collect($this->tableNames())
            ->reject(fn (string $table): bool => in_array($table, $this->excludedTables, true))
            ->mapWithKeys(fn (string $table): array => [
                $table => DB::table($table)
                    ->get()
                    ->map(fn (object $row): array => (array) $row)
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function tableNames(): array
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            return collect(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
                ->pluck('name')
                ->values()
                ->all();
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return collect(DB::select('SHOW TABLES'))
                ->map(fn (object $row): string => array_values((array) $row)[0])
                ->values()
                ->all();
        }

        throw ValidationException::withMessages([
            'backup' => "Backup database belum mendukung driver {$driver}.",
        ]);
    }

    private function verifyPayload(mixed $payload): bool
    {
        if (! is_array($payload) || ($payload['version'] ?? null) !== 1) {
            return false;
        }

        if (! isset($payload['created_at'], $payload['connection'], $payload['tables'])) {
            return false;
        }

        if (! is_string($payload['created_at']) || ! is_string($payload['connection']) || ! is_array($payload['tables'])) {
            return false;
        }

        foreach ($payload['tables'] as $table => $rows) {
            if (! is_string($table) || ! is_array($rows)) {
                return false;
            }
        }

        return true;
    }
}
