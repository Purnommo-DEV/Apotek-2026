<?php

namespace Tests\Unit\Regulatory;

use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Ports\RegulatoryDocumentNumberPort;
use App\Services\Regulatory\Ports\RegulatoryDocumentRegistryPort;
use App\Services\Regulatory\Ports\RegulatoryRuleProvider;
use App\Services\Regulatory\Ports\RegulatorySourceSnapshotProvider;
use App\Services\Regulatory\Ports\RegulatoryTelemetryPort;
use Tests\TestCase;

class RegulatoryArchitectureTest extends TestCase
{
    public function test_core_has_no_eloquent_http_renderer_or_export_dependency(): void
    {
        $source = $this->directorySource(app_path('Services/Regulatory/Core'));

        foreach ([
            'App\\Models\\',
            'Illuminate\\Database\\',
            'Illuminate\\Http\\',
            'App\\Http\\',
            'PhpOffice\\',
            'Dompdf\\',
            'TCPDF',
            'Controller',
            'Request',
            'Response',
        ] as $forbiddenDependency) {
            $this->assertStringNotContainsString($forbiddenDependency, $source);
        }
    }

    public function test_resolver_has_no_product_type_string_inference_or_category_switch(): void
    {
        $source = (string) file_get_contents(
            app_path('Services/Regulatory/Core/EnterpriseRegulatoryResolver.php')
        );

        foreach ([
            'ProductType',
            'product_type',
            'letter_category',
            'procurementLetter',
            'str_contains(',
            'strpos(',
            'preg_match(',
            'switch (',
        ] as $forbiddenDecisionPattern) {
            $this->assertStringNotContainsString($forbiddenDecisionPattern, $source);
        }
    }

    public function test_all_external_capabilities_are_exposed_as_ports_and_bound(): void
    {
        foreach ([
            RegulatorySourceSnapshotProvider::class,
            RegulatoryRuleProvider::class,
            RegulatoryAuditPort::class,
            RegulatoryTelemetryPort::class,
            RegulatoryDocumentNumberPort::class,
            RegulatoryDocumentRegistryPort::class,
        ] as $contract) {
            $this->assertTrue(app()->bound($contract), "{$contract} is not bound.");
            $this->assertInstanceOf($contract, app($contract));
        }
    }

    public function test_regulatory_migration_is_additive_and_does_not_alter_existing_tables(): void
    {
        $source = (string) file_get_contents(database_path(
            'migrations/2026_07_24_000001_create_enterprise_regulatory_foundation.php'
        ));

        $this->assertStringNotContainsString('Schema::table(', $source);
        $this->assertSame(15, substr_count($source, 'Schema::create('));
        $this->assertFalse((bool) config('regulatory.authoritative_enabled'));
        $this->assertTrue((bool) config('regulatory.shadow_enabled'));
    }

    private function directorySource(string $directory): string
    {
        $source = '';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $source .= (string) file_get_contents($file->getPathname());
            }
        }

        return $source;
    }
}
