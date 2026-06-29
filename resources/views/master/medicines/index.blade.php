@extends('layouts.app')

@section('breadcrumb', 'Master / Obat')
@section('page-title', 'Obat')

@section('content')
    <script>
        window.MedicineModule = {
            datatableUrl: @json(route('medicines.datatable')),
            storeUrl: @json(route('medicines.store')),
            baseUrl: @json(url('medicines')),
            supportBaseUrl: @json(url('medicine-supports')),
            supportDefinitions: @json(collect($supportDefinitions)->map(fn ($definition) => ['label' => $definition['label']])),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Master Obat</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola obat, barcode, harga, pajak, rak, stok minimum, dan master pendukung.</p>
            </div>

            @can('create', App\Models\Medicine::class)
                <button type="button" data-medicine-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Obat
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <div class="flex gap-2 overflow-x-auto">
                    <button type="button" data-medicine-tab="medicines" class="whitespace-nowrap rounded bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700">
                        Obat
                    </button>
                    <button type="button" data-medicine-tab="supports" class="whitespace-nowrap rounded px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Master Pendukung
                    </button>
                </div>
            </div>

            <div data-medicine-panel="medicines" class="p-4">
                <div class="mb-4 grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="medicine-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="medicine-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="medicine-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                        <select id="medicine-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="medicine-group-filter" class="mb-1 block text-sm font-medium text-gray-700">Golongan</label>
                        <select id="medicine-group-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}">{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="medicines-table" class="w-full min-w-[1320px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Barcode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Generik</th>
                                <th class="px-3 py-3">Kategori</th>
                                <th class="px-3 py-3">Golongan</th>
                                <th class="px-3 py-3">Bentuk</th>
                                <th class="px-3 py-3">Satuan</th>
                                <th class="px-3 py-3">Produsen</th>
                                <th class="px-3 py-3">Harga Beli</th>
                                <th class="px-3 py-3">Harga Jual</th>
                                <th class="px-3 py-3">Min. Stok</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-medicine-panel="supports" class="hidden p-4">
                <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div class="grid gap-3 md:grid-cols-[260px_180px]">
                        <div>
                            <label for="medicine-support-type" class="mb-1 block text-sm font-medium text-gray-700">Master Pendukung</label>
                            <select id="medicine-support-type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-type>
                                @foreach ($supportDefinitions as $type => $definition)
                                    <option value="{{ $type }}">{{ $definition['label'] }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="medicine-support-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                            <select id="medicine-support-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                <option value="">Semua</option>
                                @foreach ($statuses as $status)
                                    <option value="{{ $status->value }}">{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @can('create', App\Models\Medicine::class)
                        <button type="button" data-support-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                            Tambah Master
                        </button>
                    @endcan
                </div>

                <div class="overflow-x-auto">
                    <table id="medicine-supports-table" class="w-full min-w-[920px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Info</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Diperbarui</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-medicine-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-medicine-modal-title>Tambah Obat</h3>
                <button type="button" data-medicine-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('medicines.store') }}" data-medicine-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-medicine-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="medicine-barcode" class="mb-1 block text-sm font-medium text-gray-700">Barcode</label>
                        <input id="medicine-barcode" name="barcode" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="barcode"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="medicine-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Obat</label>
                        <input id="medicine-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="medicine-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="medicine-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="medicine-generic-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Generik</label>
                        <input id="medicine-generic-name" name="generic_name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="generic_name"></p>
                    </div>

                    <div>
                        <label for="medicine-category" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                        <select id="medicine-category" name="medicine_category_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih kategori</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->code }} - {{ $category->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_category_id"></p>
                    </div>

                    <div>
                        <label for="medicine-group" class="mb-1 block text-sm font-medium text-gray-700">Golongan</label>
                        <select id="medicine-group" name="medicine_group_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih golongan</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}">{{ $group->code }} - {{ $group->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_group_id"></p>
                    </div>

                    <div>
                        <label for="medicine-dosage-form" class="mb-1 block text-sm font-medium text-gray-700">Bentuk Sediaan</label>
                        <select id="medicine-dosage-form" name="dosage_form_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih bentuk</option>
                            @foreach ($dosageForms as $dosageForm)
                                <option value="{{ $dosageForm->id }}">{{ $dosageForm->code }} - {{ $dosageForm->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="dosage_form_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="medicine-unit" class="mb-1 block text-sm font-medium text-gray-700">Satuan</label>
                        <select id="medicine-unit" name="medicine_unit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih satuan</option>
                            @foreach ($units as $unit)
                                <option value="{{ $unit->id }}">{{ $unit->code }} - {{ $unit->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_unit_id"></p>
                    </div>

                    <div>
                        <label for="medicine-manufacturer" class="mb-1 block text-sm font-medium text-gray-700">Produsen</label>
                        <select id="medicine-manufacturer" name="medicine_manufacturer_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tidak ada</option>
                            @foreach ($manufacturers as $manufacturer)
                                <option value="{{ $manufacturer->id }}">{{ $manufacturer->code }} - {{ $manufacturer->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_manufacturer_id"></p>
                    </div>

                    <div>
                        <label for="medicine-rack" class="mb-1 block text-sm font-medium text-gray-700">Rak</label>
                        <input id="medicine-rack" name="rack" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="rack"></p>
                    </div>

                    <div>
                        <label for="medicine-minimum-stock" class="mb-1 block text-sm font-medium text-gray-700">Stok Minimum</label>
                        <input id="medicine-minimum-stock" name="minimum_stock" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="minimum_stock"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="medicine-purchase-price" class="mb-1 block text-sm font-medium text-gray-700">Harga Beli</label>
                        <input id="medicine-purchase-price" name="purchase_price" type="number" min="0" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_price"></p>
                    </div>

                    <div>
                        <label for="medicine-selling-price" class="mb-1 block text-sm font-medium text-gray-700">Harga Jual</label>
                        <input id="medicine-selling-price" name="selling_price" type="number" min="0" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="selling_price"></p>
                    </div>

                    <div>
                        <label for="medicine-margin" class="mb-1 block text-sm font-medium text-gray-700">Margin (%)</label>
                        <input id="medicine-margin" name="margin_percent" type="number" min="0" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="margin_percent"></p>
                    </div>

                    <div>
                        <label for="medicine-tax" class="mb-1 block text-sm font-medium text-gray-700">Pajak (%)</label>
                        <input id="medicine-tax" name="tax_percent" type="number" min="0" max="100" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="tax_percent"></p>
                    </div>
                </div>

                <div>
                    <label for="medicine-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="medicine-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-medicine-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-support-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-support-modal-title>Tambah Master</h3>
                <button type="button" data-support-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-support-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-support-method>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="support-code" class="mb-1 block text-sm font-medium text-gray-700">Kode</label>
                        <input id="support-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div>
                        <label for="support-name" class="mb-1 block text-sm font-medium text-gray-700">Nama</label>
                        <input id="support-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="support-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="support-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div data-support-extra="groups" class="hidden">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="requires_prescription" value="0" data-support-extra-input="groups">
                        <input type="checkbox" name="requires_prescription" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" data-support-extra-input="groups">
                        Wajib resep
                    </label>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="requires_prescription"></p>
                </div>

                <div data-support-extra="units" class="hidden">
                    <label for="support-symbol" class="mb-1 block text-sm font-medium text-gray-700">Simbol Satuan</label>
                    <input id="support-symbol" name="symbol" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="units">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="symbol"></p>
                </div>

                <div data-support-extra="manufacturers" class="hidden">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="support-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                            <input id="support-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                        </div>
                        <div>
                            <label for="support-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                            <input id="support-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="support-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                        <textarea id="support-address" name="address" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                    </div>
                </div>

                <div>
                    <label for="support-description" class="mb-1 block text-sm font-medium text-gray-700">Deskripsi</label>
                    <textarea id="support-description" name="description" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="description"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-support-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-medicine-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Obat</h3>
                <button type="button" data-medicine-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="grid gap-4 p-5 md:grid-cols-4">
                @foreach ([
                    'barcode' => 'Barcode',
                    'name' => 'Nama',
                    'generic-name' => 'Generik',
                    'category' => 'Kategori',
                    'group' => 'Golongan',
                    'dosage-form' => 'Bentuk',
                    'unit' => 'Satuan',
                    'manufacturer' => 'Produsen',
                    'purchase-price' => 'Harga Beli',
                    'selling-price' => 'Harga Jual',
                    'margin' => 'Margin',
                    'tax' => 'Pajak',
                    'rack' => 'Rak',
                    'minimum-stock' => 'Stok Minimum',
                    'status' => 'Status',
                ] as $key => $label)
                    <div>
                        <p class="text-sm text-gray-500">{{ $label }}</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-medicine-detail-{{ $key }}>-</p>
                    </div>
                @endforeach
                <div class="md:col-span-4">
                    <p class="text-sm text-gray-500">Catatan</p>
                    <p class="mt-1 text-sm text-gray-800" data-medicine-detail-notes>-</p>
                </div>
            </div>
        </div>
    </div>

    <script src="{{ asset('js/modules/medicine.js') }}"></script>
@endsection
