<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class RegulatorySandboxDatabaseCloner
{
    /**
     * @return array<string, mixed>
     */
    public function rebuild(?string $targetDatabase = null): array
    {
        $this->assertEnabled();
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RegulatoryException(
                'REG.SANDBOX.CLONE_DRIVER_UNSUPPORTED',
                'The isolated regulatory sandbox clone currently requires MySQL.'
            );
        }

        $sourceDatabase = $connection->getDatabaseName();
        $targetDatabase ??= $sourceDatabase
            .(string) config('regulatory.sandbox.database_suffix', '_regulatory_sandbox');
        $this->assertTarget($sourceDatabase, $targetDatabase);
        $before = $this->fingerprint($connection, $sourceDatabase);
        $schema = $connection->selectOne(
            'SELECT DEFAULT_CHARACTER_SET_NAME AS charset_name, DEFAULT_COLLATION_NAME AS collation_name
             FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?',
            [$sourceDatabase]
        );
        if ($schema === null) {
            throw new RegulatoryException(
                'REG.SANDBOX.SOURCE_DATABASE_MISSING',
                'The configured source database could not be inspected.',
                ['database' => $sourceDatabase]
            );
        }

        $source = $this->quoteIdentifier($sourceDatabase);
        $target = $this->quoteIdentifier($targetDatabase);
        $charset = $this->identifierValue((string) $schema->charset_name);
        $collation = $this->identifierValue((string) $schema->collation_name);
        $connection->statement("DROP DATABASE IF EXISTS {$target}");
        $connection->statement(
            "CREATE DATABASE {$target} CHARACTER SET {$charset} COLLATE {$collation}"
        );

        $tables = $connection->select("SHOW FULL TABLES FROM {$source} WHERE Table_type = 'BASE TABLE'");
        $views = $connection->select("SHOW FULL TABLES FROM {$source} WHERE Table_type = 'VIEW'");
        if ($views !== []) {
            $connection->statement("DROP DATABASE {$target}");

            throw new RegulatoryException(
                'REG.SANDBOX.VIEW_CLONE_UNSUPPORTED',
                'The source database contains views that require an explicit sandbox clone strategy.',
                ['view_count' => count($views)]
            );
        }

        $clonedRows = 0;
        $connection->statement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $row) {
                $tableName = (string) array_values((array) $row)[0];
                $table = $this->quoteIdentifier($tableName);
                $connection->statement("CREATE TABLE {$target}.{$table} LIKE {$source}.{$table}");
                $columns = collect($connection->select("SHOW FULL COLUMNS FROM {$source}.{$table}"))
                    ->reject(fn (object $column): bool => str_contains(
                        strtoupper((string) ($column->Extra ?? '')),
                        'GENERATED'
                    ))
                    ->map(fn (object $column): string => $this->quoteIdentifier((string) $column->Field))
                    ->values()
                    ->all();
                if ($columns === []) {
                    continue;
                }
                $columnList = implode(', ', $columns);
                $connection->statement(
                    "INSERT INTO {$target}.{$table} ({$columnList})
                     SELECT {$columnList} FROM {$source}.{$table}"
                );
                $clonedRows += (int) $connection
                    ->selectOne("SELECT COUNT(*) AS aggregate FROM {$target}.{$table}")
                    ->aggregate;
            }
        } finally {
            $connection->statement('SET FOREIGN_KEY_CHECKS = 1');
        }

        $after = $this->fingerprint($connection, $sourceDatabase);
        if (! hash_equals($before['hash'], $after['hash'])) {
            $connection->statement("DROP DATABASE {$target}");

            throw new RegulatoryException(
                'REG.SANDBOX.SOURCE_MUTATED',
                'The source database changed while the regulatory sandbox clone was being built.',
                ['before' => $before['hash'], 'after' => $after['hash']]
            );
        }

        return [
            'dataset' => RegulatorySandboxMarker::expected(),
            'source_database' => $sourceDatabase,
            'target_database' => $targetDatabase,
            'table_count' => count($tables),
            'row_count' => $clonedRows,
            'source_fingerprint_before' => $before,
            'source_fingerprint_after' => $after,
            'source_unchanged' => true,
        ];
    }

    public function switchTo(string $targetDatabase): void
    {
        $this->assertEnabled();
        $sourceDatabase = DB::connection()->getDatabaseName();
        $this->assertTarget($sourceDatabase, $targetDatabase, allowAlreadySelected: true);

        $connectionName = (string) config('database.default');
        config(["database.connections.{$connectionName}.database" => $targetDatabase]);
        DB::purge($connectionName);
        DB::reconnect($connectionName);
        RegulatorySandboxMarker::assertRuntime();
    }

    /**
     * @return array{hash: string, table_count: int, row_count: int, facts: array<string, int>}
     */
    public function fingerprintCurrent(): array
    {
        return $this->fingerprint(DB::connection(), DB::connection()->getDatabaseName());
    }

    /**
     * @return array{hash: string, table_count: int, row_count: int, facts: array<string, int>}
     */
    private function fingerprint(ConnectionInterface $connection, string $database): array
    {
        $quotedDatabase = $this->quoteIdentifier($database);
        $tables = $connection->select(
            "SHOW FULL TABLES FROM {$quotedDatabase} WHERE Table_type = 'BASE TABLE'"
        );
        $facts = [];
        $rowCount = 0;
        foreach ($tables as $row) {
            $tableName = (string) array_values((array) $row)[0];
            $table = $this->quoteIdentifier($tableName);
            $count = (int) $connection
                ->selectOne("SELECT COUNT(*) AS aggregate FROM {$quotedDatabase}.{$table}")
                ->aggregate;
            $facts[$tableName] = $count;
            $rowCount += $count;
        }
        ksort($facts);

        return [
            'hash' => RegulatoryPayloadHasher::hash($facts),
            'table_count' => count($facts),
            'row_count' => $rowCount,
            'facts' => $facts,
        ];
    }

    private function assertEnabled(): void
    {
        $allowed = array_map(
            'strval',
            (array) config('regulatory.sandbox.allowed_environments', ['local', 'testing'])
        );
        if (! (bool) config('regulatory.sandbox.enabled', false)
            || ! in_array(app()->environment(), $allowed, true)
            || app()->environment('production')) {
            throw new RegulatoryException(
                'REG.SANDBOX.RUNTIME_DENIED',
                'Database cloning is disabled outside an explicitly enabled non-production sandbox run.'
            );
        }
    }

    private function assertTarget(
        string $sourceDatabase,
        string $targetDatabase,
        bool $allowAlreadySelected = false
    ): void {
        $suffix = (string) config('regulatory.sandbox.database_suffix', '_regulatory_sandbox');
        $valid = preg_match('/^[A-Za-z0-9_]+$/', $targetDatabase) === 1
            && $suffix !== ''
            && str_ends_with($targetDatabase, $suffix);
        $same = hash_equals($sourceDatabase, $targetDatabase);
        if (! $valid || ($same && ! $allowAlreadySelected)) {
            throw new RegulatoryException(
                'REG.SANDBOX.DATABASE_DENIED',
                'The sandbox target must be a different, safely named database with the configured suffix.',
                [
                    'source_database' => $sourceDatabase,
                    'target_database' => $targetDatabase,
                    'required_suffix' => $suffix,
                ]
            );
        }
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $identifier) !== 1) {
            throw new RegulatoryException(
                'REG.SANDBOX.IDENTIFIER_INVALID',
                'Unsafe database identifier rejected by the sandbox guard.'
            );
        }

        return '`'.$identifier.'`';
    }

    private function identifierValue(string $identifier): string
    {
        if (preg_match('/^[A-Za-z0-9_]+$/', $identifier) !== 1) {
            throw new RegulatoryException(
                'REG.SANDBOX.SCHEMA_INVALID',
                'Unsafe database charset or collation rejected by the sandbox guard.'
            );
        }

        return $identifier;
    }
}
