@extends('layouts.app')

@section('breadcrumb', 'Operasional / Retur')
@section('page-title', 'Retur')

@section('content')
    <script>
        window.ReturnModule = {
            datatableUrl: @json(route('returns.datatable')),
            storeUrl: @json(route('returns.store')),
            baseUrl: @json(url('returns')),
            today: @json($today),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Retur</h2>
                <p class="mt-1 text-sm text-gray-500">Retur penjualan, retur pembelian, approval, dan histori stok.</p>
            </div>
            @can('create', App\Models\ReturnOrder::class)
                <button type="button" data-return-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Buat Retur</button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="return-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                    <select id="return-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="return-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="return-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="return-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="return-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="returns-table" class="w-full min-w-[1280px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Retur</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Pihak</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Approval</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-return-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Buat Retur</h3>
                <button type="button" data-return-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <form data-return-form class="space-y-5 p-5">
                @csrf
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Retur</label>
                        <input name="return_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input name="return_date" type="date" value="{{ $today }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                        <select name="type" data-return-type class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($types as $type)
                                <option value="{{ $type->value }}">{{ $type->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="type"></p>
                    </div>
                    <div data-sale-reference>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Penjualan</label>
                        <select name="sale_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih penjualan</option>
                            @foreach ($sales as $sale)
                                <option value="{{ $sale->id }}">{{ $sale->sale_number }} - {{ $sale->patient?->name }} - {{ date_id($sale->sale_date) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_id"></p>
                    </div>
                    <div data-purchase-reference class="hidden">
                        <label class="mb-1 block text-sm font-medium text-gray-700">Pembelian</label>
                        <select name="purchase_order_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pembelian</option>
                            @foreach ($purchases as $purchase)
                                <option value="{{ $purchase->id }}">{{ $purchase->purchase_number }} - {{ $purchase->supplier?->name }} - {{ date_id($purchase->purchase_date) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_order_id"></p>
                    </div>
                    <div data-exchange-reference>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Invoice Exchange</label>
                        <select name="exchange_sale_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih penjualan pengganti</option>
                            @foreach ($exchangeSales as $sale)
                                <option value="{{ $sale->id }}">{{ $sale->sale_number }} - {{ $sale->patient?->name }} - {{ date_id($sale->sale_date) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="exchange_sale_id"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Retur</p>
                        <button type="button" data-return-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">Tambah Item</button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-return-items class="space-y-3"></div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-return-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <template data-return-item-template>
        <div data-return-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <div class="grid gap-3 md:grid-cols-[1fr_160px_1fr_auto]">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Item Penjualan</label>
                    <select name="items[__INDEX__][sale_item_id]" data-sale-item-select class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih item sale</option>
                        @foreach ($saleItems as $item)
                            <option
                                value="{{ $item['id'] }}"
                                data-reference="{{ $item['reference_id'] }}"
                                data-invoice="{{ $item['reference_number'] }}"
                                data-date="{{ $item['reference_date_label'] }}"
                                data-product="{{ $item['medicine_name'] }}"
                                data-quantity="{{ $item['quantity_label'] }}"
                                data-returned="{{ $item['returned_quantity_label'] }}"
                                data-max="{{ $item['max_return_quantity'] }}"
                                data-max-label="{{ $item['max_return_quantity_label'] }}"
                                data-unit="{{ $item['unit_symbol'] }}"
                                data-price="{{ $item['unit_price_label'] }}"
                                data-batch="{{ $item['batch_number'] ?: '-' }}"
                                data-expired="{{ $item['expired_at_label'] }}"
                            >{{ $item['reference_number'] }} - {{ $item['medicine_name'] }} - Maks {{ $item['max_return_quantity_label'] }} {{ $item['unit_symbol'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][quantity]" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Item Pembelian</label>
                    <select name="items[__INDEX__][purchase_order_item_id]" data-purchase-item-select class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih item purchase</option>
                        @foreach ($purchaseItems as $item)
                            <option
                                value="{{ $item['id'] }}"
                                data-reference="{{ $item['reference_id'] }}"
                                data-invoice="{{ $item['reference_number'] }}"
                                data-date="{{ $item['reference_date_label'] }}"
                                data-product="{{ $item['medicine_name'] }}"
                                data-quantity="{{ $item['quantity_label'] }}"
                                data-returned="{{ $item['returned_quantity_label'] }}"
                                data-max="{{ $item['max_return_quantity'] }}"
                                data-max-label="{{ $item['max_return_quantity_label'] }}"
                                data-unit="{{ $item['unit_symbol'] }}"
                                data-price="{{ $item['unit_price_label'] }}"
                                data-batch="{{ $item['batch_number'] ?: '-' }}"
                                data-expired="{{ $item['expired_at_label'] }}"
                            >{{ $item['reference_number'] }} - {{ $item['medicine_name'] }} - Maks {{ $item['max_return_quantity_label'] }} {{ $item['unit_symbol'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="button" data-return-remove-item class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>
                </div>
            </div>
            <div data-return-item-info class="mt-3 hidden rounded border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900">
                <div class="grid gap-2 md:grid-cols-4">
                    <div><span class="font-semibold">Invoice</span><br><span data-info-invoice>-</span></div>
                    <div><span class="font-semibold">Tanggal</span><br><span data-info-date>-</span></div>
                    <div><span class="font-semibold">Produk</span><br><span data-info-product>-</span></div>
                    <div><span class="font-semibold">Harga</span><br><span data-info-price>-</span></div>
                    <div><span class="font-semibold">Qty Transaksi</span><br><span data-info-quantity>-</span></div>
                    <div><span class="font-semibold">Sudah Retur</span><br><span data-info-returned>-</span></div>
                    <div><span class="font-semibold">Maks Retur</span><br><span data-info-max>-</span></div>
                    <div><span class="font-semibold">Batch / Expired</span><br><span data-info-batch>-</span></div>
                </div>
            </div>
            <textarea name="items[__INDEX__][reason]" rows="1" placeholder="Alasan item" class="mt-3 w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
        </div>
    </template>

    <script src="{{ asset('js/modules/return.js') }}"></script>
@endsection
