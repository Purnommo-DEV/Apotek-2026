<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class HealthCheckController extends Controller
{
    public function live(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'service' => config('app.name'),
            'environment' => app()->environment(),
            'timestamp' => now()->toISOString(),
        ]);
    }

    public function ready(): JsonResponse
    {
        $checks = [
            'database' => $this->check('database', fn (): array => $this->databaseCheck()),
            'cache' => $this->check('cache', fn (): array => $this->cacheCheck()),
            'storage' => $this->check('storage', fn (): array => $this->storageCheck()),
        ];

        $ready = collect($checks)->every(fn (array $check): bool => $check['status'] === 'ok');

        return response()->json([
            'status' => $ready ? 'ok' : 'degraded',
            'service' => config('app.name'),
            'environment' => app()->environment(),
            'timestamp' => now()->toISOString(),
            'checks' => $checks,
        ], $ready ? 200 : 503);
    }

    /**
     * @return array<string, mixed>
     */
    private function check(string $name, callable $callback): array
    {
        $startedAt = microtime(true);

        try {
            return [
                ...$callback(),
                'status' => 'ok',
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        } catch (Throwable $exception) {
            report($exception);

            return [
                'status' => 'failed',
                'name' => $name,
                'message' => 'Service check gagal.',
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 2),
            ];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function databaseCheck(): array
    {
        DB::select('select 1');

        return [
            'name' => 'database',
            'connection' => config('database.default'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cacheCheck(): array
    {
        $key = 'health:'.(string) Str::uuid();

        Cache::put($key, 'ok', 10);

        if (Cache::get($key) !== 'ok') {
            throw new \RuntimeException('Cache read/write mismatch.');
        }

        Cache::forget($key);

        return [
            'name' => 'cache',
            'store' => config('cache.default'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storageCheck(): array
    {
        $disk = config('production.health.storage_disk', 'local');
        $path = 'health/'.Str::uuid().'.txt';

        Storage::disk($disk)->put($path, 'ok');

        if (! Storage::disk($disk)->exists($path)) {
            throw new \RuntimeException('Storage write verification failed.');
        }

        Storage::disk($disk)->delete($path);

        return [
            'name' => 'storage',
            'disk' => $disk,
        ];
    }
}
