<?php $__env->startSection('breadcrumb', 'Manajemen / Laporan'); ?>
<?php $__env->startSection('page-title', 'Laporan'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.ReportModule = {
            summaryUrl: <?php echo json_encode(route('reports.summary'), 15, 512) ?>,
            customerReturnSummaryUrl: <?php echo json_encode(route('reports.customer-returns.summary'), 15, 512) ?>,
            salesUrl: <?php echo json_encode(route('reports.sales.datatable'), 15, 512) ?>,
            customerReturnsUrl: <?php echo json_encode(route('reports.customer-returns.datatable'), 15, 512) ?>,
            lowStocksUrl: <?php echo json_encode(route('reports.stocks.low.datatable'), 15, 512) ?>,
            nearExpiryUrl: <?php echo json_encode(route('reports.stocks.near-expiry.datatable'), 15, 512) ?>,
            salesExportUrl: <?php echo json_encode(route('reports.sales.export'), 15, 512) ?>,
            customerReturnsExportUrl: <?php echo json_encode(route('reports.customer-returns.export'), 15, 512) ?>,
            customerReturnsExportFormatBaseUrl: <?php echo json_encode(url('reports/customer-returns/export'), 15, 512) ?>,
            registryUrl: <?php echo json_encode(route('reports.registry.datatable'), 15, 512) ?>,
            universalExportBaseUrl: <?php echo json_encode(url('import-export/export'), 15, 512) ?>,
            canUniversalExport: <?php echo json_encode(auth()->user()?->hasPermission('import-export.export') ?? false, 15, 512) ?>,
            dateFrom: <?php echo json_encode($dateFrom, 15, 512) ?>,
            dateTo: <?php echo json_encode($dateTo, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-7">
                <div>
                    <label for="report-date-from" class="mb-1 block text-sm font-medium text-gray-700">Dari</label>
                    <input id="report-date-from" type="date" value="<?php echo e($dateFrom); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-date-to" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label>
                    <input id="report-date-to" type="date" value="<?php echo e($dateTo); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="report-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-customer-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe Pelanggan</label>
                    <select id="report-customer-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $customerTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->id); ?>"><?php echo e($type->code); ?> - <?php echo e($type->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pelanggan</label>
                    <select id="report-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-cashier-filter" class="mb-1 block text-sm font-medium text-gray-700">Kasir</label>
                    <select id="report-cashier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $cashiers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $cashier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($cashier->id); ?>"><?php echo e($cashier->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-pharmacist-filter" class="mb-1 block text-sm font-medium text-gray-700">Apoteker</label>
                    <select id="report-pharmacist-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $pharmacists; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pharmacist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($pharmacist->id); ?>"><?php echo e($pharmacist->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div class="flex flex-wrap items-end gap-2 md:col-span-3 xl:col-span-4 2xl:col-span-7">
                    <button type="button" data-report-refresh class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Terapkan
                    </button>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'reports.export')): ?>
                        <a href="<?php echo e(route('reports.sales.export')); ?>" data-report-export-sales class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                            Sales CSV
                        </a>
                        <a href="<?php echo e(route('reports.customer-returns.export')); ?>" data-report-export-customer-returns class="rounded border border-indigo-200 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50">
                            Retur CSV
                        </a>
                        <a href="<?php echo e(route('reports.customer-returns.export.format', ['format' => 'excel'])); ?>" data-report-export-customer-returns-excel class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
                            Retur Excel
                        </a>
                        <a href="<?php echo e(route('reports.customer-returns.export.format', ['format' => 'pdf'])); ?>" data-report-export-customer-returns-pdf class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">
                            Retur PDF
                        </a>
                    <?php endif; ?>
                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'import-export.export')): ?>
                        <a href="<?php echo e(route('import-export.export', ['reports', 'excel'])); ?>" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Registry Excel</a>
                        <a href="<?php echo e(route('import-export.export', ['reports', 'pdf'])); ?>" class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Registry PDF</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="mt-4 grid gap-3 md:grid-cols-4 xl:grid-cols-11">
                <div class="xl:col-span-2">
                    <label for="report-medicine-filter" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                    <select id="report-medicine-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($medicine->id); ?>"><?php echo e($medicine->code ?: ($medicine->barcode ?: '-')); ?> - <?php echo e($medicine->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-product-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Jenis</label>
                    <select id="report-product-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $productTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                    <select id="report-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category->id); ?>"><?php echo e($category->code); ?> - <?php echo e($category->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-brand-filter" class="mb-1 block text-sm font-medium text-gray-700">Brand</label>
                    <input id="report-brand-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-manufacturer-filter" class="mb-1 block text-sm font-medium text-gray-700">Produsen</label>
                    <select id="report-manufacturer-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $manufacturers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $manufacturer): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($manufacturer->id); ?>"><?php echo e($manufacturer->code); ?> - <?php echo e($manufacturer->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-unit-filter" class="mb-1 block text-sm font-medium text-gray-700">Unit</label>
                    <select id="report-unit-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $unit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($unit->id); ?>"><?php echo e($unit->code); ?> - <?php echo e($unit->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-batch-filter" class="mb-1 block text-sm font-medium text-gray-700">Batch</label>
                    <input id="report-batch-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-expired-to-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired s/d</label>
                    <input id="report-expired-to-filter" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
                <div>
                    <label for="report-return-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status Retur</label>
                    <select id="report-return-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Impact</option>
                        <?php $__currentLoopData = $returnStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="report-return-reason-filter" class="mb-1 block text-sm font-medium text-gray-700">Alasan Retur</label>
                    <select id="report-return-reason-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $returnReasons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $reason): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($reason->code); ?>"><?php echo e($reason->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4 xl:grid-cols-8">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Total Penjualan</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-sales-total><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-gray-500" data-summary-sales-count>0 transaksi</p>
            </div>
            <div class="rounded border border-indigo-200 bg-indigo-50 p-4 shadow-sm">
                <p class="text-sm text-indigo-700">Retur Pelanggan</p>
                <p class="mt-2 text-xl font-semibold text-indigo-950" data-summary-customer-return-total><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-indigo-700" data-summary-customer-return-count>0 retur / 0 item</p>
            </div>
            <div class="rounded border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
                <p class="text-sm text-emerald-700">Penjualan Bersih</p>
                <p class="mt-2 text-xl font-semibold text-emerald-950" data-summary-net-sales-total><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-emerald-700" data-summary-net-sales-tax>Pajak bersih <?php echo e(currency(0)); ?></p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Pembelian Diterima</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-purchase-total><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-gray-500" data-summary-purchase-count>0 transaksi</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Resep</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-prescription-count>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-prescription-status>0 pending / 0 verified</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Perhatian Stok</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-stock-alert>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-stock-detail>0 rendah / 0 dekat expired</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Approval Pending</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-approval-pending>0</p>
                <p class="mt-1 text-xs text-gray-500">Menunggu persetujuan</p>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-gray-500">Price Log</p>
                <p class="mt-2 text-xl font-semibold text-gray-900" data-summary-price-change>0</p>
                <p class="mt-1 text-xs text-gray-500" data-summary-stock-minus>0 stock minus</p>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-slate-600">Qty Ordered</p>
                <p class="mt-2 text-xl font-semibold text-slate-900" data-summary-goods-receive-ordered>0</p>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-slate-600">Qty Received</p>
                <p class="mt-2 text-xl font-semibold text-slate-900" data-summary-goods-receive-received>0</p>
            </div>
            <div class="rounded border border-amber-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-amber-700">Qty Returned</p>
                <p class="mt-2 text-xl font-semibold text-amber-950" data-summary-goods-receive-returned>0</p>
            </div>
            <div class="rounded border border-emerald-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-emerald-700">Net Receive</p>
                <p class="mt-2 text-xl font-semibold text-emerald-950" data-summary-goods-receive-net>0</p>
            </div>
            <div class="rounded border border-rose-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-rose-700">Outstanding Receive</p>
                <p class="mt-2 text-xl font-semibold text-rose-950" data-summary-goods-receive-outstanding>0</p>
            </div>
            <div class="rounded border border-sky-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-sky-700">Delivery Exception</p>
                <p class="mt-2 text-xl font-semibold text-sky-950" data-summary-goods-receive-exception>0 over / 0 partial</p>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-3 xl:grid-cols-6">
            <div class="rounded border border-indigo-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-indigo-700">Total Retur Pelanggan</p>
                <p class="mt-2 text-xl font-semibold text-indigo-950" data-cr-total-return>0</p>
                <p class="mt-1 text-xs text-indigo-700" data-cr-total-return-value><?php echo e(currency(0)); ?></p>
            </div>
            <div class="rounded border border-sky-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-sky-700">Total Exchange</p>
                <p class="mt-2 text-xl font-semibold text-sky-950" data-cr-total-exchange><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-sky-700">Nilai barang pengganti</p>
            </div>
            <div class="rounded border border-amber-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-amber-700">Dampak Penjualan Bersih</p>
                <p class="mt-2 text-xl font-semibold text-amber-950" data-cr-net-sales-impact><?php echo e(currency(0)); ?></p>
                <p class="mt-1 text-xs text-amber-700">Retur mengurangi penjualan</p>
            </div>
            <div class="rounded border border-rose-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-rose-700">Persentase Retur</p>
                <p class="mt-2 text-xl font-semibold text-rose-950" data-cr-return-percentage>0%</p>
                <p class="mt-1 text-xs text-rose-700">Terhadap penjualan</p>
            </div>
            <div class="rounded border border-emerald-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-emerald-700">Retur Selesai</p>
                <p class="mt-2 text-xl font-semibold text-emerald-950" data-cr-completed-return>0</p>
                <p class="mt-1 text-xs text-emerald-700">Lifecycle selesai</p>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-slate-700">Retur Menunggu</p>
                <p class="mt-2 text-xl font-semibold text-slate-950" data-cr-pending-return>0</p>
                <p class="mt-1 text-xs text-slate-700">Belum terminal</p>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4">
            <div class="rounded border border-amber-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-amber-700">Menunggu Persetujuan</p>
                <p class="mt-2 text-xl font-semibold text-amber-950" data-cr-aging-waiting-approval>0</p>
                <p class="mt-1 text-xs text-amber-700">Retur Pelanggan</p>
            </div>
            <div class="rounded border border-cyan-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-cyan-700">Menunggu Pemeriksaan</p>
                <p class="mt-2 text-xl font-semibold text-cyan-950" data-cr-aging-waiting-inspection>0</p>
                <p class="mt-1 text-xs text-cyan-700">Retur Pelanggan</p>
            </div>
            <div class="rounded border border-violet-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-violet-700">Menunggu Penyelesaian</p>
                <p class="mt-2 text-xl font-semibold text-violet-950" data-cr-aging-waiting-completion>0</p>
                <p class="mt-1 text-xs text-violet-700">Retur Pelanggan</p>
            </div>
            <div class="rounded border border-emerald-200 bg-white p-4 shadow-sm">
                <p class="text-sm text-emerald-700">Rata-rata Waktu Penyelesaian</p>
                <p class="mt-2 text-xl font-semibold text-emerald-950" data-cr-aging-average-resolution>0 menit</p>
                <p class="mt-1 text-xs text-emerald-700">Retur Pelanggan</p>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">Report Registry</h2>
                    <p class="mt-1 text-sm text-slate-500">Metadata laporan, filter, hak akses, dan status ekspor.</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-[180px_180px_auto]">
                    <select id="report-registry-category-filter" class="rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua Kategori</option>
                        <?php $__currentLoopData = $reportCategories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($category); ?>"><?php echo e(str($category)->replace('-', ' ')->title()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <select id="report-registry-module-filter" class="rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua Modul</option>
                        <?php $__currentLoopData = $reportModules; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $module): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($module); ?>"><?php echo e(str($module)->replace('-', ' ')->title()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <button type="button" data-report-registry-refresh class="rounded border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Refresh</button>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table id="report-registry-table" class="w-full min-w-[1400px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-900 text-xs uppercase text-slate-100">
                            <th class="px-3 py-3">Report</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Modul</th>
                            <th class="px-3 py-3">Filter</th>
                            <th class="px-3 py-3">Ekspor</th>
                            <th class="px-3 py-3">Permission</th>
                            <th class="px-3 py-3">Terakhir Dibuat</th>
                            <th class="px-3 py-3">Dibuat Oleh</th>
                            <th class="px-3 py-3">Last Exported</th>
                            <th class="px-3 py-3">Exported By</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-900">Laporan Penjualan</h2>
            </div>
            <div class="overflow-x-auto">
                <table id="report-sales-table" class="w-full min-w-[1320px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Penjualan</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Tipe Pelanggan</th>
                            <th class="px-3 py-3">Kasir</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Diskon</th>
                            <th class="px-3 py-3">Pajak</th>
                            <th class="px-3 py-3">Total Bruto</th>
                            <th class="px-3 py-3">Retur Pelanggan</th>
                            <th class="px-3 py-3">Net Total</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="rounded border border-indigo-200 bg-white p-4 shadow-sm">
            <div class="mb-3 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-semibold text-indigo-950">Laporan Retur Pelanggan</h2>
                    <p class="mt-1 text-sm text-indigo-700">Item retur berdasarkan kasir, produk, alasan, status, dan penyelesaian.</p>
                </div>
            </div>
            <div class="mb-4 flex flex-wrap gap-2">
                <button type="button" data-cr-tab="summary" class="rounded border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700">Summary</button>
                <button type="button" data-cr-tab="aging" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Aging</button>
                <button type="button" data-cr-tab="detail" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Detail</button>
                <button type="button" data-cr-tab="exchange" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Exchange</button>
                <button type="button" data-cr-tab="net-sales" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Penjualan Bersih</button>
                <button type="button" data-cr-tab="cashier" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Kasir</button>
                <button type="button" data-cr-tab="product" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Produk</button>
                <button type="button" data-cr-tab="reason" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Reason</button>
                <button type="button" data-cr-tab="status" class="rounded border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-700">Status</button>
            </div>
            <div data-cr-panel="summary" class="mb-4 grid gap-4 xl:grid-cols-2">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[520px] text-left text-sm">
                        <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Metric</th><th class="px-3 py-3">Value</th></tr></thead>
                        <tbody data-cr-summary-rows></tbody>
                    </table>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Status</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                        <tbody data-cr-status-rows></tbody>
                    </table>
                </div>
            </div>
            <div data-cr-panel="aging" class="mb-4 hidden space-y-4">
                <div class="grid gap-4 xl:grid-cols-3">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Metric</th><th class="px-3 py-3">Value</th></tr></thead>
                            <tbody data-cr-aging-summary-rows></tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">KPI</th><th class="px-3 py-3">Rata-rata</th></tr></thead>
                            <tbody data-cr-aging-kpi-rows></tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[520px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">SLA</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                            <tbody data-cr-aging-sla-rows></tbody>
                        </table>
                    </div>
                </div>
                <div class="grid gap-4 xl:grid-cols-2">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[680px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Status</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Terbuka</th><th class="px-3 py-3">Rata-rata</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                            <tbody data-cr-aging-status-rows></tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[680px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Cabang</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Terbuka</th><th class="px-3 py-3">Rata-rata</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                            <tbody data-cr-aging-branch-rows></tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[680px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Kasir</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Terbuka</th><th class="px-3 py-3">Rata-rata</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                            <tbody data-cr-aging-cashier-rows></tbody>
                        </table>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[680px] text-left text-sm">
                            <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Apoteker</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Terbuka</th><th class="px-3 py-3">Rata-rata</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                            <tbody data-cr-aging-pharmacist-rows></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div data-cr-panel="exchange" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[980px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">No. Retur</th><th class="px-3 py-3">Barang Lama</th><th class="px-3 py-3">Barang Baru</th><th class="px-3 py-3">Retur</th><th class="px-3 py-3">Penukaran</th><th class="px-3 py-3">Selisih</th><th class="px-3 py-3">Penyelesaian</th></tr></thead>
                    <tbody data-cr-exchange-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="net-sales" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[720px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Total Penjualan</th><th class="px-3 py-3">Total Retur</th><th class="px-3 py-3">Penjualan Bersih</th><th class="px-3 py-3">Persentase Retur</th><th class="px-3 py-3">Sumber</th></tr></thead>
                    <tbody data-cr-net-sales-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="cashier" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Kasir</th><th class="px-3 py-3">Jumlah Retur</th><th class="px-3 py-3">Nilai Retur</th><th class="px-3 py-3">Nilai Penukaran</th><th class="px-3 py-3">Selisih Bersih</th></tr></thead>
                    <tbody data-cr-cashier-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="product" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Produk</th><th class="px-3 py-3">Jumlah Diretur</th><th class="px-3 py-3">Nilai Retur</th><th class="px-3 py-3">Qty Retur</th></tr></thead>
                    <tbody data-cr-product-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="reason" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Reason</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Persentase</th></tr></thead>
                    <tbody data-cr-reason-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="status" class="mb-4 hidden overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-sm">
                    <thead><tr class="border-b text-xs uppercase text-slate-500"><th class="px-3 py-3">Status</th><th class="px-3 py-3">Jumlah</th><th class="px-3 py-3">Nilai Retur</th></tr></thead>
                    <tbody data-cr-status-tab-rows></tbody>
                </table>
            </div>
            <div data-cr-panel="detail">
            <div class="overflow-x-auto">
                <table id="report-customer-returns-table" class="w-full min-w-[1660px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-indigo-100 text-xs uppercase text-indigo-700">
                            <th class="px-3 py-3">No. Retur</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Invoice</th>
                            <th class="px-3 py-3">Exchange</th>
                            <th class="px-3 py-3">Pelanggan</th>
                            <th class="px-3 py-3">Kasir</th>
                            <th class="px-3 py-3">Apoteker</th>
                            <th class="px-3 py-3">Produk</th>
                            <th class="px-3 py-3">Batch</th>
                            <th class="px-3 py-3">Qty</th>
                            <th class="px-3 py-3">Alasan</th>
                            <th class="px-3 py-3">Baris Retur</th>
                            <th class="px-3 py-3">Total Retur</th>
                            <th class="px-3 py-3">Exchange Total</th>
                            <th class="px-3 py-3">Difference</th>
                            <th class="px-3 py-3">Penyelesaian</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Inspection</th>
                            <th class="px-3 py-3">Document</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            </div>
        </div>

        <div class="grid gap-4 xl:grid-cols-2">
            <div class="min-w-0 rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-base font-semibold text-gray-900">Stok Rendah</h2>
                <div class="overflow-x-auto">
                    <table id="report-low-stocks-table" class="w-full min-w-[1080px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Brand</th>
                                <th class="px-3 py-3">Produsen</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Minimum</th>
                                <th class="px-3 py-3">Expired</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div class="min-w-0 rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h2 class="mb-3 text-base font-semibold text-gray-900">Dekat Expired</h2>
                <div class="overflow-x-auto">
                    <table id="report-near-expiry-table" class="w-full min-w-[1020px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Brand</th>
                                <th class="px-3 py-3">Produsen</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Expired</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <script src="<?php echo e(asset('js/modules/report.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/reports/index.blade.php ENDPATH**/ ?>