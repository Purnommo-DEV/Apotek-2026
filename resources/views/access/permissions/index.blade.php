@extends('layouts.app')

@section('breadcrumb', 'Hak Akses / Daftar Hak Akses')
@section('page-title', 'Hak Akses')

@section('content')
    <script>
        window.PermissionModule = {
            datatableUrl: @json(route('permissions.datatable')),
            storeUrl: @json(route('permissions.store')),
            baseUrl: @json(url('permissions')),
            canCreate: @json(auth()->user()->can('create', App\Models\Permission::class)),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Permission</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola permission granular untuk policy, gate, dan middleware.</p>
            </div>

            @can('create', App\Models\Permission::class)
                <button type="button" data-permission-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Permission
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="permission-module-filter" class="mb-1 block text-sm font-medium text-gray-700">Modul</label>
                    <input id="permission-module-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>

                <div>
                    <label for="permission-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                    <select id="permission-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <option value="System">System</option>
                        <option value="Custom">Custom</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="permissions-table" class="w-full min-w-[940px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Modul</th>
                            <th class="px-3 py-3">Aksi</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Role</th>
                            <th class="px-3 py-3">Diperbarui</th>
                            <th class="px-3 py-3">Menu</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-permission-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-permission-modal-title>Tambah Permission</h3>
                <button type="button" data-permission-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('permissions.store') }}" data-permission-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-permission-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="permission-module" class="mb-1 block text-sm font-medium text-gray-700">Modul</label>
                        <input id="permission-module" name="module" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="module"></p>
                    </div>

                    <div>
                        <label for="permission-action" class="mb-1 block text-sm font-medium text-gray-700">Aksi</label>
                        <input id="permission-action" name="action" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="action"></p>
                    </div>
                </div>

                <div>
                    <label for="permission-display-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Permission</label>
                    <input id="permission-display-name" name="display_name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="display_name"></p>
                </div>

                <div>
                    <label for="permission-description" class="mb-1 block text-sm font-medium text-gray-700">Deskripsi</label>
                    <textarea id="permission-description" name="description" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="description"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-permission-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-permission-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Hak Akses</h3>
                <button type="button" data-permission-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-4 p-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-permission-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-permission-detail-code>-</p>
                    </div>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-gray-500">Modul</p>
                        <p class="mt-1 font-semibold text-gray-900" data-permission-detail-module>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Aksi</p>
                        <p class="mt-1 font-semibold text-gray-900" data-permission-detail-action>-</p>
                    </div>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Deskripsi</p>
                    <p class="mt-1 text-sm text-gray-800" data-permission-detail-description>-</p>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/modules/permission.js') }}"></script>
@endsection
