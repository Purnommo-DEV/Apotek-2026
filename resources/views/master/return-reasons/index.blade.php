@extends('layouts.app')

@section('breadcrumb', 'Master Data / Alasan Retur')
@section('page-title', 'Alasan Retur')

@section('content')
    <script>
        window.ReturnReasonModule = {
            datatableUrl: @json(route('return-reasons.datatable')),
            storeUrl: @json(route('return-reasons.store')),
            baseUrl: @json(url('return-reasons')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Master Alasan Retur</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola pilihan alasan supplier return agar tidak hardcode di form operasional.</p>
            </div>

            @can('create', App\Models\ReturnReason::class)
                <button type="button" data-return-reason-create class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Tambah Alasan
                </button>
            @endcan
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="return-reason-active-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="return-reason-active-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="return-reasons-table" class="w-full min-w-[960px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Deskripsi</th>
                            <th class="px-3 py-3">Urutan</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-return-reason-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900" data-return-reason-modal-title>Tambah Alasan Retur</h3>
                <button type="button" data-return-reason-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form data-return-reason-form method="POST" action="{{ route('return-reasons.store') }}" class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-return-reason-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="return-reason-code" class="mb-1 block text-sm font-medium text-slate-700">Kode</label>
                        <input id="return-reason-code" name="code" type="text" placeholder="wrong_delivery" class="w-full rounded border border-slate-300 px-3 py-2 text-sm lowercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="code"></p>
                    </div>
                    <div>
                        <label for="return-reason-name" class="mb-1 block text-sm font-medium text-slate-700">Nama</label>
                        <input id="return-reason-name" name="name" type="text" placeholder="Salah Kirim" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="name"></p>
                    </div>
                    <div>
                        <label for="return-reason-sort" class="mb-1 block text-sm font-medium text-slate-700">Urutan</label>
                        <input id="return-reason-sort" name="sort_order" type="number" min="0" max="9999" value="0" data-numeric-disabled class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="sort_order"></p>
                    </div>
                    <label class="mt-6 flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input name="is_active" type="checkbox" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Status aktif
                    </label>
                </div>

                <div>
                    <label for="return-reason-description" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi</label>
                    <textarea id="return-reason-description" name="description" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="description"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-return-reason-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/return-reason.js') }}"></script>
@endsection
