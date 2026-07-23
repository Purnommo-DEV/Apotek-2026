<?php $__env->startSection('breadcrumb', 'Operasional / Shift'); ?>
<?php $__env->startSection('page-title', 'Shift'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.ShiftModule = {
            datatableUrl: <?php echo json_encode(route('shifts.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('shifts.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('shifts'), 15, 512) ?>,
            sessionDatatableUrl: <?php echo json_encode(route('shifts.sessions.datatable'), 15, 512) ?>,
            sessionStoreUrl: <?php echo json_encode(route('shifts.sessions.store'), 15, 512) ?>,
            sessionBaseUrl: <?php echo json_encode(url('shifts/sessions'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Manajemen Shift</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola master jam kerja, SIP aktif harian, pembukaan, penutupan, dan histori shift cabang.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Shift::class)): ?>
                    <button type="button" data-shift-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Tambah Shift
                    </button>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'shifts.create')): ?>
                    <button type="button" data-session-open class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Buka Shift
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-shift-tab="master" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Master Shift
                </button>
                <button type="button" data-shift-tab="sessions" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Shift Harian
                </button>
            </div>

            <div data-shift-panel="master" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="shift-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="shift-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="shifts-table" class="w-full min-w-[980px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Jam</th>
                                <th class="px-3 py-3">Lintas Hari</th>
                                <th class="px-3 py-3">Sesi</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Diperbarui</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-shift-panel="sessions" class="hidden space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="session-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="session-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="session-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="session-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $sessionStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="session-date-filter" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Shift</label>
                        <input id="session-date-filter" type="date" value="<?php echo e(now()->toDateString()); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="shift-sessions-table" class="w-full min-w-[1280px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Shift</th>
                                <th class="px-3 py-3">Jam</th>
                                <th class="px-3 py-3">Petugas</th>
                                <th class="px-3 py-3">Apoteker SIP</th>
                                <th class="px-3 py-3">No. SIP</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Dibuka</th>
                                <th class="px-3 py-3">Ditutup</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-shift-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-shift-modal-title>Tambah Shift</h3>
                <button type="button" data-shift-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('shifts.store')); ?>" data-shift-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-shift-method>
                <input type="hidden" name="is_cross_day" value="0">

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="shift-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Shift</label>
                        <input id="shift-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="shift-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Shift</label>
                        <input id="shift-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="shift-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="shift-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="shift-start-time" class="mb-1 block text-sm font-medium text-gray-700">Jam Mulai</label>
                        <input id="shift-start-time" name="start_time" type="time" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="start_time"></p>
                    </div>

                    <div>
                        <label for="shift-end-time" class="mb-1 block text-sm font-medium text-gray-700">Jam Selesai</label>
                        <input id="shift-end-time" name="end_time" type="time" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="end_time"></p>
                    </div>

                    <div>
                        <label class="mb-1 flex items-center gap-1 text-sm font-medium text-gray-700">
                            Lintas Hari
                            <span title="Aktifkan jika jam selesai berada di tanggal berikutnya." class="inline-flex size-4 items-center justify-center rounded-full bg-gray-200 text-[10px] font-bold text-gray-600">i</span>
                        </label>
                        <label class="flex items-center gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">
                            <input name="is_cross_day" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            Shift melewati tengah malam
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Contoh: shift malam 22:00 sampai 06:00. Tanggal shift tetap tanggal mulai, jam selesai dihitung pada hari berikutnya.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="is_cross_day"></p>
                    </div>
                </div>

                <div>
                    <label for="shift-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="shift-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-shift-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-session-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Buka Shift Harian</h3>
                <button type="button" data-session-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('shifts.sessions.store')); ?>" data-session-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="session-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="session-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="session-shift-id" class="mb-1 block text-sm font-medium text-gray-700">Shift</label>
                        <select id="session-shift-id" name="shift_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih shift</option>
                            <?php $__currentLoopData = $activeShifts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $shift): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($shift->id); ?>"><?php echo e($shift->code); ?> - <?php echo e($shift->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="shift_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="session-user-id" class="mb-1 block text-sm font-medium text-gray-700">Petugas</label>
                        <select id="session-user-id" name="user_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih petugas</option>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="user_id"></p>
                    </div>

                    <div>
                        <label for="session-pharmacist-id" class="mb-1 block text-sm font-medium text-gray-700">Apoteker SIP</label>
                        <select id="session-pharmacist-id" name="pharmacist_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa apoteker</option>
                            <?php $__currentLoopData = $pharmacists; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pharmacist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($pharmacist->id); ?>"><?php echo e($pharmacist->name); ?> - <?php echo e($pharmacist->sip_number); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="pharmacist_id"></p>
                    </div>

                    <div>
                        <label for="session-shift-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Shift</label>
                        <input id="session-shift-date" name="shift_date" type="date" value="<?php echo e(now()->toDateString()); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="shift_date"></p>
                    </div>
                </div>

                <div>
                    <label for="session-opening-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Pembukaan</label>
                    <textarea id="session-opening-notes" name="opening_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="opening_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-session-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Membuka..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Buka Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-session-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Shift Harian</h3>
                <button type="button" data-session-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Tanggal</p>
                        <p class="mt-1 font-semibold text-gray-900" data-session-detail-date>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Cabang</p>
                        <p class="mt-1 font-semibold text-gray-900" data-session-detail-branch>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Shift</p>
                        <p class="mt-1 font-semibold text-gray-900" data-session-detail-shift>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-session-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Jam</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-time>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Petugas</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-user>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Apoteker SIP</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-pharmacist>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">No. SIP</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-sip>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-gray-500">Dibuka</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-opened>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Ditutup</p>
                        <p class="mt-1 text-sm text-gray-800" data-session-detail-closed>-</p>
                    </div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Pembukaan</p>
                    <p class="mt-1 text-sm text-gray-800" data-session-detail-opening-notes>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Penutupan</p>
                    <p class="mt-1 text-sm text-gray-800" data-session-detail-closing-notes>-</p>
                </div>
            </div>
        </div>
    </div>

    <div data-session-close-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-xl rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Tutup Shift Harian</h3>
                <button type="button" data-session-close-cancel class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-session-close-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <p class="text-sm text-gray-600" data-session-close-summary>-</p>

                <div>
                    <label for="session-closing-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Penutupan</label>
                    <textarea id="session-closing-notes" name="closing_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="closing_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-session-close-cancel class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menutup..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Tutup Shift
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/shift.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/shifts/index.blade.php ENDPATH**/ ?>