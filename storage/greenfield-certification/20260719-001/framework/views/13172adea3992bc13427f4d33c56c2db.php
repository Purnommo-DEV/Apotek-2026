<?php $__env->startSection('breadcrumb', 'Master / Pengguna'); ?>
<?php $__env->startSection('page-title', 'Pengguna'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.UserModule = {
            datatableUrl: <?php echo json_encode(route('users.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('users.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('users'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar User</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola akun, role, cabang, status, reset password, dan histori login.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\User::class)): ?>
                <button type="button" data-user-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah User
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="user-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="user-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="user-role-filter" class="mb-1 block text-sm font-medium text-gray-700">Role</label>
                    <select id="user-role-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $role): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($role->id); ?>"><?php echo e($role->display_name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="user-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="user-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="users-table" class="w-full min-w-[1080px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Email</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Role</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Login Terakhir</th>
                            <th class="px-3 py-3">Diperbarui</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-user-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-user-modal-title>Tambah User</h3>
                <button type="button" data-user-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('users.store')); ?>" data-user-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-user-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="user-name" class="mb-1 block text-sm font-medium text-gray-700">Nama</label>
                        <input id="user-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="user-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                        <input id="user-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2" data-user-password-fields>
                    <div>
                        <label for="user-password" class="mb-1 block text-sm font-medium text-gray-700">Password Awal</label>
                        <input id="user-password" name="password" type="password" autocomplete="new-password" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="password"></p>
                    </div>

                    <div>
                        <label for="user-password-confirmation" class="mb-1 block text-sm font-medium text-gray-700">Konfirmasi Password</label>
                        <input id="user-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="password_confirmation"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-[220px_minmax(0,1fr)]">
                    <div>
                        <label for="user-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="user-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>

                    <label class="mt-7 flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="force_password_change" value="0">
                        <input type="checkbox" name="force_password_change" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" data-user-force-password checked>
                        Wajib ganti password saat login berikutnya
                    </label>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="user-roles" class="mb-1 block text-sm font-medium text-gray-700">Role</label>
                        <select id="user-roles" name="role_ids[]" multiple class="w-full" data-user-roles>
                            <?php $__currentLoopData = $roles; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $role): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($role->id); ?>"><?php echo e($role->display_name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="role_ids"></p>
                    </div>

                    <div>
                        <label for="user-branches" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="user-branches" name="branch_ids[]" multiple class="w-full" data-user-branches>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_ids"></p>
                    </div>
                </div>

                <div>
                    <label for="user-primary-branch" class="mb-1 block text-sm font-medium text-gray-700">Cabang Utama</label>
                    <select id="user-primary-branch" name="primary_branch_id" class="w-full" data-user-primary-branch>
                        <option value="">Tidak ada</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="primary_branch_id"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-user-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-user-password-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-lg rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Reset Password</h3>
                <button type="button" data-user-password-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-user-password-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <div>
                    <p class="text-sm text-gray-500">User</p>
                    <p class="mt-1 font-semibold text-gray-900" data-user-password-name>-</p>
                </div>
                <div>
                    <label for="reset-password" class="mb-1 block text-sm font-medium text-gray-700">Password Baru</label>
                    <input id="reset-password" name="password" type="password" autocomplete="new-password" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="password"></p>
                </div>
                <div>
                    <label for="reset-password-confirmation" class="mb-1 block text-sm font-medium text-gray-700">Konfirmasi Password</label>
                    <input id="reset-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="password_confirmation"></p>
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input type="hidden" name="force_password_change" value="0">
                    <input type="checkbox" name="force_password_change" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" checked>
                    Wajib ganti password saat login berikutnya
                </label>
                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-user-password-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Reset</button>
                </div>
            </form>
        </div>
    </div>

    <div data-user-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail User</h3>
                <button type="button" data-user-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-user-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Email</p>
                        <p class="mt-1 font-semibold text-gray-900" data-user-detail-email>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-user-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="mb-2 text-sm text-gray-500">Role</p>
                        <div class="flex flex-wrap gap-2" data-user-detail-roles></div>
                    </div>
                    <div>
                        <p class="mb-2 text-sm text-gray-500">Cabang</p>
                        <div class="flex flex-wrap gap-2" data-user-detail-branches></div>
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-sm font-medium text-gray-700">Login History</p>
                    <div class="overflow-x-auto rounded border border-gray-200">
                        <table id="user-login-history-table" class="w-full min-w-[820px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                    <th class="px-3 py-3">Login</th>
                                    <th class="px-3 py-3">Logout</th>
                                    <th class="px-3 py-3">Status</th>
                                    <th class="px-3 py-3">IP</th>
                                    <th class="px-3 py-3">User Agent</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/user.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/users/index.blade.php ENDPATH**/ ?>