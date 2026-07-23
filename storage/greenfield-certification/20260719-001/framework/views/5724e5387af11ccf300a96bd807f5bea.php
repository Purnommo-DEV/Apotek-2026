<?php $__env->startSection('breadcrumb', 'Pembelian / Pembayaran Supplier'); ?>
<?php $__env->startSection('page-title', 'Pembayaran Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SupplierPaymentModule = {
            datatableUrl: <?php echo json_encode(route('supplier-payments.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('supplier-payments.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('supplier-payments'), 15, 512) ?>,
            contextUrl: <?php echo json_encode(route('supplier-payments.invoices.context', ['supplierInvoice' => '__ID__']), 512) ?>,
            exportUrl: <?php echo json_encode(url('supplier-payments/export'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
            canCreate: <?php echo json_encode(auth()->user()?->hasPermission('supplier-payments.create') ?? false, 15, 512) ?>,
            canExport: <?php echo json_encode(auth()->user()?->hasPermission('supplier-payments.export') ?? false, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <header class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase text-emerald-700">Supplier Settlement</p>
                <h2 class="mt-1 text-lg font-semibold text-gray-950">Pembayaran Supplier</h2>
                <p class="mt-1 text-sm text-gray-500">Catat, verifikasi, dan selesaikan pembayaran berdasarkan Invoice Supplier yang sudah siap dibayar.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'supplier-payments.export')): ?>
                    <a href="<?php echo e(route('supplier-payments.export', 'excel')); ?>" class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50" title="Export daftar pembayaran ke Excel"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-spreadsheet','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-spreadsheet','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>Excel</a>
                    <a href="<?php echo e(route('supplier-payments.export', 'pdf')); ?>" class="inline-flex items-center gap-2 rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" title="Export daftar pembayaran ke PDF"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?>PDF</a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\SupplierPayment::class)): ?>
                    <button type="button" data-sp-create class="inline-flex items-center gap-2 rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?>Catat Pembayaran</button>
                <?php endif; ?>
            </div>
        </header>

        <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5" aria-label="Ringkasan Pembayaran Supplier">
            <article class="rounded-lg border border-sky-100 bg-white p-4 shadow-sm"><div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-sky-50 p-2 text-sky-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'calendar','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'calendar','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($paymentKpis['today'], 0)); ?></strong></div><p class="mt-3 text-sm font-semibold text-gray-900">Pembayaran Hari Ini</p><p class="mt-1 text-xs text-gray-500">Dokumen dengan tanggal pembayaran hari ini.</p></article>
            <article class="rounded-lg border border-blue-100 bg-white p-4 shadow-sm"><div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-blue-50 p-2 text-blue-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'shield-check','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'shield-check','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($paymentKpis['verified'], 0)); ?></strong></div><p class="mt-3 text-sm font-semibold text-gray-900">Siap Settlement</p><p class="mt-1 text-xs text-gray-500">Sudah diverifikasi dan menunggu pencatatan.</p></article>
            <article class="rounded-lg border border-orange-100 bg-white p-4 shadow-sm"><div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-orange-50 p-2 text-orange-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'activity','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'activity','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($paymentKpis['partial'], 0)); ?></strong></div><p class="mt-3 text-sm font-semibold text-gray-900">Pembayaran Sebagian</p><p class="mt-1 text-xs text-gray-500">Invoice masih memiliki outstanding.</p></article>
            <article class="rounded-lg border border-emerald-100 bg-white p-4 shadow-sm"><div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-emerald-50 p-2 text-emerald-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'circle-check','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'circle-check','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($paymentKpis['paid'], 0)); ?></strong></div><p class="mt-3 text-sm font-semibold text-gray-900">Pelunasan</p><p class="mt-1 text-xs text-gray-500">Settlement yang menutup outstanding invoice.</p></article>
            <article class="rounded-lg border border-violet-100 bg-white p-4 shadow-sm sm:col-span-2 xl:col-span-1"><div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-violet-50 p-2 text-violet-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?></span></div><p class="mt-3 text-lg font-bold text-gray-950"><?php echo e(currency($paymentKpis['total_settled'])); ?></p><p class="mt-1 text-sm font-semibold text-gray-900">Total Settlement</p><p class="mt-1 text-xs text-gray-500">Akumulasi pembayaran yang sudah dicatat.</p></article>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div class="xl:col-span-2"><label for="sp-search" class="mb-1 block text-sm font-medium text-gray-700">Cari</label><input id="sp-search" type="search" placeholder="Nomor pembayaran, invoice, supplier, atau referensi" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></div>
                <div><label for="sp-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label><select id="sp-supplier-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Semua supplier</option><?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
                <div><label for="sp-invoice-filter" class="mb-1 block text-sm font-medium text-gray-700">Invoice Supplier</label><select id="sp-invoice-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Semua invoice</option><?php $__currentLoopData = $invoices; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $invoice): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($invoice->id); ?>"><?php echo e($invoice->invoice_number); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
                <div><label for="sp-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label><select id="sp-status-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Semua status</option><?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
                <div><label for="sp-method-filter" class="mb-1 block text-sm font-medium text-gray-700">Metode</label><select id="sp-method-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Semua metode</option><?php $__currentLoopData = $paymentMethods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>"><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
                <div><label for="sp-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label><select id="sp-branch-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Semua cabang</option><?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select></div>
                <div class="grid grid-cols-2 gap-2"><div><label for="sp-date-from" class="mb-1 block text-sm font-medium text-gray-700">Dari</label><input id="sp-date-from" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></div><div><label for="sp-date-to" class="mb-1 block text-sm font-medium text-gray-700">Sampai</label><input id="sp-date-to" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></div></div>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table id="supplier-payments-table" class="w-full min-w-[1450px] text-left text-sm">
                    <thead><tr class="border-b border-gray-200 text-xs uppercase text-gray-500"><th class="px-3 py-3">Nomor Pembayaran</th><th class="px-3 py-3">Supplier</th><th class="px-3 py-3">Invoice Supplier</th><th class="px-3 py-3">Tanggal</th><th class="px-3 py-3 text-right">Nominal</th><th class="px-3 py-3 text-right">Outstanding Sebelum</th><th class="px-3 py-3 text-right">Outstanding Sesudah</th><th class="px-3 py-3">Metode</th><th class="px-3 py-3">Status</th><th class="px-3 py-3">Aksi</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </section>

    <div data-sp-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[96vh] w-full max-w-6xl overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 shadow-xl">
            <header class="sticky top-0 z-20 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4"><div><p class="text-xs font-semibold uppercase text-emerald-700">Supplier Settlement</p><h3 data-sp-modal-title class="mt-1 text-base font-semibold text-gray-950">Catat Pembayaran Supplier</h3><p class="mt-1 text-xs text-gray-500">Pilih Invoice Supplier yang sudah berada pada tahap pembayaran.</p></div><button type="button" data-sp-close class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" title="Tutup"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'x','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'x','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></button></header>
            <form data-sp-form method="POST" action="<?php echo e(route('supplier-payments.store')); ?>" enctype="multipart/form-data" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-sp-method>
                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">1. Informasi Pembayaran</h4><p class="mt-1 text-xs text-gray-500">Nomor dapat dikosongkan agar dibuat otomatis oleh layanan penomoran existing.</p></div>
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div><label for="sp-number" class="mb-1 block text-sm font-medium text-gray-700">Nomor Pembayaran</label><input id="sp-number" name="payment_number" type="text" maxlength="120" placeholder="Otomatis" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase"><p data-error-for="payment_number" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div><label for="sp-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Pembayaran</label><input id="sp-date" name="payment_date" type="date" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><p data-error-for="payment_date" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div class="md:col-span-2"><label for="sp-invoice" class="mb-1 block text-sm font-medium text-gray-700">Invoice Supplier</label><select id="sp-invoice" name="supplier_invoice_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><option value="">Pilih Invoice Supplier</option><?php $__currentLoopData = $invoices; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $invoice): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($invoice->id); ?>" data-supplier-id="<?php echo e($invoice->supplier_id); ?>"><?php echo e($invoice->invoice_number); ?> | <?php echo e($invoice->supplier?->name); ?> | <?php echo e(currency($invoice->outstanding_amount)); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select><p data-error-for="supplier_invoice_id" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div><label for="sp-method" class="mb-1 block text-sm font-medium text-gray-700">Metode Pembayaran</label><select id="sp-method" name="payment_method" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"><?php $__currentLoopData = $paymentMethods; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?><option value="<?php echo e($value); ?>"><?php echo e($label); ?></option><?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?></select><p data-error-for="payment_method" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div><label for="sp-reference" class="mb-1 block text-sm font-medium text-gray-700">Nomor Referensi</label><input id="sp-reference" name="reference_number" type="text" maxlength="120" placeholder="Nomor transfer, giro, atau VA" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase"><p data-error-for="reference_number" class="mt-1 hidden text-xs text-rose-600"></p></div>
                        <div class="md:col-span-2"><label for="sp-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label><textarea id="sp-notes" name="notes" rows="2" maxlength="5000" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea><p data-error-for="notes" class="mt-1 hidden text-xs text-rose-600"></p></div>
                    </div>
                </section>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">2. Informasi Invoice Readonly</h4><p class="mt-1 text-xs text-gray-500">Nilai berasal langsung dari Invoice Supplier dan tidak dapat diubah pada form pembayaran.</p></div>
                    <div data-sp-invoice-context class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4"><p class="text-sm text-gray-500 sm:col-span-2 xl:col-span-4">Pilih Invoice Supplier untuk melihat ringkasannya.</p></div>
                </section>

                <div class="grid gap-4 lg:grid-cols-[1fr_1.15fr]">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">3. Nominal Pembayaran</h4><p class="mt-1 text-xs text-gray-500">Nominal di bawah outstanding menjadi pembayaran sebagian; nominal yang menutup outstanding menjadi pelunasan.</p></div>
                        <label for="sp-amount" class="mb-1 block text-sm font-medium text-gray-700">Nominal Pembayaran</label><input id="sp-amount" name="amount" type="number" min="0.01" step="0.01" required class="w-full rounded-lg border border-gray-300 px-3 py-3 text-right text-lg font-semibold"><p data-error-for="amount" class="mt-1 hidden text-xs text-rose-600"></p>
                        <div data-sp-projection class="mt-4 rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500">Pilih invoice dan isi nominal untuk melihat proyeksi settlement.</div>
                    </section>
                    <section class="rounded-lg border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
                        <div class="flex items-center justify-between gap-3"><div><h4 class="text-sm font-semibold text-emerald-950">Ringkasan Settlement</h4><p class="mt-1 text-xs text-emerald-800">Informasi operasional sebelum settlement.</p></div><span data-sp-summary-status></span></div>
                        <div data-sp-summary class="mt-4 grid gap-3 sm:grid-cols-2"><p class="text-sm text-emerald-800 sm:col-span-2">Ringkasan akan tampil setelah invoice dipilih.</p></div>
                        <div class="mt-4"><div class="mb-1 flex items-center justify-between text-xs font-semibold text-emerald-900"><span>Progress Pembayaran Invoice</span><span data-sp-progress-label>0%</span></div><div class="h-2 overflow-hidden rounded bg-white"><div data-sp-progress-bar class="h-full w-0 bg-emerald-600 transition-all"></div></div></div>
                    </section>
                </div>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4"><h4 class="text-sm font-semibold text-gray-950">4. Bukti Pembayaran</h4><p class="mt-1 text-xs text-gray-500">Unggah PDF, JPG, atau PNG maksimal 10 MB per file. File dapat dipratinjau dan diunduh pada detail pembayaran.</p></div>
                    <input name="attachments[]" type="file" multiple accept=".pdf,.jpg,.jpeg,.png" class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"><p data-error-for="attachments" class="mt-1 hidden text-xs text-rose-600"></p><div data-sp-existing-attachments class="mt-3 flex flex-wrap gap-2"></div>
                </section>

                <div class="sticky bottom-0 flex flex-col-reverse gap-2 border-t border-gray-200 bg-white/95 px-1 py-4 backdrop-blur sm:flex-row sm:justify-end"><button type="button" data-sp-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700">Batal</button><button type="submit" data-sp-submit class="rounded-lg bg-emerald-700 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-800">Simpan Draf</button></div>
            </form>
        </div>
    </div>

    <div data-sp-detail-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[96vh] w-full max-w-7xl overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
            <header class="sticky top-0 z-20 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4"><div><p class="text-xs font-semibold uppercase text-emerald-700">Detail Settlement</p><h3 data-sp-detail-title class="mt-1 text-base font-semibold text-gray-950">-</h3></div><button type="button" data-sp-detail-close class="rounded-lg p-2 text-gray-500 hover:bg-gray-100" title="Tutup"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'x','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'x','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></button></header>
            <div class="space-y-4 p-5">
                <div data-sp-detail-actions class="flex flex-wrap gap-2"></div>
                <section class="rounded-lg border border-gray-200 p-4"><div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"><div><h4 class="text-sm font-semibold text-gray-950">Ringkasan Pembayaran</h4><p class="mt-1 text-xs text-gray-500">Nominal, outstanding, metode, status, dan relasi invoice.</p></div><div data-sp-detail-badges class="flex flex-wrap gap-2"></div></div><div data-sp-detail-summary class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5"></div><div class="mt-4"><div class="mb-1 flex justify-between text-xs font-semibold text-gray-700"><span>Progress Invoice</span><span data-sp-detail-progress-label>-</span></div><div class="h-2 overflow-hidden rounded bg-gray-100"><div data-sp-detail-progress-bar class="h-full bg-emerald-600"></div></div></div></section>
                <div class="grid gap-4 xl:grid-cols-2"><section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Timeline</h4><div data-sp-detail-timeline class="mt-4"></div></section><section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Bukti Pembayaran</h4><div data-sp-detail-attachments class="mt-3 space-y-2"></div></section></div>
                <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Procurement Progress dan Dokumen Terkait</h4><div data-sp-detail-related class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-5"></div></section>
                <div class="grid gap-4 xl:grid-cols-2"><section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Document Registry</h4><div data-sp-detail-documents class="mt-3 space-y-2"></div></section><section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Audit Trail</h4><div data-sp-detail-audit class="mt-3 space-y-2"></div></section></div>
            </div>
        </div>
    </div>

    <?php ($supplierPaymentScript = 'js/modules/supplier-payment.js'); ?>
    <script src="<?php echo e(asset($supplierPaymentScript)); ?>?v=<?php echo e(filemtime(public_path($supplierPaymentScript))); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-payments/index.blade.php ENDPATH**/ ?>