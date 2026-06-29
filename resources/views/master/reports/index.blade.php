@extends('layouts.app')

@section('breadcrumb', 'Manajemen / Laporan')
@section('page-title', 'Laporan')

@section('content')
    <script>
        window.ReportModule = {
            summaryUrl: @json(route('reports.summary')),
            salesUrl: @json(route('reports.sales.datatable')),
            lowStocksUrl: @json(route('reports.stocks.low.datatable')),
            nearExpiryUrl: @json(route('reports.stocks.near-expiry.datatable')),
            salesExportUrl: @json(route('reports.sales.export')),
            dateFrom: @json($dateFrom),
            dateTo: @json($dateTo),
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-[1fr_1fr_1fr_auto]">
                <div>
                    <label for="report-date-from" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                    <input id="report-date-from" type="date" value="{{ $dateFrom }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-date-to" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                    <input id="report-date-to" type="date" value="{{ $dateTo }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="report-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end gap-2">
                    <button type="button" data-report-refresh class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Terapkan
                    </button>
                    @can('permission', 'reports.export')
                        <a href="{{ route('reports.sales.export') }}" data-report-export-sales class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            Export
                        </a>
                    @endcan
                </div>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Total Penjualan</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-sales-total>Rp 0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-sales-count>0 transaksi</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Pembelian Diterima</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-purchase-total>Rp 0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-purchase-count>0 transaksi</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Resep</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-prescription-count>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-prescription-status>0 pending / 0 verified</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Perhatian Stok</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-stock-alert>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-stock-detail>0 rendah / 0 dekat expired</p>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-900">Laporan Penjualan</h2>
            </div>
            <div class="overflow-x-auto">
                <table id="report-sales-table" class="w-full min-w-[1120px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Penjualan</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Kasir</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Total</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-base font-semibold text-gray-900">Stok Rendah</h2>
                <div class="overflow-x-auto">
                    <table id="report-low-stocks-table" class="w-full min-w-[820px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Obat</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Minimum</th>
                                <th class="px-3 py-3">Expired</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-base font-semibold text-gray-900">Dekat Expired</h2>
                <div class="overflow-x-auto">
                    <table id="report-near-expiry-table" class="w-full min-w-[760px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Obat</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Expired</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <script src="{{ asset('js/modules/report.js') }}"></script>
@endsection
