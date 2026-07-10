@extends('layouts.app')

@section('breadcrumb', 'Dashboard / Analitik')
@section('page-title', 'Analitik')

@section('content')
    <script>
        window.AnalyticsModule = {
            summaryUrl: @json(route('analytics.summary')),
            biExportExcelUrl: @json(route('import-export.export', ['business-intelligence', 'excel'])),
            biExportPdfUrl: @json(route('import-export.export', ['business-intelligence', 'pdf'])),
            dashboardExportExcelUrl: @json(route('import-export.export', ['dashboard', 'excel'])),
            dashboardExportPdfUrl: @json(route('import-export.export', ['dashboard', 'pdf'])),
            from: @json($from),
            to: @json($to),
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-[1fr_1fr_1fr_auto]">
                <div>
                    <label for="analytics-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="analytics-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="analytics-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                    <input id="analytics-from-filter" type="date" value="{{ $from }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="analytics-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                    <input id="analytics-to-filter" type="date" value="{{ $to }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                @can('permission', 'import-export.export')
                    <div class="flex flex-wrap items-end gap-2">
                        <a data-analytics-export-bi-excel href="{{ route('import-export.export', ['business-intelligence', 'excel']) }}" class="rounded border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">BI Excel</a>
                        <a data-analytics-export-bi-pdf href="{{ route('import-export.export', ['business-intelligence', 'pdf']) }}" class="rounded border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">BI PDF</a>
                        <a data-analytics-export-dashboard-excel href="{{ route('import-export.export', ['dashboard', 'excel']) }}" class="rounded border border-sky-200 px-3 py-2 text-sm font-semibold text-sky-700 hover:bg-sky-50">Dashboard Excel</a>
                        <a data-analytics-export-dashboard-pdf href="{{ route('import-export.export', ['dashboard', 'pdf']) }}" class="rounded border border-amber-200 px-3 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50">Dashboard PDF</a>
                    </div>
                @endcan
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3 xl:grid-cols-6">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Penjualan</p><p class="mt-2 text-2xl font-semibold" data-card-sales>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pendapatan</p><p class="mt-2 text-2xl font-semibold" data-card-revenue>{{ currency(0) }}</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pemeriksaan</p><p class="mt-2 text-2xl font-semibold" data-card-examinations>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pasien Baru</p><p class="mt-2 text-2xl font-semibold" data-card-patients>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Stok Menipis</p><p class="mt-2 text-2xl font-semibold" data-card-low-stock>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Expired</p><p class="mt-2 text-2xl font-semibold" data-card-expired>0</p></section>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Penjualan</h2><canvas data-chart-sales height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pendapatan</h2><canvas data-chart-revenue height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pemeriksaan</h2><canvas data-chart-examinations height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pasien</h2><canvas data-chart-patients height="120"></canvas></section>
        </div>

        <section class="rounded border border-emerald-100 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-gray-900">Rule-Based Business Insight</h2>
                <span class="rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">Suggestion Only</span>
            </div>
            <div data-analytics-recommendations class="grid gap-3 md:grid-cols-2 xl:grid-cols-4"></div>
        </section>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Produk Terlaris</h2>
                <div data-table-top-medicines class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Dokter Terbanyak</h2>
                <div data-table-top-doctors class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Stok Menipis</h2>
                <div data-table-low-stocks class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Produk Expired</h2>
                <div data-table-expired-stocks class="space-y-2 text-sm"></div>
            </section>
        </div>
    </section>

    <script src="{{ asset('js/modules/analytics.js') }}"></script>
@endsection
