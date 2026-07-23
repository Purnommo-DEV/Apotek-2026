@extends('layouts.app')

@section('breadcrumb', 'Farmasi / Monitoring Kedaluwarsa')
@section('page-title', 'Monitoring Kedaluwarsa')

@section('content')
    <script>
        window.ExpiredProductModule = {
            summaryUrl: @json(route('expired-products.summary')),
            datatableUrl: @json(route('expired-products.datatable')),
            nearExpiredDays: @json($nearExpiredDays),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Monitoring Kedaluwarsa</h2>
                <p class="mt-1 text-sm text-gray-500">Ambang mendekati kedaluwarsa saat ini: <span class="font-semibold text-amber-700" data-ed-threshold>{{ $nearExpiredDays }}</span> hari.</p>
            </div>

            @can('permission', 'settings.view')
                <a href="{{ route('settings.index') }}" class="inline-flex items-center justify-center rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
                    System Setting
                </a>
            @endcan
        </div>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
            <div class="rounded border border-emerald-100 bg-gradient-to-br from-emerald-500 to-emerald-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-emerald-100">Normal</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-normal>0</p>
                <p class="mt-1 text-sm font-medium text-emerald-100">Batch aman</p>
            </div>

            <div class="rounded border border-amber-100 bg-gradient-to-br from-amber-400 to-amber-600 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-amber-50">Mendekati Kedaluwarsa</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-near>0</p>
                <p class="mt-1 text-sm font-medium text-amber-50">Perlu prioritas</p>
            </div>

            <div class="rounded border border-rose-100 bg-gradient-to-br from-rose-500 to-rose-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-rose-100">Expired</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-expired>0</p>
                <p class="mt-1 text-sm font-medium text-rose-100">Wajib ditindak</p>
            </div>

            <div class="rounded border border-sky-100 bg-gradient-to-br from-sky-500 to-blue-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-sky-100">Nilai Near ED</p>
                <p class="mt-3 text-xl font-extrabold" data-ed-summary-near-value>{{ currency(0) }}</p>
                <p class="mt-1 text-sm font-medium text-sky-100">Berdasarkan harga beli</p>
            </div>

            <div class="rounded border border-slate-200 bg-gradient-to-br from-slate-700 to-slate-950 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-200">Nilai Expired</p>
                <p class="mt-3 text-xl font-extrabold" data-ed-summary-expired-value>{{ currency(0) }}</p>
                <p class="mt-1 text-sm font-medium text-slate-300">Berdasarkan harga beli</p>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="grid gap-3 border-b border-gray-200 p-4 md:grid-cols-2 xl:grid-cols-6">
                <div>
                    <label for="ed-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                    <select id="ed-supplier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->code }} - {{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ed-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="ed-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">{{ $category->code }} - {{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ed-product-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Jenis Produk</label>
                    <select id="ed-product-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($productTypes as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ed-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status ED</label>
                    <select id="ed-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="normal">Normal</option>
                        <option value="near_expired">Mendekati Kedaluwarsa</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>

                <div>
                    <label for="ed-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="ed-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ed-warehouse-filter" class="mb-1 block text-sm font-medium text-gray-700">Lokasi</label>
                    <select id="ed-warehouse-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}" data-branch="{{ $warehouse->branch_id }}">
                                {{ $warehouse->branch?->code ?? '-' }} / {{ $warehouse->code }} - {{ $warehouse->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="ed-expired-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired Dari</label>
                    <input id="ed-expired-from-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div>
                    <label for="ed-expired-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired Sampai</label>
                    <input id="ed-expired-to-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="flex items-end">
                    <button type="button" data-ed-filter-reset class="w-full rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Reset
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto p-4">
                <table id="expired-products-table" class="w-full min-w-[1480px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-600">
                            <th class="px-3 py-3">Produk</th>
                            <th class="px-3 py-3">Jenis</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Batch</th>
                            <th class="px-3 py-3">Tanggal Kedaluwarsa</th>
                            <th class="px-3 py-3">Sisa Hari</th>
                            <th class="px-3 py-3">Qty</th>
                            <th class="px-3 py-3">Lokasi</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Retur ED</th>
                            <th class="px-3 py-3">Nilai</th>
                            <th class="px-3 py-3">Rekomendasi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <script src="{{ asset('js/modules/expired-product.js') }}"></script>
@endsection
