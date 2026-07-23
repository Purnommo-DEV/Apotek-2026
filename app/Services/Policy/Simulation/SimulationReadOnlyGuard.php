<?php

namespace App\Services\Policy\Simulation;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class SimulationReadOnlyGuard
{
    private const FINGERPRINT_CHUNK_SIZE = 500;

    private const JSON_FLAGS = JSON_PRESERVE_ZERO_FRACTION
        | JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_SLASHES;

    /**
     * @var array<string, list<string>>
     */
    private const GUARDED_TABLES = [
        'medicine_stocks' => ['id', 'stock_identity', 'quantity', 'updated_at'],
        'stock_movements' => ['id', 'medicine_stock_id', 'quantity_change', 'quantity_after', 'updated_at'],
        'sales' => ['id', 'status', 'grand_total', 'paid_amount', 'updated_at'],
        'financial_records' => ['id', 'status', 'grand_total', 'paid_amount', 'outstanding_amount', 'inventory_amount', 'updated_at'],
        'audit_logs' => ['id', 'event', 'auditable_type', 'auditable_id', 'updated_at'],
        'batch_lifecycle_snapshots' => ['id', 'medicine_stock_id', 'sequence', 'integrity_hash', 'created_at'],
        'system_settings' => ['id', 'key', 'value', 'updated_at'],
        'promotions' => ['id', 'status', 'usage_count', 'updated_at'],
        'approval_requests' => ['id', 'status', 'updated_at'],
        'report_registries' => ['id', 'report_key', 'updated_at'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function capture(): array
    {
        $tables = [];

        foreach (self::GUARDED_TABLES as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $selected = array_values(array_filter(
                $columns,
                fn (string $column): bool => Schema::hasColumn($table, $column)
            ));
            if ($selected === []) {
                continue;
            }
            $order = in_array('id', $selected, true) ? 'id' : $selected[0];
            $tables[$table] = $this->fingerprintTable($table, $selected, $order);
        }

        return [
            'guard_version' => 'ERP-V21-006.READ-ONLY.1.0',
            'tables' => $tables,
            'combined_hash' => PolicyPayloadHasher::hash(['tables' => $tables]),
        ];
    }

    /**
     * @param  list<string>  $columns
     * @return array{row_count: int, hash: string}
     */
    private function fingerprintTable(string $table, array $columns, string $order): array
    {
        $context = hash_init('sha256');
        $rowCount = 0;
        $firstRow = true;

        hash_update($context, '{"rows":[');

        DB::table($table)
            ->select($columns)
            ->chunkById(
                self::FINGERPRINT_CHUNK_SIZE,
                function ($rows) use ($context, &$firstRow, &$rowCount): void {
                    foreach ($rows as $row) {
                        $payload = (array) $row;
                        ksort($payload);

                        if (! $firstRow) {
                            hash_update($context, ',');
                        }

                        hash_update($context, json_encode($payload, self::JSON_FLAGS));
                        $firstRow = false;
                        $rowCount++;
                    }
                },
                $order,
                $order
            );

        hash_update($context, ']}');

        return [
            'row_count' => $rowCount,
            'hash' => hash_final($context),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, mixed>
     */
    public function verify(array $before, array $after): array
    {
        $unchanged = hash_equals(
            (string) ($before['combined_hash'] ?? ''),
            (string) ($after['combined_hash'] ?? '')
        );
        if (! $unchanged) {
            $changed = collect(array_unique([
                ...array_keys((array) ($before['tables'] ?? [])),
                ...array_keys((array) ($after['tables'] ?? [])),
            ]))->filter(function (string $table) use ($before, $after): bool {
                return ($before['tables'][$table]['hash'] ?? null)
                    !== ($after['tables'][$table]['hash'] ?? null);
            })->values()->all();

            throw new RuntimeException(
                'Simulation read-only guarantee failed for: '.implode(', ', $changed).'.'
            );
        }

        return [
            'verified' => true,
            'mutation_detected' => false,
            'before_hash' => $before['combined_hash'],
            'after_hash' => $after['combined_hash'],
            'guarded_tables' => array_keys((array) ($before['tables'] ?? [])),
            'table_fingerprints' => $after['tables'] ?? [],
            'insert_performed' => false,
            'update_performed' => false,
            'delete_performed' => false,
            'stock_lock_acquired' => false,
            'financial_lock_acquired' => false,
        ];
    }
}
