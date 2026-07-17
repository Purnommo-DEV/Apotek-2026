@extends('layouts.app')

@section('breadcrumb', 'Bisnis / Keanggotaan')
@section('page-title', 'Keanggotaan Pasien')

@section('content')
    <script>
        window.MembershipModule = {
            levelsDatatableUrl: @json(route('memberships.levels.datatable')),
            datatableUrl: @json(route('memberships.datatable')),
            historiesDatatableUrl: @json(route('memberships.histories.datatable')),
            levelStoreUrl: @json(route('memberships.levels.store')),
            memberStoreUrl: @json(route('memberships.store')),
            levelBaseUrl: @json(url('memberships/levels')),
            memberBaseUrl: @json(url('memberships')),
            today: @json(now()->toDateString()),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Membership Pasien</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola level, nomor member, status aktif, saldo poin, dan histori membership pasien.</p>
            </div>

            @can('create', App\Models\PatientMembership::class)
                <div class="flex flex-wrap gap-2">
                    <button type="button" data-level-create class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Tambah Level
                    </button>
                    <button type="button" data-member-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Registrasi Member
                    </button>
                </div>
            @endcan
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-membership-tab="members" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Data Member
                </button>
                <button type="button" data-membership-tab="levels" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Level Member
                </button>
                <button type="button" data-membership-tab="histories" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Histori
                </button>
            </div>

            <div data-membership-panel="members" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <label for="member-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="member-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="member-level-filter" class="mb-1 block text-sm font-medium text-gray-700">Level</label>
                        <select id="member-level-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            @foreach ($levels as $level)
                                <option value="{{ $level->id }}">{{ $level->code }} - {{ $level->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="memberships-table" class="w-full min-w-[1120px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">No. Member</th>
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Telepon</th>
                                <th class="px-3 py-3">Level</th>
                                <th class="px-3 py-3">Poin</th>
                                <th class="px-3 py-3">Daftar</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div data-membership-panel="levels" class="hidden space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-3">
                    <div>
                        <label for="level-active-filter" class="mb-1 block text-sm font-medium text-gray-700">Status Level</label>
                        <select id="level-active-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Tidak Aktif</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="membership-levels-table" class="w-full min-w-[920px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Minimal Poin</th>
                                <th class="px-3 py-3">Diskon</th>
                                <th class="px-3 py-3">Default</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Member</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div data-membership-panel="histories" class="hidden space-y-4 p-4">
                <div>
                    <label for="history-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                    <select id="history-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 md:max-w-md">
                        <option value="">Semua</option>
                        @foreach ($patients as $patient)
                            <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table id="membership-histories-table" class="w-full min-w-[1040px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">No. Member</th>
                                <th class="px-3 py-3">Level</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Mulai</th>
                                <th class="px-3 py-3">Selesai</th>
                                <th class="px-3 py-3">Diubah Oleh</th>
                                <th class="px-3 py-3">Catatan</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-level-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-level-modal-title>Level Member</h3>
                <button type="button" data-level-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-level-form method="POST" class="space-y-4 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-level-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Kode</label>
                        <input name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nama Level</label>
                        <input name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Minimal Poin</label>
                        <input name="min_points" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="min_points"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Diskon (%)</label>
                        <input name="discount_percent" type="number" min="0" max="100" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="discount_percent"></p>
                    </div>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    <label class="flex items-center gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <input name="is_default" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        Jadikan level default
                    </label>
                    <label class="flex items-center gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <input name="is_active" type="checkbox" value="1" checked class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        Level aktif
                    </label>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-level-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-member-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-member-modal-title>Registrasi Member</h3>
                <button type="button" data-member-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-member-form method="POST" class="space-y-4 p-5">
                @csrf
                <input type="hidden" name="_method" value="POST" data-member-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            @foreach ($patients as $patient)
                                <option value="{{ $patient->id }}">{{ $patient->patient_number }} - {{ $patient->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Level</label>
                        <select name="membership_level_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih level</option>
                            @foreach ($levels as $level)
                                <option value="{{ $level->id }}">{{ $level->code }} - {{ $level->name }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="membership_level_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Member</label>
                        <input name="member_number" type="text" placeholder="Otomatis jika kosong" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="member_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            @foreach ($statuses as $status)
                                <option value="{{ $status->value }}">{{ $status->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Daftar</label>
                        <input name="registered_at" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="registered_at"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Expired</label>
                        <input name="expired_at" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="expired_at"></p>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-member-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/membership.js') }}"></script>
@endsection
