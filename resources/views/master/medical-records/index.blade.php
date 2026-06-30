@extends('layouts.app')

@section('breadcrumb', 'Klinik / Rekam Medis')
@section('page-title', 'Rekam Medis')

@section('content')
    <script>
        window.MedicalRecordModule = {
            timelineUrl: @json(route('medical-records.timeline')),
            summaryBaseUrl: @json(url('medical-records/patients')),
            attachmentsDatatableUrl: @json(route('medical-records.attachments.datatable')),
            auditsDatatableUrl: @json(route('medical-records.audits.datatable')),
            attachmentsStoreUrl: @json(route('medical-records.attachments.store')),
            attachmentsBaseUrl: @json(url('medical-records/attachments')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm lg:flex-row lg:items-end lg:justify-between">
            <div class="grid flex-1 gap-3 md:grid-cols-4">
                <div class="md:col-span-2">
                    <label for="medical-record-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                    <select id="medical-record-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih pasien</option>
                        @foreach ($patients as $patient)
                            <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }} - {{ $patient->phone ?: '-' }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="medical-record-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Timeline</label>
                    <select id="medical-record-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <option value="visit">Kunjungan</option>
                        <option value="examination">Pemeriksaan</option>
                        <option value="prescription">Resep</option>
                        <option value="attachment">Lampiran</option>
                    </select>
                </div>

                <div>
                    <label for="medical-record-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori Lampiran</label>
                    <select id="medical-record-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}">{{ $category->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            @can('create', App\Models\MedicalRecordAttachment::class)
                <button type="button" data-medical-record-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Upload Lampiran
                </button>
            @endcan
        </div>

        <div class="grid gap-4 lg:grid-cols-4" data-medical-record-summary>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm lg:col-span-2">
                <p class="text-xs font-medium uppercase text-gray-500">Pasien</p>
                <p class="mt-2 text-lg font-semibold text-gray-900" data-summary-patient>Pilih pasien</p>
                <p class="mt-1 text-sm text-gray-500" data-summary-meta>-</p>
                <p class="mt-3 text-sm text-red-600" data-summary-allergy>-</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-medium uppercase text-gray-500">Aktivitas</p>
                <p class="mt-2 text-sm text-gray-600"><span class="font-semibold text-gray-900" data-summary-visits>0</span> kunjungan</p>
                <p class="mt-1 text-sm text-gray-600"><span class="font-semibold text-gray-900" data-summary-examinations>0</span> pemeriksaan</p>
                <p class="mt-1 text-sm text-gray-600"><span class="font-semibold text-gray-900" data-summary-prescriptions>0</span> resep</p>
                <p class="mt-1 text-sm text-gray-600"><span class="font-semibold text-gray-900" data-summary-attachments>0</span> lampiran</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-xs font-medium uppercase text-gray-500">Pemeriksaan Terakhir</p>
                <p class="mt-2 text-sm font-semibold text-gray-900" data-summary-latest-number>-</p>
                <p class="mt-1 text-sm text-gray-600" data-summary-latest-date>-</p>
                <p class="mt-1 text-sm text-gray-600" data-summary-latest-doctor>-</p>
                <p class="mt-1 text-sm text-gray-600" data-summary-latest-diagnosis>-</p>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 py-3">
                <button type="button" data-record-tab="timeline" class="rounded bg-blue-600 px-3 py-2 text-sm font-semibold text-white">Timeline</button>
                <button type="button" data-record-tab="attachments" class="rounded px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100">Lampiran</button>
                <button type="button" data-record-tab="audit" class="rounded px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-100">Audit</button>
            </div>

            <div data-record-panel="timeline" class="p-4">
                <div class="mb-4 grid gap-3 md:grid-cols-2">
                    <div>
                        <label for="medical-record-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                        <input id="medical-record-from-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    </div>
                    <div>
                        <label for="medical-record-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                        <input id="medical-record-to-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    </div>
                </div>
                <div data-medical-record-timeline class="space-y-3">
                    <div class="rounded border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Pilih pasien untuk melihat timeline.</div>
                </div>
            </div>

            <div data-record-panel="attachments" class="hidden p-4">
                <div class="overflow-x-auto">
                    <table id="medical-record-attachments-table" class="w-full min-w-[1180px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Judul</th>
                                <th class="px-3 py-3">Kategori</th>
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Referensi</th>
                                <th class="px-3 py-3">File</th>
                                <th class="px-3 py-3">Ukuran</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Upload</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-record-panel="audit" class="hidden p-4">
                <div class="overflow-x-auto">
                    <table id="medical-record-audits-table" class="w-full min-w-[960px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Waktu</th>
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Aksi</th>
                                <th class="px-3 py-3">User</th>
                                <th class="px-3 py-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-medical-record-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-medical-record-modal-title>Upload Lampiran</h3>
                <button type="button" data-medical-record-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" enctype="multipart/form-data" data-medical-record-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-medical-record-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medical-record-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="medical-record-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>

                    <div>
                        <label for="medical-record-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="medical-record-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="medical-record-examination-id" class="mb-1 block text-sm font-medium text-gray-700">Pemeriksaan</label>
                        <select id="medical-record-examination-id" name="medical_examination_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa pemeriksaan</option>
                            @foreach ($examinations as $examination)
                                <option value="{{ $examination->id }}" data-patient="{{ $examination->patient_id }}">{{ $examination->examination_number }} - {{ $examination->patient?->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medical_examination_id"></p>
                    </div>

                    <div>
                        <label for="medical-record-visit-id" class="mb-1 block text-sm font-medium text-gray-700">Kunjungan</label>
                        <select id="medical-record-visit-id" name="patient_visit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa kunjungan</option>
                            @foreach ($visits as $visit)
                                <option value="{{ $visit->id }}" data-patient="{{ $visit->patient_id }}">{{ $visit->visit_number }} - {{ $visit->patient?->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_visit_id"></p>
                    </div>

                    <div>
                        <label for="medical-record-prescription-id" class="mb-1 block text-sm font-medium text-gray-700">Resep</label>
                        <select id="medical-record-prescription-id" name="prescription_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa resep</option>
                            @foreach ($prescriptions as $prescription)
                                <option value="{{ $prescription->id }}" data-patient="{{ $prescription->patient_id }}">{{ $prescription->prescription_number }} - {{ $prescription->patient?->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="prescription_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medical-record-title" class="mb-1 block text-sm font-medium text-gray-700">Judul</label>
                        <input id="medical-record-title" name="title" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="title"></p>
                    </div>

                    <div>
                        <label for="medical-record-category" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                        <select id="medical-record-category" name="category" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($categories as $category)
                                <option value="{{ $category->value }}">{{ $category->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="category"></p>
                    </div>
                </div>

                <div>
                    <label for="medical-record-file" class="mb-1 block text-sm font-medium text-gray-700">File</label>
                    <input id="medical-record-file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 text-xs text-gray-500" data-current-file></p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="file"></p>
                </div>

                <div>
                    <label for="medical-record-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="medical-record-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-medical-record-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/medical-record.js') }}"></script>
@endsection
