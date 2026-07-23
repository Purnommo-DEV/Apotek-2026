<?php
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
?>

<style>
    @page {
        size: <?php echo e($paperSize); ?>;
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
        width: <?php echo e($contentWidth); ?>mm;
        max-width: <?php echo e($contentWidth); ?>mm;
        margin: 0 auto;
        padding: <?php echo e($paperMargin); ?>mm;
        background: #fff;
        color: #0f172a;
        font-size: <?php echo e($fontSize); ?>px;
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
        min-height: <?php echo e($paperHeight ?? 35); ?>mm;
        font-size: 10px;
    }

    .receipt-card {
        width: <?php echo e($contentWidth); ?>mm;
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
        width: <?php echo e($labelWidth); ?>mm;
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
        width: <?php echo e($amountWidth); ?>mm;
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
        width: <?php echo e($qrSize); ?>mm;
        height: <?php echo e($qrSize); ?>mm;
        margin: 0 auto;
    }

    .receipt-qr svg {
        display: block;
        width: <?php echo e($qrSize); ?>mm;
        max-width: 100%;
        height: <?php echo e($qrSize); ?>mm;
    }

    .receipt-qr-image {
        display: block;
        width: <?php echo e($qrSize); ?>mm;
        max-width: 100%;
        height: <?php echo e($qrSize); ?>mm;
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
        page-break-after: <?php echo e($isContinuousPaper ? 'auto' : 'always'); ?>;
        break-after: <?php echo e($isContinuousPaper ? 'auto' : 'page'); ?>;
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
            width: <?php echo e($paperWidth); ?>mm;
            min-height: 0 !important;
            height: auto !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            overflow: visible !important;
        }

        [data-print-document] {
            width: <?php echo e($paperWidth); ?>mm !important;
            margin: 0 !important;
            padding: 0 !important;
            background: #fff !important;
            position: static !important;
            min-height: 0 !important;
            height: auto !important;
            overflow: visible !important;
        }

        .receipt-paper {
            width: <?php echo e($contentWidth); ?>mm !important;
            max-width: none !important;
            min-height: 0 !important;
            height: auto !important;
            margin: 0 !important;
            border: 0 !important;
            border-radius: 0 !important;
            box-shadow: none !important;
            page-break-after: <?php echo e($isContinuousPaper ? 'auto' : 'always'); ?>;
            break-after: <?php echo e($isContinuousPaper ? 'auto' : 'page'); ?>;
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
    <?php if($isLabel): ?>
        <?php for($copy = 1; $copy <= $document['copy_count']; $copy++): ?>
            <?php $__currentLoopData = $document['items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <article class="receipt-paper receipt-screen-frame receipt-paper is-label">
                    <div class="receipt-card">
                        <div class="receipt-label-title"><?php echo e($document['header']['title']); ?></div>
                        <div class="receipt-label-grid">
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Pasien</span>
                                <span class="receipt-label-value"><?php echo e($item['patient']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Produk</span>
                                <span class="receipt-label-value"><?php echo e($item['name']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Dosis</span>
                                <span class="receipt-label-value"><?php echo e($item['dose']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Aturan</span>
                                <span class="receipt-label-value"><?php echo e($item['usage_rule']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Jumlah</span>
                                <span class="receipt-label-value"><?php echo e($item['quantity']); ?> <?php echo e($item['unit']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Dokter</span>
                                <span class="receipt-label-value"><?php echo e($item['doctor']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Resep</span>
                                <span class="receipt-label-value"><?php echo e($item['prescription_number']); ?></span>
                            </div>
                            <div class="receipt-label-row">
                                <span class="receipt-label-key">Tanggal</span>
                                <span class="receipt-label-value"><?php echo e($item['date']); ?></span>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        <?php endfor; ?>
    <?php else: ?>
        <?php for($copy = 1; $copy <= $document['copy_count']; $copy++): ?>
            <article class="receipt-paper receipt-screen-frame <?php echo e($template['paper_size'] === 'A4' ? 'is-a4' : ''); ?>">
                <div class="receipt-card">
                    <header class="receipt-header">
                        <?php if($document['header']['logo_url']): ?>
                            <img src="<?php echo e($document['header']['logo_url']); ?>" alt="Logo" class="receipt-logo">
                        <?php endif; ?>
                        <h1 class="receipt-title"><?php echo e($document['header']['title']); ?></h1>
                        <?php if($document['header']['subtitle']): ?>
                            <p class="receipt-subtitle"><?php echo e($document['header']['subtitle']); ?></p>
                        <?php endif; ?>
                        <?php $__currentLoopData = $document['header']['lines']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $line): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <p class="receipt-text"><?php echo e($line); ?></p>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </header>

                    <hr class="receipt-divider">

                    <?php if(! empty($document['title'] ?? null)): ?>
                        <p class="receipt-document-title"><?php echo e($document['title']); ?></p>
                    <?php endif; ?>

                    <section class="receipt-table receipt-meta">
                        <?php $__currentLoopData = $document['meta']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="receipt-row">
                                <span class="receipt-cell"><?php echo e($row['label']); ?></span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($row['value']); ?></span>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </section>

                    <hr class="receipt-divider">

                    <section class="receipt-section">
                        <?php $__currentLoopData = $document['items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="receipt-item">
                                <p class="receipt-item-title"><?php echo e($item['name']); ?></p>
                                <div class="receipt-line">
                                    <span class="receipt-line-label"><?php echo e($item['quantity']); ?> <?php echo e($item['unit']); ?> x <?php echo e($item['price']); ?></span>
                                    <strong class="receipt-line-value receipt-number"><?php echo e($item['subtotal']); ?></strong>
                                </div>
                                <div class="receipt-line receipt-muted">
                                    <span class="receipt-line-label">Batch <?php echo e($item['batch']); ?> / Exp <?php echo e($item['expired']); ?></span>
                                    <span class="receipt-line-value receipt-number">Disc <?php echo e($item['discount']); ?></span>
                                </div>
                                <div class="receipt-line receipt-muted">
                                    <span class="receipt-line-label">Pajak</span>
                                    <span class="receipt-line-value receipt-number"><?php echo e($item['tax']); ?></span>
                                </div>
                                <?php if($item['notes']): ?>
                                    <p class="receipt-text receipt-muted receipt-item-note"><?php echo e($item['notes']); ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </section>

                    <?php if(! empty($document['exchange_items'] ?? [])): ?>
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-payment-title">Barang Pengganti</p>
                            <?php $__currentLoopData = $document['exchange_items']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="receipt-item">
                                    <p class="receipt-item-title"><?php echo e($item['name']); ?></p>
                                    <div class="receipt-line">
                                        <span class="receipt-line-label"><?php echo e($item['quantity']); ?> <?php echo e($item['unit']); ?> x <?php echo e($item['price']); ?></span>
                                        <strong class="receipt-line-value receipt-number"><?php echo e($item['subtotal']); ?></strong>
                                    </div>
                                    <div class="receipt-line receipt-muted">
                                        <span class="receipt-line-label">Batch <?php echo e($item['batch']); ?> / Exp <?php echo e($item['expired']); ?></span>
                                        <span class="receipt-line-value receipt-number">Disc <?php echo e($item['discount']); ?></span>
                                    </div>
                                    <?php if($item['notes']): ?>
                                        <p class="receipt-text receipt-muted receipt-item-note"><?php echo e($item['notes']); ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </section>
                    <?php endif; ?>

                    <hr class="receipt-divider">

                    <section class="receipt-table receipt-amount-table">
                        <?php $__currentLoopData = $document['totals']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="receipt-row <?php echo e(($row['strong'] ?? false) ? 'receipt-total-row' : ''); ?>">
                                <span class="receipt-cell"><?php echo e($row['label']); ?></span>
                                <span class="receipt-cell is-right receipt-number"><?php echo e($row['value']); ?></span>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </section>

                    <?php if($document['settlement'] ?? null): ?>
                        <hr class="receipt-divider">

                        <section class="receipt-table receipt-meta">
                            <div class="receipt-row">
                                <span class="receipt-cell">Total Return</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['return_amount']); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Total Exchange</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['exchange_amount']); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Difference</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['difference_amount']); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Type</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['settlement_type'] ?? '-'); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Paid Difference</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['paid_difference'] ?? '-'); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Refund Difference</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['refund_difference'] ?? '-'); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Difference Type</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['difference_type']); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Status</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['settlement_status']); ?></span>
                            </div>
                            <div class="receipt-row">
                                <span class="receipt-cell">Settlement Date</span>
                                <span class="receipt-cell is-right is-strong"><?php echo e($document['settlement']['settlement_date']); ?></span>
                            </div>
                            <?php if($document['settlement']['notes']): ?>
                                <div class="receipt-row">
                                    <span class="receipt-cell">Catatan</span>
                                    <span class="receipt-cell is-right"><?php echo e($document['settlement']['notes']); ?></span>
                                </div>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>

                    <?php if(! empty($document['approval_rows'] ?? [])): ?>
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Approval</p>
                            <div class="receipt-table receipt-meta">
                                <?php $__currentLoopData = $document['approval_rows']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <div class="receipt-row">
                                        <span class="receipt-cell"><?php echo e($row['label']); ?></span>
                                        <span class="receipt-cell is-right is-strong"><?php echo e($row['value']); ?></span>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if(! empty($document['inspection_rows'] ?? [])): ?>
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Inspection</p>
                            <div class="receipt-table receipt-meta">
                                <?php $__currentLoopData = $document['inspection_rows']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <div class="receipt-row">
                                        <span class="receipt-cell"><?php echo e($row['label']); ?></span>
                                        <span class="receipt-cell is-right is-strong"><?php echo e($row['value']); ?></span>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                            <?php $__currentLoopData = $document['inspection_items'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="receipt-item">
                                    <p class="receipt-item-title"><?php echo e($item['name']); ?></p>
                                    <div class="receipt-line">
                                        <span class="receipt-line-label"><?php echo e($item['quantity']); ?> / Batch <?php echo e($item['batch']); ?> / Exp <?php echo e($item['expired']); ?></span>
                                        <strong class="receipt-line-value receipt-number"><?php echo e($item['inspection_result']); ?></strong>
                                    </div>
                                    <div class="receipt-line receipt-muted">
                                        <span class="receipt-line-label">Disposition</span>
                                        <span class="receipt-line-value receipt-number"><?php echo e($item['disposition']); ?></span>
                                    </div>
                                    <p class="receipt-text receipt-muted receipt-item-note"><?php echo e($item['date']); ?> - <?php echo e($item['notes']); ?></p>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </section>
                    <?php endif; ?>

                    <hr class="receipt-divider">

                    <section class="receipt-section">
                        <p class="receipt-payment-title">Pembayaran</p>
                        <div class="receipt-table receipt-payment-table">
                            <?php $__currentLoopData = $document['payments']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $payment): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div class="receipt-row">
                                    <span class="receipt-cell"><?php echo e($payment['method']); ?><?php echo e($payment['reference'] ? ' / '.$payment['reference'] : ''); ?></span>
                                    <strong class="receipt-cell is-right receipt-number"><?php echo e($payment['amount']); ?></strong>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </section>

                    <?php if(! empty($document['signatures'] ?? [])): ?>
                        <hr class="receipt-divider">

                        <section class="receipt-section">
                            <p class="receipt-section-title">Signature</p>
                            <div class="receipt-signature-grid">
                                <?php $__currentLoopData = $document['signatures']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $signature): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <div class="receipt-signature-cell">
                                        <p class="receipt-signature-role"><?php echo e($signature['role']); ?></p>
                                        <?php if(! empty($signature['signature_url'])): ?>
                                            <img src="<?php echo e($signature['signature_url']); ?>" alt="<?php echo e($signature['role']); ?>" class="receipt-signature-image">
                                        <?php else: ?>
                                            <div class="receipt-signature-space"></div>
                                        <?php endif; ?>
                                        <p class="receipt-signature-name"><?php echo e($signature['name']); ?></p>
                                        <?php if(! empty($signature['signed_at'])): ?>
                                            <p class="receipt-signature-date receipt-muted"><?php echo e($signature['signed_at']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if($document['footer_lines'] || $settings['show_qr']): ?>
                        <footer class="receipt-footer">
                            <?php $__currentLoopData = $document['footer_lines']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $line): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <p class="receipt-text"><?php echo e($line); ?></p>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            <?php if($settings['show_qr']): ?>
                                <div class="receipt-qr-footer">
                                    <div class="receipt-qr">
                                        <?php if(! empty($document['qr']['image_data_uri'])): ?>
                                            <img src="<?php echo e($document['qr']['image_data_uri']); ?>" alt="QR Faktur" class="receipt-qr-image">
                                        <?php else: ?>
                                            <?php echo $document['qr']['svg']; ?>

                                        <?php endif; ?>
                                    </div>
                                    <p class="receipt-code-caption"><?php echo e($document['qr_label'] ?? 'QR Faktur'); ?></p>
                                </div>
                            <?php endif; ?>
                        </footer>
                    <?php endif; ?>
                </div>
            </article>
        <?php endfor; ?>
    <?php endif; ?>
</div>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/prints/receipt.blade.php ENDPATH**/ ?>