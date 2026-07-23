<?php $__env->startSection('breadcrumb', 'Hak Akses / Peran'); ?>
<?php $__env->startSection('page-title', 'Peran'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.RoleModule = {
            datatableUrl: <?php echo json_encode(route('roles.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('roles.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('roles'), 15, 512) ?>,
            canCreate: <?php echo json_encode(auth()->user()->can('create', App\Models\Role::class), 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Role</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola role dan assignment permission.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Role::class)): ?>
                <button type="button" data-role-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Role
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="role-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                    <select id="role-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <option value="System">System</option>
                        <option value="Custom">Custom</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="roles-table" class="w-full min-w-[920px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Permission</th>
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

    <div data-role-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-role-modal-title>Tambah Role</h3>
                <button type="button" data-role-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('roles.store')); ?>" data-role-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-role-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="role-name" class="mb-1 block text-sm font-medium text-gray-700">Kode Role</label>
                        <input id="role-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="role-display-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Role</label>
                        <input id="role-display-name" name="display_name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="display_name"></p>
                    </div>
                </div>

                <div>
                    <label for="role-description" class="mb-1 block text-sm font-medium text-gray-700">Deskripsi</label>
                    <textarea id="role-description" name="description" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="description"></p>
                </div>

                <div>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <label class="block text-sm font-medium text-gray-700">Permission</label>
                        <button type="button" data-role-toggle-permissions class="rounded border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Pilih Semua
                        </button>
                    </div>
                    <p class="mb-3 hidden text-sm text-red-600" data-error-for="permission_ids"></p>

                    <div class="max-h-80 overflow-y-auto rounded border border-gray-200">
                        <?php $__currentLoopData = $groupedPermissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module => $permissions): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="border-b border-gray-200 p-4 last:border-b-0">
                                <p class="mb-3 text-sm font-semibold capitalize text-gray-800"><?php echo e(str_replace('_', ' ', $module)); ?></p>
                                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                    <?php $__currentLoopData = $permissions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $permission): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <label class="flex items-start gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                            <input type="checkbox" name="permission_ids[]" value="<?php echo e($permission->id); ?>" class="mt-0.5 size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                            <span>
                                                <span class="block font-medium"><?php echo e($permission->display_name); ?></span>
                                                <span class="block text-xs text-gray-500"><?php echo e($permission->name); ?></span>
                                            </span>
                                        </label>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-role-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-role-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Peran</h3>
                <button type="button" data-role-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-4 p-5">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-role-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-role-detail-code>-</p>
                    </div>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Deskripsi</p>
                    <p class="mt-1 text-sm text-gray-800" data-role-detail-description>-</p>
                </div>
                <div>
                    <p class="mb-2 text-sm text-gray-500">Permission</p>
                    <div class="flex flex-wrap gap-2" data-role-detail-permissions></div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/role.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/access/roles/index.blade.php ENDPATH**/ ?>