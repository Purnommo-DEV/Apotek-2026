<?php
    $printerSetting = (string) request('printer', $document['settings']['default_printer'] ?? 'browser');
    $printerKey = str($printerSetting)->lower()->replace([' ', '-'], '_')->toString();
    $selectedPrinter = match (true) {
        str_contains($printerKey, 'network') || $printerKey === 'lan' => 'network',
        str_contains($printerKey, 'pdf') => 'pdf',
        str_contains($printerKey, 'thermal_58') || str_contains($printerKey, '58') => 'thermal_58',
        str_contains($printerKey, 'thermal_80') || str_contains($printerKey, '80') => 'thermal_80',
        str_contains($printerKey, 'a4') => 'a4',
        default => 'browser',
    };
?>

<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
    <title><?php echo e($document['title']); ?> <?php echo e($document['number']); ?> - <?php echo e(config('app.name', 'Apotek Klinik')); ?></title>
    <style>
        html,
        body {
            min-height: 100%;
            margin: 0;
            background: #f8fafc;
            color: #0f172a;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }

        body {
            overflow-x: hidden;
        }

        .print-preview-shell {
            display: grid;
            min-height: 100vh;
            grid-template-columns: 320px minmax(0, 1fr);
            background:
                linear-gradient(90deg, rgb(15 23 42 / 0.035) 0 1px, transparent 1px) 0 0 / 44px 44px,
                linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
        }

        .print-toolbar {
            position: sticky;
            top: 0;
            height: 100vh;
            box-sizing: border-box;
            overflow-y: auto;
            border-right: 1px solid #e2e8f0;
            background: #fff;
            padding: 22px;
            box-shadow: 18px 0 45px rgb(15 23 42 / 0.08);
        }

        .print-toolbar-kicker {
            margin: 0;
            color: #047857;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .print-toolbar-title {
            margin: 6px 0 0;
            color: #0f172a;
            font-size: 21px;
            font-weight: 900;
            line-height: 1.2;
        }

        .print-toolbar-number {
            margin: 6px 0 0;
            color: #64748b;
            font-size: 14px;
            font-weight: 700;
        }

        .print-control-group {
            margin-top: 18px;
        }

        .print-control-label {
            display: block;
            margin-bottom: 6px;
            color: #475569;
            font-size: 12px;
            font-weight: 800;
        }

        .print-select {
            width: 100%;
            min-height: 42px;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            color: #0f172a;
            font-size: 14px;
            font-weight: 650;
            padding: 0 12px;
        }

        .print-info-box {
            margin-top: 18px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
            padding: 12px;
            font-size: 14px;
        }

        .print-info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 6px;
        }

        .print-info-row:first-child {
            margin-top: 0;
        }

        .print-info-row span {
            color: #64748b;
        }

        .print-info-row strong {
            color: #0f172a;
        }

        .print-status {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-top: 12px;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            background: #f8fafc;
            padding: 11px 12px;
        }

        .print-status-dot {
            width: 10px;
            height: 10px;
            flex: 0 0 auto;
            margin-top: 4px;
            border-radius: 999px;
            background: #f59e0b;
            box-shadow: 0 0 0 4px rgb(245 158 11 / 0.16);
        }

        .print-status[data-status="connected"] .print-status-dot {
            background: #059669;
            box-shadow: 0 0 0 4px rgb(5 150 105 / 0.16);
        }

        .print-status[data-status="offline"],
        .print-status[data-status="failed"] {
            border-color: #fecdd3;
            background: #fff1f2;
        }

        .print-status[data-status="offline"] .print-status-dot,
        .print-status[data-status="failed"] .print-status-dot {
            background: #e11d48;
            box-shadow: 0 0 0 4px rgb(225 29 72 / 0.16);
        }

        .print-status-title {
            margin: 0;
            color: #0f172a;
            font-size: 13px;
            font-weight: 850;
        }

        .print-status-message {
            margin: 2px 0 0;
            color: #64748b;
            font-size: 12px;
            font-weight: 650;
            line-height: 1.45;
        }

        .print-number-input {
            width: 100%;
            min-height: 42px;
            box-sizing: border-box;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            background: #fff;
            color: #0f172a;
            font-size: 14px;
            font-weight: 750;
            padding: 0 12px;
        }

        .print-preview-actions {
            display: grid;
            gap: 10px;
            margin-top: 22px;
        }

        .print-button,
        .print-link {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            justify-content: center;
            box-sizing: border-box;
            border: 1px solid transparent;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 850;
            text-align: center;
            text-decoration: none;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .print-button-primary {
            background: #059669;
            color: #fff;
        }

        .print-button-primary:hover {
            background: #047857;
        }

        .print-button-info {
            border-color: #bfdbfe;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .print-button-info:hover {
            background: #dbeafe;
        }

        .print-button-warning {
            border-color: #fde68a;
            background: #fffbeb;
            color: #b45309;
        }

        .print-button-warning:hover {
            background: #fef3c7;
        }

        .print-button-neutral {
            border-color: #e2e8f0;
            background: #fff;
            color: #475569;
        }

        .print-button-neutral:hover {
            background: #f8fafc;
            color: #0f172a;
        }

        .print-button[disabled],
        .print-link[aria-disabled="true"] {
            cursor: wait;
            opacity: 0.68;
        }

        .print-button.is-loading::before {
            width: 14px;
            height: 14px;
            margin-right: 8px;
            border: 2px solid currentColor;
            border-right-color: transparent;
            border-radius: 999px;
            content: "";
            animation: print-spin 700ms linear infinite;
        }

        .print-toolbar-note {
            margin: 18px 0 0;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
            line-height: 1.55;
        }

        .print-stage {
            min-width: 0;
            overflow: auto;
            padding: 26px;
        }

        .print-overlay {
            position: fixed;
            inset: 0;
            z-index: 50;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgb(15 23 42 / 0.55);
            padding: 20px;
        }

        .print-overlay.is-visible {
            display: flex;
        }

        .print-overlay-card,
        .print-modal-card {
            width: min(420px, 100%);
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #fff;
            padding: 20px;
            box-shadow: 0 28px 70px rgb(15 23 42 / 0.24);
        }

        .print-spinner {
            width: 34px;
            height: 34px;
            margin: 0 auto 14px;
            border: 3px solid #d1fae5;
            border-top-color: #059669;
            border-radius: 999px;
            animation: print-spin 800ms linear infinite;
        }

        .print-overlay-title,
        .print-modal-title {
            margin: 0;
            text-align: center;
            color: #0f172a;
            font-size: 17px;
            font-weight: 900;
        }

        .print-overlay-message {
            margin: 8px 0 0;
            text-align: center;
            color: #64748b;
            font-size: 14px;
            font-weight: 650;
            line-height: 1.55;
        }

        .print-steps {
            margin: 16px 0 0;
            padding: 0;
            list-style: none;
        }

        .print-steps li {
            border-top: 1px solid #f1f5f9;
            padding: 8px 0;
            color: #64748b;
            font-size: 13px;
            font-weight: 700;
        }

        .print-steps li.is-active {
            color: #047857;
        }

        .print-steps li.is-error {
            color: #be123c;
        }

        .print-toast {
            position: fixed;
            right: 18px;
            top: 18px;
            z-index: 70;
            display: none;
            max-width: min(360px, calc(100vw - 36px));
            border: 1px solid #bbf7d0;
            border-radius: 10px;
            background: #ecfdf5;
            color: #047857;
            padding: 12px 14px;
            box-shadow: 0 18px 42px rgb(15 23 42 / 0.18);
            font-size: 14px;
            font-weight: 800;
        }

        .print-toast.is-visible {
            display: block;
        }

        .print-toast.is-error {
            border-color: #fecdd3;
            background: #fff1f2;
            color: #be123c;
        }

        .print-modal {
            position: fixed;
            inset: 0;
            z-index: 60;
            display: none;
            align-items: center;
            justify-content: center;
            background: rgb(15 23 42 / 0.55);
            padding: 20px;
        }

        .print-modal.is-visible {
            display: flex;
        }

        .print-modal-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 18px;
        }

        @keyframes print-spin {
            to {
                transform: rotate(360deg);
            }
        }

        @media (max-width: 900px) {
            .print-preview-shell {
                grid-template-columns: 1fr;
            }

            .print-toolbar {
                position: relative;
                height: auto;
                border-right: 0;
                border-bottom: 1px solid #e2e8f0;
            }
        }

        @media print {
            @page {
                margin: 0;
            }

            html,
            body {
                background: #fff !important;
                min-height: 0 !important;
                height: auto !important;
                overflow: visible !important;
            }

            .print-preview-shell {
                display: block !important;
                min-height: 0 !important;
                height: auto !important;
                background: #fff !important;
                overflow: visible !important;
            }

            .print-stage {
                overflow: visible !important;
                padding: 0 !important;
                min-height: 0 !important;
                height: auto !important;
            }
        }
    </style>
</head>
<body>
    <script>
        window.PrintEngine = {
            autoPrint: <?php echo json_encode($autoPrint, 15, 512) ?>,
            reprintUrl: <?php echo json_encode($document['actions']['reprint_url'], 15, 512) ?>,
            pdfUrl: <?php echo json_encode($document['actions']['pdf_url'], 15, 512) ?>,
            excelUrl: <?php echo json_encode($document['actions']['excel_url'] ?? null, 15, 512) ?>,
            previewUrl: <?php echo json_encode($document['actions']['preview_url'], 15, 512) ?>,
            activityUrl: <?php echo json_encode($document['actions']['activity_url'], 15, 512) ?>,
            networkUrl: <?php echo json_encode($document['actions']['network_url'], 15, 512) ?>,
            statusUrl: <?php echo json_encode($document['actions']['status_url'], 15, 512) ?>,
            defaultCopyCount: <?php echo json_encode($document['copy_count'], 15, 512) ?>,
            csrfToken: <?php echo json_encode(csrf_token(), 15, 512) ?>,
        };
    </script>

    <div class="print-preview-shell">
        <aside class="print-toolbar" data-print-controls>
            <p class="print-toolbar-kicker">Pratinjau Cetak</p>
            <h1 class="print-toolbar-title"><?php echo e($document['title']); ?></h1>
            <p class="print-toolbar-number"><?php echo e($document['number']); ?></p>

            <div class="print-control-group">
                <label for="print-printer" class="print-control-label">Printer Tujuan</label>
                <select id="print-printer" data-print-printer class="print-select">
                    <?php $__currentLoopData = $printers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if($value === $selectedPrinter): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>

            <div class="print-status" data-printer-status data-status="connecting">
                <span class="print-status-dot"></span>
                <div>
                    <p class="print-status-title" data-printer-status-title>Sedang Menghubungkan</p>
                    <p class="print-status-message" data-printer-status-message>Memeriksa status printer...</p>
                </div>
            </div>

            <?php if($document['kind'] !== 'label'): ?>
                <div class="print-control-group">
                    <label for="print-template" class="print-control-label">Template</label>
                    <select id="print-template" data-print-template class="print-select">
                        <?php $__currentLoopData = $templates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $template): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php if($value === $document['template']['key']): echo 'selected'; endif; ?>><?php echo e($template['label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            <?php endif; ?>

            <div class="print-control-group">
                <label for="print-copy-count" class="print-control-label">Jumlah Copy</label>
                <input id="print-copy-count" type="number" min="1" max="10" step="1" value="<?php echo e($document['copy_count']); ?>" data-print-copy-count class="print-number-input">
            </div>

            <div class="print-info-box">
                <div class="print-info-row">
                    <span>Kertas</span>
                    <strong><?php echo e($document['template']['paper_size']); ?></strong>
                </div>
                <div class="print-info-row">
                    <span>Copy</span>
                    <strong><?php echo e($document['copy_count']); ?></strong>
                </div>
            </div>

            <div class="print-preview-actions">
                <button type="button" data-print-browser data-print-action class="print-button print-button-primary">Cetak</button>
                <a href="<?php echo e($document['actions']['pdf_url']); ?>" data-print-pdf class="print-link print-button-info">Download PDF</a>
                <a href="<?php echo e($document['actions']['excel_url'] ?? '#'); ?>" data-print-excel class="print-link print-button-info">Download Excel</a>
                <button type="button" data-print-reprint data-print-action class="print-button print-button-warning">Cetak Ulang</button>
                <a href="<?php echo e(url()->previous()); ?>" class="print-link print-button-neutral">Kembali</a>
            </div>

            <p class="print-toolbar-note">
                Preview, Cetak, PDF, dan Cetak Ulang memakai template receipt yang sama agar hasilnya konsisten.
            </p>
        </aside>

        <main class="print-stage">
            <?php echo $__env->make('prints.receipt', ['document' => $document], array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?>
        </main>
    </div>

    <div class="print-overlay" data-print-overlay aria-live="polite" aria-hidden="true">
        <div class="print-overlay-card">
            <div class="print-spinner"></div>
            <p class="print-overlay-title" data-print-overlay-title>Sedang mencetak...</p>
            <p class="print-overlay-message" data-print-overlay-message>Mohon tunggu dan jangan menutup halaman.</p>
            <ul class="print-steps" data-print-steps></ul>
        </div>
    </div>

    <div class="print-modal" data-reprint-modal aria-hidden="true">
        <div class="print-modal-card">
            <p class="print-modal-title">Cetak Ulang</p>
            <div class="print-control-group">
                <label for="reprint-printer" class="print-control-label">Printer</label>
                <select id="reprint-printer" data-reprint-printer class="print-select">
                    <?php $__currentLoopData = $printers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <option value="<?php echo e($value); ?>" <?php if($value === $selectedPrinter): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </select>
            </div>
            <?php if($document['kind'] !== 'label'): ?>
                <div class="print-control-group">
                    <label for="reprint-template" class="print-control-label">Template</label>
                    <select id="reprint-template" data-reprint-template class="print-select">
                        <?php $__currentLoopData = $templates; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $template): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php if($value === $document['template']['key']): echo 'selected'; endif; ?>><?php echo e($template['label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="print-control-group">
                <label for="reprint-copy-count" class="print-control-label">Jumlah Copy</label>
                <input id="reprint-copy-count" type="number" min="1" max="10" step="1" value="<?php echo e($document['copy_count']); ?>" data-reprint-copy-count class="print-number-input">
            </div>
            <div class="print-modal-actions">
                <button type="button" data-reprint-cancel class="print-button print-button-neutral">Batal</button>
                <button type="button" data-reprint-confirm data-print-action class="print-button print-button-warning">Cetak Ulang</button>
            </div>
        </div>
    </div>

    <div class="print-toast" data-print-toast role="status"></div>

    <script src="<?php echo e(asset('js/modules/print-engine.js')); ?>"></script>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/prints/preview.blade.php ENDPATH**/ ?>