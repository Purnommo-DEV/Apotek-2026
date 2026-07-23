<?php $__env->startSection('breadcrumb', 'Farmasi / Monitoring Kedaluwarsa'); ?>
<?php $__env->startSection('page-title', 'Monitoring Kedaluwarsa'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.ExpiredProductModule = {
            summaryUrl: <?php echo json_encode(route('expired-products.summary'), 15, 512) ?>,
            datatableUrl: <?php echo json_encode(route('expired-products.datatable'), 15, 512) ?>,
            nearExpiredDays: <?php echo json_encode($nearExpiredDays, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Monitoring Kedaluwarsa</h2>
                <p class="mt-1 text-sm text-gray-500">Ambang mendekati kedaluwarsa saat ini: <span class="font-semibold text-amber-700" data-ed-threshold><?php echo e($nearExpiredDays); ?></span> hari.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'settings.view')): ?>
                <a href="<?php echo e(route('settings.index')); ?>" class="inline-flex items-center justify-center rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
                    System Setting
                </a>
            <?php endif; ?>
        </div>

        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
            <div class="rounded border border-emerald-100 bg-gradient-to-br from-emerald-500 to-emerald-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-emerald-100">Normal</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-normal>0</p>
                <p class="mt-1 text-sm font-medium text-emerald-100">Batch aman</p>
            </div>

            <div class="rounded border border-amber-100 bg-gradient-to-br from-amber-400 to-amber-600 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-amber-50">Mendekati Kedaluwarsa</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-near>0</p>
                <p class="mt-1 text-sm font-medium text-amber-50">Perlu prioritas</p>
            </div>

            <div class="rounded border border-rose-100 bg-gradient-to-br from-rose-500 to-rose-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-rose-100">Expired</p>
                <p class="mt-3 text-3xl font-extrabold" data-ed-summary-expired>0</p>
                <p class="mt-1 text-sm font-medium text-rose-100">Wajib ditindak</p>
            </div>

            <div class="rounded border border-sky-100 bg-gradient-to-br from-sky-500 to-blue-700 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-sky-100">Nilai Near ED</p>
                <p class="mt-3 text-xl font-extrabold" data-ed-summary-near-value><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-sm font-medium text-sky-100">Berdasarkan harga beli</p>
            </div>

            <div class="rounded border border-slate-200 bg-gradient-to-br from-slate-700 to-slate-950 p-4 text-white shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wide text-slate-200">Nilai Expired</p>
                <p class="mt-3 text-xl font-extrabold" data-ed-summary-expired-value><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-sm font-medium text-slate-300">Berdasarkan harga beli</p>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="grid gap-3 border-b border-gray-200 p-4 md:grid-cols-2 xl:grid-cols-6">
                <div>
                    <label for="ed-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                    <select id="ed-supplier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="ed-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="ed-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category->id); ?>"><?php echo e($category->code); ?> - <?php echo e($category->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="ed-product-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Jenis Produk</label>
                    <select id="ed-product-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $productTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="ed-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status ED</label>
                    <select id="ed-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="normal">Normal</option>
                        <option value="near_expired">Mendekati Kedaluwarsa</option>
                        <option value="expired">Expired</option>
                    </select>
                </div>

                <div>
                    <label for="ed-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="ed-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="ed-warehouse-filter" class="mb-1 block text-sm font-medium text-gray-700">Lokasi</label>
                    <select id="ed-warehouse-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warehouse): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($warehouse->id); ?>" data-branch="<?php echo e($warehouse->branch_id); ?>">
                                <?php echo e($warehouse->branch?->code ?? '-'); ?> / <?php echo e($warehouse->code); ?> - <?php echo e($warehouse->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="ed-expired-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired Dari</label>
                    <input id="ed-expired-from-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div>
                    <label for="ed-expired-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired Sampai</label>
                    <input id="ed-expired-to-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>

                <div class="flex items-end">
                    <button type="button" data-ed-filter-reset class="w-full rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Reset
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto p-4">
                <table id="expired-products-table" class="w-full min-w-[1480px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-600">
                            <th class="px-3 py-3">Produk</th>
                            <th class="px-3 py-3">Jenis</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Batch</th>
                            <th class="px-3 py-3">Tanggal Kedaluwarsa</th>
                            <th class="px-3 py-3">Sisa Hari</th>
                            <th class="px-3 py-3">Qty</th>
                            <th class="px-3 py-3">Lokasi</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Retur ED</th>
                            <th class="px-3 py-3">Nilai</th>
                            <th class="px-3 py-3">Rekomendasi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <script src="<?php echo e(asset('js/modules/expired-product.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/expired-products/index.blade.php ENDPATH**/ ?>