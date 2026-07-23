<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo $__env->yieldContent('code'); ?> - <?php echo e(config('app.name', 'Apotek Klinik')); ?></title>
    <?php echo app('Illuminate\Foundation\Vite')(['resources/css/app.css', 'resources/js/app.js']); ?>
</head>
<body class="min-h-screen bg-slate-100 font-sans text-slate-950 antialiased">
    <div data-app-progress class="app-progress" role="progressbar" aria-label="Memproses permintaan" aria-hidden="true"><span></span></div>
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        <section class="w-full max-w-2xl overflow-hidden rounded-lg border border-slate-200 bg-white shadow-xl shadow-slate-200/70" aria-labelledby="error-title">
            <div class="border-b border-slate-200 bg-slate-950 px-6 py-5 text-white sm:px-8">
                <div class="flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-lg bg-white/10 font-extrabold"><?php echo $__env->yieldContent('code'); ?></span>
                    <div>
                        <p class="text-xs font-bold uppercase text-emerald-300"><?php echo e(config('app.name', 'Apotek Klinik')); ?></p>
                        <p class="mt-1 text-sm font-semibold text-slate-300">Status sistem</p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-8 sm:px-8 sm:py-10">
                <span class="flex size-12 items-center justify-center rounded-lg bg-slate-100 text-slate-700">
                    <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $icon ?? 'alert-triangle','class' => 'size-6']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($icon ?? 'alert-triangle'),'class' => 'size-6']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
                </span>
                <h1 id="error-title" class="mt-5 text-2xl font-extrabold text-slate-950"><?php echo $__env->yieldContent('title'); ?></h1>
                <p class="mt-3 max-w-xl text-sm leading-6 text-slate-600"><?php echo $__env->yieldContent('message'); ?></p>
                <div class="mt-7 flex flex-wrap gap-3">
                    <?php echo $__env->yieldContent('actions'); ?>
                </div>
                <p class="mt-7 border-t border-slate-100 pt-5 text-xs text-slate-500">
                    Jika kendala berulang, catat waktu kejadian dan sampaikan kepada administrator sistem.
                </p>
            </div>
        </section>
    </main>
</body>
</html>
<?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/errors/layout.blade.php ENDPATH**/ ?>