@extends('layouts.app')

@section('breadcrumb', 'Kasir / Penjualan')
@section('page-title', 'Penjualan')

@section('content')
    <script>
        window.SaleModule = {
            datatableUrl: @json(route('sales.datatable')),
            storeUrl: @json(route('sales.store')),
            baseUrl: @json(url('sales')),
            prescriptionBaseUrl: @json(url('prescriptions')),
            now: @json(now()->format('Y-m-d\TH:i')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Penjualan</h2>
                <p class="mt-1 text-sm text-gray-500">Catat transaksi kasir, potong stok otomatis, hitung diskon/pajak, dan void penjualan bila perlu.</p>
            </div>

            @can('create', App\Models\Sale::class)
                <button type="button" data-sale-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Buat Penjualan
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="sale-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="sale-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sale-payment-filter" class="mb-1 block text-sm font-medium text-gray-700">Pembayaran</label>
                    <select id="sale-payment-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($paymentMethods as $method)
                            <option value="{{ $method->value }}">{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="sale-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="sale-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="sales-table" class="w-full min-w-[1480px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Sale</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Resep</th>
                            <th class="px-3 py-3">Kasir</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Pembayaran</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-sale-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Buat Penjualan</h3>
                <button type="button" data-sale-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('sales.store') }}" data-sale-form class="space-y-5 p-5">
                @csrf

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="sale-number" class="mb-1 block text-sm font-medium text-gray-700">No. Penjualan</label>
                        <input id="sale-number" name="sale_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_number"></p>
                    </div>

                    <div>
                        <label for="sale-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input id="sale-date" name="sale_date" type="datetime-local" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_date"></p>
                    </div>

                    <div>
                        <label for="sale-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="sale-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="sale-payment-method" class="mb-1 block text-sm font-medium text-gray-700">Pembayaran</label>
                        <select id="sale-payment-method" name="payment_method" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($paymentMethods as $method)
                                <option value="{{ $method->value }}">{{ $method->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_method"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="sale-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="sale-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Umum</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }} - {{ $patient->phone ?: '-' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>

                    <div>
                        <label for="sale-prescription-id" class="mb-1 block text-sm font-medium text-gray-700">Resep</label>
                        <select id="sale-prescription-id" name="prescription_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa resep</option>
                            @foreach ($prescriptions as $prescription)
                                <option value="{{ $prescription->id }}" data-branch="{{ $prescription->branch_id }}" data-patient="{{ $prescription->patient_id }}">{{ $prescription->prescription_number }} - {{ $prescription->patient?->name }} - {{ $prescription->prescription_date?->format('d/m/Y') }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="prescription_id"></p>
                    </div>

                    <div>
                        <label for="sale-cash-session-id" class="mb-1 block text-sm font-medium text-gray-700">Kas Aktif</label>
                        <select id="sale-cash-session-id" name="cash_session_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa kas</option>
                            @foreach ($cashSessions as $cashSession)
                                <option value="{{ $cashSession->id }}" data-branch="{{ $cashSession->branch_id }}">{{ $cashSession->branch?->code }} - {{ $cashSession->branch?->name }} - {{ $cashSession->cash_date?->format('d/m/Y') }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="cash_session_id"></p>
                    </div>

                    <div>
                        <label for="sale-paid-amount" class="mb-1 block text-sm font-medium text-gray-700">Bayar</label>
                        <input id="sale-paid-amount" name="paid_amount" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="paid_amount"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Penjualan</p>
                        <button type="button" data-sale-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Item
                        </button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-sale-items class="space-y-3"></div>
                </div>

                <div class="grid gap-3 border border-gray-200 bg-gray-50 p-3 text-sm md:grid-cols-5">
                    <div><p class="text-gray-500">Subtotal</p><p class="font-semibold text-gray-900" data-sale-summary-subtotal>Rp 0</p></div>
                    <div><p class="text-gray-500">Diskon</p><p class="font-semibold text-gray-900" data-sale-summary-discount>Rp 0</p></div>
                    <div><p class="text-gray-500">Pajak</p><p class="font-semibold text-gray-900" data-sale-summary-tax>Rp 0</p></div>
                    <div><p class="text-gray-500">Total</p><p class="font-semibold text-gray-900" data-sale-summary-total>Rp 0</p></div>
                    <div><p class="text-gray-500">Kembali</p><p class="font-semibold text-gray-900" data-sale-summary-change>Rp 0</p></div>
                </div>

                <div>
                    <label for="sale-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="sale-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-sale-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <template data-sale-item-template>
        <div data-sale-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <input type="hidden" name="items[__INDEX__][prescription_item_id]">
            <div class="grid gap-3 md:grid-cols-7">
                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Obat</label>
                    <select name="items[__INDEX__][medicine_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih obat</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}" data-price="{{ $medicine->selling_price }}" data-tax="{{ $medicine->tax_percent }}">{{ $medicine->barcode ?: '-' }} - {{ $medicine->name }} - {{ $medicine->unit?->symbol }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.medicine_id"></p>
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
                <div class="flex items-end">
                    <button type="button" data-sale-remove-item class="w-full rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                        Hapus
                    </button>
                </div>
            </div>
            <div class="mt-3">
                <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
            </div>
        </div>
    </template>

    <div data-sale-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Penjualan</h3>
                <button type="button" data-sale-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. Penjualan</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-branch>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-sale-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Pasien</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-patient>-</p></div>
                    <div><p class="text-sm text-gray-500">Resep</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-prescription>-</p></div>
                    <div><p class="text-sm text-gray-500">Kasir</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-cashier>-</p></div>
                    <div><p class="text-sm text-gray-500">Pembayaran</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-payment>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-5">
                    <div><p class="text-sm text-gray-500">Subtotal</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-subtotal>-</p></div>
                    <div><p class="text-sm text-gray-500">Diskon</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-discount>-</p></div>
                    <div><p class="text-sm text-gray-500">Pajak</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-tax>-</p></div>
                    <div><p class="text-sm text-gray-500">Total</p><p class="mt-1 text-sm font-semibold text-gray-900" data-sale-detail-total>-</p></div>
                    <div><p class="text-sm text-gray-500">Kembali</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-change>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-sale-detail-notes>-</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[980px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Obat</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Harga</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">Pajak</th>
                                <th class="px-3 py-3">Total</th>
                            </tr>
                        </thead>
                        <tbody data-sale-detail-items></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/modules/sale.js') }}"></script>
@endsection
