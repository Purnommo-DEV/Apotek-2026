<?php $__env->startSection('breadcrumb', 'Operasional / Persetujuan'); ?>
<?php $__env->startSection('page-title', 'Persetujuan'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.ApprovalModule = {
            datatableUrl: <?php echo json_encode(route('approvals.datatable'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('approvals'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Approval Operasional</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola request approval stock minus POS, produk wajib resep, dan penyesuaian stok.</p>
            </div>
            <div class="rounded border border-amber-100 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                Request pending harus di-approve atau reject sebelum transaksi dilanjutkan.
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="approval-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="approval-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>" <?php if($value === 'pending'): echo 'selected'; endif; ?>><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="approval-module-filter" class="mb-1 block text-sm font-medium text-gray-700">Modul</label>
                    <select id="approval-module-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $modules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="approvals-table" class="w-full min-w-[1320px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">ID</th>
                            <th class="px-3 py-3">Waktu</th>
                            <th class="px-3 py-3">Modul</th>
                            <th class="px-3 py-3">Approval</th>
                            <th class="px-3 py-3">Matrix</th>
                            <th class="px-3 py-3">Diminta Oleh</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Diproses Oleh</th>
                            <th class="px-3 py-3">Diproses Pada</th>
                            <th class="px-3 py-3">Ringkasan</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-approval-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Persetujuan</h3>
                <button type="button" data-approval-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">ID</p>
                        <p class="mt-1 font-semibold text-gray-900" data-approval-detail-id>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Modul</p>
                        <p class="mt-1 font-semibold text-gray-900" data-approval-detail-module>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Jenis</p>
                        <p class="mt-1 font-semibold text-gray-900" data-approval-detail-action>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-approval-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Matrix</p>
                        <p class="mt-1 text-sm text-gray-800" data-approval-detail-matrix>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Diminta Oleh</p>
                        <p class="mt-1 text-sm text-gray-800" data-approval-detail-requester>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Diproses Oleh</p>
                        <p class="mt-1 text-sm text-gray-800" data-approval-detail-approver>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Diproses Pada</p>
                        <p class="mt-1 text-sm text-gray-800" data-approval-detail-approved-at>-</p>
                    </div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Alasan</p>
                    <p class="mt-1 text-sm text-gray-800" data-approval-detail-reason>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Approval</p>
                    <p class="mt-1 text-sm text-gray-800" data-approval-detail-notes>-</p>
                </div>

                <div>
                    <p class="mb-2 text-sm font-semibold text-gray-900">Payload</p>
                    <div class="overflow-x-auto rounded border border-gray-200">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 bg-gray-50 text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Field</th>
                                    <th class="px-3 py-3">Nilai</th>
                                </tr>
                            </thead>
                            <tbody data-approval-detail-payload></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/approval.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/approvals/index.blade.php ENDPATH**/ ?>