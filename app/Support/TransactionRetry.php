<?php

namespace App\Support;

use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class TransactionRetry
{
    private const MAX_ATTEMPTS = 12;

    public function run(Closure $callback, string $errorField = 'transaction', int $maxAttempts = self::MAX_ATTEMPTS): mixed
    {
        if (DB::transactionLevel() > 0) {
            return DB::transaction($callback, 1);
        }

        $attempts = max($maxAttempts, 1);

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return DB::transaction($callback, 1);
            } catch (Throwable $exception) {
                if (! $this->isRetriable($exception)) {
                    if ($this->isIntegrityConflict($exception)) {
                        throw ValidationException::withMessages([
                            $errorField => 'Data transaksi sudah berubah atau telah diproses oleh permintaan lain.',
                        ]);
                    }

                    throw $exception;
                }

                if ($attempt === $attempts) {
                    throw ValidationException::withMessages([
                        $errorField => 'Transaksi sedang diproses oleh pengguna lain. Silakan ulangi beberapa saat lagi.',
                    ]);
                }

                if ($this->isConnectionFailure($exception)) {
                    $this->reconnect();
                }

                usleep($this->backoffMicroseconds($attempt));
            }
        }

        throw ValidationException::withMessages([
            $errorField => 'Transaksi tidak dapat diproses saat ini.',
        ]);
    }

    public function isRetriable(Throwable $exception): bool
    {
        if ($exception instanceof DeadlockException) {
            return true;
        }

        if (! $exception instanceof QueryException) {
            return false;
        }

        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return in_array($sqlState, ['40001', '40P01'], true)
            || in_array($driverCode, [1205, 1213], true)
            || $this->isConnectionFailure($exception);
    }

    private function isConnectionFailure(Throwable $exception): bool
    {
        if (! $exception instanceof QueryException) {
            return false;
        }

        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return str_starts_with($sqlState, '08')
            || in_array($driverCode, [2002, 2003, 2006, 2013], true);
    }

    public function isIntegrityConflict(Throwable $exception): bool
    {
        if (! $exception instanceof QueryException) {
            return false;
        }

        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

        return str_starts_with($sqlState, '23');
    }

    private function reconnect(): void
    {
        $connection = DB::getDefaultConnection();

        try {
            DB::purge($connection);
            DB::reconnect($connection);
        } catch (Throwable) {
            DB::purge($connection);
        }
    }

    private function backoffMicroseconds(int $attempt): int
    {
        $base = min(20_000 * (2 ** ($attempt - 1)), 320_000);

        return $base + random_int(5_000, 35_000);
    }
}
