@extends('layouts.app')

@section('breadcrumb', 'Klinik / Antrian')
@section('page-title', 'Antrian')

@section('content')
    <script>
        window.QueueModule = {
            summaryUrl: @json(route('queues.summary')),
            datatableUrl: @json(route('queues.datatable')),
            storeUrl: @json(route('queues.store')),
            baseUrl: @json(url('queues')),
            today: @json($today),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Antrian Klinik</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola nomor antrian harian per cabang, dokter, dan shift.</p>
            </div>

            @can('create', App\Models\PatientQueue::class)
                <button type="button" data-queue-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Ambil Nomor
                </button>
            @endcan
        </div>

        <div class="grid gap-3 md:grid-cols-4">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Nomor Aktif</p>
                <p class="mt-2 text-2xl font-semibold text-gray-900" data-queue-summary-active>-</p>
                <p class="mt-1 text-xs text-gray-500" data-queue-summary-active-patient>-</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Menunggu</p>
                <p class="mt-2 text-2xl font-semibold text-gray-900" data-queue-summary-waiting>0</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Selesai</p>
                <p class="mt-2 text-2xl font-semibold text-gray-900" data-queue-summary-finished>0</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Dilewati / Batal</p>
                <p class="mt-2 text-2xl font-semibold text-gray-900" data-queue-summary-alert>0</p>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-5">
                <div>
                    <label for="queue-date-filter" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                    <input id="queue-date-filter" type="date" value="{{ $today }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="queue-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="queue-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="queue-doctor-filter" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                    <select id="queue-doctor-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($doctors as $doctor)
                            <option value="{{ $doctor->id }}">{{ $doctor->code }} - {{ $doctor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="queue-shift-filter" class="mb-1 block text-sm font-medium text-gray-700">Shift</label>
                    <select id="queue-shift-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($shiftSessions as $session)
                            <option value="{{ $session->id }}" data-branch="{{ $session->branch_id }}">{{ $session->branch?->code }} - {{ $session->shift?->name }} - {{ $session->shift_date?->format('d/m/Y') }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="queue-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="queue-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status->value }}">{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="queues-table" class="w-full min-w-[1320px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Nomor</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Dokter</th>
                            <th class="px-3 py-3">Shift</th>
                            <th class="px-3 py-3">No. RM</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Telepon</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Dipanggil</th>
                            <th class="px-3 py-3">Selesai</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-queue-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Ambil Nomor Antrian</h3>
                <button type="button" data-queue-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('queues.store') }}" data-queue-form class="space-y-5 p-5">
                @csrf
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="queue-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input id="queue-date" name="queue_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="queue_date"></p>
                    </div>
                    <div>
                        <label for="queue-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="queue-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->code }} - {{ $branch->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label for="queue-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="queue-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }} - {{ $patient->phone ?: '-' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>
                    <div>
                        <label for="queue-doctor-id" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                        <select id="queue-doctor-id" name="doctor_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa dokter</option>
                            @foreach ($doctors as $doctor)
                                <option value="{{ $doctor->id }}">{{ $doctor->code }} - {{ $doctor->name }} - {{ $doctor->specialization ?: '-' }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="doctor_id"></p>
                    </div>
                    <div>
                        <label for="queue-shift-session-id" class="mb-1 block text-sm font-medium text-gray-700">Shift</label>
                        <select id="queue-shift-session-id" name="shift_session_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa shift</option>
                            @foreach ($shiftSessions as $session)
                                <option value="{{ $session->id }}" data-branch="{{ $session->branch_id }}">{{ $session->branch?->code }} - {{ $session->shift?->name }} - {{ $session->shift_date?->format('d/m/Y') }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="shift_session_id"></p>
                    </div>
                    <div>
                        <label for="queue-patient-visit-id" class="mb-1 block text-sm font-medium text-gray-700">ID Kunjungan</label>
                        <input id="queue-patient-visit-id" name="patient_visit_id" type="number" min="1" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_visit_id"></p>
                    </div>
                </div>

                <div>
                    <label for="queue-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="queue-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-queue-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/queue.js') }}"></script>
@endsection
