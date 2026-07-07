@extends('layouts.app')

@section('breadcrumb', 'Stok / Transfer Gudang')
@section('page-title', 'Transfer Gudang')

@section('content')
    <script>
        window.WarehouseTransferModule = {
            datatableUrl: @json(route('warehouse-transfers.datatable')),
            storeUrl: @json(route('warehouse-transfers.store')),
            baseUrl: @json(url('warehouse-transfers')),
            now: @json(input_datetime(now())),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Transfer Gudang</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola permintaan transfer, approval, pengiriman, penerimaan, dan riwayat transfer antar gudang.</p>
            </div>

            @can('create', App\Models\WarehouseTransfer::class)
                <button type="button" data-transfer-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Buat Transfer
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="transfer-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="transfer-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="transfer-warehouse-filter" class="mb-1 block text-sm font-medium text-gray-700">Gudang</label>
                    <select id="transfer-warehouse-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->code }} - {{ $warehouse->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="warehouse-transfers-table" class="w-full min-w-[1240px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Transfer</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Sumber</th>
                            <th class="px-3 py-3">Tujuan</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Pemohon</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>

    <div data-transfer-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Buat Transfer Gudang</h3>
                <button type="button" data-transfer-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-transfer-form method="POST" action="{{ route('warehouse-transfers.store') }}" class="space-y-4 p-5">
                @csrf

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Transfer</label>
                        <input name="transfer_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="transfer_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Request</label>
                        <input name="requested_at" type="datetime-local" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="requested_at"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Gudang Sumber</label>
                        <select name="source_warehouse_id" id="transfer-source-warehouse" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih sumber</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}">{{ $warehouse->code }} - {{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="source_warehouse_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Gudang Tujuan</label>
                        <select name="destination_warehouse_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih tujuan</option>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}">{{ $warehouse->code }} - {{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="destination_warehouse_id"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Transfer</p>
                        <button type="button" data-transfer-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Item
                        </button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-transfer-items class="space-y-3"></div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-transfer-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <template data-transfer-item-template>
        <div data-transfer-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <div class="grid gap-3 md:grid-cols-5">
                <div class="md:col-span-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Stok Sumber</label>
                    <select name="items[__INDEX__][source_stock_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih stok</option>
                        @foreach ($stocks as $stock)
                            <option value="{{ $stock->id }}" data-warehouse="{{ $stock->warehouse_id }}">
                                {{ $stock->warehouse?->code }} - {{ $stock->medicine?->name }} - {{ $stock->batch_number }} - {{ date_id($stock->expired_at) }} - stok {{ number($stock->quantity, 2) }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.source_stock_id"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][requested_quantity]" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.requested_quantity"></p>
                </div>
                <div class="flex items-end">
                    <button type="button" data-transfer-remove-item class="w-full rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                        Hapus
                    </button>
                </div>
            </div>
            <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item" class="mt-3 w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
        </div>
    </template>

    <script src="{{ asset('js/modules/warehouse-transfer.js') }}"></script>
@endsection
