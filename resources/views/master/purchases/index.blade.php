@extends('layouts.app')

@section('breadcrumb', 'Persediaan / Pembelian')
@section('page-title', 'Pembelian')

@section('content')
    <script>
        window.PurchaseModule = {
            datatableUrl: @json(route('purchases.datatable')),
            storeUrl: @json(route('purchases.store')),
            taxPreviewUrl: @json(route('purchases.tax-preview')),
            baseUrl: @json(url('purchases')),
            supplierComparisonUrl: @json(route('purchases.products.supplier-comparison', ['medicine' => '__ID__'])),
            priceHistoryUrl: @json(route('purchases.products.price-history', ['medicine' => '__ID__'])),
            today: @json(now()->toDateString()),
            purchaseTax: @json($purchaseTaxConfig),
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
            <div class="mb-4 grid gap-3 md:grid-cols-3">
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
                <table id="purchases-table" class="w-full min-w-[1840px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. PO</th>
                            <th class="px-3 py-3">No. Faktur</th>
                            <th class="px-3 py-3">Tanggal PO</th>
                            <th class="px-3 py-3">Tanggal Faktur</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Pembayaran</th>
                            <th class="px-3 py-3">Status Bayar</th>
                            <th class="px-3 py-3">Dibayar</th>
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

                <section class="rounded border border-gray-200 bg-white p-4">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-gray-900">Informasi Pembelian</p>
                        <p class="mt-1 text-xs text-gray-500">Nomor internal, faktur supplier, tanggal dokumen, cabang, dan supplier.</p>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div>
                            <label for="purchase-number" class="mb-1 block text-sm font-medium text-gray-700">No. PO Internal</label>
                            <input id="purchase-number" name="purchase_number" type="text" placeholder="Kosongkan untuk nomor otomatis" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_number"></p>
                        </div>

                        <div>
                            <label for="purchase-invoice-number" class="mb-1 block text-sm font-medium text-gray-700">No. Faktur Supplier</label>
                            <input id="purchase-invoice-number" name="supplier_invoice_number" type="text" placeholder="INV-SUP-001" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="supplier_invoice_number"></p>
                        </div>

                        <div>
                            <label for="purchase-delivery-note" class="mb-1 block text-sm font-medium text-gray-700">Surat Jalan</label>
                            <input id="purchase-delivery-note" name="delivery_note_number" type="text" placeholder="SJ-001" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="delivery_note_number"></p>
                        </div>

                        <div>
                            <label for="purchase-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal PO</label>
                            <input id="purchase-date" name="purchase_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_date"></p>
                        </div>

                        <div>
                            <label for="purchase-invoice-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Faktur</label>
                            <input id="purchase-invoice-date" name="invoice_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="invoice_date"></p>
                        </div>

                        <div>
                            <label for="purchase-received-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Terima</label>
                            <input id="purchase-received-date" name="received_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="received_date"></p>
                        </div>

                        <div>
                            <label for="purchase-due-date" class="mb-1 block text-sm font-medium text-gray-700">Jatuh Tempo</label>
                            <input id="purchase-due-date" name="due_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="due_date"></p>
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
                                    <option value="{{ $supplier->id }}"
                                        data-pkp="{{ $supplier->is_pkp ? 1 : 0 }}"
                                        data-tax-mode="{{ $supplier->default_tax_mode ?: '' }}"
                                        data-tax-number="{{ $supplier->tax_number ?: '' }}">
                                        {{ $supplier->code }} - {{ $supplier->name }}
                                    </option>
                                @endforeach
                            </select>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="supplier_id"></p>
                        </div>

                        <div>
                            <label for="purchase-salesman" class="mb-1 block text-sm font-medium text-gray-700">Salesman</label>
                            <input id="purchase-salesman" name="salesman_name" type="text" placeholder="Nama salesman supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="salesman_name"></p>
                        </div>

                        <div>
                            <label for="purchase-payment-method" class="mb-1 block text-sm font-medium text-gray-700">Metode Pembayaran</label>
                            <select id="purchase-payment-method" name="payment_method" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                <option value="credit">Tempo</option>
                                <option value="cash">Tunai</option>
                                <option value="transfer">Transfer</option>
                                <option value="qris">QRIS</option>
                                <option value="debit_card">Kartu Debit</option>
                                <option value="credit_card">Kartu Kredit</option>
                                <option value="e_wallet">E-Wallet</option>
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Tempo belum mengubah kas/bank sampai pembayaran dilakukan.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_method"></p>
                        </div>

                        <div>
                            <label for="purchase-paid-amount" class="mb-1 block text-sm font-medium text-gray-700">Nominal Dibayar</label>
                            <input id="purchase-paid-amount" name="paid_amount" type="number" min="0" step="0.01" value="0" placeholder="0" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 text-xs text-gray-500">Isi 0 untuk pembelian tempo penuh.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="paid_amount"></p>
                        </div>

                        <div>
                            <label for="purchase-cash-amount" class="mb-1 flex items-center gap-1 text-sm font-medium text-gray-700">
                                Kas
                                <span title="Gunakan Kas untuk pembayaran tunai yang langsung mengurangi kas fisik cabang." class="inline-flex size-4 items-center justify-center rounded-full bg-gray-200 text-[10px] font-bold text-gray-600">i</span>
                            </label>
                            <input id="purchase-cash-amount" name="cash_amount" type="number" min="0" step="0.01" value="0" placeholder="Contoh: 500000" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 text-xs text-gray-500">Isi jika supplier dibayar tunai dari kas cabang. Jika Kas dan Bank diisi, Nominal Dibayar dihitung dari total keduanya.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="cash_amount"></p>
                        </div>

                        <div>
                            <label for="purchase-bank-amount" class="mb-1 flex items-center gap-1 text-sm font-medium text-gray-700">
                                Bank
                                <span title="Gunakan Bank untuk transfer, QRIS, kartu debit/kredit, atau e-wallet yang masuk ke rekening/kanal non tunai." class="inline-flex size-4 items-center justify-center rounded-full bg-gray-200 text-[10px] font-bold text-gray-600">i</span>
                            </label>
                            <input id="purchase-bank-amount" name="bank_amount" type="number" min="0" step="0.01" value="0" placeholder="Contoh: 750000" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 text-xs text-gray-500">Isi untuk pembayaran non tunai. Nomor transfer, QRIS, atau bukti bayar dicatat pada Referensi Pembayaran.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="bank_amount"></p>
                        </div>

                        <div>
                            <label for="purchase-admin-fee" class="mb-1 block text-sm font-medium text-gray-700">Biaya Admin</label>
                            <input id="purchase-admin-fee" name="admin_fee" type="number" min="0" step="0.01" value="0" placeholder="0" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="admin_fee"></p>
                        </div>

                        <div>
                            <label for="purchase-shipping-cost" class="mb-1 block text-sm font-medium text-gray-700">Ongkir</label>
                            <input id="purchase-shipping-cost" name="shipping_cost" type="number" min="0" step="0.01" value="0" placeholder="0" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="shipping_cost"></p>
                        </div>

                        <div class="md:col-span-2">
                            <label for="purchase-payment-reference" class="mb-1 block text-sm font-medium text-gray-700">Referensi Pembayaran</label>
                            <input id="purchase-payment-reference" name="payment_reference_number" type="text" placeholder="Nomor transfer, QRIS, atau bukti bayar" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_reference_number"></p>
                        </div>
                    </div>
                </section>

                <section class="rounded border border-blue-100 bg-blue-50 p-4 text-sm text-blue-950">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-blue-950">Informasi Supplier</p>
                        <p class="mt-1 text-xs text-blue-800">Status pajak supplier dipakai untuk menghitung pajak produk taxable.</p>
                    </div>

                    <div class="grid gap-3 md:grid-cols-3">
                        <div class="rounded border border-blue-100 bg-white/80 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Status Pajak</p>
                            <p class="mt-1 font-semibold" data-purchase-supplier-pkp>Pilih supplier</p>
                        </div>
                        <div class="rounded border border-blue-100 bg-white/80 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Tax Mode</p>
                            <p class="mt-1 font-semibold" data-purchase-supplier-tax-mode>Default System</p>
                        </div>
                        <div class="rounded border border-blue-100 bg-white/80 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">NPWP</p>
                            <p class="mt-1 font-semibold" data-purchase-supplier-npwp>-</p>
                        </div>
                    </div>
                </section>

                <section class="rounded border border-gray-200 bg-white p-4">
                    <div class="mb-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-gray-900">Daftar Produk</p>
                            <p class="mt-1 text-xs text-gray-500">Isi produk, unit, batch, expired, kuantitas, harga, dan diskon per item.</p>
                        </div>
                        <button type="button" data-purchase-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Item
                        </button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-purchase-items class="space-y-3"></div>
                </section>

                <section class="rounded border border-gray-200 bg-white p-4">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-gray-900">Ringkasan Transaksi</p>
                        <p class="mt-1 text-xs text-gray-500">Review subtotal, diskon, pajak, dan grand total sebelum menyimpan draft.</p>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
                        <div class="space-y-4">
                            <div>
                                <label for="purchase-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                                <textarea id="purchase-notes" name="notes" rows="3" placeholder="Catatan pembelian, termin khusus, atau instruksi penerimaan" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                            </div>

                            <div class="rounded border border-blue-100 bg-blue-50 p-4 text-sm text-blue-950">
                                <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div>
                                        <p class="font-semibold">Informasi Pajak</p>
                                        <p class="mt-1 text-blue-800" data-purchase-tax-description>System Setting menjadi default. Supplier dapat override tax mode bila punya aturan khusus.</p>
                                    </div>
                                    <span class="inline-flex w-fit rounded border border-blue-200 bg-white px-2.5 py-1 text-xs font-semibold text-blue-700" data-purchase-tax-type>
                                        PPN {{ number($purchaseTaxConfig['percent'], 2) }}%
                                    </span>
                                </div>
                                <div class="mt-3 rounded border border-blue-100 bg-white/80 p-3">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Total Pajak</p>
                                    <p class="mt-1 text-base font-semibold text-blue-950" data-purchase-summary-tax>{{ currency(0) }}</p>
                                </div>
                            </div>
                        </div>

                        <div class="rounded border border-gray-200 bg-gray-50 p-4 text-sm">
                            <div class="space-y-3">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Total Qty</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-qty>0</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Subtotal</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-subtotal>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Total Diskon</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-discount>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">DPP</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-dpp>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Biaya Admin</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-admin>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Ongkir</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-shipping>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Dibayar</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-paid>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Kas / Bank</p>
                                    <p class="font-semibold text-gray-900"><span data-purchase-summary-cash>{{ currency(0) }}</span> / <span data-purchase-summary-bank>{{ currency(0) }}</span></p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Sisa</p>
                                    <p class="font-semibold text-gray-900" data-purchase-summary-outstanding>{{ currency(0) }}</p>
                                </div>
                                <div class="flex items-center justify-between gap-3">
                                    <p class="text-gray-500">Status Bayar</p>
                                    <span class="rounded border border-amber-200 bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-700" data-purchase-summary-payment-status>Belum Bayar</span>
                                </div>
                                <div class="border-t border-gray-200 pt-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <p class="font-semibold text-gray-900">Grand Total</p>
                                        <p class="text-right text-lg font-bold text-gray-900" data-purchase-summary-total>{{ currency(0) }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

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
            <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-12">
                <div class="md:col-span-2 lg:col-span-3">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Produk</label>
                    <select name="items[__INDEX__][medicine_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih produk</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}"
                                data-price="{{ $medicine->last_purchase_price_for_purchase }}"
                                data-tax-class="{{ $medicine->tax_class?->value ?: 'taxable' }}"
                                data-unit="{{ $medicine->purchase_unit_id ?: $medicine->medicine_unit_id }}"
                                data-uses-batch="{{ $medicine->uses_batch ? 1 : 0 }}"
                                data-uses-expiry="{{ $medicine->uses_expiry ? 1 : 0 }}">
                                {{ $medicine->code ?: ($medicine->barcode ?: '-') }} - {{ $medicine->name }} - {{ $medicine->purchaseUnit?->symbol ?: $medicine->unit?->symbol }}
                            </option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.medicine_id"></p>
                </div>
                <div class="lg:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Unit</label>
                    <select name="items[__INDEX__][unit_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Default</option>
                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->code }} - {{ $unit->name }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.unit_id"></p>
                </div>
                <div class="lg:col-span-2" data-inventory-batch-field>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Batch</label>
                    <input name="items[__INDEX__][batch_number]" type="text" placeholder="BATCH-001" class="w-full rounded border border-gray-300 px-2 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.batch_number"></p>
                </div>
                <div class="lg:col-span-2" data-inventory-expiry-field>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Expired</label>
                    <input name="items[__INDEX__][expired_at]" type="date" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.expired_at"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][quantity]" type="number" min="0.01" step="0.01" placeholder="0" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Harga</label>
                    <input name="items[__INDEX__][unit_price]" type="number" min="0" step="0.01" placeholder="0" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.unit_price"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Diskon %</label>
                    <input name="items[__INDEX__][discount_percent]" type="number" min="0" max="100" step="0.01" value="0" placeholder="0" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.discount_percent"></p>
                </div>
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-[1fr_auto]">
                <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                <button type="button" data-purchase-remove-item class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                    Hapus
                </button>
            </div>
            <div class="mt-3 grid gap-2 rounded border border-gray-200 bg-white p-3 text-sm md:grid-cols-4">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Subtotal Item</p>
                    <p class="mt-1 font-semibold text-gray-900" data-purchase-line-subtotal>{{ currency(0) }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Pajak Item</p>
                    <p class="mt-1 font-semibold text-gray-900" data-purchase-line-tax>{{ currency(0) }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Total Item</p>
                    <p class="mt-1 font-semibold text-gray-900" data-purchase-line-total>{{ currency(0) }}</p>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Info Pajak</p>
                    <p class="mt-1 text-gray-700" data-purchase-line-tax-info>Non Tax</p>
                </div>
            </div>
            <div data-purchase-market-insight class="mt-3 hidden rounded border border-blue-100 bg-white p-3">
                <div class="grid gap-4 xl:grid-cols-2">
                    <div>
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <p class="text-xs font-bold uppercase tracking-wide text-blue-700">Supplier Comparison</p>
                            <span data-purchase-comparison-status class="text-xs text-gray-500">Pilih produk</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[620px] text-left text-xs">
                                <thead>
                                    <tr class="border-b border-gray-200 text-gray-500">
                                        <th class="px-2 py-2">Supplier</th>
                                        <th class="px-2 py-2">Terakhir</th>
                                        <th class="px-2 py-2">Rata-rata</th>
                                        <th class="px-2 py-2">Terendah</th>
                                        <th class="px-2 py-2">Lead</th>
                                        <th class="px-2 py-2">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody data-purchase-comparison-body>
                                    <tr><td colspan="6" class="px-2 py-3 text-gray-500">Pilih produk untuk melihat supplier.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <div>
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Price History</p>
                            <span data-purchase-history-status class="text-xs text-gray-500">Pilih produk</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[620px] text-left text-xs">
                                <thead>
                                    <tr class="border-b border-gray-200 text-gray-500">
                                        <th class="px-2 py-2">Tanggal</th>
                                        <th class="px-2 py-2">Supplier</th>
                                        <th class="px-2 py-2">Lama</th>
                                        <th class="px-2 py-2">Baru</th>
                                        <th class="px-2 py-2">Rekomendasi</th>
                                        <th class="px-2 py-2">PO</th>
                                    </tr>
                                </thead>
                                <tbody data-purchase-history-body>
                                    <tr><td colspan="6" class="px-2 py-3 text-gray-500">Pilih produk untuk melihat histori.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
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
                    <div><p class="text-sm text-gray-500">No. PO Internal</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">No. Faktur</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-invoice>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal PO</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal Faktur</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-invoice-date>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Surat Jalan</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-delivery-note>-</p></div>
                    <div><p class="text-sm text-gray-500">Jatuh Tempo</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-due-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Salesman</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-salesman>-</p></div>
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 font-semibold text-gray-900" data-purchase-detail-branch>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Supplier</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-supplier>-</p></div>
                    <div><p class="text-sm text-gray-500">Subtotal</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-subtotal>-</p></div>
                    <div><p class="text-sm text-gray-500">Diskon</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-discount>-</p></div>
                    <div><p class="text-sm text-gray-500">DPP</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-dpp>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Pajak</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-tax>-</p></div>
                    <div><p class="text-sm text-gray-500">Biaya Admin</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-admin>-</p></div>
                    <div><p class="text-sm text-gray-500">Ongkir</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-shipping>-</p></div>
                    <div><p class="text-sm text-gray-500">Total</p><p class="mt-1 text-sm font-semibold text-gray-900" data-purchase-detail-total>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Pembayaran</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-payment-method>-</p></div>
                    <div><p class="text-sm text-gray-500">Status Bayar</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-payment-status>-</p></div>
                    <div><p class="text-sm text-gray-500">Dibayar</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-paid>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Kas</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-cash>-</p></div>
                    <div><p class="text-sm text-gray-500">Bank</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-bank>-</p></div>
                    <div><p class="text-sm text-gray-500">Referensi Bayar</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-payment-reference>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal Terima</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-received-date>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Dibuat Oleh</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-creator>-</p></div>
                    <div><p class="text-sm text-gray-500">Diterima Oleh</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-receiver>-</p></div>
                    <div><p class="text-sm text-gray-500">Diterima</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-received>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-purchase-detail-notes>-</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Diterima</th>
                                <th class="px-3 py-3">Harga</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">DPP</th>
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
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Receive Pembelian</h3>
                <button type="button" data-purchase-receive-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <form method="POST" data-purchase-receive-form class="space-y-5 p-5">
                @csrf
                <section class="rounded border border-emerald-100 bg-emerald-50 p-4">
                    <div class="grid gap-4 md:grid-cols-4">
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Supplier</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-supplier>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Nomor Faktur</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-invoice>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Nomor Purchase</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-number>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Tanggal Faktur</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-invoice-date>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Tanggal Receive</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-date>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Status Pembayaran</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-payment-status>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Status Receive</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-status>-</p></div>
                        <div><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Grand Total</p><p class="mt-1 font-semibold text-gray-900" data-purchase-receive-total>-</p></div>
                    </div>
                    <p class="mt-3 rounded border border-emerald-100 bg-white px-3 py-2 text-xs font-semibold text-emerald-800" data-purchase-receive-payment-note>
                        Receive boleh dilakukan sebelum lunas agar stok fisik segera tercatat. Sisa pembayaran tetap dikontrol sebagai hutang supplier pada pencatatan keuangan.
                    </p>
                </section>

                <section class="grid gap-3 md:grid-cols-5">
                    <div class="rounded border border-gray-200 bg-gray-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Jenis Produk</p>
                        <p class="mt-1 text-lg font-bold text-gray-900" data-purchase-receive-item-count>0</p>
                    </div>
                    <div class="rounded border border-gray-200 bg-gray-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Qty Dipesan</p>
                        <p class="mt-1 text-lg font-bold text-gray-900" data-purchase-receive-ordered-qty>0</p>
                    </div>
                    <div class="rounded border border-gray-200 bg-gray-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Rencana Diterima</p>
                        <p class="mt-1 text-lg font-bold text-gray-900" data-purchase-receive-received-qty>0</p>
                    </div>
                    <div class="rounded border border-gray-200 bg-gray-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Selisih Qty</p>
                        <p class="mt-1 text-lg font-bold text-gray-900" data-purchase-receive-difference-qty>0</p>
                    </div>
                    <div class="rounded border border-gray-200 bg-gray-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Nilai Pembelian</p>
                        <p class="mt-1 text-lg font-bold text-gray-900" data-purchase-receive-value>{{ currency(0) }}</p>
                    </div>
                </section>

                <section class="rounded border border-gray-200 bg-white">
                    <div class="border-b border-gray-200 px-4 py-3">
                        <p class="text-sm font-semibold text-gray-900">Detail Produk Receive</p>
                        <p class="mt-1 text-xs text-gray-500">Produk dengan batch berbeda ditampilkan sebagai baris terpisah agar stok FEFO dan histori batch tetap jelas.</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[1040px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Status</th>
                                    <th class="px-3 py-3">Produk</th>
                                    <th class="px-3 py-3">Batch</th>
                                    <th class="px-3 py-3">Expired</th>
                                    <th class="px-3 py-3">Qty Dipesan</th>
                                    <th class="px-3 py-3">Rencana Diterima</th>
                                    <th class="px-3 py-3">Selisih</th>
                                    <th class="px-3 py-3">Satuan</th>
                                    <th class="px-3 py-3">Harga Beli</th>
                                    <th class="px-3 py-3">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody data-purchase-receive-items>
                                <tr><td colspan="10" class="px-3 py-3 text-gray-500">Memuat item pembelian...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded border border-amber-100 bg-amber-50 p-4">
                    <p class="text-sm font-semibold text-amber-950">Checklist Verifikasi Penerimaan</p>
                    <div class="mt-3 grid gap-2 text-sm text-amber-900 md:grid-cols-2 lg:grid-cols-5">
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500"> Nama produk sesuai</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500"> Batch sesuai</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500"> Expired sesuai</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500"> Qty sesuai</label>
                        <label class="flex items-center gap-2"><input type="checkbox" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500"> Kondisi barang baik</label>
                    </div>
                    <p class="mt-3 text-xs text-amber-800">Jika ada barang kurang, lebih, rusak, batch berbeda, expired berbeda, atau kemasan rusak, catat detailnya sebelum menekan Receive.</p>
                </section>

                <div>
                    <label for="purchase-receive-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Receive</label>
                    <textarea id="purchase-receive-notes" name="notes" rows="3" placeholder="Contoh: barang kurang 2 strip, batch berbeda, expired tidak sesuai, kemasan rusak" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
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
