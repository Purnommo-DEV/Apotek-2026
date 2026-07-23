<?php $__env->startSection('breadcrumb', 'Master / Cabang'); ?>
<?php $__env->startSection('page-title', 'Cabang'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.BranchModule = {
            datatableUrl: <?php echo json_encode(route('branches.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('branches.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('branches'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Cabang</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola data cabang, jam operasional, dan mapping user.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Branch::class)): ?>
                <button type="button" data-branch-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Cabang
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="branch-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="branch-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="branch-city-filter" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                    <input id="branch-city-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="branches-table" class="w-full min-w-[1040px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Telepon</th>
                            <th class="px-3 py-3">Kota</th>
                            <th class="px-3 py-3">Alamat</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Diperbarui</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-branch-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-branch-modal-title>Tambah Cabang</h3>
                <button type="button" data-branch-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('branches.store')); ?>" data-branch-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-branch-method>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="branch-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Cabang</label>
                        <input id="branch-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="branch-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Cabang</label>
                        <input id="branch-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="branch-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input id="branch-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>

                    <div>
                        <label for="branch-city" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                        <input id="branch-city" name="city" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="city"></p>
                    </div>

                    <div>
                        <label for="branch-province" class="mb-1 block text-sm font-medium text-gray-700">Provinsi</label>
                        <input id="branch-province" name="province" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="province"></p>
                    </div>

                    <div>
                        <label for="branch-postal-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Pos</label>
                        <input id="branch-postal-code" name="postal_code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="postal_code"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_220px]">
                    <div>
                        <label for="branch-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                        <textarea id="branch-address" name="address" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                    </div>

                    <div>
                        <label for="branch-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="branch-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="branch-users" class="mb-1 block text-sm font-medium text-gray-700">User Cabang</label>
                        <select id="branch-users" name="user_ids[]" multiple class="w-full" data-branch-users>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="user_ids"></p>
                    </div>

                    <div>
                        <label for="branch-primary-user" class="mb-1 block text-sm font-medium text-gray-700">User Utama</label>
                        <select id="branch-primary-user" name="primary_user_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-branch-primary-user>
                            <option value="">Tidak ada</option>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="primary_user_id"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-3">
                        <p class="text-sm font-medium text-gray-700">Jam Operasional</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="operating_hours"></p>
                    </div>

                    <div class="grid gap-3 md:grid-cols-2">
                        <?php $__currentLoopData = $days; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dayIndex => $dayName): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="rounded border border-gray-200 p-3">
                                <input type="hidden" name="operating_hours[<?php echo e($dayIndex); ?>][day_of_week]" value="<?php echo e($dayIndex); ?>">
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <p class="text-sm font-semibold text-gray-800"><?php echo e($dayName); ?></p>
                                    <label class="flex items-center gap-2 text-sm text-gray-700">
                                        <input type="hidden" name="operating_hours[<?php echo e($dayIndex); ?>][is_closed]" value="0">
                                        <input type="checkbox" name="operating_hours[<?php echo e($dayIndex); ?>][is_closed]" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" data-branch-closed="<?php echo e($dayIndex); ?>">
                                        Tutup
                                    </label>
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-500">Buka</label>
                                        <input type="time" name="operating_hours[<?php echo e($dayIndex); ?>][open_time]" value="08:00" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-branch-open="<?php echo e($dayIndex); ?>">
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-gray-500">Tutup</label>
                                        <input type="time" name="operating_hours[<?php echo e($dayIndex); ?>][close_time]" value="21:00" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-branch-close-time="<?php echo e($dayIndex); ?>">
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-branch-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-branch-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Cabang</h3>
                <button type="button" data-branch-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-branch-detail-code>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-branch-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-branch-detail-status>-</p>
                    </div>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Alamat</p>
                    <p class="mt-1 text-sm text-gray-800" data-branch-detail-address>-</p>
                </div>
                <div>
                    <p class="mb-2 text-sm text-gray-500">User Cabang</p>
                    <div class="flex flex-wrap gap-2" data-branch-detail-users></div>
                </div>
                <div>
                    <p class="mb-2 text-sm text-gray-500">Jam Operasional</p>
                    <div class="grid gap-2 md:grid-cols-2" data-branch-detail-hours></div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/branch.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/branches/index.blade.php ENDPATH**/ ?>