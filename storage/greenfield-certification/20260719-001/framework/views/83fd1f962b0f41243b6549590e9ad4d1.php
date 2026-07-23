<?php $__env->startSection('breadcrumb', 'Bisnis / Poin Loyalitas'); ?>
<?php $__env->startSection('page-title', 'Poin Loyalitas'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.LoyaltyPointModule = {
            datatableUrl: <?php echo json_encode(route('loyalty-points.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('loyalty-points.store'), 15, 512) ?>,
            expireUrl: <?php echo json_encode(route('loyalty-points.expire'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Loyalty Point</h2>
                <p class="mt-1 text-sm text-gray-500">Pantau perolehan, penukaran, kadaluarsa, histori, dan saldo poin member pasien.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\LoyaltyPointTransaction::class)): ?>
                <div class="flex flex-wrap gap-2">
                    <button type="button" data-loyalty-expire class="rounded border border-amber-200 px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50">
                        Proses Kadaluarsa
                    </button>
                    <button type="button" data-loyalty-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Transaksi Poin
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-3">
                <div>
                    <label for="loyalty-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                    <select id="loyalty-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="loyalty-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                    <select id="loyalty-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table id="loyalty-points-table" class="w-full min-w-[1180px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Waktu</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">No. Member</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Poin</th>
                            <th class="px-3 py-3">Saldo Awal</th>
                            <th class="px-3 py-3">Saldo Akhir</th>
                            <th class="px-3 py-3">Expired</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Dibuat Oleh</th>
                            <th class="px-3 py-3">Keterangan</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </section>

    <div data-loyalty-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Transaksi Poin</h3>
                <button type="button" data-loyalty-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-loyalty-form method="POST" action="<?php echo e(route('loyalty-points.store')); ?>" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>

                <div class="grid gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-gray-700">Member</label>
                        <select name="patient_membership_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih member</option>
                            <?php $__currentLoopData = $memberships; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $membership): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($membership->id); ?>">
                                    <?php echo e($membership->member_number); ?> - <?php echo e($membership->patient?->name); ?> (<?php echo e($membership->level?->name); ?>, <?php echo e(number($membership->point_balance)); ?> poin)
                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_membership_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tipe Transaksi</label>
                        <select name="type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="type"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Poin</label>
                        <input name="points" type="number" min="1" value="1" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="points"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Expired</label>
                        <input name="expires_at" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="expires_at"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Referensi</label>
                        <input name="reference_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="reference_number"></p>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Keterangan</label>
                    <textarea name="description" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="description"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-loyalty-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/loyalty-point.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/loyalty-points/index.blade.php ENDPATH**/ ?>