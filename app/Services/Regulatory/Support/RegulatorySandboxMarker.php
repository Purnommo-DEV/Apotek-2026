<?php

namespace App\Services\Regulatory\Support;

use App\Services\Regulatory\Exceptions\RegulatoryException;
use Illuminate\Support\Facades\DB;

final class RegulatorySandboxMarker
{
    /**
     * @return array{
     *     dataset: string,
     *     environment: string,
     *     status: string,
     *     verified: string,
     *     version: string,
     *     production_eligible: bool
     * }
     */
    public static function expected(): array
    {
        return [
            'dataset' => (string) config('regulatory.sandbox.dataset', 'ERP-V22-005B'),
            'environment' => 'sandbox',
            'status' => 'dummy',
            'verified' => 'sandbox',
            'version' => (string) config('regulatory.sandbox.version', '1.0'),
            'production_eligible' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function metadata(array $metadata = []): array
    {
        return [
            ...$metadata,
            '_sandbox' => self::expected(),
        ];
    }

    public static function reference(string $scope, int|string|null $identity = null): string
    {
        $suffix = $identity === null ? '' : '/'.rawurlencode((string) $identity);

        return 'sandbox://'.strtolower((string) config('regulatory.sandbox.dataset', 'ERP-V22-005B'))
            .'/'.trim($scope, '/').$suffix;
    }

    /**
     * @param  list<array<string, mixed>>  $evidence
     * @return array<string, mixed>|null
     */
    public static function fromEvidence(array $evidence): ?array
    {
        foreach ($evidence as $item) {
            if (! is_array($item) || ($item['type'] ?? null) !== 'sandbox_dataset_marker') {
                continue;
            }

            $marker = $item['marker'] ?? null;

            return is_array($marker) ? $marker : null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $container
     * @return array<string, mixed>|null
     */
    public static function fromContainer(?array $container): ?array
    {
        if (! is_array($container)) {
            return null;
        }

        $marker = $container['_sandbox'] ?? $container['sandbox'] ?? null;

        return is_array($marker) ? $marker : null;
    }

    /**
     * @param  array<string, mixed>  $marker
     */
    public static function assertExact(array $marker, string $component): void
    {
        if (RegulatoryPayloadHasher::canonicalize($marker)
            !== RegulatoryPayloadHasher::canonicalize(self::expected())) {
            throw new RegulatoryException(
                'REG.SANDBOX.MARKER_INVALID',
                'Sandbox regulatory data contains an invalid or production-eligible marker.',
                ['component' => $component, 'marker' => $marker]
            );
        }
    }

    public static function assertRuntime(): void
    {
        $environment = app()->environment();
        $allowed = array_map(
            'strval',
            (array) config('regulatory.sandbox.allowed_environments', ['local', 'testing'])
        );

        if (! (bool) config('regulatory.sandbox.enabled', false)
            || ! in_array($environment, $allowed, true)
            || app()->environment('production')) {
            throw new RegulatoryException(
                'REG.SANDBOX.RUNTIME_DENIED',
                'Regulatory sandbox operations are disabled outside an explicitly enabled non-production environment.',
                ['environment' => $environment]
            );
        }

        if (DB::connection()->getDriverName() === 'sqlite' && app()->environment('testing')) {
            return;
        }

        $database = DB::connection()->getDatabaseName();
        $suffix = (string) config('regulatory.sandbox.database_suffix', '_regulatory_sandbox');
        if ($database === '' || $suffix === '' || ! str_ends_with($database, $suffix)) {
            throw new RegulatoryException(
                'REG.SANDBOX.DATABASE_DENIED',
                'Regulatory sandbox operations require a dedicated sandbox database.',
                ['database' => $database, 'required_suffix' => $suffix]
            );
        }
    }
}
