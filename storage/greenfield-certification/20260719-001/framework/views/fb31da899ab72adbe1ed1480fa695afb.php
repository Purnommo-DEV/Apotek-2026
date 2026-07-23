<?php $__env->startSection('breadcrumb', 'Laporan / Rekening Koran Supplier'); ?>
<?php $__env->startSection('page-title', 'Rekening Koran Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SupplierAccountStatementModule = {
            summaryUrl: <?php echo json_encode(route('supplier-account-statements.summary'), 15, 512) ?>,
            previewUrl: <?php echo json_encode(route('supplier-account-statements.preview'), 15, 512) ?>,
            printUrl: <?php echo json_encode(route('supplier-account-statements.print'), 15, 512) ?>,
            exportExcelUrl: <?php echo json_encode(route('supplier-account-statements.export.excel'), 15, 512) ?>,
            exportPdfUrl: <?php echo json_encode(route('supplier-account-statements.export.pdf'), 15, 512) ?>,
            selectedSupplierId: <?php echo json_encode($selectedSupplierId, 15, 512) ?>,
            dateFrom: <?php echo json_encode($dateFrom, 15, 512) ?>,
            dateTo: <?php echo json_encode($dateTo, 15, 512) ?>,
            canExport: <?php echo json_encode(auth()->user()?->can('permission', 'reports.export') ?? false, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 lg:grid-cols-[minmax(260px,1fr)_170px_170px_auto]">
                <div>
                    <label for="statement-supplier-id" class="mb-1 block text-sm font-semibold text-slate-700">Supplier</label>
                    <select id="statement-supplier-id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($supplier->id); ?>" <?php if((string) $selectedSupplierId === (string) $supplier->id): echo 'selected'; endif; ?>>
                                <?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="statement-date-from" class="mb-1 block text-sm font-semibold text-slate-700">Dari</label>
                    <input id="statement-date-from" type="date" value="<?php echo e($dateFrom); ?>" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <div>
                    <label for="statement-date-to" class="mb-1 block text-sm font-semibold text-slate-700">Sampai</label>
                    <input id="statement-date-to" type="date" value="<?php echo e($dateTo); ?>" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <div class="flex flex-wrap items-end gap-2">
                    <button type="button" data-statement-refresh class="rounded bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-700">
                        Terapkan
                    </button>
                    <button type="button" data-statement-preview class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Preview
                    </button>
                    <button type="button" data-statement-print class="rounded border border-blue-300 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Print
                    </button>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'reports.export')): ?>
                        <a data-statement-export-pdf href="<?php echo e(route('supplier-account-statements.export.pdf')); ?>" class="rounded border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">PDF</a>
                        <a data-statement-export-excel href="<?php echo e(route('supplier-account-statements.export.excel')); ?>" class="rounded border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50">Excel</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="overflow-hidden rounded border border-slate-200 bg-slate-900 shadow-sm">
            <div class="bg-gradient-to-r from-slate-900 via-slate-900 to-emerald-900 p-5 text-white">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wide text-emerald-200">Supplier Account</p>
                        <h2 class="mt-1 text-2xl font-black tracking-tight" data-statement-supplier-name>-</h2>
                        <p class="mt-1 text-sm text-slate-300" data-statement-supplier-code>-</p>
                    </div>
                    <div class="grid gap-2 text-sm sm:grid-cols-3 lg:min-w-[520px]">
                        <div class="rounded border border-white/10 bg-white/10 p-3">
                            <p class="text-xs text-slate-300">Status</p>
                            <p class="mt-1 font-bold" data-statement-supplier-status>-</p>
                        </div>
                        <div class="rounded border border-white/10 bg-white/10 p-3">
                            <p class="text-xs text-slate-300">PIC</p>
                            <p class="mt-1 font-bold" data-statement-supplier-pic>-</p>
                        </div>
                        <div class="rounded border border-white/10 bg-white/10 p-3">
                            <p class="text-xs text-slate-300">Kontak</p>
                            <p class="mt-1 font-bold" data-statement-supplier-contact>-</p>
                        </div>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap gap-2 text-xs font-semibold text-slate-300">
                    <span>Periode: <span data-statement-period>-</span></span>
                    <span class="text-slate-500">|</span>
                    <span>Dibuat: <span data-statement-generated-at>-</span></span>
                    <span class="text-slate-500">|</span>
                    <span>By: <span data-statement-generated-by>-</span></span>
                </div>
            </div>
        </div>

        <div>
            <h2 class="mb-3 text-base font-bold text-slate-900">Financial Summary</h2>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4" data-statement-financial></div>
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <div class="xl:col-span-2">
                <h2 class="mb-3 text-base font-bold text-slate-900">Purchase & Return Summary</h2>
                <div class="grid gap-3 md:grid-cols-2" data-statement-purchase-return></div>
            </div>
            <div>
                <h2 class="mb-3 text-base font-bold text-slate-900">Credit Note Summary</h2>
                <div class="grid gap-3" data-statement-credit-note></div>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-[1.15fr_0.85fr]">
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-base font-bold text-slate-900">Aging Supplier Debt</h2>
                    <span class="rounded bg-emerald-50 px-2 py-1 text-xs font-bold text-emerald-700">Read Only</span>
                </div>
                <div class="grid gap-2 md:grid-cols-5" data-statement-aging></div>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-base font-bold text-slate-900">Timeline</h2>
                <div class="space-y-3" data-statement-timeline></div>
            </div>
        </div>

        <div class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">
            <div class="min-w-0 rounded border border-slate-200 bg-white p-4 shadow-sm">
                <div class="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-bold text-slate-900">Credit Note Ledger</h2>
                        <p class="text-sm text-slate-500">Debit, credit, dan running balance dari ledger existing.</p>
                    </div>
                    <span class="rounded bg-sky-50 px-2 py-1 text-xs font-bold text-sky-700">CreditNoteLedger</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1080px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-slate-200 bg-slate-900 text-xs uppercase text-slate-100">
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">Dokumen</th>
                                <th class="px-3 py-3">Tipe</th>
                                <th class="px-3 py-3">Catatan</th>
                                <th class="px-3 py-3 text-right">Debit</th>
                                <th class="px-3 py-3 text-right">Credit</th>
                                <th class="px-3 py-3 text-right">Running Balance</th>
                            </tr>
                        </thead>
                        <tbody data-statement-ledger></tbody>
                    </table>
                </div>
            </div>

            <div class="space-y-4">
                <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                    <h2 class="mb-3 text-base font-bold text-slate-900">Quick Actions</h2>
                    <div class="space-y-2" data-statement-actions></div>
                </div>
                <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                    <h2 class="mb-3 text-base font-bold text-slate-900">Operational Context</h2>
                    <div class="space-y-2 text-sm" data-statement-analytics></div>
                </div>
            </div>
        </div>
    </section>

    <script src="<?php echo e(asset('js/modules/supplier-account-statement.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-account-statements/index.blade.php ENDPATH**/ ?>