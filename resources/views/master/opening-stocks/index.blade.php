@extends('layouts.app')

@section('breadcrumb', 'Persediaan / Saldo Awal Stok')
@section('page-title', 'Saldo Awal Stok')

@section('content')
    <script>
        window.OpeningStockModule = {
            datatableUrl: @json(route('opening-stocks.datatable')),
            storeUrl: @json(route('opening-stocks.store')),
            today: @json(now()->toDateString()),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Saldo Awal Stok</h2>
                <p class="mt-1 text-sm text-slate-500">Input saldo awal, migrasi sistem, atau stok awal tanpa membuat pembelian dan tanpa mengubah harga beli terakhir.</p>
            </div>

            @can('permission', 'stocks.edit')
                <button type="button" data-opening-stock-create class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Tambah Saldo Awal Stok
                </button>
            @endcan
        </div>

        <div class="rounded border border-slate-200 bg-white shadow-sm">
            <div class="grid gap-3 border-b border-slate-200 p-4 md:grid-cols-4">
                <div>
                    <label for="opening-stock-branch-filter" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                    <select id="opening-stock-branch-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="opening-stock-medicine-filter" class="mb-1 block text-sm font-medium text-slate-700">Produk</label>
                    <select id="opening-stock-medicine-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}">{{ $medicine->barcode ?: '-' }} - {{ $medicine->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="opening-stock-source-filter" class="mb-1 block text-sm font-medium text-slate-700">Sumber</label>
                    <select id="opening-stock-source-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($sources as $source)
                            <option value="{{ $source->value }}">{{ $source->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto p-4">
                <table id="opening-stocks-table" class="w-full min-w-[1320px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Nomor</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Gudang</th>
                            <th class="px-3 py-3">Barcode</th>
                            <th class="px-3 py-3">Produk</th>
                            <th class="px-3 py-3">Batch</th>
                            <th class="px-3 py-3">Expired</th>
                            <th class="px-3 py-3">Qty</th>
                            <th class="px-3 py-3">Satuan</th>
                            <th class="px-3 py-3">Biaya</th>
                            <th class="px-3 py-3">Nilai</th>
                            <th class="px-3 py-3">Sumber</th>
                            <th class="px-3 py-3">User</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-opening-stock-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">Tambah Saldo Awal Stok</h3>
                <button type="button" data-opening-stock-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('opening-stocks.store') }}" data-opening-stock-form class="space-y-5 p-5">
                @csrf

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="opening-number" class="mb-1 block text-sm font-medium text-slate-700">Nomor</label>
                        <input id="opening-number" name="opening_number" type="text" placeholder="Otomatis jika kosong" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="opening_number"></p>
                    </div>

                    <div>
                        <label for="opening-date" class="mb-1 block text-sm font-medium text-slate-700">Tanggal</label>
                        <input id="opening-date" name="opening_date" type="date" value="{{ now()->toDateString() }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="opening_date"></p>
                    </div>

                    <div>
                        <label for="opening-source" class="mb-1 block text-sm font-medium text-slate-700">Sumber</label>
                        <select id="opening-source" name="source" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            @foreach ($sources as $source)
                                <option value="{{ $source->value }}">{{ $source->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="source"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="opening-branch" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                        <select id="opening-branch" name="branch_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="opening-warehouse" class="mb-1 block text-sm font-medium text-slate-700">Gudang</label>
                        <select id="opening-warehouse" name="warehouse_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Tanpa gudang spesifik</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" data-branch-id="{{ $warehouse->branch_id }}">{{ $warehouse->code }} - {{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="warehouse_id"></p>
                    </div>

                    <div>
                        <label for="opening-medicine" class="mb-1 block text-sm font-medium text-slate-700">Produk</label>
                        <select id="opening-medicine" name="medicine_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Pilih produk</option>
                            @foreach ($medicines as $medicine)
                                <option value="{{ $medicine->id }}"
                                    data-unit-id="{{ $medicine->medicine_unit_id }}"
                                    data-uses-batch="{{ $medicine->uses_batch ? 1 : 0 }}"
                                    data-uses-expiry="{{ $medicine->uses_expiry ? 1 : 0 }}">
                                    {{ $medicine->barcode ?: '-' }} - {{ $medicine->name }}
                                </option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="medicine_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-5">
                    <div data-inventory-batch-field>
                        <label for="opening-batch" class="mb-1 block text-sm font-medium text-slate-700">Batch</label>
                        <input id="opening-batch" name="batch_number" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="batch_number"></p>
                    </div>

                    <div data-inventory-expiry-field>
                        <label for="opening-expired" class="mb-1 block text-sm font-medium text-slate-700">Expired</label>
                        <input id="opening-expired" name="expired_at" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="expired_at"></p>
                    </div>

                    <div>
                        <label for="opening-quantity" class="mb-1 block text-sm font-medium text-slate-700">Qty</label>
                        <input id="opening-quantity" name="quantity" type="number" min="0.01" step="0.01" data-numeric-input data-numeric-decimals="2" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="quantity"></p>
                    </div>

                    <div>
                        <label for="opening-unit" class="mb-1 block text-sm font-medium text-slate-700">Satuan</label>
                        <select id="opening-unit" name="unit_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Unit dasar produk</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->code }} - {{ $unit->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="unit_id"></p>
                    </div>

                    <div>
                        <label for="opening-cost" class="mb-1 block text-sm font-medium text-slate-700">Biaya Akuisisi</label>
                        <input id="opening-cost" name="acquisition_cost" type="number" min="0" step="0.01" value="0" data-numeric-input class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="acquisition_cost"></p>
                    </div>
                </div>

                <div>
                    <label for="opening-notes" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                    <textarea id="opening-notes" name="notes" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </div>

                <div class="rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                    Opening stock hanya menambah saldo inventory dan stock card. Sistem tidak membuat pembelian, tidak membuat histori harga beli, dan tidak mengubah Harga Beli Terakhir.
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-opening-stock-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    @php($openingStockScript = 'js/modules/opening-stock.js')
    <script src="{{ asset($openingStockScript) }}?v={{ filemtime(public_path($openingStockScript)) }}"></script>
@endsection
