<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($payment->payment_number); ?> - Bukti Pembayaran Supplier</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 14mm 18mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font-family: Arial, sans-serif; font-size: 11px; line-height: 1.5; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin: 0 auto 16px; max-width: 210mm; padding: 12px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .toolbar a, .toolbar button { border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #334155; padding: 7px 11px; text-decoration: none; font-weight: 700; cursor: pointer; }
        .page { max-width: 210mm; margin: 0 auto; padding: 0 8px; }
        .header { display: flex; justify-content: space-between; gap: 24px; padding-bottom: 14px; border-bottom: 3px solid #047857; }
        .brand { color: #047857; font-size: 18px; font-weight: 800; }
        h1 { margin: 4px 0 0; font-size: 20px; letter-spacing: 0; }
        .document-meta { min-width: 210px; text-align: right; }
        .document-meta strong { display: block; font-size: 14px; }
        .meta-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 9px 22px; margin: 18px 0; }
        .meta { padding-bottom: 7px; border-bottom: 1px solid #e2e8f0; }
        .meta span { display: block; color: #64748b; font-size: 8px; text-transform: uppercase; }
        .meta strong { display: block; margin-top: 3px; }
        .summary { margin-top: 20px; border: 1px solid #a7f3d0; background: #ecfdf5; padding: 16px; }
        .summary h2 { margin: 0 0 12px; color: #065f46; font-size: 13px; }
        .row { display: flex; justify-content: space-between; gap: 24px; padding: 6px 0; border-bottom: 1px solid #d1fae5; }
        .row.total { margin-top: 5px; border: 0; color: #065f46; font-size: 16px; font-weight: 800; }
        .notes { margin-top: 18px; padding: 12px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 70px; margin-top: 42px; text-align: center; }
        .signature-line { margin-top: 55px; border-top: 1px solid #64748b; padding-top: 5px; }
        .footer { margin-top: 28px; padding-top: 9px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 8px; display: flex; justify-content: space-between; }
        @media print { .toolbar { display: none; } .page { max-width: none; padding: 0; } .footer { position: fixed; bottom: -12mm; left: 0; right: 0; } }
        @media (max-width: 620px) { .meta-grid { grid-template-columns: 1fr; } .document-meta { min-width: 0; } }
    </style>
</head>
<body>
    <div class="toolbar"><a href="<?php echo e(route('supplier-payments.export.detail', [$payment, 'excel'])); ?>">Excel</a><a href="<?php echo e(route('supplier-payments.export.detail', [$payment, 'pdf'])); ?>">PDF</a><button type="button" onclick="window.print()">Cetak</button></div>
    <main class="page">
        <header class="header"><div><div class="brand"><?php echo e(config('app.name', 'Apotek Klinik')); ?></div><h1>BUKTI PEMBAYARAN SUPPLIER</h1><p>Dokumen settlement Invoice Supplier</p></div><div class="document-meta"><strong><?php echo e($payment->payment_number); ?></strong><span>Versi Dokumen <?php echo e($registry->version); ?></span><br><span>Dicetak <?php echo e(now()->format('d/m/Y H:i')); ?></span></div></header>
        <section class="meta-grid">
            <div class="meta"><span>Supplier</span><strong><?php echo e($payment->supplier?->code); ?> - <?php echo e($payment->supplier?->name); ?></strong></div>
            <div class="meta"><span>Invoice Supplier</span><strong><?php echo e($payment->supplierInvoice?->invoice_number ?? '-'); ?></strong></div>
            <div class="meta"><span>Purchase Order</span><strong><?php echo e($payment->supplierInvoice?->purchaseOrder?->purchase_number ?? '-'); ?></strong></div>
            <div class="meta"><span>Goods Receiving</span><strong><?php echo e($payment->supplierInvoice?->goodsReceipt?->receipt_number ?? '-'); ?></strong></div>
            <div class="meta"><span>Tanggal Pembayaran</span><strong><?php echo e(date_id($payment->payment_date)); ?></strong></div>
            <div class="meta"><span>Metode Pembayaran</span><strong><?php echo e($service->paymentMethodLabel($payment->payment_method)); ?></strong></div>
            <div class="meta"><span>Nomor Referensi</span><strong><?php echo e($payment->reference_number ?: '-'); ?></strong></div>
            <div class="meta"><span>Status</span><strong><?php echo e($payment->status->label()); ?></strong></div>
        </section>
        <section class="summary"><h2>RINGKASAN SETTLEMENT</h2><div class="row"><span>Total Invoice</span><strong><?php echo e(currency($payment->invoice_total)); ?></strong></div><div class="row"><span>Credit Note</span><strong><?php echo e(currency($payment->credit_note_amount)); ?></strong></div><div class="row"><span>Outstanding Sebelum</span><strong><?php echo e(currency($payment->outstanding_before)); ?></strong></div><div class="row total"><span>Nominal Pembayaran</span><strong><?php echo e(currency($payment->amount)); ?></strong></div><div class="row"><span>Outstanding Sesudah</span><strong><?php echo e(currency($payment->outstanding_after)); ?></strong></div></section>
        <section class="notes"><strong>Catatan</strong><p><?php echo e($payment->notes ?: '-'); ?></p><small>Settlement keuangan dicatat melalui Supplier Debt dan Financial Recording existing.</small></section>
        <section class="signatures"><div><strong>Dibuat oleh</strong><div class="signature-line"><?php echo e($payment->creator?->name ?? '-'); ?></div></div><div><strong>Diverifikasi / Settlement oleh</strong><div class="signature-line"><?php echo e($payment->settler?->name ?? $payment->verifier?->name ?? '-'); ?></div></div></section>
        <footer class="footer"><span><?php echo e($payment->payment_number); ?> | Document Registry #<?php echo e($registry->id); ?></span><span>Pembayaran Supplier BA-PI-002</span></footer>
    </main>
    <?php if($autoPrint): ?><script>window.addEventListener('load', function () { window.print(); });</script><?php endif; ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-payments/print.blade.php ENDPATH**/ ?>