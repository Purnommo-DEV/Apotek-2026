@extends('layouts.app')

@section('breadcrumb', 'Master Data / Procurement Letter')
@section('page-title', 'Procurement Letter')

@section('content')
    <script>
        window.ProcurementLetterModule = {
            datatableUrl: @json(route('procurement-letters.datatable')),
            storeUrl: @json(route('procurement-letters.store')),
            baseUrl: @json(url('procurement-letters')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Master Procurement Letter</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola jenis surat pengadaan, format nomor, template dokumen, dan kategori produk yang didukung.</p>
            </div>

            @can('create', App\Models\ProcurementLetter::class)
                <button type="button" data-procurement-letter-create class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Tambah Procurement Letter
                </button>
            @endcan
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="procurement-letter-active-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="procurement-letter-active-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                    </select>
                </div>

                <div>
                    <label for="procurement-letter-category-filter" class="mb-1 block text-sm font-medium text-slate-700">Kategori Surat</label>
                    <input id="procurement-letter-category-filter" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="procurement-letters-table" class="w-full min-w-[1280px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama Surat</th>
                            <th class="px-3 py-3">Kategori Surat</th>
                            <th class="px-3 py-3">Penomoran</th>
                            <th class="px-3 py-3">Kategori Produk</th>
                            <th class="px-3 py-3">Default</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Dipakai</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-procurement-letter-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900" data-procurement-letter-modal-title>Tambah Procurement Letter</h3>
                <button type="button" data-procurement-letter-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form data-procurement-letter-form method="POST" action="{{ route('procurement-letters.store') }}" class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-procurement-letter-method>

                <section class="rounded border border-slate-200 bg-white p-4">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-slate-900">Identitas Surat</p>
                    </div>

                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <label for="procurement-letter-code" class="mb-1 block text-sm font-medium text-slate-700">Kode Surat</label>
                            <input id="procurement-letter-code" name="code" type="text" placeholder="PO-REG" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="code"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-name" class="mb-1 block text-sm font-medium text-slate-700">Nama Surat</label>
                            <input id="procurement-letter-name" name="name" type="text" placeholder="Surat Pemesanan Obat Reguler" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="name"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-category" class="mb-1 block text-sm font-medium text-slate-700">Kategori Surat</label>
                            <input id="procurement-letter-category" name="letter_category" type="text" placeholder="regular / prekursor / alkes" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="letter_category"></p>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 md:grid-cols-[1fr_auto]">
                        <div>
                            <label for="procurement-letter-description" class="mb-1 block text-sm font-medium text-slate-700">Deskripsi</label>
                            <textarea id="procurement-letter-description" name="description" rows="2" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="description"></p>
                        </div>

                        <label class="mt-6 flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                            <input name="is_active" type="checkbox" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                            Status aktif
                        </label>
                    </div>
                </section>

                <section class="rounded border border-slate-200 bg-white p-4">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-slate-900">Penomoran Dokumen</p>
                    </div>

                    <div class="grid gap-4 md:grid-cols-4">
                        <div>
                            <label for="procurement-letter-prefix" class="mb-1 block text-sm font-medium text-slate-700">Prefix Nomor</label>
                            <input id="procurement-letter-prefix" name="number_prefix" type="text" placeholder="PO-REG" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="number_prefix"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-format" class="mb-1 block text-sm font-medium text-slate-700">Format Penomoran</label>
                            <input id="procurement-letter-format" name="number_format" type="text" value="{prefix}-{date}-{number}" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="number_format"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-reset" class="mb-1 block text-sm font-medium text-slate-700">Reset Nomor</label>
                            <select id="procurement-letter-reset" name="number_reset_period" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                @foreach ($resetPeriods as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="number_reset_period"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-length" class="mb-1 block text-sm font-medium text-slate-700">Panjang Nomor</label>
                            <input id="procurement-letter-length" name="number_length" type="number" min="1" max="12" value="6" data-numeric-disabled class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="number_length"></p>
                        </div>
                    </div>
                </section>

                <section class="rounded border border-slate-200 bg-white p-4">
                    <div class="mb-3">
                        <p class="text-sm font-semibold text-slate-900">Kategori Produk</p>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        @foreach ($productTypes as $type)
                            <label class="flex items-start gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                                <input name="product_types[]" type="checkbox" value="{{ $type->value }}" class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                <span>
                                    <span class="block font-semibold text-slate-900">{{ $type->label() }}</span>
                                    <span class="text-xs text-slate-500">{{ $type->value }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="product_types"></p>

                    <div class="mt-4 rounded border border-emerald-100 bg-emerald-50 p-3">
                        <p class="text-sm font-semibold text-emerald-900">Default untuk kategori</p>
                        <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                            @foreach ($productTypes as $type)
                                <label class="flex items-center gap-2 text-sm text-emerald-900">
                                    <input name="default_product_types[]" type="checkbox" value="{{ $type->value }}" class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                    {{ $type->label() }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="default_product_types"></p>
                    </div>
                </section>

                <section class="rounded border border-slate-200 bg-white p-4">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="procurement-letter-template" class="mb-1 block text-sm font-medium text-slate-700">Template Dokumen</label>
                            <textarea id="procurement-letter-template" name="template_document" rows="5" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="template_document"></p>
                        </div>

                        <div>
                            <label for="procurement-letter-notes" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                            <textarea id="procurement-letter-notes" name="notes" rows="5" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                        </div>
                    </div>
                </section>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-procurement-letter-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/procurement-letter.js') }}"></script>
@endsection

