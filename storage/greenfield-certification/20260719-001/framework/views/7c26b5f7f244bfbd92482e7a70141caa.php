<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($invoice->invoice_number); ?> - Invoice Supplier</title>
    <style>
        @page { size: A4 landscape; margin: 13mm 12mm 17mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font-family: Arial, sans-serif; font-size: 10px; line-height: 1.45; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin: 0 auto 16px; max-width: 297mm; padding: 12px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .toolbar a, .toolbar button { border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #334155; padding: 7px 11px; text-decoration: none; font-weight: 700; cursor: pointer; }
        .page { max-width: 297mm; margin: 0 auto; padding: 0 8px; }
        .header { display: flex; justify-content: space-between; gap: 24px; padding-bottom: 13px; border-bottom: 3px solid #0f766e; }
        .brand { color: #0f766e; font-size: 18px; font-weight: 800; }
        h1 { margin: 4px 0 0; font-size: 20px; letter-spacing: 0; }
        .document-meta { min-width: 220px; text-align: right; }
        .document-meta strong { display: block; font-size: 14px; }
        .meta-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px 16px; margin: 16px 0; }
        .meta { padding-bottom: 7px; border-bottom: 1px solid #e2e8f0; }
        .meta span { display: block; color: #64748b; font-size: 8px; text-transform: uppercase; }
        .meta strong { display: block; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #115e59; color: #fff; padding: 7px 6px; text-align: left; font-size: 8px; text-transform: uppercase; }
        td { padding: 7px 6px; border: 1px solid #dbe3ea; vertical-align: top; }
        td.number { text-align: right; white-space: nowrap; }
        .warning { color: #b45309; font-size: 8px; }
        .totals { width: 390px; margin: 14px 0 0 auto; }
        .totals div { display: flex; justify-content: space-between; gap: 20px; padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
        .totals .grand { background: #ccfbf1; color: #115e59; font-size: 12px; font-weight: 800; }
        .totals .outstanding { background: #fff1f2; color: #be123c; font-size: 12px; font-weight: 800; }
        .notes { margin-top: 14px; padding: 10px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .footer { margin-top: 22px; padding-top: 9px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 8px; display: flex; justify-content: space-between; }
        @media print { .toolbar { display: none; } .page { max-width: none; padding: 0; } thead { display: table-header-group; } tr { page-break-inside: avoid; } .footer { position: fixed; bottom: -11mm; left: 0; right: 0; } }
        @media (max-width: 760px) { .meta-grid { grid-template-columns: 1fr 1fr; } .document-meta { min-width: 0; } .totals { width: 100%; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?php echo e(route('supplier-invoices.export.detail', [$invoice, 'excel'])); ?>">Excel</a>
        <a href="<?php echo e(route('supplier-invoices.export.detail', [$invoice, 'pdf'])); ?>">PDF</a>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>
    <main class="page">
        <header class="header">
            <div><div class="brand"><?php echo e(config('app.name', 'Apotek Klinik')); ?></div><h1>INVOICE SUPPLIER</h1><p>Dokumen tagihan supplier dan three-way matching procurement</p></div>
            <div class="document-meta"><strong><?php echo e($invoice->invoice_number); ?></strong><span>Versi Dokumen <?php echo e($registry->version); ?></span><br><span>Dicetak <?php echo e(now()->format('d/m/Y H:i')); ?></span></div>
        </header>

        <section class="meta-grid">
            <div class="meta"><span>Supplier</span><strong><?php echo e($invoice->supplier?->code); ?> - <?php echo e($invoice->supplier?->name); ?></strong></div>
            <div class="meta"><span>Purchase Order</span><strong><?php echo e($invoice->purchaseOrder?->purchase_number ?? '-'); ?></strong></div>
            <div class="meta"><span>Goods Receiving</span><strong><?php echo e($invoice->goodsReceipt?->receipt_number ?? '-'); ?></strong></div>
            <div class="meta"><span>Cabang</span><strong><?php echo e($invoice->branch?->code); ?> - <?php echo e($invoice->branch?->name); ?></strong></div>
            <div class="meta"><span>Tanggal Invoice</span><strong><?php echo e(date_id($invoice->invoice_date)); ?></strong></div>
            <div class="meta"><span>Jatuh Tempo</span><strong><?php echo e(date_id($invoice->due_date)); ?></strong></div>
            <div class="meta"><span>Status Invoice</span><strong><?php echo e($invoice->status->label()); ?></strong></div>
            <div class="meta"><span>Status Pembayaran</span><strong><?php echo e($invoice->payment_status === 'paid' ? 'Lunas' : ($invoice->payment_status === 'partial' ? 'Sebagian Dibayar' : 'Belum Dibayar')); ?></strong></div>
        </section>

        <table>
            <thead><tr><th style="width: 28px">No.</th><th>Produk</th><th>Qty PO</th><th>Qty Receive</th><th>Qty Invoice</th><th>Satuan</th><th>Harga</th><th>Diskon</th><th>Pajak</th><th>Subtotal</th><th>Matching</th></tr></thead>
            <tbody>
                <?php $__currentLoopData = $invoice->items; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $index => $item): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <tr>
                        <td><?php echo e($index + 1); ?></td>
                        <td><strong><?php echo e($item->product_name_snapshot); ?></strong><br><small>SKU: <?php echo e($item->sku_snapshot ?: '-'); ?></small></td>
                        <td class="number"><?php echo e(number($item->ordered_quantity, 2)); ?></td>
                        <td class="number"><?php echo e(number($item->received_quantity, 2)); ?></td>
                        <td class="number"><?php echo e(number($item->invoice_quantity, 2)); ?></td>
                        <td><?php echo e($item->unit_snapshot ?: '-'); ?></td>
                        <td class="number"><?php echo e(currency($item->unit_price)); ?></td>
                        <td class="number"><?php echo e(currency($item->discount_amount)); ?></td>
                        <td class="number"><?php echo e(currency($item->tax_amount)); ?></td>
                        <td class="number"><?php echo e(currency($item->line_total)); ?></td>
                        <td><strong><?php echo e($item->matching_status === 'matched' ? 'Sesuai' : 'Perlu Ditinjau'); ?></strong><?php $__currentLoopData = $item->matching_warnings ?? []; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warning): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><div class="warning"><?php echo e($warning); ?></div><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></td>
                    </tr>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </tbody>
        </table>

        <section class="totals">
            <div><span>Subtotal</span><strong><?php echo e(currency($invoice->subtotal)); ?></strong></div>
            <div><span>Diskon</span><strong><?php echo e(currency($invoice->discount_total)); ?></strong></div>
            <div><span>PPN</span><strong><?php echo e(currency($invoice->tax_total)); ?></strong></div>
            <div><span>Biaya Lain</span><strong><?php echo e(currency($invoice->other_cost)); ?></strong></div>
            <div class="grand"><span>Grand Total</span><strong><?php echo e(currency($invoice->grand_total)); ?></strong></div>
            <div><span>Credit Note Digunakan</span><strong><?php echo e(currency($invoice->credit_note_amount)); ?></strong></div>
            <div class="outstanding"><span>Outstanding</span><strong><?php echo e(currency($invoice->outstanding_amount)); ?></strong></div>
        </section>

        <section class="notes"><strong>Catatan</strong><p><?php echo e($invoice->notes ?: '-'); ?></p><small>Three-way matching bersifat informasi. Dokumen ini bukan bukti pembayaran dan tidak membuat pencatatan keuangan.</small></section>
        <footer class="footer"><span><?php echo e($invoice->invoice_number); ?> | Document Registry #<?php echo e($registry->id); ?></span><span>Invoice Supplier BA-PI-001</span></footer>
    </main>
    <?php if($autoPrint): ?><script>window.addEventListener('load', function () { window.print(); });</script><?php endif; ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-invoices/print.blade.php ENDPATH**/ ?>