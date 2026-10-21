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

    public function test_purchase_order_document_route_is_decoupled_from_regulatory_resolution(): void
    {
        $controller = file_get_contents(base_path('app/Http/Controllers/Master/DocumentPlatformController.php'));
        $adapter = file_get_contents(base_path('app/Services/DocumentPlatform/Infrastructure/OperationalPurchaseOrderDocumentAdapter.php'));
        $javascript = file_get_contents(base_path('public/js/modules/purchase.js'));

        $this->assertIsString($controller);
        $this->assertIsString($adapter);
        $this->assertIsString($javascript);
        $this->assertStringNotContainsString('EnterpriseRegulatoryGateway', $controller);
        $this->assertStringNotContainsString('planPurchaseOrder', $controller);
        $this->assertStringNotContainsString('RegulatoryDocumentInstance', $controller);
        $this->assertStringNotContainsString('RegulatoryRule', $adapter);
        $this->assertStringNotContainsString('RegulatoryAssignment', $adapter);
        $this->assertStringNotContainsString('normalizedCategory', $adapter);
        $this->assertStringNotContainsString('split_alkes_bmhp', $adapter);
        $this->assertStringNotContainsString('procurementLetter?->letter_category', $adapter);
        $this->assertStringContainsString('purchase_order.procurement_letter_type', $adapter);
        $this->assertStringContainsString('ProcurementLetterType', $adapter);
        $this->assertStringNotContainsString('REG.RULE.ACTIVE_SET_MISSING', $javascript);
        $this->assertStringNotContainsString('REG.PRODUCT.ASSIGNMENT_MISSING', $javascript);
        $this->assertStringContainsString('Template Resolver tidak menghasilkan dokumen', $javascript);
        $this->assertStringContainsString("\$classification === 'operational'", file_get_contents(
            base_path('app/Services/DocumentPlatform/Application/DocumentPlatformService.php')
        ));
    }

    public static function pureCoreFiles(): array
    {
        return [
            ['app/Services/DocumentPlatform/Core/CanonicalDocumentProjectionBuilder.php'],
            ['app/Services/DocumentPlatform/Infrastructure/AtlasFarmaOfficialTemplatePresenter.php'],
            ['app/Services/DocumentPlatform/Infrastructure/AtlasFarmaOfficialWorkbookLayout.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetDocumentWorkbookBuilder.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetDocumentRenderer.php'],
            ['app/Services/DocumentPlatform/Infrastructure/SpreadsheetPdfDocumentRenderer.php'],
            ['app/Services/DocumentPlatform/Infrastructure/EnterpriseSpreadsheetPdfWriter.php'],
            ['app/Services/DocumentPlatform/Infrastructure/PrintFriendlyDocumentRenderer.php'],
        ];
    }
}
