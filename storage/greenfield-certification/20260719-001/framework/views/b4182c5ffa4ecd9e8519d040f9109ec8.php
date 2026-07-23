<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Supplier Account Statement - <?php echo e($statement['supplier']['code']); ?></title>
    <style>
        @page {
            size: A4 portrait;
            margin: 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            color: #0f172a;
            font-family: Arial, sans-serif;
            font-size: 11px;
            line-height: 1.35;
            background: #ffffff;
        }

        .statement {
            width: 100%;
        }

        .header {
            padding-bottom: 12px;
            border-bottom: 2px solid #0f766e;
        }

        .title {
            margin: 0;
            color: #064e3b;
            font-size: 22px;
            line-height: 1.1;
        }

        .muted {
            color: #64748b;
        }

        .grid {
            display: table;
            width: 100%;
            table-layout: fixed;
            border-spacing: 8px;
            margin-left: -8px;
            margin-right: -8px;
        }

        .cell {
            display: table-cell;
            vertical-align: top;
        }

        .box {
            border: 1px solid #cbd5e1;
            border-radius: 4px;
            padding: 9px;
            background: #ffffff;
        }

        .box strong {
            display: block;
            margin-top: 3px;
            font-size: 14px;
        }

        .section {
            margin-top: 14px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .section h2 {
            margin: 0 0 7px;
            color: #0f172a;
            font-size: 14px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            padding: 6px;
            border: 1px solid #cbd5e1;
            background: #0f172a;
            color: #ffffff;
            font-size: 10px;
            text-align: left;
        }

        td {
            padding: 6px;
            border: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .right {
            text-align: right;
        }

        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 999px;
            background: #d1fae5;
            color: #065f46;
            font-weight: 700;
        }

        .timeline-item {
            margin-bottom: 8px;
            padding-left: 8px;
            border-left: 3px solid #10b981;
        }

        .footer {
            margin-top: 16px;
            padding-top: 8px;
            border-top: 1px solid #cbd5e1;
            color: #64748b;
            font-size: 10px;
        }

        @media print {
            body {
                margin: 0;
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <main class="statement">
        <?php if(empty($pdfMode)): ?>
            <div class="no-print" style="margin-bottom: 10px; text-align: right;">
                <button type="button" onclick="window.print()" style="border: 1px solid #0f766e; background: #0f766e; color: #fff; padding: 7px 12px; border-radius: 4px; font-weight: 700;">Cetak</button>
            </div>
        <?php endif; ?>

        <header class="header">
            <table>
                <tr>
                    <td style="width: 62%; border: 0; padding: 0;">
                        <p class="muted" style="margin: 0 0 4px;">Enterprise Pharmacy Management System</p>
                        <h1 class="title">Supplier Account Statement</h1>
                        <p style="margin: 6px 0 0;"><?php echo e($statement['supplier']['code']); ?> - <?php echo e($statement['supplier']['name']); ?></p>
                    </td>
                    <td style="width: 38%; border: 0; padding: 0; text-align: right;">
                        <p style="margin: 0;"><strong>Periode:</strong> <?php echo e($statement['period']['label']); ?></p>
                        <p style="margin: 4px 0 0;"><strong>Dibuat:</strong> <?php echo e($statement['generated_at']); ?></p>
                        <p style="margin: 4px 0 0;"><strong>By:</strong> <?php echo e($statement['generated_by']); ?></p>
                    </td>
                </tr>
            </table>
        </header>

        <section class="section">
            <div class="grid">
                <div class="cell box">
                    <span class="muted">Status</span>
                    <strong><?php echo e($statement['supplier']['status_label']); ?></strong>
                </div>
                <div class="cell box">
                    <span class="muted">PIC</span>
                    <strong><?php echo e($statement['supplier']['pic_name']); ?></strong>
                </div>
                <div class="cell box">
                    <span class="muted">Kontak</span>
                    <strong><?php echo e($statement['supplier']['contact']); ?></strong>
                </div>
            </div>
        </section>

        <section class="section">
            <h2>Financial Summary</h2>
            <div class="grid">
                <?php $__currentLoopData = $statement['financial_summary']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div class="cell box">
                        <span class="muted"><?php echo e($metric['label']); ?></span>
                        <strong><?php echo e($metric['value']); ?></strong>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        </section>

        <section class="section">
            <div class="grid">
                <div class="cell">
                    <h2>Purchase Summary</h2>
                    <table>
                        <?php $__currentLoopData = $statement['purchase_summary']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td><?php echo e($metric['label']); ?></td>
                                <td class="right"><strong><?php echo e($metric['value']); ?></strong></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </table>
                </div>
                <div class="cell">
                    <h2>Ringkasan Retur Supplier</h2>
                    <table>
                        <?php $__currentLoopData = $statement['return_summary']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td><?php echo e($metric['label']); ?></td>
                                <td class="right"><strong><?php echo e($metric['value']); ?></strong></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </table>
                </div>
                <div class="cell">
                    <h2>Credit Note Summary</h2>
                    <table>
                        <?php $__currentLoopData = $statement['credit_note_summary']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <tr>
                                <td><?php echo e($metric['label']); ?></td>
                                <td class="right"><strong><?php echo e($metric['value']); ?></strong></td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </table>
                </div>
            </div>
        </section>

        <section class="section">
            <h2>Aging Supplier Debt</h2>
            <table>
                <thead>
                    <tr>
                        <th>Bucket</th>
                        <th class="right">Nilai</th>
                        <th class="right">Invoice</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__currentLoopData = $statement['aging']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <tr>
                            <td><?php echo e($row['label']); ?></td>
                            <td class="right"><?php echo e($row['amount_label']); ?></td>
                            <td class="right"><?php echo e($row['count_label']); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </tbody>
            </table>
        </section>

        <section class="section">
            <h2>Timeline</h2>
            <?php $__currentLoopData = $statement['timeline']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="timeline-item">
                    <strong><?php echo e($row['label']); ?></strong>
                    <span class="muted"> - <?php echo e($row['date']); ?></span>
                    <div><?php echo e($row['description']); ?></div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </section>

        <section class="section">
            <h2>Credit Note Ledger</h2>
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Dokumen</th>
                        <th>Tipe</th>
                        <th>Catatan</th>
                        <th class="right">Debit</th>
                        <th class="right">Credit</th>
                        <th class="right">Running Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $statement['credit_note_ledger']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $row): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr>
                            <td><?php echo e($row['entry_date']); ?></td>
                            <td><?php echo e($row['document']); ?></td>
                            <td><?php echo e($row['entry_type']); ?></td>
                            <td><?php echo e($row['notes']); ?></td>
                            <td class="right"><?php echo e($row['debit_amount_label']); ?></td>
                            <td class="right"><?php echo e($row['credit_amount_label']); ?></td>
                            <td class="right"><?php echo e($row['running_balance_label']); ?></td>
                        </tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr>
                            <td colspan="7" style="text-align: center;">Belum ada ledger credit note.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </section>

        <footer class="footer">
            Statement ini bersifat read only dan dihasilkan dari Supplier Debt, Credit Note, Purchase, Retur Supplier, dan Credit Note Ledger existing. Dokumen ini tidak mengubah transaksi maupun saldo.
        </footer>
    </main>

    <?php if(! empty($autoPrint)): ?>
        <script>
            window.addEventListener('load', function () {
                window.print();
            });
        </script>
    <?php endif; ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-account-statements/print.blade.php ENDPATH**/ ?>