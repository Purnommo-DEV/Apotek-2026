@extends('layouts.app')

@section('breadcrumb', 'Klinik / Pemeriksaan')
@section('page-title', 'Pemeriksaan')

@section('content')
    <script>
        window.ExaminationModule = {
            datatableUrl: @json(route('examinations.datatable')),
            storeUrl: @json(route('examinations.store')),
            baseUrl: @json(url('examinations')),
            today: @json($today),
            now: @json($now),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Pemeriksaan Dokter</h2>
                <p class="mt-1 text-sm text-gray-500">Catat SOAP, vital sign, diagnosa ICD-ready, tindakan, edukasi, obat, dan kontrol.</p>
            </div>

            @can('create', App\Models\MedicalExamination::class)
                <button type="button" data-examination-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Buat Pemeriksaan
                </button>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-5">
                <div>
                    <label for="examination-date-filter" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                    <input id="examination-date-filter" type="date" value="{{ $today }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="examination-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="examination-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="examination-doctor-filter" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                    <select id="examination-doctor-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($doctors as $doctor)
                            <option value="{{ $doctor->id }}">{{ $doctor->code }} - {{ $doctor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="examination-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                    <select id="examination-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($patients as $patient)
                            <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="examination-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="examination-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="examinations-table" class="w-full min-w-[1320px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No.</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Dokter</th>
                            <th class="px-3 py-3">No. RM</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Antrian</th>
                            <th class="px-3 py-3">Diagnosa</th>
                            <th class="px-3 py-3">ICD</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Selesai</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-examination-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-examination-modal-title>Buat Pemeriksaan</h3>
                <button type="button" data-examination-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('examinations.store') }}" data-examination-form class="space-y-5 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-examination-method>
                <input type="hidden" name="status" value="draft">

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Pemeriksaan</label>
                        <input name="examination_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="examination_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input name="examination_date" type="datetime-local" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="examination_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Antrian</label>
                        <select name="patient_queue_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa antrian</option>
                            @foreach ($queues as $queue)
                                <option value="{{ $queue->id }}" data-branch="{{ $queue->branch_id }}" data-patient="{{ $queue->patient_id }}" data-doctor="{{ $queue->doctor_id }}" data-visit="{{ $queue->patient_visit_id }}">{{ $queue->queue_number }} - {{ $queue->patient?->name }} - {{ $queue->doctor?->name ?: '-' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_queue_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }} - {{ $patient->phone ?: '-' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                        <select name="doctor_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih dokter</option>
                            @foreach ($doctors as $doctor)
                                <option value="{{ $doctor->id }}">{{ $doctor->code }} - {{ $doctor->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="doctor_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">ID Kunjungan</label>
                        <input name="patient_visit_id" type="number" min="1" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_visit_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="space-y-3">
                        <h4 class="text-sm font-semibold text-gray-900">Subjective</h4>
                        <textarea name="subjective_complaint" rows="3" placeholder="Keluhan" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="hidden text-sm text-red-600" data-error-for="subjective_complaint"></p>
                        <textarea name="subjective_disease_history" rows="2" placeholder="Riwayat penyakit" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <textarea name="subjective_allergy_history" rows="2" placeholder="Riwayat alergi" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    </div>

                    <div class="space-y-3">
                        <h4 class="text-sm font-semibold text-gray-900">Objective</h4>
                        <div class="grid gap-3 md:grid-cols-3">
                            <input name="blood_pressure" type="text" placeholder="TD" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="weight_kg" type="number" step="0.01" placeholder="BB kg" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="height_cm" type="number" step="0.01" placeholder="TB cm" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="temperature_celsius" type="number" step="0.01" placeholder="Suhu" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="pulse_per_minute" type="number" placeholder="Nadi" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="oxygen_saturation" type="number" placeholder="SpO2" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="respiration_per_minute" type="number" placeholder="Respirasi" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <div class="space-y-3">
                        <h4 class="text-sm font-semibold text-gray-900">Assessment</h4>
                        <textarea name="assessment_diagnosis" rows="3" placeholder="Diagnosa" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="hidden text-sm text-red-600" data-error-for="assessment_diagnosis"></p>
                        <div class="grid gap-3 md:grid-cols-2">
                            <input name="icd_code" type="text" placeholder="ICD Code" class="rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <input name="icd_name" type="text" placeholder="Nama ICD" class="rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        </div>
                    </div>

                    <div class="space-y-3">
                        <h4 class="text-sm font-semibold text-gray-900">Plan</h4>
                        <textarea name="plan_treatment" rows="2" placeholder="Tindakan" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <textarea name="plan_education" rows="2" placeholder="Edukasi" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <textarea name="plan_medication" rows="2" placeholder="Obat" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <textarea name="plan_control" rows="2" placeholder="Kontrol" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <input name="control_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    </div>
                </div>

                <textarea name="notes" rows="2" placeholder="Catatan internal" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-examination-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/examination.js') }}"></script>
@endsection
