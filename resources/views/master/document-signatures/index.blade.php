@extends('layouts.app')

@section('breadcrumb', 'Laporan / Master Tanda Tangan')
@section('page-title', 'Master Tanda Tangan')

@section('content')
    <script>
        window.DocumentSignatureModule = {
            datatableUrl: @json(route('document-signatures.datatable')),
            storeUrl: @json(route('document-signatures.store')),
            baseUrl: @json(url('document-signatures')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Master Signature</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola tanda tangan aktif yang digunakan oleh dokumen melalui mapping existing.</p>
            </div>

            @can('create', App\Models\DocumentSignature::class)
                <button type="button" data-signature-create class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Tambah Signature
                </button>
            @endcan
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="signature-active-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="signature-active-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="document-signatures-table" class="w-full min-w-[1180px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Jabatan</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Signature</th>
                            <th class="px-3 py-3">Valid From</th>
                            <th class="px-3 py-3">Valid Until</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-signature-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900" data-signature-modal-title>Tambah Signature</h3>
                <button type="button" data-signature-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form data-signature-form method="POST" action="{{ route('document-signatures.store') }}" enctype="multipart/form-data" class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-signature-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="signature-name" class="mb-1 block text-sm font-medium text-slate-700">Nama Penanda Tangan</label>
                        <input id="signature-name" name="name" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="name"></p>
                    </div>
                    <div>
                        <label for="signature-role" class="mb-1 block text-sm font-medium text-slate-700">Jabatan / Role</label>
                        <input id="signature-role" name="role_label" type="text" placeholder="Apoteker Penanggung Jawab" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="role_label"></p>
                    </div>
                    <div>
                        <label for="signature-user" class="mb-1 block text-sm font-medium text-slate-700">User Terkait</label>
                        <select id="signature-user" name="user_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <option value="">Tanpa user</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }} - {{ $user->email }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="user_id"></p>
                    </div>
                    <div>
                        <label for="signature-file" class="mb-1 block text-sm font-medium text-slate-700">Upload Signature</label>
                        <input id="signature-file" name="signature_file" type="file" accept="image/png,image/jpeg,image/webp" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-emerald-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-emerald-700 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 text-xs text-slate-500">Dokumen regulatory resmi menggunakan PNG dengan latar transparan. Format lain tetap tersedia untuk kompatibilitas dokumen existing.</p>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="signature_file"></p>
                        <div class="mt-2 hidden rounded border border-slate-200 bg-slate-50 p-2" data-signature-preview-wrap>
                            <img src="" alt="Signature preview" class="h-16 max-w-full object-contain" data-signature-preview>
                        </div>
                    </div>
                    <div>
                        <label for="signature-valid-from" class="mb-1 block text-sm font-medium text-slate-700">Valid From</label>
                        <input id="signature-valid-from" name="valid_from" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="valid_from"></p>
                    </div>
                    <div>
                        <label for="signature-valid-until" class="mb-1 block text-sm font-medium text-slate-700">Valid Until</label>
                        <input id="signature-valid-until" name="valid_until" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="valid_until"></p>
                    </div>
                    <label class="flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input name="is_active" type="checkbox" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Status aktif
                    </label>
                </div>

                <div>
                    <label for="signature-notes" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                    <textarea id="signature-notes" name="notes" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-signature-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/document-signature.js') }}"></script>
@endsection
