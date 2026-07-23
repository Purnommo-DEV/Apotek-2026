<?php $__env->startSection('breadcrumb', 'Keuangan / Nota Kredit Supplier'); ?>
<?php $__env->startSection('page-title', 'Nota Kredit Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.CreditNoteModule = {
            datatableUrl: <?php echo json_encode(route('credit-notes.datatable'), 15, 512) ?>,
            ledgerUrl: <?php echo json_encode(route('credit-notes.ledger.datatable'), 15, 512) ?>,
            dashboardUrl: <?php echo json_encode(route('credit-notes.dashboard'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('credit-notes.store'), 15, 512) ?>,
            expireUrl: <?php echo json_encode(route('credit-notes.expire'), 15, 512) ?>,
            exportExcelUrl: <?php echo json_encode(route('credit-notes.export.excel'), 15, 512) ?>,
            exportPdfUrl: <?php echo json_encode(route('credit-notes.export.pdf'), 15, 512) ?>,
            universalExportBaseUrl: <?php echo json_encode(url('import-export/export'), 15, 512) ?>,
            canUniversalExport: <?php echo json_encode(auth()->user()?->hasPermission('import-export.export') ?? false, 15, 512) ?>,
            supplierInvoiceLookupUrl: <?php echo json_encode(route('supplier-invoices.lookup'), 15, 512) ?>,
            canViewSupplierInvoices: <?php echo json_encode(auth()->user()?->hasPermission('supplier-invoices.view') ?? false, 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('credit-notes'), 15, 512) ?>,
            creditNoteNumberPreview: <?php echo json_encode($creditNoteNumberPreview, 15, 512) ?>,
            focusedReturnOrderId: <?php echo json_encode(request()->integer('return_order_id') ?: null, 15, 512) ?>,
            autoOpenRegistration: <?php echo json_encode(request()->query('open') === 'register', 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Nota Kredit Supplier</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola saldo Credit Note dari supplier, pemakaian, ledger, dan tanggal kadaluarsa.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'credit-notes.export')): ?>
                    <a data-credit-note-export-excel href="<?php echo e(route('credit-notes.export.excel')); ?>" data-tooltip="Unduh data Credit Note sesuai filter" class="inline-flex items-center gap-2 rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'archive','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'archive','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>Export Excel</a>
                    <a data-credit-note-export-pdf href="<?php echo e(route('credit-notes.export.pdf')); ?>" data-tooltip="Unduh laporan Credit Note sesuai filter" class="inline-flex items-center gap-2 rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?>Export PDF</a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'credit-notes.edit')): ?>
                    <button type="button" data-credit-note-expire data-tooltip="Tandai Credit Note yang sudah melewati tanggal berlaku" class="inline-flex items-center gap-2 rounded border border-amber-300 px-4 py-2 text-sm font-semibold text-amber-700 hover:bg-amber-50"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'calendar','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'calendar','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>Proses Kadaluarsa</button>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\CreditNote::class)): ?>
                    <button type="button" data-credit-note-open data-tooltip="Daftarkan Credit Note dari Retur Supplier" class="inline-flex items-center gap-2 rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?>Registrasi Credit Note</button>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-4 xl:grid-cols-7" data-credit-note-dashboard>
            <div class="rounded border border-emerald-200 bg-emerald-50 p-3 xl:col-span-2">
                <p class="text-xs font-semibold uppercase text-emerald-700">Total Saldo Credit Note</p>
                <p class="mt-2 text-xl font-semibold text-emerald-900" data-credit-note-card="total_credit_balance">Rp0</p>
            </div>
            <div class="rounded border border-sky-200 bg-sky-50 p-3">
                <p class="text-xs font-semibold uppercase text-sky-700">Nota Kredit Aktif</p>
                <p class="mt-2 text-2xl font-semibold text-sky-900" data-credit-note-card="active_credit_notes">0 Dokumen</p>
            </div>
            <div class="rounded border border-amber-200 bg-amber-50 p-3">
                <p class="text-xs font-semibold uppercase text-amber-700">Hampir Expired</p>
                <p class="mt-2 text-2xl font-semibold text-amber-900" data-credit-note-card="near_expired_credit_notes">0 Dokumen</p>
            </div>
            <div class="rounded border border-rose-200 bg-rose-50 p-3">
                <p class="text-xs font-semibold uppercase text-rose-700">Expired</p>
                <p class="mt-2 text-2xl font-semibold text-rose-900" data-credit-note-card="expired_credit_notes">0 Dokumen</p>
            </div>
            <div class="rounded border border-blue-200 bg-blue-50 p-3">
                <p class="text-xs font-semibold uppercase text-blue-700">Menunggu Credit Note</p>
                <p class="mt-2 text-2xl font-semibold text-blue-900" data-credit-note-card="waiting_credit_note">0 Dokumen</p>
            </div>
            <div class="rounded border border-slate-200 bg-slate-50 p-3">
                <p class="text-xs font-semibold uppercase text-slate-700">Pemakaian Bulan Ini</p>
                <p class="mt-2 text-xl font-semibold text-slate-900" data-credit-note-card="credit_usage_this_month">Rp0</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Saldo Kredit Supplier Terbesar</h3>
                <div class="mt-3 space-y-2 text-sm" data-credit-note-top-suppliers>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
            <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-slate-900">Reminder Expired</h3>
                <div class="mt-3 space-y-2 text-sm" data-credit-note-reminders>
                    <p class="text-slate-500">Belum ada data.</p>
                </div>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4 xl:grid-cols-5">
                <div>
                    <label for="credit-note-supplier-filter" class="mb-1 block text-sm font-medium text-slate-700">Supplier</label>
                    <select id="credit-note-supplier-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="ui-relation-note">Dikelola melalui: Master &darr; Supplier</p>
                </div>
                <div>
                    <label for="credit-note-branch-filter" class="mb-1 block text-sm font-medium text-slate-700">Cabang</label>
                    <select id="credit-note-branch-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="credit-note-status-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="credit-note-status-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="credit-note-expired-filter" class="mb-1 block text-sm font-medium text-slate-700">Expired</label>
                    <select id="credit-note-expired-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <option value="near">Hampir Expired</option>
                        <option value="yes">Expired</option>
                    </select>
                    <p class="ui-helper-text">Pilih Hampir Expired untuk meninjau saldo yang segera berakhir.</p>
                </div>
            </div>

            <div class="mb-4 grid gap-3 border-y border-slate-100 py-3 sm:grid-cols-3" aria-label="Ringkasan hasil filter">
                <div class="rounded-xl bg-slate-50 px-4 py-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Jumlah Credit Note</p>
                    <p class="mt-1 text-lg font-extrabold text-slate-950"><span data-credit-note-summary="total_notes">0</span></p>
                </div>
                <div class="rounded-xl bg-emerald-50 px-4 py-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-emerald-700">Total Nilai Awal</p>
                    <p class="mt-1 text-lg font-extrabold text-emerald-950" data-credit-note-summary="initial_amount_label">Rp0</p>
                </div>
                <div class="rounded-xl bg-blue-50 px-4 py-3">
                    <p class="text-xs font-bold uppercase tracking-wide text-blue-700">Total Sisa Saldo</p>
                    <p class="mt-1 text-lg font-extrabold text-blue-950" data-credit-note-summary="outstanding_balance_label">Rp0</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="credit-notes-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Nomor CN</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Retur</th>
                            <th class="px-3 py-3">Purchase</th>
                            <th class="px-3 py-3">Invoice</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Expired</th>
                            <th class="px-3 py-3">Nilai Awal</th>
                            <th class="px-3 py-3">Saldo</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-slate-900">Credit Ledger</h3>
            <p class="mb-3 text-xs text-slate-500">Riwayat penambahan, pemakaian, kadaluarsa, dan sisa saldo Credit Note.</p>
            <div class="overflow-x-auto">
                <table id="credit-note-ledgers-table" class="w-full min-w-[1500px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Nomor CN</th>
                            <th class="px-3 py-3">Supplier</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Credit</th>
                            <th class="px-3 py-3">Debit</th>
                            <th class="px-3 py-3">Saldo</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Purchase</th>
                            <th class="px-3 py-3">Retur</th>
                            <th class="px-3 py-3">User</th>
                            <th class="px-3 py-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-credit-note-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[94vh] w-full max-w-4xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <h3 class="text-base font-semibold text-slate-900">Registrasi Credit Note Supplier</h3>
                    <p class="mt-1 text-xs text-slate-500">Data retur akan diisi otomatis dan tetap dapat disesuaikan sesuai dokumen supplier.</p>
                </div>
                <button type="button" data-credit-note-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>
            <form data-credit-note-form class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <section class="rounded border border-slate-200 bg-slate-50/60 p-4">
                    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'repeat','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'repeat','class' => 'size-4 text-emerald-600']); ?>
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
                        <h4 class="text-sm font-semibold text-slate-900">Referensi Retur Supplier</h4>
                    </div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Retur Supplier</label>
                    <select name="return_order_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Pilih retur menunggu credit note</option>
                        <?php $__currentLoopData = $returnOrders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $returnOrder): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option
                                value="<?php echo e($returnOrder['id']); ?>"
                                data-return-payload="<?php echo e(json_encode($returnOrder, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>"
                            ><?php echo e($returnOrder['return_number']); ?> - <?php echo e($returnOrder['supplier_name']); ?> - <?php echo e($returnOrder['status_label']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="ui-relation-note">Sumber data: Retur Supplier yang sudah siap dibuatkan Credit Note.</p>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="return_order_id"></p>
                    <div data-credit-note-return-summary class="mt-4 hidden rounded border border-emerald-200 bg-white p-4">
                        <div class="mb-3 flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4 text-emerald-600']); ?>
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
                                <h5 class="text-sm font-semibold text-slate-900">Ringkasan Retur</h5>
                            </div>
                            <span data-credit-note-summary-field="status" class="rounded border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700">-</span>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div><p class="text-xs text-slate-500">Supplier</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="supplier">-</p></div>
                            <div><p class="text-xs text-slate-500">Nomor Retur</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="return_number">-</p></div>
                            <div><p class="text-xs text-slate-500">Purchase Order</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="purchase_number">-</p></div>
                            <div><p class="text-xs text-slate-500">Nomor Penerimaan</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="goods_receipt_number">-</p></div>
                            <div><p class="text-xs text-slate-500">Tanggal Retur</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="return_date">-</p></div>
                            <div><p class="text-xs text-slate-500">Referensi</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="invoice_reference">-</p></div>
                            <div><p class="text-xs text-slate-500">Total Kuantitas</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="total_quantity">0</p></div>
                            <div><p class="text-xs text-slate-500">Total Pajak</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-summary-field="tax_total">Rp0</p></div>
                            <div><p class="text-xs text-slate-500">Nilai Retur</p><p class="mt-1 text-sm font-semibold text-emerald-700" data-credit-note-summary-field="return_value_label">Rp0</p></div>
                            <div><p class="text-xs text-slate-500">Sisa Kredit</p><p class="mt-1 text-sm font-semibold text-amber-700" data-credit-note-summary-field="outstanding_credit_label">Rp0</p></div>
                        </div>
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full min-w-[560px] text-left text-xs">
                                <thead class="border-b border-slate-200 text-slate-500">
                                    <tr><th class="px-2 py-2">Produk</th><th class="px-2 py-2">Qty</th><th class="px-2 py-2">Alasan</th><th class="px-2 py-2 text-right">Pajak</th><th class="px-2 py-2 text-right">Nilai</th></tr>
                                </thead>
                                <tbody data-credit-note-summary-items>
                                    <tr><td colspan="5" class="px-2 py-3 text-center text-slate-500">Pilih Retur Supplier untuk melihat detail.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="rounded border border-slate-200 p-4">
                    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'receipt','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'receipt','class' => 'size-4 text-emerald-600']); ?>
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
                        <h4 class="text-sm font-semibold text-slate-900">Informasi Credit Note</h4>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Nomor Credit Note</label>
                            <input name="credit_note_number" type="text" readonly placeholder="<?php echo e($creditNoteNumberPreview); ?>" class="w-full rounded border border-slate-300 bg-slate-50 px-3 py-2 text-sm uppercase">
                            <p class="ui-helper-text">Preview: <span data-credit-note-number-preview><?php echo e($creditNoteNumberPreview); ?></span> (otomatis saat disimpan)</p>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="credit_note_number"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Terbit</label>
                            <input name="issued_date" type="date" value="<?php echo e(now()->toDateString()); ?>" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="issued_date"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Berlaku</label>
                            <input name="effective_date" type="date" value="<?php echo e(now()->toDateString()); ?>" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="effective_date"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Tanggal Expired</label>
                            <input name="expired_at" type="date" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <p class="ui-helper-text">Isi apabila supplier memberikan batas waktu penggunaan Credit Note.</p>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="expired_at"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Nilai Credit Note</label>
                            <input name="credit_note_amount" type="number" min="0.01" step="0.01" data-numeric-input class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <p class="ui-helper-text">Terisi otomatis dari nilai retur dan dapat dikurangi apabila supplier menyetujui sebagian.</p>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="credit_note_amount"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-slate-700">Invoice Reference <span class="font-normal text-slate-400">(opsional)</span></label>
                            <input name="invoice_reference" type="text" placeholder="Nomor invoice atau referensi supplier" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase">
                            <p class="ui-helper-text">Isi nomor invoice atau referensi dari supplier apabila tersedia pada dokumen supplier.</p>
                            <p class="mt-1 hidden text-sm text-rose-600" data-error-for="invoice_reference"></p>
                        </div>
                    </div>
                    <div data-credit-note-amount-warning class="mt-4 hidden rounded border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                        <div class="flex items-start gap-2">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'alert-triangle','class' => 'mt-0.5 size-4 shrink-0 text-amber-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'alert-triangle','class' => 'mt-0.5 size-4 shrink-0 text-amber-600']); ?>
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
                            <span>Nilai Credit Note melebihi nilai retur dan tidak dapat disimpan.</span>
                        </div>
                    </div>
                    <div class="mt-4 rounded border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">
                        <div class="flex items-start gap-2">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'cash','class' => 'mt-0.5 size-4 shrink-0 text-sky-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'cash','class' => 'mt-0.5 size-4 shrink-0 text-sky-600']); ?>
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
                            <p>Credit Note diterbitkan oleh supplier sebagai pengganti nilai retur barang. Saldo Credit Note nantinya dapat digunakan untuk mengurangi pembayaran pembelian berikutnya.</p>
                        </div>
                    </div>
                </section>

                <section class="rounded border border-slate-200 p-4">
                    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'users','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'users','class' => 'size-4 text-emerald-600']); ?>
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
                        <h4 class="text-sm font-semibold text-slate-900">Informasi Supplier</h4>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div><p class="text-xs text-slate-500">Supplier</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-supplier-info="supplier">-</p></div>
                        <div><p class="text-xs text-slate-500">Purchase Order</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-supplier-info="purchase_number">-</p></div>
                        <div><p class="text-xs text-slate-500">Nomor Penerimaan</p><p class="mt-1 text-sm font-semibold text-slate-900" data-credit-note-supplier-info="goods_receipt_number">-</p></div>
                    </div>
                </section>

                <section class="rounded border border-slate-200 p-4">
                    <div class="mb-3 flex items-center gap-2 border-b border-slate-200 pb-3">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4 text-emerald-600']); ?>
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
                        <h4 class="text-sm font-semibold text-slate-900">Catatan</h4>
                    </div>
                    <textarea name="notes" rows="3" placeholder="Credit Note diterbitkan oleh Supplier atas retur kelebihan pengiriman Purchase Order." class="w-full rounded border border-slate-300 px-3 py-2 text-sm"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </section>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-credit-note-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <?php ($creditNoteScript = 'js/modules/credit-note.js'); ?>
    <script src="<?php echo e(asset($creditNoteScript)); ?>?v=<?php echo e(filemtime(public_path($creditNoteScript))); ?>"></script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/credit-notes/index.blade.php ENDPATH**/ ?>