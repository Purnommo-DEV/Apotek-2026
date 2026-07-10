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
            registryUrl: @json(route('reports.registry.datatable')),
            universalExportBaseUrl: @json(url('import-export/export')),
            canUniversalExport: @json(auth()->user()?->hasPermission('import-export.export') ?? false),
            dateFrom: @json($dateFrom),
            dateTo: @json($dateTo),
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-[1fr_1fr_1fr_1fr_auto]">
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
                <div>
                    <label for="report-customer-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Customer Type</label>
                    <select id="report-customer-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($customerTypes as $type)
                            <option value="{{ $type->id }}">{{ $type->code }} - {{ $type->name }}</option>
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
                    @can('permission', 'import-export.export')
                        <a href="{{ route('import-export.export', ['reports', 'excel']) }}" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Registry Excel</a>
                        <a href="{{ route('import-export.export', ['reports', 'pdf']) }}" class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Registry PDF</a>
                    @endcan
                </div>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-4 xl:grid-cols-9">
                <div class="xl:col-span-2">
                    <label for="report-medicine-filter" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                    <select id="report-medicine-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}">{{ $medicine->code ?: ($medicine->barcode ?: '-') }} - {{ $medicine->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-product-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Jenis</label>
                    <select id="report-product-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($productTypes as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="report-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->code }} - {{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-brand-filter" class="mb-1 block text-sm font-medium text-gray-700">Brand</label>
                    <input id="report-brand-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-manufacturer-filter" class="mb-1 block text-sm font-medium text-gray-700">Produsen</label>
                    <select id="report-manufacturer-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($manufacturers as $manufacturer)
                            <option value="{{ $manufacturer->id }}">{{ $manufacturer->code }} - {{ $manufacturer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-unit-filter" class="mb-1 block text-sm font-medium text-gray-700">Unit</label>
                    <select id="report-unit-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->code }} - {{ $unit->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="report-batch-filter" class="mb-1 block text-sm font-medium text-gray-700">Batch</label>
                    <input id="report-batch-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-expired-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired s/d</label>
                    <input id="report-expired-to-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Total Penjualan</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-sales-total>{{ currency(0) }}</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-sales-count>0 transaksi</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Pembelian Diterima</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-purchase-total>{{ currency(0) }}</p>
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
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Approval Pending</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-approval-pending>0</p>
                <p class="mt-1 text-xs text-gray-500">Menunggu persetujuan</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Price Log</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-price-change>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-stock-minus>0 stock minus</p>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Report Registry</h2>
                    <p class="mt-1 text-sm text-slate-500">Metadata laporan, filter, permission, dan status export.</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-[180px_180px_auto]">
                    <select id="report-registry-category-filter" class="rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua Kategori</option>
                        @foreach ($reportCategories as $category)
                            <option value="{{ $category }}">{{ str($category)->replace('-', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <select id="report-registry-module-filter" class="rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua Modul</option>
                        @foreach ($reportModules as $module)
                            <option value="{{ $module }}">{{ str($module)->replace('-', ' ')->title() }}</option>
                        @endforeach
                    </select>
                    <button type="button" data-report-registry-refresh class="rounded border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Refresh</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="report-registry-table" class="w-full min-w-[1400px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-900 text-xs uppercase text-slate-100">
                            <th class="px-3 py-3">Report</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Modul</th>
                            <th class="px-3 py-3">Filter</th>
                            <th class="px-3 py-3">Export</th>
                            <th class="px-3 py-3">Permission</th>
                            <th class="px-3 py-3">Last Generated</th>
                            <th class="px-3 py-3">Generated By</th>
                            <th class="px-3 py-3">Last Exported</th>
                            <th class="px-3 py-3">Exported By</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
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
                            <th class="px-3 py-3">Customer Type</th>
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
                    <table id="report-low-stocks-table" class="w-full min-w-[1080px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Brand</th>
                                <th class="px-3 py-3">Produsen</th>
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
                    <table id="report-near-expiry-table" class="w-full min-w-[1020px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Brand</th>
                                <th class="px-3 py-3">Produsen</th>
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
