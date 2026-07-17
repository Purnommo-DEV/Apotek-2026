@extends('layouts.app')

@section('breadcrumb', 'Utilitas / Impor & Ekspor')
@section('page-title', 'Impor & Ekspor')

@section('content')
    <script>
        window.ImportExportModule = {
            importUrl: @json(route('import-export.import')),
            exportBaseUrl: @json(url('import-export/export')),
        };
    </script>

    <section class="grid gap-4 lg:grid-cols-[420px_minmax(0,1fr)]">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Impor CSV</h2>
            <p class="mt-1 text-sm text-gray-500">Unggah data master dari file CSV sesuai target yang dipilih.</p>
            <form data-import-export-form class="mt-4 space-y-4">
                @csrf
                <div>
                    <label for="import-target" class="mb-1 block text-sm font-medium text-gray-700">Target Data</label>
                    <select id="import-target" name="target" aria-describedby="import-target-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        @foreach ($targets as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <p id="import-target-help" class="mt-1 text-xs text-gray-500">Pilih jenis data yang sesuai dengan susunan kolom pada file CSV.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="target"></p>
                </div>
                <div>
                    <label for="import-file" class="mb-1 block text-sm font-medium text-gray-700">File CSV</label>
                    <input id="import-file" name="file" type="file" accept=".csv,.txt" aria-describedby="import-file-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p id="import-file-help" class="mt-1 text-xs text-gray-500">Gunakan file berformat CSV atau TXT. Data yang tidak valid akan dilaporkan tanpa disembunyikan.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="file"></p>
                </div>
                <button type="submit" data-loading-text="Mengimpor..." class="w-full rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Impor Data</button>
            </form>

            <div data-import-result class="mt-4 hidden rounded border border-gray-200 bg-gray-50 p-3 text-sm"></div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Ekspor Data</h2>
            <p class="mt-1 text-sm text-gray-500">Unduh data pada format yang sesuai dengan kebutuhan operasional.</p>
            <div class="mt-4 grid gap-3 md:grid-cols-3">
                @foreach ($targets as $key => $label)
                    <div class="rounded border border-gray-200 p-3">
                        <p class="font-semibold text-gray-900">{{ $label }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a data-export-link data-target="{{ $key }}" data-format="csv" href="{{ route('import-export.export', [$key, 'csv']) }}" class="rounded border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">CSV</a>
                            <a data-export-link data-target="{{ $key }}" data-format="excel" href="{{ route('import-export.export', [$key, 'excel']) }}" class="rounded border border-green-200 px-3 py-2 text-sm font-medium text-green-700 hover:bg-green-50">Excel</a>
                            <a data-export-link data-target="{{ $key }}" data-format="pdf" href="{{ route('import-export.export', [$key, 'pdf']) }}" class="rounded border border-red-200 px-3 py-2 text-sm font-medium text-red-700 hover:bg-red-50">PDF</a>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <script src="{{ asset('js/modules/import-export.js') }}"></script>
@endsection
