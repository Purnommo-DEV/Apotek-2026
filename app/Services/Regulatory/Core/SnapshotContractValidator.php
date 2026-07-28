<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Exceptions\RegulatoryException;

final class SnapshotContractValidator
{
    public function validate(CanonicalSourceSnapshot $snapshot): void
    {
        if (! str_starts_with($snapshot->schemaVersion, '1.')) {
            throw new RegulatoryException(
                'REG.SNAPSHOT.VERSION_UNSUPPORTED',
                'Canonical source snapshot major version is not supported.',
                ['schema_version' => $snapshot->schemaVersion]
            );
        }

        if (! $snapshot->verifyIntegrity()) {
            throw new RegulatoryException(
                'REG.SNAPSHOT.INTEGRITY_FAILED',
                'Canonical source snapshot integrity verification failed.',
                ['snapshot_id' => $snapshot->snapshotId]
            );
        }

        if (! $snapshot->sourceEligibility) {
            throw new RegulatoryException(
                'REG.SOURCE.NOT_ELIGIBLE',
                'Source transaction is not eligible for regulatory resolution.',
                [
                    'source_type' => $snapshot->sourceType,
                    'source_id' => $snapshot->sourceId,
                    'source_status' => $snapshot->sourceStatus,
                ]
            );
        }

        if ($snapshot->lines === []) {
            throw new RegulatoryException(
                'REG.SNAPSHOT.LINES_REQUIRED',
                'Canonical source snapshot must contain at least one line.',
                ['snapshot_id' => $snapshot->snapshotId]
            );
        }

        $lineIds = [];
        foreach ($snapshot->lines as $index => $line) {
            $lineId = trim((string) ($line['line_id'] ?? ''));
            if ($lineId === '') {
                throw new RegulatoryException(
                    'REG.SNAPSHOT.LINE_ID_REQUIRED',
                    'Every source line requires a stable line identity.',
                    ['line_index' => $index]
                );
            }

            if (isset($lineIds[$lineId])) {
                throw new RegulatoryException(
                    'REG.SNAPSHOT.DUPLICATE_LINE',
                    'Canonical source snapshot contains a duplicate line identity.',
                    ['line_id' => $lineId]
                );
            }

            $quantity = $line['quantity'] ?? null;
            if (! is_numeric($quantity) || (float) $quantity <= 0) {
                throw new RegulatoryException(
                    'REG.SNAPSHOT.INVALID_QUANTITY',
                    'Every source line requires a positive numeric quantity.',
                    ['line_id' => $lineId, 'quantity' => $quantity]
                );
            }

            $lineIds[$lineId] = true;
        }
    }
}
