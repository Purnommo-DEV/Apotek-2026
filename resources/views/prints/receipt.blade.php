@php
    $template = $document['template'];
    $settings = $document['settings'];
    $printLayout = $document['print_layout'] ?? [];
    $isLabel = $document['kind'] === 'label';
    $paperWidth = $isLabel ? (float) $settings['label_width_mm'] : (float) $template['width_mm'];
    $paperHeight = (float) ($printLayout['height_mm'] ?? ($isLabel ? $settings['label_height_mm'] : 0));
    $paperMargin = $isLabel ? (float) $settings['label_margin_mm'] : (float) $settings['margin_mm'];
    $contentWidth = max(1, $paperWidth - (2 * $paperMargin));
    $paperSize = $printLayout['css_size'] ?? ($isLabel
        ? $settings['label_width_mm'].'mm '.$settings['label_height_mm'].'mm'
        : $template['paper_size']);
    $fontSize = (int) $template['font_size'];
    $isContinuousPaper = (bool) ($printLayout['is_continuous'] ?? false);
    $amountWidth = $contentWidth <= 50 ? 28 : ($contentWidth >= 190 ? 48 : 34);
    $labelWidth = $contentWidth <= 50 ? 18 : ($contentWidth >= 190 ? 56 : 24);
    $qrSize = $paperWidth <= 58 ? 17 : ($paperWidth >= 200 ? 24 : 20);
@endphp

<style>
    @page {
        size: {{ $paperSize }};
        margin: 0;
    }

    .receipt-print-root,
    .receipt-print-root * {
        box-sizing: border-box;
    }

    .receipt-print-root {
        width: 100%;
        color: #0f172a;
        font-family: "DejaVu Sans Mono", "Courier New", monospace;
        line-height: 1.32;
        min-height: 0;
        overflow: visible;
        overflow-wrap: anywhere;
        word-break: normal;
        word-wrap: break-word;
    }

    .receipt-paper {
        box-sizing: content-box;
        width: {{ $contentWidth }}mm;
        max-width: {{ $contentWidth }}mm;
        margin: 0 auto;
        padding: {{ $paperMargin }}mm;
        background: #fff;
        color: #0f172a;
        font-size: {{ $fontSize }}px;
        overflow: visible;
        overflow-wrap: anywhere;
        word-break: normal;
        word-wrap: break-word;
        break-inside: auto;
        page-break-inside: auto;
    }

    .receipt-paper + .receipt-paper {
        margin-top: 14px;
    }

    .receipt-paper.is-a4 {
        min-height: 0;
    }

    .receipt-paper.is-label {
        min-height: {{ $paperHeight ?? 35 }}mm;
        font-size: 10px;
    }

    .receipt-card {
        width: {{ $contentWidth }}mm;
        max-width: 100%;
        overflow: visible;
    }

    .receipt-screen-frame {
        border: 1px solid #cbd5e1;
        box-shadow: 0 18px 42px rgb(15 23 42 / 0.14);
    }

    .receipt-header {
        text-align: center;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .receipt-logo {
        display: block;
        max-width: 28mm;
        max-height: 16mm;
        margin: 0 auto 2mm;
        object-fit: contain;
    }

    .receipt-title {
        margin: 0;
        font-size: 1.08em;
        font-weight: 800;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
    }

    .receipt-subtitle,
    .receipt-text {
        margin: 0.5mm 0 0;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
        white-space: normal;
    }

    .receipt-subtitle {
        font-weight: 700;
    }

    .receipt-divider {
        margin: 3mm 0;
        border: 0;
        border-top: 1px dashed #64748b;
    }

    .receipt-document-title {
        margin: 0 0 2mm;
        text-align: center;
        font-size: 1.05em;
        font-weight: 800;
        text-transform: uppercase;
    }

    .receipt-section {
        margin-top: 3mm;
    }

    .receipt-section-title {
        margin: 0 0 1mm;
        font-weight: 800;
    }

    .receipt-table {
        display: table;
        width: 100%;
        table-layout: fixed;
        border-collapse: collapse;
        overflow: visible;
    }

    .receipt-row {
        display: table-row;
    }

    .receipt-cell {
        display: table-cell;
        padding: 0.45mm 0;
        vertical-align: top;
        overflow: visible;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
        white-space: normal;
    }

    .receipt-cell.is-right {
        text-align: right;
    }

    .receipt-meta .receipt-cell:first-child {
        width: {{ $labelWidth }}mm;
        padding-right: 2mm;
    }

    .receipt-amount-table .receipt-cell:first-child,
    .receipt-payment-table .receipt-cell:first-child {
        padding-right: 2mm;
    }

    .receipt-number,
    .receipt-amount-table .receipt-cell.is-right,
    .receipt-payment-table .receipt-cell.is-right,
    .receipt-line-value {
        width: {{ $amountWidth }}mm;
        text-align: right;
        white-space: nowrap;
        overflow-wrap: normal;
        word-break: normal;
        word-wrap: normal;
        font-variant-numeric: tabular-nums;
    }

    .receipt-cell.is-strong,
    .receipt-strong {
        font-weight: 800;
    }

    .receipt-item {
        padding: 0 0 2mm;
        margin-bottom: 2mm;
        border-bottom: 1px dashed #cbd5e1;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .receipt-item:last-child {
        border-bottom: 0;
        margin-bottom: 0;
    }

    .receipt-item-title {
        margin: 0 0 0.8mm;
        font-weight: 800;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
        white-space: normal;
    }

    .receipt-line {
        display: table;
        width: 100%;
        table-layout: fixed;
        margin-top: 0.35mm;
        border-collapse: collapse;
    }

    .receipt-line-label,
    .receipt-line-value {
        display: table-cell;
        vertical-align: top;
    }

    .receipt-line-label {
        width: auto;
        min-width: 0;
        padding-right: 2mm;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
        white-space: normal;
    }

    .receipt-item-note {
        margin-top: 1mm;
    }

    .receipt-muted {
        color: #475569;
    }

    .receipt-total-row {
        font-size: 1.03em;
        font-weight: 800;
    }

    .receipt-payment-title {
        margin: 0 0 1mm;
        font-weight: 800;
    }

    .receipt-signature-grid {
        display: table;
        width: 100%;
        table-layout: fixed;
        border-collapse: separate;
        border-spacing: 2mm 0;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .receipt-signature-cell {
        display: table-cell;
        text-align: center;
        vertical-align: bottom;
    }

    .receipt-signature-role {
        margin: 0 0 2mm;
        font-weight: 800;
    }

    .receipt-signature-image {
        display: block;
        max-width: 36mm;
        max-height: 18mm;
        margin: 0 auto 1mm;
        object-fit: contain;
    }

    .receipt-signature-space {
        height: 18mm;
        border-bottom: 1px solid #64748b;
        margin-bottom: 1mm;
    }

    .receipt-signature-name,
    .receipt-signature-date {
        margin: 0;
    }

    .receipt-qr {
        width: {{ $qrSize }}mm;
        height: {{ $qrSize }}mm;
        margin: 0 auto;
    }

    .receipt-qr svg {
        display: block;
        width: {{ $qrSize }}mm;
        max-width: 100%;
        height: {{ $qrSize }}mm;
    }

    .receipt-qr-image {
        display: block;
        width: {{ $qrSize }}mm;
        max-width: 100%;
        height: {{ $qrSize }}mm;
        margin: 0 auto;
    }

    .receipt-code-caption {
        margin: 1mm 0 0;
        font-size: 0.82em;
    }

    .receipt-footer {
        margin-top: 3mm;
        padding-top: 2mm;
        border-top: 1px dashed #cbd5e1;
        text-align: center;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .receipt-qr-footer {
        margin-top: 2mm;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .receipt-label-title {
        padding-bottom: 1mm;
        border-bottom: 1px dashed #94a3b8;
        text-align: center;
        font-weight: 800;
    }

    .receipt-label-grid {
        display: table;
        width: 100%;
        margin-top: 1mm;
        table-layout: fixed;
    }

    .receipt-label-row {
        display: table-row;
    }

    .receipt-label-key,
    .receipt-label-value {
        display: table-cell;
        padding: 0.25mm 0;
        vertical-align: top;
        overflow-wrap: anywhere;
        word-break: break-word;
        word-wrap: break-word;
        white-space: normal;
    }

    .receipt-label-key {
        width: 14mm;
    }

    .receipt-label-value {
        font-weight: 700;
    }

    @media screen {
        .receipt-print-root {
            padding: 16px 0;
        }

        .receipt-paper {
            max-width: 100%;
            border-radius: 4px;
        }

        .receipt-paper.is-label {
            display: inline-block;
            margin: 0 10px 10px 0;
            vertical-align: top;
        }
    }

    body.receipt-pdf-body {
        margin: 0;
        padding: 0;
        background: #fff;
    }

    body.receipt-pdf-body .receipt-print-root {
        padding: 0;
    }

    body.receipt-pdf-body .receipt-paper {
        margin: 0;
        border: 0;
        border-radius: 0;
        box-shadow: none;
        page-break-after: {{ $isContinuousPaper ? 'auto' : 'always' }};
        break-after: {{ $isContinuousPaper ? 'auto' : 'page' }};
    }

    body.receipt-pdf-body .receipt-paper:last-child {
        page-break-after: auto;
        break-after: auto;
    }

    body.receipt-pdf-body .receipt-paper.is-a4 {
        min-height: auto;
    }

    @media print {
        html,
        body {
            width: {{ $paperWidth }}mm;
            min-height: 0 !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            overflow: visible !important;
        }

        [data-print-document] {
            width: {{ $paperWidth }}mm !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            position: static !important;
            min-height: 0 !important;
            height: auto !important;
            overflow: visible !important;
        }

        .receipt-paper {
            width: {{ $contentWidth }}mm !important;
            max-width: none !important;
            min-height: 0 !important;
            height: auto !important;
            margin: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            page-break-after: {{ $isContinuousPaper ? 'auto' : 'always' }};
            break-after: {{ $isContinuousPaper ? 'auto' : 'page' }};
            overflow: visible !important;
        }

        .receipt-paper:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        .receipt-screen-frame {
            border: 0 !important;
            box-shadow: none !important;
        }

        .print-toolbar,
        .print-preview-header,
        .print-preview-actions,
        .print-overlay,
        .print-toast,
        .print-modal,
        [data-print-controls] {
            display: none !important;
        }
    }
</style>

<div data-print-document class="receipt-print-root">
    @if ($isLabel)
        @for ($copy = 1; $copy <= $document['copy_count']; $copy++)
            @foreach ($document['items'] as $item)
                <article class="receipt-paper receipt-screen-frame receipt-paper is-label">
                    <div class="receipt-card">
                        <div class="receipt-label-title">{{ $document['header']['title'] }}</div>
                        <div class="receipt-label-grid">
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Pasien</span>
                                <span class="receipt-label-value">{{ $item['patient'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Produk</span>
                                <span class="receipt-label-value">{{ $item['name'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Dosis</span>
                                <span class="receipt-label-value">{{ $item['dose'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Aturan</span>
                                <span class="receipt-label-value">{{ $item['usage_rule'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Jumlah</span>
                                <span class="receipt-label-value">{{ $item['quantity'] }} {{ $item['unit'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Dokter</span>
                                <span class="receipt-label-value">{{ $item['doctor'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Resep</span>
                                <span class="receipt-label-value">{{ $item['prescription_number'] }}</span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Tanggal</span>
                                <span class="receipt-label-value">{{ $item['date'] }}</span>
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        @endfor
    @else
        @for ($copy = 1; $copy <= $document['copy_count']; $copy++)
            <article class="receipt-paper receipt-screen-frame {{ $template['paper_size'] === 'A4' ? 'is-a4' : '' }}">
                <div class="receipt-card">
                    <header class="receipt-header">
                        @if ($document['header']['logo_url'])
                            <img src="{{ $document['header']['logo_url'] }}" alt="Logo" class="receipt-logo">
                        @endif
                        <h1 class="receipt-title">{{ $document['header']['title'] }}</h1>
                        @if ($document['header']['subtitle'])
                            <p class="receipt-subtitle">{{ $document['header']['subtitle'] }}</p>
                        @endif
                        @foreach ($document['header']['lines'] as $line)
                            <p class="receipt-text">{{ $line }}</p>
                        @endforeach
                    </header>

                    <hr class="receipt-divider">

                    @if (! empty($document['title'] ?? null))
                        <p class="receipt-document-title">{{ $document['title'] }}</p>
                    @endif

                    <section class="receipt-table receipt-meta">
                        @foreach ($document['meta'] as $row)
                            <div class="receipt-row">
                                <span class="receipt-cell">{{ $row['label'] }}</span>
                                <span class="receipt-cell is-right is-strong">{{ $row['value'] }}</span>
                            </div>
                        @endforeach
                    </section>

                    <hr class="receipt-divider">

                    <section class="receipt-section">
                        @foreach ($document['items'] as $item)
                            <div class="receipt-item">
                                <p class="receipt-item-title">{{ $item['name'] }}</p>
                                <div class="receipt-line">
                                    <span class="receipt-line-label">{{ $item['quantity'] }} {{ $item['unit'] }} x {{ $item['price'] }}</span>
                                    <strong class="receipt-line-value receipt-number">{{ $item['subtotal'] }}</strong>
                                </div>
                                <div class="receipt-line receipt-muted">
                                    <span class="receipt-line-label">Batch {{ $item['batch'] }} / Exp {{ $item['expired'] }}</span>
                                    <span class="receipt-line-value receipt-number">Disc {{ $item['discount'] }}</span>
                                </div>
                                <div class="receipt-line receipt-muted">
                                    <span class="receipt-line-label">Pajak</span>
                                    <span class="receipt-line-value receipt-number">{{ $item['tax'] }}</span>
                                </div>
                                @if ($item['notes'])
                                    <p class="receipt-text receipt-muted receipt-item-note">{{ $item['notes'] }}</p>
                                @endif
                            </div>
                        @endforeach
                    </section>

                    @if (! empty($document['exchange_items'] ?? []))
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-payment-title">Barang Pengganti</p>
                            @foreach ($document['exchange_items'] as $item)
                                <div class="receipt-item">
                                    <p class="receipt-item-title">{{ $item['name'] }}</p>
                                    <div class="receipt-line">
                                        <span class="receipt-line-label">{{ $item['quantity'] }} {{ $item['unit'] }} x {{ $item['price'] }}</span>
                                        <strong class="receipt-line-value receipt-number">{{ $item['subtotal'] }}</strong>
                                    </div>
                                    <div class="receipt-line receipt-muted">
                                        <span class="receipt-line-label">Batch {{ $item['batch'] }} / Exp {{ $item['expired'] }}</span>
                                        <span class="receipt-line-value receipt-number">Disc {{ $item['discount'] }}</span>
                                    </div>
                                    @if ($item['notes'])
                                        <p class="receipt-text receipt-muted receipt-item-note">{{ $item['notes'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </section>
                    @endif

                    <hr class="receipt-divider">

                    <section class="receipt-table receipt-amount-table">
                        @foreach ($document['totals'] as $row)
                            <div class="receipt-row {{ ($row['strong'] ?? false) ? 'receipt-total-row' : '' }}">
                                <span class="receipt-cell">{{ $row['label'] }}</span>
                                <span class="receipt-cell is-right receipt-number">{{ $row['value'] }}</span>
                            </div>
                        @endforeach
                    </section>

                    @if ($document['settlement'] ?? null)
                        <hr class="receipt-divider">

                        <section class="receipt-table receipt-meta">
                            <div class="receipt-row">
                                <span class="receipt-cell">Total Return</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['return_amount'] }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Total Exchange</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['exchange_amount'] }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Difference</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['difference_amount'] }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Type</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['settlement_type'] ?? '-' }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Paid Difference</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['paid_difference'] ?? '-' }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Refund Difference</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['refund_difference'] ?? '-' }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Difference Type</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['difference_type'] }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Status</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['settlement_status'] }}</span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Date</span>
                                <span class="receipt-cell is-right is-strong">{{ $document['settlement']['settlement_date'] }}</span>
                            </div>
                            @if ($document['settlement']['notes'])
                                <div class="receipt-row">
                                    <span class="receipt-cell">Catatan</span>
                                    <span class="receipt-cell is-right">{{ $document['settlement']['notes'] }}</span>
                                </div>
                            @endif
                        </section>
                    @endif

                    @if (! empty($document['approval_rows'] ?? []))
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Approval</p>
                            <div class="receipt-table receipt-meta">
                                @foreach ($document['approval_rows'] as $row)
                                    <div class="receipt-row">
                                        <span class="receipt-cell">{{ $row['label'] }}</span>
                                        <span class="receipt-cell is-right is-strong">{{ $row['value'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if (! empty($document['inspection_rows'] ?? []))
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Inspection</p>
                            <div class="receipt-table receipt-meta">
                                @foreach ($document['inspection_rows'] as $row)
                                    <div class="receipt-row">
                                        <span class="receipt-cell">{{ $row['label'] }}</span>
                                        <span class="receipt-cell is-right is-strong">{{ $row['value'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                            @foreach ($document['inspection_items'] ?? [] as $item)
                                <div class="receipt-item">
                                    <p class="receipt-item-title">{{ $item['name'] }}</p>
                                    <div class="receipt-line">
                                        <span class="receipt-line-label">{{ $item['quantity'] }} / Batch {{ $item['batch'] }} / Exp {{ $item['expired'] }}</span>
                                        <strong class="receipt-line-value receipt-number">{{ $item['inspection_result'] }}</strong>
                                    </div>
                                    <div class="receipt-line receipt-muted">
                                        <span class="receipt-line-label">Disposition</span>
                                        <span class="receipt-line-value receipt-number">{{ $item['disposition'] }}</span>
                                    </div>
                                    <p class="receipt-text receipt-muted receipt-item-note">{{ $item['date'] }} - {{ $item['notes'] }}</p>
                                </div>
                            @endforeach
                        </section>
                    @endif

                    <hr class="receipt-divider">

                    <section class="receipt-section">
                        <p class="receipt-payment-title">Pembayaran</p>
                        <div class="receipt-table receipt-payment-table">
                            @foreach ($document['payments'] as $payment)
                                <div class="receipt-row">
                                    <span class="receipt-cell">{{ $payment['method'] }}{{ $payment['reference'] ? ' / '.$payment['reference'] : '' }}</span>
                                    <strong class="receipt-cell is-right receipt-number">{{ $payment['amount'] }}</strong>
                                </div>
                            @endforeach
                        </div>
                    </section>

                    @if (! empty($document['signatures'] ?? []))
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Signature</p>
                            <div class="receipt-signature-grid">
                                @foreach ($document['signatures'] as $signature)
                                    <div class="receipt-signature-cell">
                                        <p class="receipt-signature-role">{{ $signature['role'] }}</p>
                                        @if (! empty($signature['signature_url']))
                                            <img src="{{ $signature['signature_url'] }}" alt="{{ $signature['role'] }}" class="receipt-signature-image">
                                        @else
                                            <div class="receipt-signature-space"></div>
                                        @endif
                                        <p class="receipt-signature-name">{{ $signature['name'] }}</p>
                                        @if (! empty($signature['signed_at']))
                                            <p class="receipt-signature-date receipt-muted">{{ $signature['signed_at'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($document['footer_lines'] || $settings['show_qr'])
                        <footer class="receipt-footer">
                            @foreach ($document['footer_lines'] as $line)
                                <p class="receipt-text">{{ $line }}</p>
                            @endforeach
                            @if ($settings['show_qr'])
                                <div class="receipt-qr-footer">
                                    <div class="receipt-qr">
                                        @if (! empty($document['qr']['image_data_uri']))
                                            <img src="{{ $document['qr']['image_data_uri'] }}" alt="QR Invoice" class="receipt-qr-image">
                                        @else
                                            {!! $document['qr']['svg'] !!}
                                        @endif
                                    </div>
                                    <p class="receipt-code-caption">{{ $document['qr_label'] ?? 'QR Invoice' }}</p>
                                </div>
                            @endif
                        </footer>
                    @endif
                </div>
            </article>
        @endfor
    @endif
</div>
