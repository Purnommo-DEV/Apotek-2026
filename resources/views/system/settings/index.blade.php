@extends('layouts.app')

@section('breadcrumb', 'Sistem / Pengaturan')
@section('page-title', 'Pengaturan Sistem')

@section('content')
    <script>
        window.SystemSettingModule = {
            updateUrl: @json(route('settings.update')),
            backupUrl: @json(route('settings.backups.store')),
            restoreUrl: @json(route('settings.restore')),
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Pengaturan Sistem</h2>
                <p class="mt-1 text-sm text-gray-500">Konfigurasi dasar aplikasi untuk operasional apotek dan klinik.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                @can('createBackup', App\Models\SystemSetting::class)
                    <button type="button" data-setting-backup class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Backup Database
                    </button>
                @endcan
                @can('restoreBackup', App\Models\SystemSetting::class)
                    <button type="button" data-setting-restore-open class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Restore Database
                    </button>
                @endcan
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <div class="flex gap-2 overflow-x-auto" data-setting-tabs>
                    @foreach ($groupedSettings as $group => $settings)
                        <button type="button" data-setting-tab="{{ $group }}" class="whitespace-nowrap rounded px-3 py-2 text-sm font-medium {{ $loop->first ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50' }}">
                            {{ $groupLabels[$group] ?? str($group)->headline() }}
                        </button>
                    @endforeach
                </div>
            </div>

            <form method="POST" action="{{ route('settings.update') }}" enctype="multipart/form-data" data-setting-form class="p-4">
                @csrf

                @foreach ($groupedSettings as $group => $settings)
                    <div data-setting-panel="{{ $group }}" class="{{ $loop->first ? '' : 'hidden' }}">
                        <div class="grid gap-4 md:grid-cols-2">
                            @foreach ($settings as $setting)
                                @php
                                    $fieldId = 'setting-'.$setting->key;
                                    $value = old($setting->key, $values[$setting->key] ?? $setting->value);
                                    $definition = $definitions[$setting->key] ?? [];
                                    $description = $definition['description'] ?? null;
                                    $example = $definition['example'] ?? null;
                                    $impact = $definition['impact'] ?? null;
                                @endphp

                                <div class="{{ in_array($setting->type, ['textarea', 'image'], true) ? 'md:col-span-2' : '' }}">
                                    <label for="{{ $fieldId }}" class="mb-1 flex items-center gap-2 text-sm font-medium text-gray-700">
                                        {{ $setting->label }}
                                        @if ($description)
                                            <span title="{{ $description }} {{ $impact }}" class="inline-flex size-4 items-center justify-center rounded-full bg-blue-50 text-[10px] font-bold text-blue-700">i</span>
                                        @endif
                                    </label>

                                    @if ($setting->type === 'textarea')
                                        <textarea id="{{ $fieldId }}" name="{{ $setting->key }}" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">{{ $value }}</textarea>
                                    @elseif ($setting->type === 'select')
                                        <select id="{{ $fieldId }}" name="{{ $setting->key }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                            @foreach (($setting->options ?? []) as $option)
                                                <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($setting->type === 'boolean')
                                        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                            <input type="hidden" name="{{ $setting->key }}" value="0">
                                            <input id="{{ $fieldId }}" type="checkbox" name="{{ $setting->key }}" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" @checked((string) $value === '1')>
                                            Aktif
                                        </label>
                                    @elseif ($setting->type === 'number')
                                        <input id="{{ $fieldId }}" name="{{ $setting->key }}" type="number" value="{{ $value }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    @elseif ($setting->type === 'image')
                                        <div class="grid gap-3 md:grid-cols-[160px_minmax(0,1fr)]">
                                            <div class="flex h-24 items-center justify-center rounded border border-dashed border-gray-300 bg-gray-50">
                                                @if ($setting->publicUrl())
                                                    <img src="{{ $setting->publicUrl() }}" alt="{{ $setting->label }}" class="max-h-20 max-w-[130px] object-contain">
                                                @else
                                                    <span class="text-sm text-gray-400">Belum ada file</span>
                                                @endif
                                            </div>
                                            <input id="{{ $fieldId }}" name="{{ $setting->key }}" type="file" accept="image/*,.ico" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-blue-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                        </div>
                                    @else
                                        <input id="{{ $fieldId }}" name="{{ $setting->key }}" type="text" value="{{ $value }}" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    @endif

                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="{{ $setting->key }}"></p>
                                    @if ($description || $example || $impact)
                                        <div class="mt-2 rounded border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                            @if ($description)
                                                <p>{{ $description }}</p>
                                            @endif
                                            @if ($example)
                                                <p class="mt-1"><span class="font-semibold text-slate-700">Contoh:</span> {{ $example }}</p>
                                            @endif
                                            @if ($impact)
                                                <p class="mt-1"><span class="font-semibold text-slate-700">Dampak:</span> {{ $impact }}</p>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div class="mt-6 flex justify-end border-t border-gray-200 pt-4">
                    @can('update', App\Models\SystemSetting::class)
                        <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                            Simpan Pengaturan
                        </button>
                    @endcan
                </div>
            </form>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <h3 class="text-base font-semibold text-gray-900">Backup Terakhir</h3>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">File</th>
                            <th class="px-3 py-3">Ukuran</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Selesai</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-setting-backup-list>
                        @forelse ($backups as $backup)
                            <tr class="border-b border-gray-100">
                                <td class="px-3 py-3 font-medium text-gray-900">{{ $backup->file_name }}</td>
                                <td class="px-3 py-3">{{ number($backup->size / 1024, 1) }} KB</td>
                                <td class="px-3 py-3"><x-ui.badge variant="slate">{{ $backup->status }}</x-ui.badge></td>
                                <td class="px-3 py-3">{{ $backup->creator?->name ?? '-' }}</td>
                                <td class="px-3 py-3">{{ datetime_id($backup->completed_at) }}</td>
                                <td class="px-3 py-3">
                                    @can('createBackup', App\Models\SystemSetting::class)
                                        <a href="{{ route('settings.backups.download', $backup) }}" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                            Download
                                        </a>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-3 py-6 text-center text-sm text-gray-500">Belum ada backup.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-setting-restore-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-lg rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Restore Database</h3>
                <button type="button" data-setting-restore-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="{{ route('settings.restore') }}" enctype="multipart/form-data" data-setting-restore-form class="space-y-5 p-5">
                @csrf
                <div>
                    <label for="backup-file" class="mb-1 block text-sm font-medium text-gray-700">File Backup</label>
                    <input id="backup-file" name="backup_file" type="file" accept=".zip,application/zip,.json,application/json" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-blue-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 text-xs text-gray-500">Gunakan recovery set ZIP dari menu Backup. JSON hanya didukung untuk backup legacy yang masih terdaftar.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="backup_file"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-setting-restore-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Memproses..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Restore</button>
                </div>
            </form>
        </div>
    </div>

    <script src="{{ asset('js/modules/setting.js') }}"></script>
@endsection
