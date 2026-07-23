<?php $__env->startSection('content'); ?>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Masuk</h1>
        <p class="mt-2 text-sm text-gray-600">Gunakan akun yang telah didaftarkan administrator.</p>
    </div>

    <form method="POST" action="<?php echo e(route('login.store')); ?>" class="space-y-5" data-auth-form>
        <?php echo csrf_field(); ?>

        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
            <input
                id="email"
                name="email"
                type="email"
                value="<?php echo e(old('email')); ?>"
                autocomplete="email"
                autofocus
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
        </div>

        <div>
            <div class="mb-1 flex items-center justify-between gap-3">
                <label for="password" class="block text-sm font-medium text-gray-700">Password</label>
                <a href="<?php echo e(route('password.request')); ?>" class="text-sm font-medium text-blue-700 hover:text-blue-800">
                    Lupa password?
                </a>
            </div>
            <input
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100"
            >
            <p class="mt-1 hidden text-sm text-red-600" data-error-for="password"></p>
        </div>

        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="remember" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500">
            Ingat saya
        </label>

        <button
            type="submit"
            data-loading-text="Memproses..."
            class="w-full rounded bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70"
        >
            Masuk
        </button>
    </form>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.guest', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/auth/login.blade.php ENDPATH**/ ?>