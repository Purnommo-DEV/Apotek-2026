<?php $__env->startSection('breadcrumb', 'Pembelian / Faktur Supplier'); ?>
<?php $__env->startSection('page-title', 'Faktur Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SupplierInvoiceModule = {
            datatableUrl: <?php echo json_encode(route('supplier-invoices.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('supplier-invoices.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('supplier-invoices'), 15, 512) ?>,
            contextUrl: <?php echo json_encode(route('supplier-invoices.goods-receipts.context', ['goodsReceipt' => '__ID__']), 512) ?>,
            lookupUrl: <?php echo json_encode(route('supplier-invoices.lookup'), 15, 512) ?>,
            purchasesUrl: <?php echo json_encode(route('purchases.index'), 15, 512) ?>,
            returnsUrl: <?php echo json_encode(route('returns.index'), 15, 512) ?>,
            creditNotesUrl: <?php echo json_encode(route('credit-notes.index'), 15, 512) ?>,
            supplierPaymentsUrl: <?php echo json_encode(route('supplier-payments.index'), 15, 512) ?>,
            supplierPaymentSummaryUrl: <?php echo json_encode(route('supplier-payments.invoices.summary', ['supplierInvoice' => '__ID__']), 512) ?>,
            exportUrl: <?php echo json_encode(url('supplier-invoices/export'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
            canExport: <?php echo json_encode(auth()->user()?->hasPermission('supplier-invoices.export') ?? false, 15, 512) ?>,
            canVerify: <?php echo json_encode(auth()->user()?->hasPermission('supplier-invoices.approve') ?? false, 15, 512) ?>,
            canViewSupplierPayments: <?php echo json_encode(auth()->user()?->hasPermission('supplier-payments.view') ?? false, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <header class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase text-teal-700">Procurement Completion</p>
                <h2 class="mt-1 text-lg font-semibold text-gray-950">Invoice Supplier</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola tagihan supplier dan periksa kesesuaian Purchase Order, Goods Receiving, serta invoice.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'supplier-invoices.export')): ?>
                    <a href="<?php echo e(route('supplier-invoices.export', 'excel')); ?>" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50" title="Export daftar ke Excel">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?> Excel
                    </a>
                    <a href="<?php echo e(route('supplier-invoices.export', 'pdf')); ?>" class="inline-flex items-center gap-2 rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" title="Export daftar ke PDF">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?> PDF
                    </a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\SupplierInvoice::class)): ?>
                    <button type="button" data-si-create class="inline-flex items-center gap-2 rounded-lg bg-teal-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-teal-800">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'plus','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'plus','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?> Registrasi Invoice
                    </button>
                <?php endif; ?>
            </div>
        </header>

        <section aria-labelledby="supplier-invoice-summary-title">
            <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase text-sky-700">Tagihan Supplier</p>
                    <h3 id="supplier-invoice-summary-title" class="mt-1 text-base font-semibold text-gray-950">Ringkasan Invoice</h3>
                </div>
                <p class="text-xs text-gray-500">Data readonly dari dokumen Invoice Supplier yang telah tersimpan.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-lg border border-sky-100 bg-white p-4 shadow-sm" title="Seluruh Invoice Supplier termasuk draf dan dokumen yang dibatalkan.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-sky-50 p-2 text-sky-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'receipt','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'receipt','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($invoiceKpis['total'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Total Invoice</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Dokumen tagihan supplier yang tercatat.</p>
                </article>
                <article class="rounded-lg border border-amber-100 bg-white p-4 shadow-sm" title="Invoice terverifikasi atau sedang menunggu proses pembayaran BA-PI-002.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-amber-50 p-2 text-amber-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'history','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'history','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($invoiceKpis['awaiting_payment'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Menunggu Pembayaran</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Belum menjalankan transaksi pembayaran.</p>
                </article>
                <article class="rounded-lg border border-rose-100 bg-white p-4 shadow-sm" title="Invoice outstanding dengan tanggal jatuh tempo yang telah lewat.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-rose-50 p-2 text-rose-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'alert-triangle','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'alert-triangle','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($invoiceKpis['overdue'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Terlambat</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Tagihan aktif yang melewati jatuh tempo.</p>
                </article>
                <article class="rounded-lg border border-emerald-100 bg-white p-4 shadow-sm" title="Total outstanding invoice, tidak termasuk dokumen yang dibatalkan.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-emerald-50 p-2 text-emerald-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'cash','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'cash','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-lg text-gray-950"><?php echo e(currency($invoiceKpis['outstanding'])); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Total Outstanding</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Nilai tagihan yang belum diselesaikan.</p>
                </article>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm" aria-label="Filter Invoice Supplier">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-5">
                <div class="xl:col-span-2">
                    <label for="si-search" class="mb-1 block text-sm font-medium text-gray-700">Pencarian</label>
                    <div class="relative"><span class="pointer-events-none absolute left-3 top-2.5 text-gray-400"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'search','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'search','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><input id="si-search" type="search" placeholder="Invoice, supplier, PO, atau Goods Receiving" class="w-full rounded-lg border border-gray-300 py-2 pl-9 pr-3 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"></div>
                </div>
                <div>
                    <label for="si-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                    <select id="si-supplier-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><option value="">Semua supplier</option><?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
                </div>
                <div>
                    <label for="si-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="si-branch-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><option value="">Semua cabang</option><?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
                </div>
                <div>
                    <label for="si-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="si-status-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><option value="">Semua status</option><?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
                </div>
                <div>
                    <label for="si-po-filter" class="mb-1 block text-sm font-medium text-gray-700">Purchase Order</label>
                    <select id="si-po-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><option value="">Semua PO</option><?php $__currentLoopData = $purchaseOrders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $purchase): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($purchase->id); ?>"><?php echo e($purchase->purchase_number); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select>
                </div>
                <div>
                    <label for="si-invoice-from" class="mb-1 block text-sm font-medium text-gray-700">Invoice Mulai</label>
                    <input id="si-invoice-from" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                </div>
                <div>
                    <label for="si-invoice-to" class="mb-1 block text-sm font-medium text-gray-700">Invoice Sampai</label>
                    <input id="si-invoice-to" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                </div>
                <div>
                    <label for="si-due-to" class="mb-1 block text-sm font-medium text-gray-700">Jatuh Tempo Sampai</label>
                    <input id="si-due-to" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                </div>
                <div>
                    <label for="si-outstanding-filter" class="mb-1 block text-sm font-medium text-gray-700">Outstanding</label>
                    <select id="si-outstanding-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><option value="">Semua</option><option value="open">Masih Outstanding</option><option value="settled">Sudah Selesai</option></select>
                </div>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table id="supplier-invoices-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead><tr class="border-b border-gray-200 text-xs uppercase text-gray-500"><th class="px-3 py-3">Nomor Invoice</th><th class="px-3 py-3">Supplier</th><th class="px-3 py-3">Purchase Order</th><th class="px-3 py-3">Goods Receiving</th><th class="px-3 py-3">Tanggal Invoice</th><th class="px-3 py-3">Jatuh Tempo</th><th class="px-3 py-3 text-right">Nilai Invoice</th><th class="px-3 py-3 text-right">Outstanding</th><th class="px-3 py-3">Status Invoice</th><th class="px-3 py-3">Status Pembayaran</th><th class="px-3 py-3">Aksi</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </section>

    <div data-si-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[96vh] w-full max-w-7xl overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 shadow-xl">
            <header class="sticky top-0 z-20 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4">
                <div><p class="text-xs font-semibold uppercase text-teal-700">Tagihan Supplier</p><h3 data-si-modal-title class="mt-1 text-base font-semibold text-gray-950">Registrasi Invoice Supplier</h3><p class="mt-1 text-xs text-gray-500">Pilih Goods Receiving agar relasi supplier dan Purchase Order terisi otomatis.</p></div>
                <button type="button" data-si-close class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-100">Tutup</button>
            </header>

            <form data-si-form method="POST" action="<?php echo e(route('supplier-invoices.store')); ?>" enctype="multipart/form-data" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-si-method>

                <div class="border-l-4 border-sky-500 bg-sky-50 px-4 py-3 text-sm text-sky-900">
                    <p class="font-semibold">Pahami Invoice Supplier sebelum registrasi</p>
                    <p class="mt-1 leading-6">Invoice Supplier adalah tagihan resmi yang diterima dari supplier setelah barang diterima. Pastikan nomor invoice, tanggal invoice, dan nilai invoice sesuai dengan dokumen dari supplier.</p>
                </div>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">1. Informasi Invoice</h4><p class="mt-1 text-xs text-gray-500">Invoice Supplier adalah tagihan dari supplier setelah Goods Receiving selesai dicatat.</p></div>
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div>
                            <label for="si-number" class="mb-1 block text-sm font-medium text-gray-700">Nomor Invoice Supplier</label>
                            <input id="si-number" name="invoice_number" type="text" required maxlength="120" placeholder="INV-SUP-001" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                            <p data-error-for="invoice_number" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div class="xl:col-span-2">
                            <label for="si-receipt" class="mb-1 block text-sm font-medium text-gray-700">Goods Receiving</label>
                            <select id="si-receipt" name="goods_receipt_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100">
                                <option value="">Pilih Goods Receiving</option>
                                <?php $__currentLoopData = $goodsReceipts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $receipt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($receipt->id); ?>"><?php echo e($receipt->receipt_number); ?> | <?php echo e($receipt->supplier?->name); ?> | <?php echo e($receipt->purchaseOrder?->purchase_number); ?> | <?php echo e(date_id($receipt->receipt_date)); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <p class="mt-1 text-xs text-gray-500">Supplier, PO, tanggal receive, status, dan produk akan tampil otomatis.</p>
                            <p data-error-for="goods_receipt_id" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div><label for="si-invoice-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Invoice</label><input id="si-invoice-date" name="invoice_date" type="date" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><p data-error-for="invoice_date" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div><label for="si-due-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Jatuh Tempo</label><input id="si-due-date" name="due_date" type="date" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><p data-error-for="due_date" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div><label class="mb-1 block text-sm font-medium text-gray-700">Supplier</label><input data-si-supplier type="text" readonly value="Pilih Goods Receiving" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700"></div>
                        <div><label class="mb-1 block text-sm font-medium text-gray-700">Purchase Order</label><input data-si-purchase type="text" readonly value="Pilih Goods Receiving" class="w-full rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-700"></div>
                        <div class="md:col-span-2"><label class="mb-1 block text-sm font-medium text-gray-700">Informasi Receive</label><div data-si-receipt-summary class="min-h-10 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-500">Tanggal dan status receive akan tampil di sini.</div></div>
                        <div><label for="si-other-cost" class="mb-1 block text-sm font-medium text-gray-700">Biaya Lain dari Faktur Supplier</label><input id="si-other-cost" name="other_cost" type="number" min="0" step="0.01" value="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><p class="mt-1 text-xs text-gray-500">Transport, packing, administrasi, atau asuransi sesuai faktur. Tulis rinciannya pada Catatan.</p><p data-error-for="other_cost" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div class="md:col-span-2 xl:col-span-3"><label for="si-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label><textarea id="si-notes" name="notes" rows="2" maxlength="5000" placeholder="Contoh: transport Rp50.000 dan administrasi Rp10.000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"></textarea></div>
                    </div>
                </section>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">2. Detail Produk</h4><p class="mt-1 text-xs text-gray-500">Produk, Qty PO, Qty Receive, harga, diskon, dan pajak berasal dari Goods Receiving serta Purchase Order. Isi Qty Invoice sesuai dokumen supplier.</p></div>
                    <div data-si-items-empty class="rounded-lg border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500">Pilih Goods Receiving untuk memuat produk.</div>
                    <div data-si-items-wrapper class="hidden overflow-x-auto"><table class="w-full min-w-[1250px] text-sm"><thead><tr class="border-b border-gray-200 text-xs uppercase text-gray-500"><th class="px-3 py-2 text-left">Produk</th><th class="px-3 py-2 text-right">Qty PO</th><th class="px-3 py-2 text-right">Qty Receive</th><th class="px-3 py-2 text-right">Qty Invoice</th><th class="px-3 py-2 text-right">Harga</th><th class="px-3 py-2 text-right">Diskon</th><th class="px-3 py-2 text-right">Pajak</th><th class="px-3 py-2 text-right">Subtotal</th><th class="px-3 py-2">Matching</th></tr></thead><tbody data-si-items></tbody></table></div>
                    <p data-error-for="items" class="mt-2 hidden text-xs text-rose-600"></p>
                </section>

                <div class="grid gap-4 lg:grid-cols-2">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <div><h4 class="text-sm font-semibold text-gray-950">3. Smart Validation dan Three-Way Matching</h4><p class="mt-1 text-xs text-gray-500">Peringatan menggunakan data existing, bersifat readonly, dan tidak menghalangi penyimpanan atau registrasi.</p></div>
                        <div data-si-smart-validation class="mt-4 space-y-2" aria-live="polite"><p class="text-sm text-gray-500">Isi nomor invoice dan pilih Goods Receiving untuk menjalankan pemeriksaan.</p></div>
                        <div data-si-matching class="mt-4 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-500">Data matching akan tampil setelah Goods Receiving dipilih.</div>
                    </section>
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <div><h4 class="text-sm font-semibold text-gray-950">4. Ringkasan</h4><p class="mt-1 text-xs text-gray-500">Perhitungan tampilan akan diverifikasi ulang oleh server saat disimpan.</p></div>
                        <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-3 text-sm"><div><dt class="text-gray-500">Subtotal</dt><dd data-si-subtotal class="mt-1 font-semibold text-gray-950">Rp 0</dd></div><div><dt class="text-gray-500">Diskon</dt><dd data-si-discount class="mt-1 font-semibold text-gray-950">Rp 0</dd></div><div><dt class="text-gray-500">PPN</dt><dd data-si-tax class="mt-1 font-semibold text-gray-950">Rp 0</dd></div><div><dt class="text-gray-500">Biaya Lain</dt><dd data-si-other class="mt-1 font-semibold text-gray-950">Rp 0</dd></div><div><dt class="text-gray-500">Credit Note</dt><dd class="mt-1 font-semibold text-gray-950">Rp 0 <span class="block text-[11px] font-normal text-gray-500">Belum digunakan pada BA-PI-001</span></dd></div><div><dt class="text-gray-500">Grand Total</dt><dd data-si-grand class="mt-1 text-base font-bold text-teal-800">Rp 0</dd></div><div class="col-span-2 border-t border-gray-200 pt-3"><dt class="text-gray-500">Outstanding</dt><dd data-si-outstanding class="mt-1 text-lg font-bold text-rose-700">Rp 0</dd></div></dl>
                    </section>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm"><div><h4 class="text-sm font-semibold text-gray-950">5. Informasi Supplier</h4><p class="mt-1 text-xs text-gray-500">Informasi readonly untuk membantu peninjauan tagihan.</p></div><div data-si-smart class="mt-4 grid gap-3 sm:grid-cols-2"><p class="text-sm text-gray-500">Pilih Goods Receiving.</p></div></section>
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm"><div><h4 class="text-sm font-semibold text-gray-950">Ringkasan Procurement</h4><p class="mt-1 text-xs text-gray-500">Relasi PO, Goods Receiving, Invoice, Retur Supplier, Credit Note, dan outstanding.</p></div><div data-si-procurement class="mt-4 grid gap-3 sm:grid-cols-2"><p class="text-sm text-gray-500">Pilih Goods Receiving.</p></div></section>
                </div>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div><h4 class="text-sm font-semibold text-gray-950">6. Lampiran Invoice</h4><p class="mt-1 text-xs text-gray-500">PDF, JPG, atau PNG. Maksimum 10 MB per file dan 10 file per penyimpanan.</p></div>
                    <input id="si-attachments" name="attachments[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" class="mt-4 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                    <p data-error-for="attachments" class="mt-1 hidden text-xs text-rose-600"></p>
                    <div data-si-existing-attachments class="mt-3 hidden space-y-2"></div>
                </section>

                <footer class="sticky bottom-0 z-10 flex flex-col-reverse gap-2 border-t border-gray-200 bg-white px-5 py-4 sm:flex-row sm:items-center sm:justify-end">
                    <button type="button" data-si-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-si-submit class="inline-flex items-center justify-center gap-2 rounded-lg bg-teal-700 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-teal-800"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'receipt','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'receipt','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?> Simpan Draf</button>
                </footer>
            </form>
        </div>
    </div>

    <div data-si-detail-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[96vh] w-full max-w-7xl overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
            <header class="sticky top-0 z-20 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4"><div><p class="text-xs font-semibold uppercase text-teal-700">Detail Tagihan Supplier</p><h3 data-si-detail-title class="mt-1 text-base font-semibold text-gray-950">-</h3></div><button type="button" data-si-detail-close class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-100">Tutup</button></header>
            <div class="space-y-4 p-5">
                <div data-si-detail-actions class="flex flex-wrap gap-2"></div>

                <section aria-labelledby="si-detail-summary-title">
                    <div class="mb-3"><p class="text-xs font-semibold uppercase text-teal-700">Ringkasan Readonly</p><h4 id="si-detail-summary-title" class="mt-1 text-sm font-semibold text-gray-950">Ringkasan Invoice</h4><p class="mt-1 text-xs text-gray-500">Nilai utama invoice untuk membantu pemeriksaan cepat sebelum proses pembayaran.</p></div>
                    <div data-si-detail-summary class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6"></div>
                </section>

                <div class="grid gap-4 lg:grid-cols-2">
                    <section class="rounded-lg border border-gray-200 bg-gray-50 p-4"><div><h4 class="text-sm font-semibold text-gray-950">Invoice Health</h4><p class="mt-1 text-xs text-gray-500">Indikator kondisi invoice berdasarkan jatuh tempo, outstanding, dan Credit Note existing.</p></div><div data-si-detail-health class="mt-3 flex flex-wrap gap-2"></div></section>
                    <section class="rounded-lg border border-gray-200 bg-gray-50 p-4"><div><h4 class="text-sm font-semibold text-gray-950">Status Operasional</h4><p class="mt-1 text-xs text-gray-500">Informasi readonly. Badge tidak menjalankan transaksi atau mengubah workflow.</p></div><div data-si-detail-operational class="mt-3 flex flex-wrap gap-2"></div></section>
                </div>

                <section class="rounded-lg border border-gray-200 p-4"><div><h4 class="text-sm font-semibold text-gray-950">Procurement Progress</h4><p class="mt-1 text-xs text-gray-500">Urutan dokumen procurement ditampilkan sebagai informasi dan tidak menggantikan workflow setiap modul.</p></div><div data-si-detail-progress class="mt-4"></div></section>

                <section class="rounded-lg border border-gray-200 p-4"><div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between"><div><h4 class="text-sm font-semibold text-gray-950">Detail Produk dan Three-Way Matching</h4><p class="mt-1 text-xs text-gray-500">Perbedaan ditampilkan sebagai informasi dan tidak memblokir lifecycle.</p></div><span data-si-detail-match-badge></span></div><div data-si-detail-items class="mt-3 overflow-x-auto"></div></section>

                <div class="grid gap-4 lg:grid-cols-3">
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Informasi Supplier</h4><div data-si-detail-smart class="mt-3 space-y-2"></div></section>
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Ringkasan Procurement</h4><div data-si-detail-procurement class="mt-3 space-y-2"></div></section>
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Outstanding dan Jatuh Tempo</h4><div data-si-detail-outstanding class="mt-3"></div></section>
                </div>

                <section class="rounded-lg border border-emerald-200 bg-emerald-50/40 p-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h4 class="text-sm font-semibold text-gray-950">Riwayat Pembayaran Supplier</h4><p class="mt-1 text-xs text-gray-500">Total pembayaran, outstanding, progress, dan bukti settlement untuk invoice ini.</p></div><div data-si-payment-actions class="flex flex-wrap gap-2"></div></div>
                    <div data-si-payment-summary class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><p class="text-sm text-gray-500 sm:col-span-2 xl:col-span-4">Memuat riwayat pembayaran...</p></div>
                    <div data-si-payment-history class="mt-4 overflow-x-auto"></div>
                </section>

                <section class="rounded-lg border border-gray-200 p-4"><div><h4 class="text-sm font-semibold text-gray-950">Dokumen Terkait</h4><p class="mt-1 text-xs text-gray-500">Buka dokumen sumber dan dokumen turunannya melalui halaman existing.</p></div><div data-si-detail-related class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5"></div></section>

                <div class="grid gap-4 lg:grid-cols-2">
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Timeline</h4><p class="mt-1 text-xs text-gray-500">Tahap pembayaran tetap terlihat sebagai kesiapan BA-PI-002.</p><div data-si-detail-timeline class="mt-4"></div></section>
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Dokumen dan Lampiran</h4><div data-si-detail-attachments class="mt-3 flex flex-wrap gap-2"></div><div class="my-4 border-t border-gray-200"></div><div data-si-detail-documents class="space-y-2"></div></section>
                </div>

                <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Audit Trail</h4><div data-si-detail-audit class="mt-3 grid gap-2 md:grid-cols-2"></div></section>
            </div>
        </div>
    </div>

    <?php ($supplierInvoiceScript = 'js/modules/supplier-invoice.js'); ?>
    <script src="<?php echo e(asset($supplierInvoiceScript)); ?>?v=<?php echo e(filemtime(public_path($supplierInvoiceScript))); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-invoices/index.blade.php ENDPATH**/ ?>