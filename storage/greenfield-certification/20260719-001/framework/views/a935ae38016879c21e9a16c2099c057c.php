<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Pengadaan</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: #0f172a; font-family: Arial, sans-serif; font-size: 11px; }
        .page { width: min(100%, 297mm); min-height: 210mm; margin: 12px auto; background: #fff; padding: 12mm; }
        .header { display: flex; align-items: flex-start; justify-content: space-between; gap: 20px; border-bottom: 2px solid #0f766e; padding-bottom: 12px; }
        .eyebrow { color: #047857; font-size: 10px; font-weight: 700; text-transform: uppercase; }
        h1 { margin: 5px 0 0; font-size: 22px; }
        h2 { margin: 0 0 8px; font-size: 14px; }
        .muted { color: #64748b; }
        .meta { text-align: right; line-height: 1.7; }
        .section { margin-top: 16px; break-inside: avoid; }
        .grid { display: grid; gap: 8px; }
        .grid-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .metric { min-height: 66px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 9px; }
        .metric-label { color: #475569; font-size: 10px; font-weight: 700; }
        .metric-value { margin-top: 7px; font-size: 15px; font-weight: 700; }
        .metric-caption { margin-top: 5px; color: #64748b; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 7px; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; color: #475569; font-size: 9px; text-transform: uppercase; }
        .right { text-align: right; }
        .module { border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; }
        .module h3 { margin: 0; background: #f8fafc; padding: 8px; font-size: 11px; }
        .module-row { display: flex; justify-content: space-between; gap: 8px; border-top: 1px solid #e2e8f0; padding: 6px 8px; }
        .note { border-left: 3px solid #0f766e; background: #f8fafc; padding: 8px 10px; margin-top: 6px; }
        .footer { margin-top: 18px; border-top: 1px solid #cbd5e1; padding-top: 8px; color: #64748b; font-size: 9px; display: flex; justify-content: space-between; }
        @page { size: A4 landscape; margin: 8mm; }
        @media print { body { background: #fff; } .page { width: auto; min-height: 0; margin: 0; padding: 0; } }
    </style>
</head>
<body>
<?php
    $metricValue = function (array $metric): string {
        $value = (float) ($metric['value'] ?? 0);

        return ($metric['format'] ?? 'number') === 'money'
            ? currency($value)
            : number($value, fmod($value, 1.0) === 0.0 ? 0 : 2);
    };
    $meta = $summary['meta'] ?? [];
?>
<main class="page">
    <header class="header">
        <div>
            <div class="eyebrow">Pusat Kendali Pengadaan Enterprise</div>
            <h1>Dashboard Pengadaan</h1>
            <p class="muted">Dashboard Eksekutif dan Inteligensi Bisnis hanya baca</p>
        </div>
        <div class="meta">
            <strong><?php echo e($meta['branch_name'] ?? 'Semua Cabang'); ?></strong><br>
            Periode <?php echo e(date_id($meta['from'] ?? null)); ?> s.d. <?php echo e(date_id($meta['to'] ?? null)); ?><br>
            Dicetak <?php echo e(datetime_id(now())); ?><br>
            Dokumen <?php echo e($registry->document_number); ?> v<?php echo e($registry->version); ?>

        </div>
    </header>

    <section class="section">
        <h2>Ringkasan Eksekutif</h2>
        <div class="grid grid-4">
            <?php $__currentLoopData = $summary['executive'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="metric">
                    <div class="metric-label"><?php echo e($metric['label']); ?></div>
                    <div class="metric-value"><?php echo e($metricValue($metric)); ?></div>
                    <div class="metric-caption"><?php echo e($metric['caption'] ?? ''); ?></div>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </section>

    <section class="section grid grid-3">
        <div>
            <h2>Hari Ini</h2>
            <table><tbody><?php $__currentLoopData = $summary['today'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><tr><td><?php echo e($metric['label']); ?></td><td class="right"><strong><?php echo e($metricValue($metric)); ?></strong></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody></table>
        </div>
        <div>
            <h2>Bulan Ini</h2>
            <table><tbody><?php $__currentLoopData = $summary['month'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><tr><td><?php echo e($metric['label']); ?></td><td class="right"><strong><?php echo e($metricValue($metric)); ?></strong></td></tr><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></tbody></table>
        </div>
        <div>
            <h2>Tagihan Belum Lunas dan Kesehatan Pembayaran</h2>
            <table><tbody>
                <?php $__currentLoopData = array_merge($summary['outstanding'] ?? [], $summary['payment_health'] ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr><td><?php echo e($metric['label']); ?></td><td class="right"><strong><?php echo e($metricValue($metric)); ?></strong></td></tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody></table>
        </div>
    </section>

    <section class="section">
        <h2>Status Operasional</h2>
        <div class="grid grid-4">
            <?php $__currentLoopData = $summary['modules'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <div class="module">
                    <h3><?php echo e($module['label']); ?></h3>
                    <?php $__currentLoopData = $module['items'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <div class="module-row"><span><?php echo e($metric['label']); ?></span><strong><?php echo e(number($metric['value'] ?? 0)); ?></strong></div>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </section>

    <section class="section grid grid-3">
        <div>
            <h2>Umur Faktur</h2>
            <table><thead><tr><th>Bucket</th><th class="right">Invoice</th><th class="right">Outstanding</th></tr></thead><tbody>
                <?php $__currentLoopData = $summary['invoice_aging'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $metric): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr><td><?php echo e($metric['label']); ?></td><td class="right"><?php echo e(number($metric['value'] ?? 0)); ?></td><td class="right"><?php echo e(currency($metric['amount'] ?? 0)); ?></td></tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody></table>
        </div>
        <div style="grid-column: span 2;">
            <h2>Supplier Teratas</h2>
            <table><thead><tr><th>Supplier</th><th class="right">Pembelian</th><th class="right">Lead Time</th><th class="right">On Time</th><th class="right">Return</th><th class="right">Rating</th></tr></thead><tbody>
                <?php $__empty_1 = true; $__currentLoopData = $summary['supplier_performance'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                    <tr><td><?php echo e($supplier['supplier_name']); ?></td><td class="right"><?php echo e(currency($supplier['purchase_total'])); ?></td><td class="right"><?php echo e($supplier['average_lead_time_label']); ?></td><td class="right"><?php echo e($supplier['on_time_delivery_label']); ?></td><td class="right"><?php echo e($supplier['return_rate_label']); ?></td><td class="right"><?php echo e($supplier['rating_label']); ?></td></tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                    <tr><td colspan="6" class="muted">Belum ada data supplier pada periode ini.</td></tr>
                <?php endif; ?>
            </tbody></table>
        </div>
    </section>

    <section class="section grid grid-3">
        <?php $__currentLoopData = ['purchased' => 'Produk Paling Banyak Dibeli', 'returned' => 'Produk Paling Sering Diretur', 'stockouts' => 'Produk Paling Sering Habis']; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $title): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
            <div>
                <h2><?php echo e($title); ?></h2>
                <table><thead><tr><th>Produk</th><th class="right">Nilai</th></tr></thead><tbody>
                    <?php $__empty_1 = true; $__currentLoopData = $summary['top_products'][$key] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $product): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <tr><td><?php echo e($product['product_name']); ?></td><td class="right"><?php echo e($key === 'stockouts' ? number($product['events'] ?? 0).' kejadian' : number($product['quantity'] ?? 0, 2).' unit'); ?></td></tr>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <tr><td colspan="2" class="muted">Belum ada data.</td></tr>
                    <?php endif; ?>
                </tbody></table>
            </div>
        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
    </section>

    <section class="section grid grid-3">
        <div>
            <h2>Kondisi Stok</h2>
            <table><tbody>
                <tr><td>Produk Minimum Stock</td><td class="right"><strong><?php echo e(number($summary['stock']['minimum_count'] ?? 0)); ?></strong></td></tr>
                <tr><td>Produk Habis</td><td class="right"><strong><?php echo e(number($summary['stock']['out_count'] ?? 0)); ?></strong></td></tr>
                <tr><td>Produk Overstock</td><td class="right"><strong><?php echo e(number($summary['stock']['over_count'] ?? 0)); ?></strong></td></tr>
            </tbody></table>
        </div>
        <div>
            <h2>Smart Information</h2>
            <?php $__currentLoopData = $summary['insights'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="note"><strong><?php echo e($item['title']); ?></strong><br><span class="muted"><?php echo e($item['message']); ?></span></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
        <div>
            <h2>Rekomendasi Sistem</h2>
            <?php $__currentLoopData = $summary['recommendations'] ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="note"><strong><?php echo e($item['title']); ?></strong><br><span class="muted"><?php echo e($item['message']); ?></span></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>
    </section>

    <footer class="footer"><span><?php echo e(config('app.name')); ?> | Dashboard Pengadaan Hanya Baca</span><span><?php echo e($registry->document_number); ?> v<?php echo e($registry->version); ?></span></footer>
</main>
<?php if($autoPrint): ?>
    <script>window.addEventListener('load', function () { window.print(); });</script>
<?php endif; ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/procurement-dashboard/print.blade.php ENDPATH**/ ?>