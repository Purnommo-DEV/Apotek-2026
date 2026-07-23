<?php $__env->startSection('breadcrumb', 'Sistem / Pengaturan'); ?>
<?php $__env->startSection('page-title', 'Pengaturan Sistem'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SystemSettingModule = {
            updateUrl: <?php echo json_encode(route('settings.update'), 15, 512) ?>,
            backupUrl: <?php echo json_encode(route('settings.backups.store'), 15, 512) ?>,
            restoreUrl: <?php echo json_encode(route('settings.restore'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Pengaturan Sistem</h2>
                <p class="mt-1 text-sm text-gray-500">Konfigurasi dasar aplikasi untuk operasional apotek dan klinik.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('createBackup', App\Models\SystemSetting::class)): ?>
                    <button type="button" data-setting-backup class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Backup Database
                    </button>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('restoreBackup', App\Models\SystemSetting::class)): ?>
                    <button type="button" data-setting-restore-open class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Restore Database
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <div class="flex gap-2 overflow-x-auto" data-setting-tabs>
                    <?php $__currentLoopData = $groupedSettings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group => $settings): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <button type="button" data-setting-tab="<?php echo e($group); ?>" class="whitespace-nowrap rounded px-3 py-2 text-sm font-medium <?php echo e($loop->first ? 'bg-blue-50 text-blue-700' : 'text-gray-700 hover:bg-gray-50'); ?>">
                            <?php echo e($groupLabels[$group] ?? str($group)->headline()); ?>

                        </button>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </div>

            <form method="POST" action="<?php echo e(route('settings.update')); ?>" enctype="multipart/form-data" data-setting-form class="p-4">
                <?php echo csrf_field(); ?>

                <?php $__currentLoopData = $groupedSettings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group => $settings): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <div data-setting-panel="<?php echo e($group); ?>" class="<?php echo e($loop->first ? '' : 'hidden'); ?>">
                        <div class="grid gap-4 md:grid-cols-2">
                            <?php $__currentLoopData = $settings; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $setting): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php
                                    $fieldId = 'setting-'.$setting->key;
                                    $value = old($setting->key, $values[$setting->key] ?? $setting->value);
                                    $definition = $definitions[$setting->key] ?? [];
                                    $description = $definition['description'] ?? null;
                                    $example = $definition['example'] ?? null;
                                    $impact = $definition['impact'] ?? null;
                                ?>

                                <div class="<?php echo e(in_array($setting->type, ['textarea', 'image'], true) ? 'md:col-span-2' : ''); ?>">
                                    <label for="<?php echo e($fieldId); ?>" class="mb-1 flex items-center gap-2 text-sm font-medium text-gray-700">
                                        <?php echo e($setting->label); ?>

                                        <?php if($description): ?>
                                            <span title="<?php echo e($description); ?> <?php echo e($impact); ?>" class="inline-flex size-4 items-center justify-center rounded-full bg-blue-50 text-[10px] font-bold text-blue-700">i</span>
                                        <?php endif; ?>
                                    </label>

                                    <?php if($setting->type === 'textarea'): ?>
                                        <textarea id="<?php echo e($fieldId); ?>" name="<?php echo e($setting->key); ?>" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"><?php echo e($value); ?></textarea>
                                    <?php elseif($setting->type === 'select'): ?>
                                        <select id="<?php echo e($fieldId); ?>" name="<?php echo e($setting->key); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                            <?php $__currentLoopData = ($setting->options ?? []); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $option): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                                <option value="<?php echo e($option); ?>" <?php if($value === $option): echo 'selected'; endif; ?>><?php echo e($option); ?></option>
                                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                        </select>
                                    <?php elseif($setting->type === 'boolean'): ?>
                                        <label class="mt-2 flex items-center gap-2 text-sm text-gray-700">
                                            <input type="hidden" name="<?php echo e($setting->key); ?>" value="0">
                                            <input id="<?php echo e($fieldId); ?>" type="checkbox" name="<?php echo e($setting->key); ?>" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" <?php if((string) $value === '1'): echo 'checked'; endif; ?>>
                                            Aktif
                                        </label>
                                    <?php elseif($setting->type === 'number'): ?>
                                        <input id="<?php echo e($fieldId); ?>" name="<?php echo e($setting->key); ?>" type="number" value="<?php echo e($value); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    <?php elseif($setting->type === 'image'): ?>
                                        <div class="grid gap-3 md:grid-cols-[160px_minmax(0,1fr)]">
                                            <div class="flex h-24 items-center justify-center rounded border border-dashed border-gray-300 bg-gray-50">
                                                <?php if($setting->publicUrl()): ?>
                                                    <img src="<?php echo e($setting->publicUrl()); ?>" alt="<?php echo e($setting->label); ?>" class="max-h-20 max-w-[130px] object-contain">
                                                <?php else: ?>
                                                    <span class="text-sm text-gray-400">Belum ada file</span>
                                                <?php endif; ?>
                                            </div>
                                            <input id="<?php echo e($fieldId); ?>" name="<?php echo e($setting->key); ?>" type="file" accept="image/*,.ico" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-blue-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                        </div>
                                    <?php else: ?>
                                        <input id="<?php echo e($fieldId); ?>" name="<?php echo e($setting->key); ?>" type="text" value="<?php echo e($value); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    <?php endif; ?>

                                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="<?php echo e($setting->key); ?>"></p>
                                    <?php if($description || $example || $impact): ?>
                                        <div class="mt-2 rounded border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                            <?php if($description): ?>
                                                <p><?php echo e($description); ?></p>
                                            <?php endif; ?>
                                            <?php if($example): ?>
                                                <p class="mt-1"><span class="font-semibold text-slate-700">Contoh:</span> <?php echo e($example); ?></p>
                                            <?php endif; ?>
                                            <?php if($impact): ?>
                                                <p class="mt-1"><span class="font-semibold text-slate-700">Dampak:</span> <?php echo e($impact); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>

                <div class="mt-6 flex justify-end border-t border-gray-200 pt-4">
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('update', App\Models\SystemSetting::class)): ?>
                        <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                            Simpan Pengaturan
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <h3 class="text-base font-semibold text-gray-900">Backup Terakhir</h3>
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">File</th>
                            <th class="px-3 py-3">Ukuran</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Selesai</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody data-setting-backup-list>
                        <?php $__empty_1 = true; $__currentLoopData = $backups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $backup): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <tr class="border-b border-gray-100">
                                <td class="px-3 py-3 font-medium text-gray-900"><?php echo e($backup->file_name); ?></td>
                                <td class="px-3 py-3"><?php echo e(number($backup->size / 1024, 1)); ?> KB</td>
                                <td class="px-3 py-3"><?php if (isset($component)) { $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.badge','data' => ['variant' => 'slate']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.badge'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['variant' => 'slate']); ?><?php echo e($backup->status); ?> <?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $attributes = $__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__attributesOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?>
<?php if (isset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4)): ?>
<?php $component = $__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4; ?>
<?php unset($__componentOriginalab7baa01105b3dfe1e0cf1dfc58879b4); ?>
<?php endif; ?></td>
                                <td class="px-3 py-3"><?php echo e($backup->creator?->name ?? '-'); ?></td>
                                <td class="px-3 py-3"><?php echo e(datetime_id($backup->completed_at)); ?></td>
                                <td class="px-3 py-3">
                                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('createBackup', App\Models\SystemSetting::class)): ?>
                                        <a href="<?php echo e(route('settings.backups.download', $backup)); ?>" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">
                                            Download
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <tr>
                                <td colspan="6" class="px-3 py-6 text-center text-sm text-gray-500">Belum ada backup.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-setting-restore-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-lg rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Restore Database</h3>
                <button type="button" data-setting-restore-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('settings.restore')); ?>" enctype="multipart/form-data" data-setting-restore-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <div>
                    <label for="backup-file" class="mb-1 block text-sm font-medium text-gray-700">File Backup</label>
                    <input id="backup-file" name="backup_file" type="file" accept=".zip,application/zip,.json,application/json" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-blue-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 text-xs text-gray-500">Gunakan recovery set ZIP dari menu Backup. JSON hanya didukung untuk backup legacy yang masih terdaftar.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="backup_file"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-setting-restore-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Memproses..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Restore</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/setting.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/system/settings/index.blade.php ENDPATH**/ ?>