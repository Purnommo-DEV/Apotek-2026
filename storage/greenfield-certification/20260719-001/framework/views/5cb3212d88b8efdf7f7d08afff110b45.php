<?php $__env->startSection('breadcrumb', 'Sistem / Jejak Audit'); ?>
<?php $__env->startSection('page-title', 'Jejak Audit'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.AuditTrailModule = {
            datatableUrl: <?php echo json_encode(route('audit-trails.datatable'), 15, 512) ?>,
            today: <?php echo json_encode($today, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <h2 class="text-base font-semibold text-gray-900">Jejak Audit</h2>
            <p class="mt-1 text-sm text-gray-500">Jejak masuk, keluar, perubahan data, persetujuan, transaksi, pemeriksaan, dan resep.</p>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-5">
                <div>
                    <label for="audit-event-filter" class="mb-1 block text-sm font-medium text-gray-700">Peristiwa</label>
                    <select id="audit-event-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $eventOptions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $event): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($event['value']); ?>" title="<?php echo e($event['value']); ?>"><?php echo e($event['label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="audit-module-filter" class="mb-1 block text-sm font-medium text-gray-700">Modul</label>
                    <select id="audit-module-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $modules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($module); ?>"><?php echo e($module); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="audit-user-filter" class="mb-1 block text-sm font-medium text-gray-700">Pengguna</label>
                    <select id="audit-user-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="audit-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                    <input id="audit-from-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="audit-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                    <input id="audit-to-filter" type="date" value="<?php echo e($today); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="audit-trails-table" class="w-full min-w-[1280px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Waktu</th>
                            <th class="px-3 py-3">Pengguna</th>
                            <th class="px-3 py-3">Peristiwa</th>
                            <th class="px-3 py-3">Tindakan</th>
                            <th class="px-3 py-3">Modul</th>
                            <th class="px-3 py-3">Target</th>
                            <th class="px-3 py-3">Perubahan</th>
                            <th class="px-3 py-3">IP</th>
                            <th class="px-3 py-3">Deskripsi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <script src="<?php echo e(asset('js/modules/audit-trail.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/audit-trails/index.blade.php ENDPATH**/ ?>