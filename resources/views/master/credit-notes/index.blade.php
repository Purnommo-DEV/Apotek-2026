@extends('layouts.app')

@section('breadcrumb', 'Keuangan / Credit Note Supplier')
@section('page-title', 'Credit Note Supplier')

@section('content')
    <script>
        window.CreditNoteModule = {
            datatableUrl: @json(route('credit-notes.datatable')),
            ledgerUrl: @json(route('credit-notes.ledger.datatable')),
            dashboardUrl: @json(route('credit-notes.dashboard')),
            storeUrl: @json(route('credit-notes.store')),
            expireUrl: @json(route('credit-notes.expire')),
            exportExcelUrl: @json(route('credit-notes.export.excel')),
            exportPdfUrl: @json(route('credit-notes.export.pdf')),
            universalExportBaseUrl: @json(url('import-export/export')),
            canUniversalExport: @json(auth()->user()?->hasPermission('import-export.export') ?? false),
            baseUrl: @json(url('credit-notes')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Credit Note Supplier</h2>
                <p class="mt-1 text-sm text-slate-500">Registrasi, saldo, ledger, penggunaan, expired, dan settlement credit note supplier.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('permission', 'credit-notes.export')
                    <a data-credit-note-export-excel href="{{ route('credit-notes.export.excel') }}" class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Export Excel</a>
                    <a data-credit-note-export-pdf href="{{ route('credit-notes.export.pdf') }}" class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Export PDF</a>
                @endcan
                @can('permission', 'credit-notes.edit')
                    <button type="button" data-credit-note-expire class="rounded border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50">Proses Expired</button>
                @endcan
                @can('create', App\Models\CreditNote::class)
                    <button type="button" data-credit-note-open class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Registrasi CN</button>
                @endcan
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4 xl:grid-cols-7" data-credit-note-dashboard>
            <div class="rounded border border-emerald-200 bg-emerald-50 p-3 xl:col-span-2">
                <p class="text-xs font-semibold uppercase text-emerald-700">Total Credit Balance</p>
                <p class="mt-2 text-xl font-semibold text-emerald-900" data-credit-note-card="total_credit_balance">Rp0</p>
            </div>
            <div class="rounded border border-sky-200 bg-sky-50 p-3">
                <p class="text-xs font-semibold uppercase text-sky-700">CN Aktif</p>
                <p class="mt-2 text-2xl font-semibold text-sky-900" data-credit-note-card="active_credit_notes">0</p>
            </div>
            <div class="rounded border border-amber-200 bg-amber-50 p-3">
                <p class="text-xs font-semibold uppercase text-amber-700">Hampir Expired</p>
                <p class="mt-2 text-2xl font-semibold text-amber-900" data-credit-note-card="near_expired_credit_notes">0</p>
            </div>
            <div class="rounded border border-rose-200 bg-rose-50 p-3">
                <p class="text-xs font-semibold uppercase text-rose-700">Expired</p>
                <p class="mt-2 text-2xl font-semibold text-rose-900" data-credit-note-card="expired_credit_notes">0</p>
            </div>
            <div class="rounded border border-blue-200 bg-blue-50 p-3">
                <p class="text-xs font-semibold uppercase text-blue-700">Waiting CN</p>
                <p class="mt-2 text-2xl font-semibold text-blue-900" data-credit-note-card="waiting_credit_note">0</p>
            </div>
            <div class="rounded border border-slate-200 bg-slate-50 p-3">
                <p class="text-xs font-semibold uppercase text-slate-700">Usage Bulan Ini</p>
                <p class="mt-2 text-xl font-semibold text-slate-900" data-credit-note-card="credit_usage_this_month">Rp0</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Top Supplier Credit</h3>
                <div class="mt-3 space-y-2 text-sm" data-credit-note-top-suppliers>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Reminder Expired</h3>
                <div class="mt-3 space-y-2 text-sm" data-credit-note-reminders>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4 xl:grid-cols-5">
                <div>
                    <label for="credit-note-supplier-filter" class="mb-1 block text-sm font-medium text-slate-700">Supplier</label>
                    <select id="credit-note-supplier-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->code }} - {{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="credit-note-branch-filter" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                    <select id="credit-note-branch-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="credit-note-status-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="credit-note-status-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="credit-note-expired-filter" class="mb-1 block text-sm font-medium text-slate-700">Expired</label>
                    <select id="credit-note-expired-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <option value="near">Hampir Expired</option>
                        <option value="yes">Expired</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="credit-notes-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Nomor CN</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Return</th>
                            <th class="px-3 py-3">Purchase</th>
                            <th class="px-3 py-3">Invoice</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Expired</th>
                            <th class="px-3 py-3">Nilai Awal</th>
                            <th class="px-3 py-3">Saldo</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tfoot>
                        <tr class="border-t border-slate-200 bg-slate-50 text-sm font-semibold text-slate-700">
                            <td colspan="7" class="px-3 py-3">Summary hasil filter</td>
                            <td class="px-3 py-3" data-credit-note-summary="initial_amount_label">Rp0</td>
                            <td class="px-3 py-3" data-credit-note-summary="outstanding_balance_label">Rp0</td>
                            <td colspan="2" class="px-3 py-3 text-right">
                                <span data-credit-note-summary="total_notes">0</span> credit note
                            </td>
                        </tr>
                    </tfoot>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-slate-900">Credit Ledger</h3>
            <div class="overflow-x-auto">
                <table id="credit-note-ledgers-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Nomor CN</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Credit</th>
                            <th class="px-3 py-3">Debit</th>
                            <th class="px-3 py-3">Saldo</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Purchase</th>
                            <th class="px-3 py-3">Return</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-credit-note-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">Registrasi Credit Note</h3>
                <button type="button" data-credit-note-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>
            <form data-credit-note-form class="space-y-4 p-5">
                @csrf
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Supplier Return</label>
                    <select name="return_order_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Pilih retur menunggu credit note</option>
                        @foreach ($returnOrders as $returnOrder)
                            <option
                                value="{{ $returnOrder->id }}"
                                data-number="{{ $returnOrder->credit_note_number }}"
                                data-amount="{{ $returnOrder->credit_note_amount ?: $returnOrder->subtotal }}"
                            >{{ $returnOrder->return_number }} - {{ $returnOrder->supplier?->name }} - {{ $returnOrder->status->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="return_order_id"></p>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Nomor Credit Note</label>
                        <input name="credit_note_number" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="credit_note_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Terbit</label>
                        <input name="issued_date" type="date" value="{{ now()->toDateString() }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="issued_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Berlaku</label>
                        <input name="effective_date" type="date" value="{{ now()->toDateString() }}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="effective_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Expired</label>
                        <input name="expired_at" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="expired_at"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Nilai Credit Note</label>
                        <input name="credit_note_amount" type="number" min="0" step="0.01" data-numeric-input class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="credit_note_amount"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Invoice Reference</label>
                        <input name="invoice_reference" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="invoice_reference"></p>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-credit-note-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/modules/credit-note.js') }}"></script>
@endpush
