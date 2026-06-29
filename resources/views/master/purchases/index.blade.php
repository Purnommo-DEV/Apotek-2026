@extends('layouts.app')

@section('breadcrumb', 'Persediaan / Pembelian')
@section('page-title', 'Pembelian')

@section('content')
    <script>
        window.PurchaseModule = {
            datatableUrl: @json(route('purchases.datatable')),
            storeUrl: @json(route('purchases.store')),
            baseUrl: @json(url('purchases')),
            today: @json(now()->toDateString()),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Pembelian</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola draft pembelian, supplier, batch, expired date, diskon, pajak, dan penerimaan stok.</p>
            </div>

            @can('create', App\Models\PurchaseOrder::class)
                <button type="button" data-purchase-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Buat Draft
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="purchase-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="purchase-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="purchase-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                    <select id="purchase-supplier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->code }} - {{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="purchase-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="purchase-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="purchases-table" class="w-full min-w-[1360px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. PO</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Diterima</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-purchase-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-purchase-modal-title>Buat Draft Pembelian</h3>
                <button type="button" data-purchase-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('purchases.store') }}" data-purchase-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-purchase-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="purchase-number" class="mb-1 block text-sm font-medium text-gray-700">No. PO</label>
                        <input id="purchase-number" name="purchase_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_number"></p>
                    </div>

                    <div>
                        <label for="purchase-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input id="purchase-date" name="purchase_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_date"></p>
                    </div>

                    <div>
                        <label for="purchase-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="purchase-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="purchase-supplier-id" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                        <select id="purchase-supplier-id" name="supplier_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih supplier</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id }}">{{ $supplier->code }} - {{ $supplier->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="supplier_id"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Pembelian</p>
                        <button type="button" data-purchase-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Item
                        </button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-purchase-items class="space-y-3"></div>
                </div>

                <div>
                    <label for="purchase-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="purchase-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-purchase-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan Draft
                    </button>
                </div>
            </form>
        </div>
    </div>

    <template data-purchase-item-template>
        <div data-purchase-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <div class="grid gap-3 md:grid-cols-8">
                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Obat</label>
                    <select name="items[__INDEX__][medicine_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih obat</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}" data-price="{{ $medicine->purchase_price }}" data-tax="{{ $medicine->tax_percent }}">{{ $medicine->barcode ?: '-' }} - {{ $medicine->name }} - {{ $medicine->unit?->symbol }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.medicine_id"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Batch</label>
                    <input name="items[__INDEX__][batch_number]" type="text" class="w-full rounded border border-gray-300 px-2 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.batch_number"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Expired</label>
                    <input name="items[__INDEX__][expired_at]" type="date" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.expired_at"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][quantity]" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Harga</label>
                    <input name="items[__INDEX__][unit_price]" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.unit_price"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Diskon %</label>
                    <input name="items[__INDEX__][discount_percent]" type="number" min="0" max="100" step="0.01" value="0" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.discount_percent"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Pajak %</label>
                    <input name="items[__INDEX__][tax_percent]" type="number" min="0" max="100" step="0.01" value="0" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.tax_percent"></p>
                </div>
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-[1fr_auto]">
                <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                <button type="button" data-purchase-remove-item class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                    Hapus
                </button>
            </div>
        </div>
    </template>

    <div data-purchase-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Pembelian</h3>
                <button type="button" data-purchase-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. PO</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-branch>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Supplier</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-supplier>-</p></div>
                    <div><p class="text-sm text-gray-500">Subtotal</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-subtotal>-</p></div>
                    <div><p class="text-sm text-gray-500">Diskon</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-discount>-</p></div>
                    <div><p class="text-sm text-gray-500">Pajak</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-tax>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Total</p><p class="mt-1 text-sm font-semibold text-gray-900" data-purchase-detail-total>-</p></div>
                    <div><p class="text-sm text-gray-500">Dibuat Oleh</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-creator>-</p></div>
                    <div><p class="text-sm text-gray-500">Diterima Oleh</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-receiver>-</p></div>
                    <div><p class="text-sm text-gray-500">Diterima</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-received>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-notes>-</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Obat</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Diterima</th>
                                <th class="px-3 py-3">Harga</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">Pajak</th>
                                <th class="px-3 py-3">Total</th>
                            </tr>
                        </thead>
                        <tbody data-purchase-detail-items></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div data-purchase-receive-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-xl rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Receive Pembelian</h3>
                <button type="button" data-purchase-receive-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <form method="POST" data-purchase-receive-form class="space-y-5 p-5">
                @csrf
                <p class="text-sm text-gray-600" data-purchase-receive-summary>-</p>
                <div>
                    <label for="purchase-receive-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Receive</label>
                    <textarea id="purchase-receive-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-purchase-receive-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Memproses..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Receive</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/purchase.js') }}"></script>
@endsection
