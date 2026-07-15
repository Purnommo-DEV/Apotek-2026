<?php

namespace Tests\Unit;

use App\Support\TransactionRetry;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use PDOException;
use Tests\TestCase;

class TransactionRetryTest extends TestCase
{
    public function test_integrity_conflict_is_returned_as_controlled_validation(): void
    {
        $exception = $this->queryException('23000', 1062, 'Duplicate entry.');

        try {
            app(TransactionRetry::class)->run(fn (): never => throw $exception, 'transaction', 1);
            $this->fail('Validation exception was not thrown.');
        } catch (ValidationException $validationException) {
            $this->assertArrayHasKey('transaction', $validationException->errors());
        }
    }

    public function test_exhausted_connection_failure_is_returned_as_controlled_validation(): void
    {
        $exception = $this->queryException('HY000', 2006, 'MySQL server has gone away.');

        try {
            app(TransactionRetry::class)->run(fn (): never => throw $exception, 'transaction', 1);
            $this->fail('Validation exception was not thrown.');
        } catch (ValidationException $validationException) {
            $this->assertArrayHasKey('transaction', $validationException->errors());
        }
    }

    private function queryException(string $sqlState, int $driverCode, string $message): QueryException
    {
        $pdoException = new PDOException($message, $driverCode);
        $pdoException->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('mysql', 'concurrency test', [], $pdoException);
    }
}
