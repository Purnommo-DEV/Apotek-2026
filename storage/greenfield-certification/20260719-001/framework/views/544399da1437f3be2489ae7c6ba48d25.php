<!DOCTYPE html>
<html lang="<?php echo e(str_replace('_', '-', app()->getLocale())); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">

    <title><?php echo e(config('app.name', 'Apotek Klinik')); ?></title>

    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
</head>
<body class="min-h-screen font-sans text-slate-950 antialiased">
    <div data-app-progress class="app-progress" role="progressbar" aria-label="Memproses permintaan" aria-hidden="true"><span></span></div>
    <script>
        window.App = {
            ...(window.App || {}),
            csrfToken: <?php echo json_encode(csrf_token(), 15, 512) ?>,
            formatting: {
                ...((window.App && window.App.formatting) || {}),
                ...<?php echo json_encode(formatter()->javascriptConfig(), 15, 512) ?>,
            },
            flash: {
                status: <?php echo json_encode(session('status'), 15, 512) ?>,
                errors: <?php echo json_encode($errors->all(), 15, 512) ?>,
            },
        };
    </script>

    <main class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_500px]">
        <section class="hidden border-r border-slate-200 bg-white px-12 py-10 lg:flex lg:flex-col lg:justify-between">
            <div class="flex items-center gap-3">
                <span class="app-brand-mark">AK</span>
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wide text-emerald-700">Enterprise Suite</p>
                    <p class="text-lg font-extrabold tracking-tight text-slate-950"><?php echo e(config('app.name', 'Apotek Klinik')); ?></p>
                </div>
            </div>

            <div class="max-w-xl">
                <p class="text-4xl font-extrabold leading-tight tracking-tight text-slate-950">
                    Operasional apotek dan klinik dalam satu ruang kerja.
                </p>
                <p class="mt-5 max-w-lg text-base leading-7 text-slate-600">
                    Kelola cabang, farmasi, klinik, kas, stok, dan laporan harian dengan tampilan yang tenang untuk dipakai sepanjang hari.
                </p>

                <div class="mt-8 grid max-w-lg grid-cols-3 gap-3">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <p class="text-2xl font-extrabold text-slate-950">24/7</p>
                        <p class="mt-1 text-xs font-bold text-slate-500">Siap Operasi</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <p class="text-2xl font-extrabold text-slate-950">RBAC</p>
                        <p class="mt-1 text-xs font-bold text-slate-500">Akses Aman</p>
                    </div>
                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <p class="text-2xl font-extrabold text-slate-950">API</p>
                        <p class="mt-1 text-xs font-bold text-slate-500">Mobile Ready</p>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between text-sm font-semibold text-slate-500">
                <span>&copy; <?php echo e(date_id(now(), 'Y')); ?> <?php echo e(config('app.name', 'Apotek Klinik')); ?></span>
                <span>Secure Internal Access</span>
            </div>
        </section>

        <section class="flex items-center justify-center px-5 py-10 sm:px-8">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <span class="app-brand-mark">AK</span>
                    <div>
                        <p class="text-xs font-extrabold uppercase tracking-wide text-emerald-700">Enterprise Suite</p>
                        <p class="text-lg font-extrabold tracking-tight text-slate-950"><?php echo e(config('app.name', 'Apotek Klinik')); ?></p>
                    </div>
                </div>

                <div class="rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-200/70 sm:p-8">
                    <?php echo $__env->yieldContent('content'); ?>
                </div>

                <p class="mt-6 text-center text-xs font-semibold text-slate-500">
                    Akses dibatasi untuk pengguna terdaftar.
                </p>
            </div>
        </section>
    </main>

    <script src="<?php echo e(asset('js/modules/auth.js')); ?>"></script>
    <?php echo $__env->yieldPushContent('scripts'); ?>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/layouts/guest.blade.php ENDPATH**/ ?>