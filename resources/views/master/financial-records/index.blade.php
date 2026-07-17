@extends('layouts.app')

@section('breadcrumb', 'Keuangan / Pencatatan Keuangan')
@section('page-title', 'Pencatatan Keuangan')

@section('content')
    <script>
        window.FinancialRecordModule = {
            datatableUrl: @json(route('financial-records.datatable')),
            expenseStoreUrl: @json(route('financial-records.operational-expenses.store')),
            today: @json(now()->toDateString()),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Pencatatan Keuangan Operasional</h2>
                <p class="mt-1 text-sm text-slate-500">Pantau dampak finansial dari pembelian, penjualan, retur, hutang, piutang, dan pengeluaran operasional.</p>
            </div>

            @can('permission', 'financial-records.create')
                <button type="button" data-financial-expense-open class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Catat Pengeluaran
                </button>
            @endcan
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4 xl:grid-cols-7">
                <div>
                    <label for="financial-date-from-filter" class="mb-1 block text-sm font-medium text-slate-700">Dari Tanggal</label>
                    <input id="financial-date-from-filter" type="date" value="{{ $dateFrom }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div>
                    <label for="financial-date-to-filter" class="mb-1 block text-sm font-medium text-slate-700">Sampai Tanggal</label>
                    <input id="financial-date-to-filter" type="date" value="{{ $dateTo }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div>
                    <label for="financial-branch-filter" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                    <select id="financial-branch-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="financial-type-filter" class="mb-1 block text-sm font-medium text-slate-700">Transaksi</label>
                    <select id="financial-type-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="financial-direction-filter" class="mb-1 block text-sm font-medium text-slate-700">Arah</label>
                    <select id="financial-direction-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($directions as $direction)
                            <option value="{{ $direction->value }}">{{ $direction->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="financial-account-filter" class="mb-1 block text-sm font-medium text-slate-700">Akun</label>
                    <select id="financial-account-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($accountTypes as $accountType)
                            <option value="{{ $accountType->value }}">{{ $accountType->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="financial-payment-status-filter" class="mb-1 block text-sm font-medium text-slate-700">Status Bayar</label>
                    <select id="financial-payment-status-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        @foreach ($paymentStatuses as $paymentStatus)
                            <option value="{{ $paymentStatus->value }}">{{ $paymentStatus->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="financial-records-table" class="w-full min-w-[2140px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Nomor</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Transaksi</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Pihak</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Arah</th>
                            <th class="px-3 py-3">Akun</th>
                            <th class="px-3 py-3">Metode</th>
                            <th class="px-3 py-3">Status Bayar</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">DPP</th>
                            <th class="px-3 py-3">Total</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Dibayar</th>
                            <th class="px-3 py-3">Sisa</th>
                            <th class="px-3 py-3">Kas</th>
                            <th class="px-3 py-3">Bank</th>
                            <th class="px-3 py-3">Piutang</th>
                            <th class="px-3 py-3">Hutang</th>
                            <th class="px-3 py-3">Persediaan</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Catatan Audit</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-financial-expense-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">Catat Pengeluaran Operasional</h3>
                <button type="button" data-financial-expense-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form method="POST" data-financial-expense-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}" data-financial-expense-idempotency-key>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="financial-expense-branch" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                        <select id="financial-expense-branch" name="branch_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Tanpa cabang khusus</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="financial-expense-date" class="mb-1 block text-sm font-medium text-slate-700">Tanggal</label>
                        <input id="financial-expense-date" name="transaction_date" type="date" value="{{ $dateTo }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="transaction_date"></p>
                    </div>

                    <div>
                        <label for="financial-expense-category" class="mb-1 block text-sm font-medium text-slate-700">Kategori</label>
                        <select id="financial-expense-category" name="expense_category" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            @foreach ($expenseCategories as $category)
                                <option value="{{ $category->value }}">{{ $category->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="expense_category"></p>
                    </div>

                    <div>
                        <label for="financial-expense-payment-method" class="mb-1 block text-sm font-medium text-slate-700">Metode Pembayaran</label>
                        <select id="financial-expense-payment-method" name="payment_method" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                            <option value="debit_card">Kartu Debit</option>
                            <option value="credit_card">Kartu Kredit</option>
                            <option value="e_wallet">E-Wallet</option>
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="payment_method"></p>
                    </div>

                    <div>
                        <label for="financial-expense-amount" class="mb-1 block text-sm font-medium text-slate-700">Nominal</label>
                        <input id="financial-expense-amount" name="amount" type="number" min="0" step="0.01" value="0" data-numeric-input class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="amount"></p>
                    </div>

                    <div>
                        <label for="financial-expense-reference" class="mb-1 block text-sm font-medium text-slate-700">Nomor Dokumen Sumber</label>
                        <input id="financial-expense-reference" name="reference_number" type="text" maxlength="100" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="reference_number"></p>
                        <p class="ui-helper-text">Wajib diisi dengan nomor invoice, kuitansi, atau dokumen sumber lain yang dapat ditelusuri.</p>
                    </div>
                </div>

                <div>
                    <label for="financial-expense-notes" class="mb-1 block text-sm font-medium text-slate-700">Catatan / Justifikasi</label>
                    <textarea id="financial-expense-notes" name="notes" rows="3" required class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </div>

                <div class="rounded border border-sky-100 bg-sky-50 px-3 py-2 text-xs text-sky-900">
                    Pengeluaran manual hanya dipakai untuk biaya operasional. Transaksi pembelian, penjualan, retur, hutang, dan piutang dicatat otomatis dari alur masing-masing.
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-financial-expense-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/financial-record.js') }}"></script>
@endsection
