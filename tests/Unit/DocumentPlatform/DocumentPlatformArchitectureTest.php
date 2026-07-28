<?php

namespace Tests\Unit\DocumentPlatform;

use App\Services\DocumentPlatform\Infrastructure\PrintFriendlyDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetDocumentRenderer;
use App\Services\DocumentPlatform\Infrastructure\SpreadsheetPdfDocumentRenderer;
use App\Services\DocumentPlatform\Ports\DocumentRendererPort;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentPlatformArchitectureTest extends TestCase
{
    #[DataProvider('pureCoreFiles')]
    public function test_projection_and_renderer_core_are_query_free(string $relativePath): void
    {
        $source = file_get_contents(base_path($relativePath));

        $this->assertIsString($source);
        $this->assertStringNotContainsString('Illuminate\\Database', $source);
        $this->assertStringNotContainsString('Illuminate\\Support\\Facades\\DB', $source);
        $this->assertStringNotContainsString('->query(', $source);
        $this->assertStringNotContainsString('::query(', $source);
        $this->assertStringNotContainsString('PurchaseOrder::', $source);
        $this->assertStringNotContainsString('Medicine::', $source);
        $this->assertStringNotContainsString('RegulatoryRule::', $source);
    }

    public function test_three_renderers_implement_the_shared_port(): void
    {
        foreach ([
            SpreadsheetPdfDocumentRenderer::class,
            SpreadsheetDocumentRenderer::class,
            PrintFriendlyDocumentRenderer::class,
        ] as $renderer) {
            $this->assertContains(
                DocumentRendererPort::class,
                class_implements($renderer)
            );
        }
    }

    public static function pureCoreFiles(): array
    {
        return [
            ['app/Services/DocumentPlatform/Core/CanonicalDocumentProjectionBuilder.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetDocumentWorkbookBuilder.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetDocumentRenderer.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetPdfDocumentRenderer.php'],
            ['app/Services/DocumentPlatform/Infrastructure/EnterpriseSpreadsheetPdfWriter.php'],
            ['app/Services/DocumentPlatform/Infrastructure/PrintFriendlyDocumentRenderer.php'],
        ];
    }
}
