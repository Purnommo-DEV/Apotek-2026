@extends('layouts.app')

@section('breadcrumb', 'Governance / Document Registry')
@section('page-title', 'Document Registry')

@section('content')
    <script>
        window.DocumentRegistryModule = {
            datatableUrl: @json(route('documents.datatable')),
            printHistoryUrl: @json(route('documents.print-history.datatable')),
            dashboardUrl: @json(route('documents.dashboard')),
            baseUrl: @json(url('documents')),
            universalExportBaseUrl: @json(url('import-export/export')),
            canUniversalExport: @json(auth()->user()?->hasPermission('import-export.export') ?? false),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Document Registry</h2>
                <p class="mt-1 text-sm text-slate-500">Governance metadata untuk dokumen transaksi.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @can('permission', 'import-export.export')
                    <a href="{{ route('import-export.export', ['document-registry', 'excel']) }}" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Export Excel</a>
                    <a href="{{ route('import-export.export', ['document-registry', 'pdf']) }}" class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Export PDF</a>
                @endcan
                <button type="button" data-document-refresh class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Refresh</button>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4 xl:grid-cols-7" data-document-dashboard>
            <div class="rounded border border-emerald-200 bg-emerald-50 p-3 xl:col-span-2">
                <p class="text-xs font-semibold uppercase text-emerald-700">Total Dokumen</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-900" data-document-card="total_documents">0</p>
            </div>
            <div class="rounded border border-sky-200 bg-sky-50 p-3">
                <p class="text-xs font-semibold uppercase text-sky-700">Published</p>
                <p class="mt-2 text-2xl font-semibold text-sky-900" data-document-card="published_documents">0</p>
            </div>
            <div class="rounded border border-amber-200 bg-amber-50 p-3">
                <p class="text-xs font-semibold uppercase text-amber-700">Archived</p>
                <p class="mt-2 text-2xl font-semibold text-amber-900" data-document-card="archived_documents">0</p>
            </div>
            <div class="rounded border border-blue-200 bg-blue-50 p-3">
                <p class="text-xs font-semibold uppercase text-blue-700">Hari Ini</p>
                <p class="mt-2 text-2xl font-semibold text-blue-900" data-document-card="generated_today">0</p>
            </div>
            <div class="rounded border border-slate-200 bg-slate-50 p-3">
                <p class="text-xs font-semibold uppercase text-slate-700">Print Count</p>
                <p class="mt-2 text-2xl font-semibold text-slate-900" data-document-card="total_print_count">0</p>
            </div>
            <div class="rounded border border-rose-200 bg-rose-50 p-3">
                <p class="text-xs font-semibold uppercase text-rose-700">Storage Missing</p>
                <p class="mt-2 text-2xl font-semibold text-rose-900" data-document-card="missing_storage">0</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Dokumen Terbaru</h3>
                <div class="mt-3 space-y-2 text-sm" data-document-recent>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Distribusi Tipe</h3>
                <div class="mt-3 space-y-2 text-sm" data-document-by-type>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3 xl:grid-cols-6">
                <div>
                    <label for="document-search-filter" class="mb-1 block text-sm font-medium text-slate-700">Search</label>
                    <input id="document-search-filter" type="search" class="w-full rounded border border-slate-300 px-3 py-2 text-sm" placeholder="Nomor / source">
                </div>
                <div>
                    <label for="document-type-filter" class="mb-1 block text-sm font-medium text-slate-700">Tipe</label>
                    <select id="document-type-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($documentTypes as $type)
                            <option value="{{ $type->code }}">{{ $type->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document-module-filter" class="mb-1 block text-sm font-medium text-slate-700">Module</label>
                    <select id="document-module-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module }}">{{ str($module)->replace('-', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document-status-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="document-status-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document-branch-filter" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                    <select id="document-branch-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="document-from-filter" class="mb-1 block text-sm font-medium text-slate-700">Dari</label>
                    <input id="document-from-filter" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="documents-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead class="bg-slate-900 text-xs uppercase text-slate-100">
                        <tr>
                            <th class="px-3 py-2">Nomor</th>
                            <th class="px-3 py-2">Tipe</th>
                            <th class="px-3 py-2">Module</th>
                            <th class="px-3 py-2">Source</th>
                            <th class="px-3 py-2">Version</th>
                            <th class="px-3 py-2">Generated</th>
                            <th class="px-3 py-2">Generated By</th>
                            <th class="px-3 py-2">Print</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Storage</th>
                            <th class="px-3 py-2">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-slate-900">Print History</h3>
            <div class="overflow-x-auto">
                <table id="document-print-history-table" class="w-full min-w-[1100px] text-left text-sm">
                    <thead class="bg-slate-900 text-xs uppercase text-slate-100">
                        <tr>
                            <th class="px-3 py-2">Waktu</th>
                            <th class="px-3 py-2">Nomor</th>
                            <th class="px-3 py-2">Tipe</th>
                            <th class="px-3 py-2">Version</th>
                            <th class="px-3 py-2">User</th>
                            <th class="px-3 py-2">Printer</th>
                            <th class="px-3 py-2">Copy</th>
                            <th class="px-3 py-2">Status</th>
                            <th class="px-3 py-2">Message</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>

    <div data-document-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
        <div class="w-full max-w-3xl rounded bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900">Detail Dokumen</h3>
                <button type="button" data-document-close class="rounded px-3 py-1 text-sm font-semibold text-slate-600 hover:bg-slate-100">Tutup</button>
            </div>
            <div class="max-h-[70vh] overflow-y-auto p-5 text-sm" data-document-detail></div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/modules/document-registry.js') }}"></script>
@endpush
