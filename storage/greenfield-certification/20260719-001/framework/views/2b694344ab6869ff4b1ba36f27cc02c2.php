<?php $__env->startSection('breadcrumb', 'Dashboard / Analitik'); ?>
<?php $__env->startSection('page-title', 'Analitik'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.AnalyticsModule = {
            summaryUrl: <?php echo json_encode(route('analytics.summary'), 15, 512) ?>,
            biExportExcelUrl: <?php echo json_encode(route('import-export.export', ['business-intelligence', 'excel'])) ?>,
            biExportPdfUrl: <?php echo json_encode(route('import-export.export', ['business-intelligence', 'pdf'])) ?>,
            dashboardExportExcelUrl: <?php echo json_encode(route('import-export.export', ['dashboard', 'excel'])) ?>,
            dashboardExportPdfUrl: <?php echo json_encode(route('import-export.export', ['dashboard', 'pdf'])) ?>,
            from: <?php echo json_encode($from, 15, 512) ?>,
            to: <?php echo json_encode($to, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-[1fr_1fr_1fr_auto]">
                <div>
                    <label for="analytics-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="analytics-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-from-filter" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                    <input id="analytics-from-filter" type="date" value="<?php echo e($from); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="analytics-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                    <input id="analytics-to-filter" type="date" value="<?php echo e($to); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'import-export.export')): ?>
                    <div class="flex flex-wrap items-end gap-2">
                        <a data-analytics-export-bi-excel href="<?php echo e(route('import-export.export', ['business-intelligence', 'excel'])); ?>" class="rounded border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">BI Excel</a>
                        <a data-analytics-export-bi-pdf href="<?php echo e(route('import-export.export', ['business-intelligence', 'pdf'])); ?>" class="rounded border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">BI PDF</a>
                        <a data-analytics-export-dashboard-excel href="<?php echo e(route('import-export.export', ['dashboard', 'excel'])); ?>" class="rounded border border-sky-200 px-3 py-2 text-sm font-semibold text-sky-700 hover:bg-sky-50">Dashboard Excel</a>
                        <a data-analytics-export-dashboard-pdf href="<?php echo e(route('import-export.export', ['dashboard', 'pdf'])); ?>" class="rounded border border-amber-200 px-3 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50">Dashboard PDF</a>
                    </div>
                <?php endif; ?>
            </div>
            <div class="mt-4 grid gap-3 md:grid-cols-3 xl:grid-cols-7">
                <div>
                    <label for="analytics-cashier-filter" class="mb-1 block text-sm font-medium text-gray-700">Kasir</label>
                    <select id="analytics-cashier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $cashiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cashier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($cashier->id); ?>"><?php echo e($cashier->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-pharmacist-filter" class="mb-1 block text-sm font-medium text-gray-700">Apoteker</label>
                    <select id="analytics-pharmacist-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $pharmacists; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pharmacist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($pharmacist->id); ?>"><?php echo e($pharmacist->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-medicine-filter" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                    <select id="analytics-medicine-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($medicine->id); ?>"><?php echo e($medicine->code ?: ($medicine->barcode ?: '-')); ?> - <?php echo e($medicine->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-reason-filter" class="mb-1 block text-sm font-medium text-gray-700">Reason</label>
                    <select id="analytics-reason-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $returnReasons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $reason): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($reason->code); ?>"><?php echo e($reason->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="analytics-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $returnStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="analytics-cr-trend-period" class="mb-1 block text-sm font-medium text-gray-700">Trend</label>
                    <select id="analytics-cr-trend-period" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="daily">Harian</option>
                        <option value="weekly">Mingguan</option>
                        <option value="monthly">Bulanan</option>
                        <option value="yearly">Tahunan</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="button" data-analytics-refresh class="w-full rounded bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
                </div>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3 xl:grid-cols-6">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Penjualan</p><p class="mt-2 text-2xl font-semibold" data-card-sales>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pendapatan</p><p class="mt-2 text-2xl font-semibold" data-card-revenue><?php echo e(currency(0)); ?></p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pemeriksaan</p><p class="mt-2 text-2xl font-semibold" data-card-examinations>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Pasien Baru</p><p class="mt-2 text-2xl font-semibold" data-card-patients>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Stok Menipis</p><p class="mt-2 text-2xl font-semibold" data-card-low-stock>0</p></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><p class="text-sm text-gray-500">Expired</p><p class="mt-2 text-2xl font-semibold" data-card-expired>0</p></section>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <section class="rounded border border-amber-200 bg-white p-4 shadow-sm"><p class="text-sm text-amber-700">Over Delivery</p><p class="mt-2 text-2xl font-semibold text-amber-950" data-card-over-delivery>0</p></section>
            <section class="rounded border border-sky-200 bg-white p-4 shadow-sm"><p class="text-sm text-sky-700">Partial Receive</p><p class="mt-2 text-2xl font-semibold text-sky-950" data-card-partial-receive>0</p></section>
            <section class="rounded border border-rose-200 bg-white p-4 shadow-sm"><p class="text-sm text-rose-700">Outstanding Receive</p><p class="mt-2 text-2xl font-semibold text-rose-950" data-card-outstanding-receive>0</p></section>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Penjualan</h2><canvas data-chart-sales height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pendapatan</h2><canvas data-chart-revenue height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pemeriksaan</h2><canvas data-chart-examinations height="120"></canvas></section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm"><h2 class="mb-3 text-sm font-semibold text-gray-900">Grafik Pasien</h2><canvas data-chart-patients height="120"></canvas></section>
        </div>

        <section class="rounded border border-emerald-100 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-sm font-semibold text-gray-900">Rule-Based Business Insight</h2>
                <span class="rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">Suggestion Only</span>
            </div>
            <div data-analytics-recommendations class="grid gap-3 md:grid-cols-2 xl:grid-cols-4"></div>
        </section>

        <section class="rounded border border-indigo-100 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold text-indigo-950">Dashboard Eksekutif Retur Pelanggan</h2>
                    <p class="mt-1 text-sm text-indigo-700">Pendukung keputusan hanya-baca untuk Retur Pelanggan dan Penukaran.</p>
                </div>
                <span class="rounded border border-indigo-200 bg-indigo-50 px-2 py-1 text-xs font-semibold text-indigo-700">Rule-Based</span>
            </div>
            <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-9">
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Total Retur Pelanggan</p><p class="mt-2 text-xl font-semibold" data-cr-bi-total>0</p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Total Exchange</p><p class="mt-2 text-xl font-semibold" data-cr-bi-exchange>0</p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Return Value</p><p class="mt-2 text-xl font-semibold" data-cr-bi-return-value><?php echo e(currency(0)); ?></p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Exchange Value</p><p class="mt-2 text-xl font-semibold" data-cr-bi-exchange-value><?php echo e(currency(0)); ?></p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Net Sales Impact</p><p class="mt-2 text-xl font-semibold" data-cr-bi-net-impact><?php echo e(currency(0)); ?></p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Return Rate</p><p class="mt-2 text-xl font-semibold" data-cr-bi-return-rate>0%</p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Selesai</p><p class="mt-2 text-xl font-semibold" data-cr-bi-completed>0</p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Menunggu</p><p class="mt-2 text-xl font-semibold" data-cr-bi-pending>0</p></section>
                <section class="rounded border border-slate-200 p-3"><p class="text-xs text-slate-500">Rejected</p><p class="mt-2 text-xl font-semibold" data-cr-bi-rejected>0</p></section>
            </div>
            <div class="mt-4 grid gap-4 xl:grid-cols-3">
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Tren Retur Pelanggan</h3><canvas data-chart-cr-return height="130"></canvas></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Exchange Trend</h3><canvas data-chart-cr-exchange height="130"></canvas></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Return Value Trend</h3><canvas data-chart-cr-value height="130"></canvas></section>
            </div>
            <div class="mt-4 grid gap-4 xl:grid-cols-4">
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Top Product</h3><div data-cr-bi-top-products class="space-y-2 text-sm"></div></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Top Return Reason</h3><div data-cr-bi-top-reasons class="space-y-2 text-sm"></div></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Top Cashier</h3><div data-cr-bi-top-cashiers class="space-y-2 text-sm"></div></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Top Branch</h3><div data-cr-bi-top-branches class="space-y-2 text-sm"></div></section>
            </div>
            <div class="mt-4 grid gap-4 xl:grid-cols-3">
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Operational KPI</h3><div data-cr-bi-kpi class="space-y-2 text-sm"></div></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Heatmap</h3><div data-cr-bi-heatmap class="space-y-2 text-sm"></div></section>
                <section class="rounded border border-gray-200 p-4"><h3 class="mb-3 text-sm font-semibold text-gray-900">Bulan Ini vs Bulan Lalu</h3><div data-cr-bi-comparison class="space-y-2 text-sm"></div></section>
            </div>
            <div class="mt-4 grid gap-4 xl:grid-cols-2">
                <section class="rounded border border-emerald-100 bg-emerald-50 p-4"><h3 class="mb-3 text-sm font-semibold text-emerald-900">Executive Insight</h3><div data-cr-bi-insights class="space-y-3"></div></section>
                <section class="rounded border border-sky-100 bg-sky-50 p-4"><h3 class="mb-3 text-sm font-semibold text-sky-900">Recommendation</h3><div data-cr-bi-recommendations class="space-y-3"></div></section>
            </div>
        </section>

        <div class="grid gap-4 xl:grid-cols-2">
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Produk Terlaris</h2>
                <div data-table-top-medicines class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Dokter Terbanyak</h2>
                <div data-table-top-doctors class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Stok Menipis</h2>
                <div data-table-low-stocks class="space-y-2 text-sm"></div>
            </section>
            <section class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Produk Expired</h2>
                <div data-table-expired-stocks class="space-y-2 text-sm"></div>
            </section>
        </div>
    </section>

    <script src="<?php echo e(asset('js/modules/analytics.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/analytics/index.blade.php ENDPATH**/ ?>