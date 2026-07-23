@extends('layouts.app')

@section('breadcrumb', 'Pembelian / Dashboard Pengadaan')
@section('page-title', 'Dashboard Pengadaan')

@section('content')
    <script>
        window.ProcurementDashboardModule = {
            summaryUrl: @json(route('procurement-dashboard.summary')),
            exportExcelUrl: @json(route('procurement-dashboard.export', 'excel')),
            exportPdfUrl: @json(route('procurement-dashboard.export', 'pdf')),
            previewUrl: @json(route('procurement-dashboard.preview')),
            printUrl: @json(route('procurement-dashboard.print')),
            defaults: {
                branchId: @json($defaultBranchId),
                from: @json($from),
                to: @json($to),
                period: 'daily',
            },
        };
    </script>

    @php
        $quickAccess = collect([
            ['label' => 'Permintaan Pembelian', 'route' => 'purchase-requests.index', 'permission' => 'purchase-requests.view', 'icon' => 'file-text', 'tone' => 'blue'],
            ['label' => 'Pesanan Pembelian', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart', 'tone' => 'indigo'],
            ['label' => 'Penerimaan Barang', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'package', 'tone' => 'emerald'],
            ['label' => 'Faktur Supplier', 'route' => 'supplier-invoices.index', 'permission' => 'supplier-invoices.view', 'icon' => 'receipt', 'tone' => 'cyan'],
            ['label' => 'Pembayaran Supplier', 'route' => 'supplier-payments.index', 'permission' => 'supplier-payments.view', 'icon' => 'cash', 'tone' => 'teal'],
            ['label' => 'Retur Supplier', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat', 'tone' => 'amber'],
            ['label' => 'Nota Kredit', 'route' => 'credit-notes.index', 'permission' => 'credit-notes.view', 'icon' => 'file-text', 'tone' => 'violet'],
            ['label' => 'Rekonsiliasi', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'activity', 'tone' => 'slate'],
        ])->filter(fn (array $item): bool => auth()->user()?->hasPermission($item['permission']) && Route::has($item['route']));
    @endphp

    <div class="space-y-5" data-procurement-dashboard>
        <section class="rounded-lg border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-col gap-4 border-b border-slate-200 p-5 xl:flex-row xl:items-center xl:justify-between">
                <div class="min-w-0">
                    <div class="flex items-center gap-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-slate-950 text-white">
                            <x-ui.icon name="analytics" class="size-5" />
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs font-bold uppercase text-emerald-700">Pusat Kendali Pengadaan Enterprise</p>
                            <h2 class="mt-1 text-lg font-bold text-slate-950">Dashboard Eksekutif</h2>
                        </div>
                    </div>
                    <p class="mt-3 max-w-3xl text-sm leading-6 text-slate-600">Pemantauan hanya baca dari Permintaan Pembelian sampai Nota Kredit berdasarkan transaksi yang ada.</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" data-proc-refresh title="Muat ulang data" class="inline-flex size-10 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                        <x-ui.icon name="repeat" class="size-4" />
                    </button>
                    <a data-proc-preview target="_blank" title="Pratinjau dashboard" class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        <x-ui.icon name="search" class="size-4" /> Pratinjau
                    </a>
                    @if (auth()->user()?->hasPermission('reports.export'))
                        <a data-proc-export-excel title="Ekspor Excel" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100">
                            <x-ui.icon name="file-text" class="size-4" /> Excel
                        </a>
                        <a data-proc-export-pdf title="Ekspor PDF" class="inline-flex items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-100">
                            <x-ui.icon name="file-text" class="size-4" /> PDF
                        </a>
                        <a data-proc-print target="_blank" title="Cetak dashboard" class="inline-flex items-center gap-2 rounded-lg bg-slate-950 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                            <x-ui.icon name="receipt" class="size-4" /> Cetak
                        </a>
                    @endif
                </div>
            </div>

            <div class="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-[minmax(180px,1fr)_160px_160px_auto]">
                <label class="block min-w-0">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Cabang</span>
                    <select data-proc-branch class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800">
                        @if ($defaultBranchId === null)
                            <option value="">Semua Cabang</option>
                        @endif
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((int) $defaultBranchId === (int) $branch->id)>{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Dari Tanggal</span>
                    <input data-proc-from type="date" value="{{ $from }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800">
                </label>
                <label class="block">
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Sampai Tanggal</span>
                    <input data-proc-to type="date" value="{{ $to }}" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-800">
                </label>
                <div>
                    <span class="mb-1 block text-xs font-semibold text-slate-600">Interval Tren</span>
                    <div class="grid grid-cols-4 overflow-hidden rounded-lg border border-slate-300" role="group" aria-label="Interval tren">
                        @foreach ([['daily', 'Hari'], ['weekly', 'Minggu'], ['monthly', 'Bulan'], ['yearly', 'Tahun']] as [$value, $label])
                            <button type="button" data-proc-period="{{ $value }}" class="min-w-0 border-r border-slate-300 px-2 py-2 text-xs font-semibold text-slate-600 last:border-r-0 {{ $value === 'daily' ? 'bg-slate-950 text-white' : 'bg-white hover:bg-slate-50' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <div data-proc-error class="hidden rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm font-semibold text-rose-700"></div>
        <div data-proc-loading class="flex items-center justify-center rounded-lg border border-slate-200 bg-white py-16 text-sm font-semibold text-slate-500 shadow-sm">
            <span class="mr-3 size-5 animate-spin rounded-full border-2 border-slate-200 border-t-emerald-600"></span>
            Menyiapkan ringkasan pengadaan...
        </div>

        <div data-proc-content class="hidden space-y-5">
            <section aria-labelledby="proc-executive-title">
                <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div><p class="text-xs font-bold uppercase text-emerald-700">Ringkasan Eksekutif</p><h2 id="proc-executive-title" class="mt-1 text-base font-bold text-slate-950">Kondisi Pengadaan</h2></div>
                    <p data-proc-meta class="text-xs font-medium text-slate-500"></p>
                </div>
                <div data-proc-executive class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6"></div>
            </section>

            <div class="grid gap-5 xl:grid-cols-2">
                <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-3"><p class="text-xs font-bold uppercase text-blue-700">Hari Ini</p><h2 class="mt-1 text-base font-bold text-slate-950">Aktivitas Dokumen</h2></div>
                    <div data-proc-today class="grid grid-cols-2 gap-2 sm:grid-cols-4"></div>
                </section>
                <section class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="mb-3"><p class="text-xs font-bold uppercase text-indigo-700">Bulan Ini</p><h2 class="mt-1 text-base font-bold text-slate-950">Nilai Pengadaan</h2></div>
                    <div data-proc-month class="grid grid-cols-2 gap-2 sm:grid-cols-3"></div>
                </section>
            </div>

            <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="proc-pipeline-title">
                <div class="mb-4"><p class="text-xs font-bold uppercase text-slate-600">Alur Pengadaan</p><h2 id="proc-pipeline-title" class="mt-1 text-base font-bold text-slate-950">Progres Dokumen Periode Aktif</h2></div>
                <div data-proc-pipeline class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 2xl:grid-cols-7"></div>
            </section>

            <section aria-labelledby="proc-health-title">
                <div class="mb-3"><p class="text-xs font-bold uppercase text-slate-600">Kesehatan Operasional</p><h2 id="proc-health-title" class="mt-1 text-base font-bold text-slate-950">Status Setiap Tahap</h2></div>
                <div data-proc-modules class="grid gap-3 md:grid-cols-2 xl:grid-cols-4"></div>
            </section>

            <div class="grid gap-5 2xl:grid-cols-[minmax(0,1.55fr)_minmax(360px,0.85fr)]">
                <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between"><div><p class="text-xs font-bold uppercase text-blue-700">Tren</p><h2 class="mt-1 text-base font-bold text-slate-950">Arus Dokumen Pengadaan</h2></div><p class="text-xs text-slate-500">Jumlah dokumen berdasarkan interval aktif</p></div>
                    <div class="mt-4 h-[330px] min-h-[330px] w-full"><canvas data-proc-trend></canvas></div>
                </section>
                <div class="space-y-5">
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-rose-700">Belum Selesai</p><h2 class="mt-1 text-base font-bold text-slate-950">Tagihan dan Nota Kredit</h2><div data-proc-outstanding class="mt-4 grid gap-2 sm:grid-cols-2 2xl:grid-cols-1"></div></section>
                    <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-emerald-700">Kesehatan Pembayaran</p><h2 class="mt-1 text-base font-bold text-slate-950">Status Pembayaran</h2><div data-proc-payment-health class="mt-4 grid grid-cols-2 gap-2"></div></section>
                </div>
            </div>

            <div class="grid gap-5 xl:grid-cols-[minmax(0,1.35fr)_minmax(340px,0.65fr)]">
                <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><p class="text-xs font-bold uppercase text-indigo-700">Kinerja Supplier</p><h2 class="mt-1 text-base font-bold text-slate-950">Supplier Teratas</h2></div>
                    <div class="overflow-x-auto"><table class="min-w-[760px] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-3">Supplier</th><th class="px-3 py-3 text-right">Pembelian</th><th class="px-3 py-3 text-right">Waktu Tunggu</th><th class="px-3 py-3 text-right">Tepat Waktu</th><th class="px-3 py-3 text-right">Retur</th><th class="px-3 py-3 text-right">Penilaian</th></tr></thead><tbody data-proc-suppliers class="divide-y divide-slate-100"></tbody></table></div>
                </section>
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-amber-700">Umur Faktur</p><h2 class="mt-1 text-base font-bold text-slate-950">Umur Tagihan Belum Lunas</h2><div data-proc-aging class="mt-4 space-y-4"></div></section>
            </div>

            <section aria-labelledby="proc-product-title">
                <div class="mb-3"><p class="text-xs font-bold uppercase text-cyan-700">Informasi Produk</p><h2 id="proc-product-title" class="mt-1 text-base font-bold text-slate-950">Produk Teratas</h2></div>
                <div class="grid gap-3 xl:grid-cols-3">
                    <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"><h3 class="text-sm font-bold text-slate-950">Paling Banyak Dibeli</h3><div data-proc-products-purchased class="mt-3 divide-y divide-slate-100"></div></article>
                    <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"><h3 class="text-sm font-bold text-slate-950">Paling Sering Diretur</h3><div data-proc-products-returned class="mt-3 divide-y divide-slate-100"></div></article>
                    <article class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm"><h3 class="text-sm font-bold text-slate-950">Paling Sering Habis</h3><div data-proc-products-stockouts class="mt-3 divide-y divide-slate-100"></div></article>
                </div>
            </section>

            <div class="grid gap-5 xl:grid-cols-[minmax(0,1.15fr)_minmax(360px,0.85fr)]">
                <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-5 shadow-sm">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between"><div><p class="text-xs font-bold uppercase text-amber-700">Stok Rendah</p><h2 class="mt-1 text-base font-bold text-slate-950">Kondisi Stok Pengadaan</h2></div><div data-proc-stock-summary class="flex flex-wrap gap-2"></div></div>
                    <div class="mt-4 overflow-x-auto"><table class="min-w-[620px] w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-3 py-3">Produk</th><th class="px-3 py-3 text-right">Stok</th><th class="px-3 py-3 text-right">Minimum</th><th class="px-3 py-3 text-right">Maksimum</th><th class="px-3 py-3">Status</th></tr></thead><tbody data-proc-stock-items class="divide-y divide-slate-100"></tbody></table></div>
                </section>
                <section class="min-w-0 rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-slate-600">Akses Cepat</p><h2 class="mt-1 text-base font-bold text-slate-950">Modul Pengadaan</h2><div class="mt-4 grid grid-cols-2 gap-2">
                    @foreach ($quickAccess as $item)
                        <a href="{{ route($item['route']) }}" class="flex min-h-20 items-center gap-3 rounded-lg border border-slate-200 p-3 text-sm font-semibold text-slate-700 transition hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700"><span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-slate-100"><x-ui.icon :name="$item['icon']" class="size-4" /></span><span class="min-w-0 leading-5">{{ $item['label'] }}</span></a>
                    @endforeach
                </div></section>
            </div>

            <div class="grid gap-5 xl:grid-cols-2">
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-blue-700">Informasi Cerdas</p><h2 class="mt-1 text-base font-bold text-slate-950">Informasi Manajerial</h2><div data-proc-insights class="mt-4 space-y-3"></div></section>
                <section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm"><p class="text-xs font-bold uppercase text-emerald-700">Rekomendasi Sistem</p><h2 class="mt-1 text-base font-bold text-slate-950">Prioritas Tindak Lanjut</h2><div data-proc-recommendations class="mt-4 space-y-3"></div></section>
            </div>
        </div>
    </div>

    @php($procurementDashboardScript = 'js/modules/procurement-dashboard.js')
    <script src="{{ asset($procurementDashboardScript) }}?v={{ filemtime(public_path($procurementDashboardScript)) }}"></script>
@endsection
