<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\DocumentOutputFormat;
use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;
use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Ports\DocumentRendererPort;

final readonly class PrintFriendlyDocumentRenderer implements DocumentRendererPort
{
    public function __construct(
        private ?AtlasFarmaOfficialTemplatePresenter $officialPresenter = null
    ) {}

    public function supports(string $format): bool
    {
        return $format === DocumentOutputFormat::PrintHtml->value;
    }

    public function render(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): DocumentArtifactResult {
        $startedAt = hrtime(true);
        $html = $this->html($projection, $template, $context);
        $durationMs = max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));

        return new DocumentArtifactResult(
            artifactUid: DocumentArtifactIdentity::artifactUid($projection, $template, $context),
            documentUid: $projection->documentUid,
            format: DocumentOutputFormat::PrintHtml->value,
            mimeType: DocumentOutputFormat::PrintHtml->mimeType(),
            extension: DocumentOutputFormat::PrintHtml->extension(),
            contents: $html,
            checksum: hash('sha256', $html),
            contentHash: DocumentArtifactIdentity::contentHash($projection, $context),
            template: $template,
            generatedAt: $context->generatedAt,
            durationMs: $durationMs,
            fileSize: strlen($html),
            pageCount: null,
            sheetCount: null,
            rendererVersion: (string) config('document_platform.renderer_versions.print_html'),
            warnings: $durationMs > (int) config('document_platform.performance.render_warning_ms', 500)
                ? ['Rendering melebihi ambang observability.']
                : [],
            metadata: [
                'semantic_parity_hash' => DocumentArtifactIdentity::contentHash($projection, $context),
                'print_event_required' => true,
            ]
        );
    }

    private function html(
        DocumentProjection $projection,
        DocumentTemplateProfile $template,
        DocumentRenderContext $context
    ): string {
        $officialPresenter = $this->officialPresenter ?? new AtlasFarmaOfficialTemplatePresenter;
        if ($officialPresenter->supports($template)) {
            return view(
                $officialPresenter->viewName($template),
                ['document' => $officialPresenter->present($projection, $template, $context)]
            )->render();
        }

        $esc = static fn (mixed $value): string => htmlspecialchars(
            $value === null ? '-' : (string) $value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        $facility = $this->partyLabel($projection->facility);
        $supplier = $this->partyLabel($projection->supplier);
        $authority = $this->authorityLabel($projection->authority);
        $rows = '';
        foreach ($projection->rows as $row) {
            $rows .= '<tr>';
            foreach ($row as $value) {
                $rows .= '<td>'.$esc($value).'</td>';
            }
            $rows .= '</tr>';
        }
        if ($rows === '') {
            $rows = '<tr><td colspan="'.count($projection->headers).'">'
                .$esc($projection->label('no_items', 'Tidak ada item pada snapshot.')).'</td></tr>';
        }

        $headers = implode('', array_map(
            static fn (string $header): string => '<th>'.$esc($header).'</th>',
            $projection->headers
        ));
        $summary = implode('', array_map(
            static fn (array $item): string => '<div class="summary-row"><strong>'.$esc($item['label'] ?? '-')
                .'</strong><span>'.$esc($item['value'] ?? '-').'</span></div>',
            $projection->summary
        ));
        $footer = implode('', array_map(
            static fn (array $item): string => '<div>'.$esc($item['label'] ?? '-').': '.$esc($item['value'] ?? '-').'</div>',
            $projection->footer
        ));
        $qr = '';
        $qrDataUri = $context->metadata['qr_code_data_uri'] ?? null;
        if (is_string($qrDataUri) && str_starts_with($qrDataUri, 'data:image/')) {
            $qr = '<img class="qr" alt="Verifikasi dokumen" src="'.$esc($qrDataUri).'">';
        }
        $logoDataUri = $template->layoutProfile['logo_data_uri']
            ?? $projection->facility['logo_data_uri']
            ?? null;
        $logo = is_string($logoDataUri) && str_starts_with($logoDataUri, 'data:image/')
            ? '<img class="logo" alt="Logo" src="'.$esc($logoDataUri).'">'
            : '';
        $brandName = (string) (
            $template->layoutProfile['brand_name']
            ?? $projection->facility['legal_name']
            ?? $projection->facility['name']
            ?? config('app.name', 'Enterprise ERP')
        );
        $primaryColor = '#'.$this->color($template->layoutProfile['primary_color'] ?? null, '0F766E');
        $headerColor = '#'.$this->color($template->layoutProfile['header_color'] ?? null, '115E59');
        $dateFormat = $this->isEnglish($projection->locale) ? 'm/d/Y h:i:s A' : 'd/m/Y H:i:s';
        $profileFooter = trim((string) ($template->layoutProfile['footer_text'] ?? ''));
        $signatureCity = (string) (
            $projection->facility['city']
            ?? $projection->facility['legal_city']
            ?? '-'
        );
        $signatureDate = $context->generatedAt->format(
            $this->isEnglish($projection->locale) ? 'F j, Y' : 'd/m/Y'
        );
        $authorityName = (string) ($projection->authority['name'] ?? '-');
        $authorityLicense = (string) ($projection->authority['license_number'] ?? '-');

        return '<!doctype html>
<html lang="'.$esc($projection->locale).'">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>'.$esc($projection->title).'</title>
<style>
@page { size: '.$esc($template->paperSize).' '.$esc($template->orientation).'; margin: 12mm; }
* { box-sizing: border-box; }
body { color: #0f172a; font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; margin: 0; }
header { border-bottom: 2px solid '.$esc($primaryColor).'; padding-bottom: 9px; margin-bottom: 12px; }
h1 { font-size: 18px; margin: 0 0 4px; }
h2 { color: '.$esc($primaryColor).'; font-size: 13px; margin: 0 0 8px; }
.brand { color: '.$esc($primaryColor).'; font-size: 11px; font-weight: 700; }
.meta { display: grid; gap: 3px 12px; grid-template-columns: 1fr 1fr; margin: 8px 0; }
.meta div { padding: 2px 0; }
table { border-collapse: collapse; margin-top: 12px; width: 100%; }
th { background: '.$esc($headerColor).'; color: #fff; font-weight: 700; padding: 6px 5px; text-align: left; }
td { border: 1px solid #cbd5e1; padding: 5px; vertical-align: top; }
tr:nth-child(even) td { background: #f8fafc; }
.summary { background: #e2e8f0; border: 1px solid #94a3b8; margin-top: 12px; padding: 7px; }
.summary-row { display: flex; justify-content: space-between; padding: 2px 0; }
.signature { break-inside: avoid; margin-left: auto; margin-top: 18px; text-align: center; width: 38%; }
.signature-space { height: 42px; }
footer { color: #64748b; font-size: 8px; margin-top: 16px; }
.qr { float: right; height: 72px; width: 72px; }
.logo { float: left; height: 44px; margin: 0 10px 5px 0; max-width: 120px; object-fit: contain; }
@media print { .no-print { display: none; } }
</style>
</head>
<body data-document-uid="'.$esc($projection->documentUid).'" data-snapshot-hash="'.$esc($projection->snapshotHash).'">
<header>
'.$logo.'
<div class="brand">'.$esc($brandName).'</div>
<h1>'.$esc($projection->title).'</h1>
<h2>'.$esc($projection->label('number', 'Nomor')).': '.$esc($projection->documentNumber).'</h2>
'.$qr.'
</header>
<section class="meta">
<div><strong>'.$esc($projection->label('facility', 'Sarana')).':</strong> '.$esc($facility).'</div>
<div><strong>'.$esc($projection->label('supplier', 'Pemasok')).':</strong> '.$esc($supplier).'</div>
<div><strong>'.$esc($projection->label('authority', 'APJ')).':</strong> '.$esc($authority).'</div>
<div><strong>'.$esc($projection->label('generated_at', 'Dibuat')).':</strong> '.$esc($context->generatedAt->format($dateFormat)).'</div>
<div><strong>'.$esc($projection->label('po_reference', 'Referensi PO')).':</strong> '.$esc($projection->snapshotMeta['source_number'] ?? '-').'</div>
<div><strong>'.$esc($projection->label('template', 'Template')).':</strong> '.$esc($template->templateCode.' v'.$template->templateVersion).'</div>
</section>
<table><thead><tr>'.$headers.'</tr></thead><tbody>'.$rows.'</tbody></table>
<section class="summary">'.$summary.'</section>
<section class="signature">
<strong>'.$esc($projection->label('authorized_by', 'Disahkan Oleh')).'</strong>
<div>'.$esc($signatureCity.', '.$signatureDate).'</div>
<div class="signature-space"></div>
<strong>'.$esc($authorityName).'</strong>
<div>'.$esc($projection->label('license_number', 'Nomor Izin')).': '.$esc($authorityLicense).'</div>
</section>
<footer>'.$footer.($profileFooter !== '' ? '<div>'.$esc($profileFooter).'</div>' : '').'</footer>
</body>
</html>';
    }

    /** @param array<string, mixed> $party */
    private function partyLabel(array $party): string
    {
        $name = (string) ($party['legal_name'] ?? $party['name'] ?? '-');
        $address = (string) ($party['legal_address'] ?? $party['address'] ?? '');

        return $address === '' ? $name : $name.' - '.$address;
    }

    /** @param array<string, mixed>|null $authority */
    private function authorityLabel(?array $authority): string
    {
        if (! is_array($authority) || $authority === []) {
            return '-';
        }

        return (string) ($authority['name'] ?? '-')
            .' ('.(string) ($authority['license_number'] ?? '-').')';
    }

    private function color(mixed $value, string $fallback): string
    {
        $color = strtoupper(ltrim((string) $value, '#'));

        return preg_match('/^[A-F0-9]{6}$/', $color) === 1 ? $color : $fallback;
    }

    private function isEnglish(string $locale): bool
    {
        return str_starts_with(strtolower(str_replace('_', '-', $locale)), 'en');
    }
}
