<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $purchaseRequest->request_number }} - Permintaan Pembelian</title>
    <style>
        @page { size: A4 portrait; margin: 15mm 13mm 18mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #172033; font-family: Arial, sans-serif; font-size: 11px; line-height: 1.45; }
        .toolbar { display: flex; justify-content: flex-end; gap: 8px; margin: 0 auto 16px; max-width: 210mm; padding: 12px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; }
        .toolbar a, .toolbar button { border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #334155; padding: 7px 11px; text-decoration: none; font-weight: 700; cursor: pointer; }
        .page { max-width: 210mm; margin: 0 auto; padding: 0 8px; }
        .header { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; padding-bottom: 14px; border-bottom: 3px solid #047857; }
        .brand { color: #065f46; font-size: 18px; font-weight: 800; }
        h1 { margin: 5px 0 0; font-size: 20px; letter-spacing: 0; }
        .document-meta { min-width: 210px; text-align: right; }
        .document-meta strong { display: block; font-size: 14px; }
        .meta-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px 18px; margin: 18px 0; }
        .meta { padding-bottom: 7px; border-bottom: 1px solid #e2e8f0; }
        .meta span { display: block; color: #64748b; font-size: 9px; text-transform: uppercase; }
        .meta strong { display: block; margin-top: 3px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #065f46; color: #fff; padding: 8px 7px; text-align: left; font-size: 9px; text-transform: uppercase; }
        td { padding: 8px 7px; border: 1px solid #dbe3ea; vertical-align: top; }
        td.number { text-align: right; white-space: nowrap; }
        .summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 14px; }
        .summary div { border: 1px solid #a7f3d0; background: #ecfdf5; padding: 10px; }
        .summary span { display: block; color: #047857; font-size: 9px; text-transform: uppercase; }
        .summary strong { display: block; margin-top: 3px; font-size: 14px; }
        .notes { margin-top: 14px; padding: 10px; border: 1px solid #e2e8f0; background: #f8fafc; }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 28px; margin-top: 34px; text-align: center; }
        .signature-line { margin-top: 48px; border-top: 1px solid #64748b; padding-top: 5px; }
        .footer { margin-top: 28px; padding-top: 10px; border-top: 1px solid #e2e8f0; color: #64748b; font-size: 9px; display: flex; justify-content: space-between; }
        @media print {
            .toolbar { display: none; }
            .page { max-width: none; padding: 0; }
            thead { display: table-header-group; }
            tr { page-break-inside: avoid; }
            .footer { position: fixed; bottom: -12mm; left: 0; right: 0; }
        }
        @media (max-width: 720px) {
            .meta-grid, .summary, .signatures { grid-template-columns: 1fr; }
            .document-meta { min-width: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('purchase-requests.export.detail', [$purchaseRequest, 'excel']) }}">Excel</a>
        <a href="{{ route('purchase-requests.export.detail', [$purchaseRequest, 'pdf']) }}">PDF</a>
        <button type="button" onclick="window.print()">Cetak</button>
    </div>
    <main class="page">
        <header class="header">
            <div>
                <div class="brand">{{ config('app.name', 'Apotek Klinik') }}</div>
                <h1>PERMINTAAN PEMBELIAN</h1>
                <p>Dokumen perencanaan kebutuhan produk</p>
            </div>
            <div class="document-meta">
                <strong>{{ $purchaseRequest->request_number }}</strong>
                <span>Versi Dokumen {{ $registry->version }}</span><br>
                <span>Dicetak {{ now()->format('d/m/Y H:i') }}</span>
            </div>
        </header>

        <section class="meta-grid">
            <div class="meta"><span>Tanggal Permintaan</span><strong>{{ date_id($purchaseRequest->request_date) }}</strong></div>
            <div class="meta"><span>Pemohon</span><strong>{{ $purchaseRequest->requester?->name ?? '-' }}</strong></div>
            <div class="meta"><span>Status</span><strong>{{ $purchaseRequest->status->label() }}</strong></div>
            <div class="meta"><span>Cabang</span><strong>{{ $purchaseRequest->branch?->code }} - {{ $purchaseRequest->branch?->name }}</strong></div>
            <div class="meta"><span>Gudang Tujuan</span><strong>{{ $purchaseRequest->warehouse?->code }} - {{ $purchaseRequest->warehouse?->name }}</strong></div>
            <div class="meta"><span>Prioritas</span><strong>{{ $purchaseRequest->priority->label() }}</strong></div>
            <div class="meta"><span>Estimasi Dibutuhkan</span><strong>{{ date_id($purchaseRequest->estimated_needed_date) }}</strong></div>
        </section>

        <table>
            <thead>
                <tr><th style="width: 34px">No.</th><th>Produk</th><th>Kategori</th><th style="width: 80px">Qty</th><th style="width: 75px">Satuan</th><th>Catatan</th></tr>
            </thead>
            <tbody>
                @foreach ($purchaseRequest->items as $index => $item)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td><strong>{{ $item->medicine?->name }}</strong><br><small>SKU: {{ $item->medicine?->code ?: '-' }} | Rak: {{ $item->medicine?->rack ?: '-' }}</small></td>
                        <td>{{ $item->medicine?->category?->name ?: '-' }}</td>
                        <td class="number">{{ number($item->requested_quantity, 2) }}</td>
                        <td>{{ $item->unit?->symbol ?: $item->medicine?->purchaseUnit?->symbol }}</td>
                        <td>{{ $item->notes ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <section class="summary">
            <div><span>Jumlah Produk</span><strong>{{ $purchaseRequest->product_count }}</strong></div>
            <div><span>Total Qty</span><strong>{{ number($purchaseRequest->total_quantity, 2) }}</strong></div>
            <div><span>Nilai Estimasi</span><strong>{{ currency($purchaseRequest->estimated_value) }}</strong></div>
        </section>

        <section class="notes"><strong>Catatan</strong><p>{{ $purchaseRequest->notes ?: '-' }}</p><small>Nilai estimasi memakai referensi harga beli terakhir dan bukan harga transaksi.</small></section>

        <section class="signatures">
            <div><span>Pemohon</span><div class="signature-line">{{ $purchaseRequest->requester?->name ?? '-' }}</div></div>
            <div><span>Mengetahui</span><div class="signature-line">{{ $purchaseRequest->submitter?->name ?? '-' }}</div></div>
            <div><span>Menyetujui</span><div class="signature-line">{{ $purchaseRequest->approver?->name ?? '-' }}</div></div>
        </section>

        <footer class="footer">
            <span>{{ $purchaseRequest->request_number }} | Document Registry #{{ $registry->id }}</span>
            <span>Halaman dicetak oleh browser</span>
        </footer>
    </main>
    @if ($autoPrint)
        <script>window.addEventListener('load', function () { window.print(); });</script>
    @endif
</body>
</html>
