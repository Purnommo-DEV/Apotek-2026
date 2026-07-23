<?php

namespace App\Services\Foundation;

use App\Models\TransactionIdempotency;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Support\TransactionRetry;
use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Stringable;

class IdempotencyService
{
    public function __construct(
        private readonly TransactionRetry $transactionRetry,
        private readonly AuditTrailService $auditTrailService
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @param  Closure(): Model  $callback
     */
    public function execute(
        string $scope,
        mixed $key,
        User $actor,
        array $payload,
        Closure $callback,
        string $errorField = 'transaction'
    ): Model {
        $idempotencyKey = trim((string) ($key ?? ''));

        if ($idempotencyKey === '') {
            return $this->transactionRetry->run($callback, $errorField);
        }

        if (mb_strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Idempotency key tidak valid.',
            ]);
        }

        $requestHash = hash('sha256', json_encode(
            $this->normalize($payload),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ));

        return $this->transactionRetry->run(function () use ($scope, $idempotencyKey, $actor, $requestHash, $callback): Model {
            $now = now();
            $inserted = DB::table('transaction_idempotencies')->insertOrIgnore([
                'scope' => $scope,
                'actor_id' => $actor->id,
                'idempotency_key' => $idempotencyKey,
                'request_hash' => $requestHash,
                'status' => 'processing',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $registry = TransactionIdempotency::query()
                ->where('scope', $scope)
                ->where('actor_id', $actor->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->firstOrFail();

            if (! hash_equals($registry->request_hash, $requestHash)) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Idempotency key sudah digunakan untuk data transaksi yang berbeda.',
                ]);
            }

            if ($inserted === 0) {
                $result = $this->resolveCompletedResult($registry);
                $this->auditTrailService->record(
                    'transaction.idempotency_replayed',
                    'replayed',
                    (int) $actor->id,
                    str($scope)->before(':')->replace('_', '-')->plural()->toString(),
                    $result,
                    null,
                    [
                        'scope' => $scope,
                        'idempotency_key' => $idempotencyKey,
                        'request_hash' => $requestHash,
                        'original_result_type' => $registry->result_type,
                        'original_result_id' => $registry->result_id,
                    ],
                    'Idempotent transaction replay returned the original result without duplicate side effects.'
                );

                return $result;
            }

            $result = $callback();
            if (! $result instanceof Model || $result->getKey() === null) {
                throw ValidationException::withMessages([
                    'idempotency_key' => 'Hasil transaksi tidak dapat diregistrasikan.',
                ]);
            }

            $registry->forceFill([
                'status' => 'completed',
                'result_type' => $result::class,
                'result_id' => $result->getKey(),
                'completed_at' => now(),
            ])->save();

            return $result;
        }, $errorField);
    }

    private function resolveCompletedResult(TransactionIdempotency $registry): Model
    {
        $resultType = $registry->result_type;
        if ($registry->status !== 'completed'
            || ! is_string($resultType)
            || ! is_subclass_of($resultType, Model::class)
            || $registry->result_id === null) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Transaksi dengan idempotency key ini masih diproses.',
            ]);
        }

        /** @var Model $model */
        $model = new $resultType;
        $result = $model->newQueryWithoutScopes()->find($registry->result_id);

        if (! $result instanceof Model) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Hasil transaksi sebelumnya tidak lagi tersedia.',
            ]);
        }

        return $result;
    }

    private function normalize(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map(fn (mixed $item): mixed => $this->normalize($item), $value);
        }

        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format(DateTimeInterface::ATOM);
        }

        if ($value instanceof UploadedFile) {
            return [
                'name' => $value->getClientOriginalName(),
                'size' => $value->getSize(),
                'mime' => $value->getClientMimeType(),
            ];
        }

        if ($value instanceof Model) {
            return ['type' => $value::class, 'id' => $value->getKey()];
        }

        if ($value instanceof Stringable) {
            return (string) $value;
        }

        return $value;
    }
}
