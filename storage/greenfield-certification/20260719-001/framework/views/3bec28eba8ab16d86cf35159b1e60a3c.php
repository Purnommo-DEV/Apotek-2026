<?php $__env->startSection('breadcrumb', 'Klinik / Antrian'); ?>
<?php $__env->startSection('page-title', 'Antrian'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.QueueModule = {
            summaryUrl: <?php echo json_encode(route('queues.summary'), 15, 512) ?>,
            datatableUrl: <?php echo json_encode(route('queues.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('queues.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('queues'), 15, 512) ?>,
            today: <?php echo json_encode($today, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Antrian Klinik</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola nomor antrian harian per cabang, dokter, dan shift.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\PatientQueue::class)): ?>
                <button type="button" data-queue-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Ambil Nomor
                </button>
            <?php endif; ?>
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
                    <input id="queue-date-filter" type="date" value="<?php echo e($today); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="queue-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="queue-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="queue-doctor-filter" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                    <select id="queue-doctor-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $doctors; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doctor): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($doctor->id); ?>"><?php echo e($doctor->code); ?> - <?php echo e($doctor->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="queue-shift-filter" class="mb-1 block text-sm font-medium text-gray-700">Shift</label>
                    <select id="queue-shift-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $shiftSessions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $session): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($session->id); ?>" data-branch="<?php echo e($session->branch_id); ?>"><?php echo e($session->branch?->code); ?> - <?php echo e($session->shift?->name); ?> - <?php echo e(date_id($session->shift_date)); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="queue-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="queue-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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

            <form method="POST" action="<?php echo e(route('queues.store')); ?>" data-queue-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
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
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label for="queue-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="queue-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?> - <?php echo e($patient->phone ?: '-'); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>
                    <div>
                        <label for="queue-doctor-id" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                        <select id="queue-doctor-id" name="doctor_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa dokter</option>
                            <?php $__currentLoopData = $doctors; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doctor): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($doctor->id); ?>"><?php echo e($doctor->code); ?> - <?php echo e($doctor->name); ?> - <?php echo e($doctor->specialization ?: '-'); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="doctor_id"></p>
                    </div>
                    <div>
                        <label for="queue-shift-session-id" class="mb-1 block text-sm font-medium text-gray-700">Shift</label>
                        <select id="queue-shift-session-id" name="shift_session_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa shift</option>
                            <?php $__currentLoopData = $shiftSessions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $session): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($session->id); ?>" data-branch="<?php echo e($session->branch_id); ?>"><?php echo e($session->branch?->code); ?> - <?php echo e($session->shift?->name); ?> - <?php echo e(date_id($session->shift_date)); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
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

    <script src="<?php echo e(asset('js/modules/queue.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/queues/index.blade.php ENDPATH**/ ?>