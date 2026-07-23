<?php ($isSupplierWorkspace = request()->query('type') === App\Enums\ReturnOrderType::Purchase->value); ?>

<?php $__env->startSection('breadcrumb', $isSupplierWorkspace ? 'Pembelian / Retur Supplier' : 'Operasional / Retur'); ?>
<?php $__env->startSection('page-title', $isSupplierWorkspace ? 'Retur Supplier' : 'Retur'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.ReturnModule = {
            datatableUrl: <?php echo json_encode(route('returns.datatable'), 15, 512) ?>,
            dashboardUrl: <?php echo json_encode($isSupplierWorkspace ? null : $dashboardUrl, 15, 512) ?>,
            sourceItemsUrl: <?php echo json_encode(route('returns.source-items'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('returns.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('returns'), 15, 512) ?>,
            universalExportBaseUrl: <?php echo json_encode(url('import-export/export'), 15, 512) ?>,
            supplierInvoiceLookupUrl: <?php echo json_encode(route('supplier-invoices.lookup'), 15, 512) ?>,
            creditNoteIndexUrl: <?php echo json_encode(route('credit-notes.index'), 15, 512) ?>,
            canViewSupplierInvoices: <?php echo json_encode(auth()->user()?->hasPermission('supplier-invoices.view') ?? false, 15, 512) ?>,
            customerReturnNotePrintUrl: <?php echo json_encode(route('prints.preview', ['type' => App\Services\Printing\ReceiptService::CUSTOMER_RETURN_NOTE, 'id' => '__ID__'])) ?>,
            exchangeSettlementPrintUrl: <?php echo json_encode(route('prints.preview', ['type' => App\Services\Printing\ReceiptService::EXCHANGE_SETTLEMENT_NOTE, 'id' => '__ID__'])) ?>,
            canUniversalExport: <?php echo json_encode(auth()->user()?->hasPermission('import-export.export') ?? false, 15, 512) ?>,
            today: <?php echo json_encode($today, 15, 512) ?>,
            customerReturnPolicy: <?php echo json_encode($customerReturnPolicy, 15, 512) ?>,
            warehouses: <?php echo json_encode($warehouses, 15, 512) ?>,
            fixedType: <?php echo json_encode($isSupplierWorkspace ? App\Enums\ReturnOrderType::Purchase->value : null, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900"><?php echo e($isSupplierWorkspace ? 'Retur Supplier' : 'Retur'); ?></h2>
                <p class="mt-1 text-sm text-gray-500">
                    <?php echo e($isSupplierWorkspace
                        ? 'Daftar kerja khusus retur pembelian, pengiriman ke supplier, dan penyelesaian nota kredit.'
                        : 'Retur penjualan, retur pembelian, persetujuan, dan histori stok.'); ?>

                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'import-export.export')): ?>
                    <a href="<?php echo e(route('import-export.export', ['supplier-returns', 'excel'])); ?>" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Ekspor Excel</a>
                    <a href="<?php echo e(route('import-export.export', ['supplier-returns', 'pdf'])); ?>" class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Ekspor PDF</a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\ReturnOrder::class)): ?>
                    <button type="button" data-return-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700"><?php echo e($isSupplierWorkspace ? 'Buat Retur Supplier' : 'Buat Retur'); ?></button>
                <?php endif; ?>
            </div>
        </div>

        <?php if (! ($isSupplierWorkspace)): ?>
        <div class="grid gap-3 md:grid-cols-4 xl:grid-cols-8" data-return-dashboard>
            <div class="rounded border border-amber-200 bg-amber-50 p-3">
                <p class="text-xs font-semibold uppercase text-amber-700">Menunggu Penjemputan</p>
                <p class="mt-2 text-2xl font-semibold text-amber-900" data-return-card="waiting_pickup">0</p>
            </div>
            <div class="rounded border border-sky-200 bg-sky-50 p-3">
                <p class="text-xs font-semibold uppercase text-sky-700">Sedang Dikirim</p>
                <p class="mt-2 text-2xl font-semibold text-sky-900" data-return-card="shipping">0</p>
            </div>
            <div class="rounded border border-blue-200 bg-blue-50 p-3">
                <p class="text-xs font-semibold uppercase text-blue-700">Menunggu Nota Kredit</p>
                <p class="mt-2 text-2xl font-semibold text-blue-900" data-return-card="waiting_credit_note">0</p>
            </div>
            <div class="rounded border border-violet-200 bg-violet-50 p-3">
                <p class="text-xs font-semibold uppercase text-violet-700">Nota Kredit Terdaftar</p>
                <p class="mt-2 text-2xl font-semibold text-violet-900" data-return-card="credit_note_registered">0</p>
            </div>
            <div class="rounded border border-emerald-200 bg-emerald-50 p-3">
                <p class="text-xs font-semibold uppercase text-emerald-700">Selesai</p>
                <p class="mt-2 text-2xl font-semibold text-emerald-900" data-return-card="completed">0</p>
            </div>
            <div class="rounded border border-rose-200 bg-rose-50 p-3">
                <p class="text-xs font-semibold uppercase text-rose-700">Ditolak</p>
                <p class="mt-2 text-2xl font-semibold text-rose-900" data-return-card="rejected">0</p>
            </div>
            <div class="rounded border border-slate-200 bg-slate-50 p-3 xl:col-span-2">
                <p class="text-xs font-semibold uppercase text-slate-700">Nilai Retur Bulan Ini</p>
                <p class="mt-2 text-xl font-semibold text-slate-900" data-return-card="monthly_return_value">Rp0</p>
                <p class="mt-1 text-xs text-slate-500">Rata-rata penyelesaian: <span data-return-card="average_completion_hours">0</span> jam</p>
            </div>
            <div class="rounded border border-violet-200 bg-violet-50 p-3">
                <p class="text-xs font-semibold uppercase text-violet-700">Menunggu Apoteker</p>
                <p class="mt-2 text-2xl font-semibold text-violet-900" data-return-card="waiting_pharmacist_approval">0</p>
            </div>
            <div class="rounded border border-fuchsia-200 bg-fuchsia-50 p-3">
                <p class="text-xs font-semibold uppercase text-fuchsia-700">Menunggu Pemilik</p>
                <p class="mt-2 text-2xl font-semibold text-fuchsia-900" data-return-card="waiting_owner_approval">0</p>
            </div>
            <div class="rounded border border-teal-200 bg-teal-50 p-3">
                <p class="text-xs font-semibold uppercase text-teal-700">Disetujui Hari Ini</p>
                <p class="mt-2 text-2xl font-semibold text-teal-900" data-return-card="approved_today">0</p>
            </div>
            <div class="rounded border border-red-200 bg-red-50 p-3">
                <p class="text-xs font-semibold uppercase text-red-700">Ditolak Hari Ini</p>
                <p class="mt-2 text-2xl font-semibold text-red-900" data-return-card="rejected_today">0</p>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-gray-900">Peringkat Retur Supplier</h3>
                <div class="mt-3 space-y-2 text-sm" data-return-supplier-ranking>
                    <p class="text-gray-500">Belum ada data.</p>
                </div>
            </div>
            <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-gray-900">Alasan Retur Terbanyak</h3>
                <div class="mt-3 space-y-2 text-sm" data-return-top-reasons>
                    <p class="text-gray-500">Belum ada data.</p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-3">
                <div>
                    <label for="return-type-filter" class="mb-1 block text-sm font-medium text-gray-700"><?php echo e($isSupplierWorkspace ? 'Jenis Pekerjaan' : 'Tipe'); ?></label>
                    <select id="return-type-filter" <?php if($isSupplierWorkspace): echo 'disabled'; endif; ?> class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 disabled:bg-gray-50 disabled:text-gray-600">
                        <?php if (! ($isSupplierWorkspace)): ?><option value="">Semua</option><?php endif; ?>
                        <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->value); ?>" <?php if($isSupplierWorkspace && $type === App\Enums\ReturnOrderType::Purchase): echo 'selected'; endif; ?>><?php echo e($type->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="return-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="return-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="return-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="return-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="returns-table" class="w-full min-w-[1420px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Retur</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Tipe</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Referensi</th>
                            <th class="px-3 py-3">Pihak</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Subtotal</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Tata Kelola</th>
                            <th class="px-3 py-3">Persetujuan</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-return-modal role="dialog" aria-modal="true" aria-labelledby="return-modal-title" class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 id="return-modal-title" class="text-base font-semibold text-gray-900"><?php echo e($isSupplierWorkspace ? 'Buat Retur Supplier' : 'Buat Retur'); ?></h3>
                <button type="button" data-return-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <form data-return-form enctype="multipart/form-data" class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="idempotency_key" value="<?php echo e((string) \Illuminate\Support\Str::uuid()); ?>" data-return-idempotency-key>
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Retur</label>
                        <input name="return_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">No. Nota Retur</label>
                        <input name="return_note_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_note_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input name="return_date" type="date" value="<?php echo e($today); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                        <select name="type" data-return-type class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>" <?php if($isSupplierWorkspace && $type === App\Enums\ReturnOrderType::Purchase): echo 'selected'; endif; ?> <?php if($isSupplierWorkspace && $type !== App\Enums\ReturnOrderType::Purchase): echo 'disabled'; endif; ?>><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 text-xs text-gray-500" data-return-type-helper>Retur supplier aktif. Bagian retur pelanggan otomatis dinonaktifkan.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="type"></p>
                    </div>
                </div>

                <div class="grid gap-4 lg:grid-cols-2">
                    <fieldset data-return-section="supplier" data-return-supplier-fields class="rounded border border-blue-200 bg-blue-50/60 p-4 transition">
                        <div class="mb-4 flex items-start gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded bg-blue-600 text-white">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'truck','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'truck','class' => 'size-5']); ?>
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
                            <div>
                                <p class="flex items-center gap-2 text-sm font-semibold text-blue-950">
                                    Retur Supplier
                                    <span data-return-section-state="supplier" class="rounded border border-blue-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-blue-700">Aktif</span>
                                </p>
                                <p class="mt-1 text-xs text-blue-800">Untuk retur pembelian, faktur supplier, kebijakan retur, dan proses nota kredit supplier.</p>
                            </div>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div data-purchase-reference class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-blue-950">Pembelian</label>
                                <select name="purchase_order_id" class="w-full rounded border border-blue-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    <option value="">Pilih pembelian</option>
                                    <?php $__currentLoopData = $purchases; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $purchase): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option
                                            value="<?php echo e($purchase->id); ?>"
                                            data-supplier-ed-return="<?php echo e($purchase->supplier?->supports_expired_return ? 1 : 0); ?>"
                                            data-supplier="<?php echo e($purchase->supplier?->name); ?>"
                                        ><?php echo e($purchase->purchase_number); ?> - <?php echo e($purchase->supplier?->name); ?> - <?php echo e(date_id($purchase->purchase_date)); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_order_id"></p>
                            </div>
                            <div data-goods-receipt-reference class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-blue-950">Penerimaan Barang</label>
                                <select name="goods_receipt_id" class="w-full rounded border border-blue-200 bg-white px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                    <option value="">Pilih penerimaan barang</option>
                                    <?php $__currentLoopData = $goodsReceipts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $receipt): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option
                                            value="<?php echo e($receipt['id']); ?>"
                                            data-purchase="<?php echo e($receipt['purchase_order_id']); ?>"
                                            data-date="<?php echo e($receipt['receipt_date_label']); ?>"
                                            data-invoice="<?php echo e($receipt['supplier_invoice_number'] ?: '-'); ?>"
                                            data-supplier="<?php echo e($receipt['supplier_name'] ?: '-'); ?>"
                                            data-supplier-ed-return="<?php echo e($receipt['supplier_supports_expired_return'] ? 1 : 0); ?>"
                                        ><?php echo e($receipt['receipt_number']); ?> - <?php echo e($receipt['supplier_name']); ?> - <?php echo e($receipt['receipt_date_label']); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="goods_receipt_id"></p>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-blue-950">Supplier</label>
                                <input type="text" data-return-supplier-name readonly value="-" class="w-full rounded border border-blue-100 bg-white/80 px-3 py-2 text-sm text-blue-950">
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-blue-950">Faktur Supplier</label>
                                <input type="text" data-return-supplier-invoice readonly value="-" class="w-full rounded border border-blue-100 bg-white/80 px-3 py-2 text-sm text-blue-950">
                            </div>
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-blue-950">Alasan Retur</label>
                                <p class="rounded border border-blue-100 bg-white/80 px-3 py-2 text-xs text-blue-800">Alasan retur supplier dipilih per item agar kebijakan supplier, batch, dan tanggal kedaluwarsa tetap akurat.</p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-blue-950">Kebijakan Supplier</label>
                                <div data-supplier-return-indicator class="rounded border border-blue-100 bg-white/80 px-3 py-2 text-sm text-blue-900">
                                    Pilih pembelian atau penerimaan barang untuk melihat kebijakan retur supplier.
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-blue-950">Nota Kredit</label>
                                <p class="rounded border border-blue-100 bg-white/80 px-3 py-2 text-xs text-blue-800">Nota Kredit dibuat setelah supplier menerima retur melalui aksi tahapan proses pada tabel retur.</p>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset data-return-section="customer" data-return-customer-fields class="rounded border border-emerald-200 bg-emerald-50/60 p-4 transition">
                        <div class="mb-4 flex items-start gap-3">
                            <span class="inline-flex h-9 w-9 items-center justify-center rounded bg-emerald-600 text-white">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'users','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'users','class' => 'size-5']); ?>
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
                            <div>
                                <p class="flex items-center gap-2 text-sm font-semibold text-emerald-950">
                                    Retur Pelanggan
                                    <span data-return-section-state="customer" class="rounded border border-emerald-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-emerald-700">Placeholder</span>
                                </p>
                                <p class="mt-1 text-xs text-emerald-800">Validasi faktur, batas hari retur, checklist dokumen, dan jumlah barang yang dapat diretur.</p>
                            </div>
                        </div>
                        <div class="grid gap-4 md:grid-cols-2">
                            <div data-sale-reference class="md:col-span-2">
                                <label class="mb-1 block text-sm font-medium text-emerald-950">Faktur Penjualan</label>
                                <select name="sale_id" class="w-full rounded border border-emerald-200 bg-white px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                    <option value="">Pilih penjualan</option>
                                    <?php $__currentLoopData = $sales; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sale): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option
                                            value="<?php echo e($sale->id); ?>"
                                            data-customer="<?php echo e($sale->patient?->name ?: 'Umum'); ?>"
                                            data-cashier="<?php echo e($sale->cashier?->name ?: '-'); ?>"
                                            data-branch="<?php echo e($sale->branch_id); ?>"
                                            data-patient="<?php echo e($sale->patient_id); ?>"
                                            data-status="<?php echo e($sale->status?->value); ?>"
                                            data-status-label="<?php echo e($sale->status?->label()); ?>"
                                            data-paid="<?php echo e($sale->status === App\Enums\SaleStatus::Paid ? 1 : 0); ?>"
                                            data-sale-date="<?php echo e($sale->sale_date?->toDateString()); ?>"
                                            data-sale-date-label="<?php echo e($sale->sale_date ? date_id($sale->sale_date) : '-'); ?>"
                                        ><?php echo e($sale->sale_number); ?> - <?php echo e($sale->patient?->name ?: 'Umum'); ?> - <?php echo e(date_id($sale->sale_date)); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_id"></p>
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-emerald-950">Pelanggan</label>
                                <input type="text" data-return-customer-name readonly value="-" class="w-full rounded border border-emerald-100 bg-white/80 px-3 py-2 text-sm text-emerald-950">
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-emerald-950">Kasir</label>
                                <input type="text" readonly value="Sesuai transaksi penjualan" class="w-full rounded border border-emerald-100 bg-white/80 px-3 py-2 text-sm text-emerald-950">
                            </div>
                            <div>
                                <label class="mb-1 block text-sm font-medium text-emerald-950">Pengembalian Dana</label>
                                <input type="text" readonly value="Mengikuti persetujuan retur" class="w-full rounded border border-emerald-100 bg-white/80 px-3 py-2 text-sm text-emerald-950">
                            </div>
                            <div data-exchange-reference>
                                <label class="mb-1 block text-sm font-medium text-emerald-950">Penukaran</label>
                                <select name="exchange_sale_id" class="w-full rounded border border-emerald-200 bg-white px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                    <option value="">Pilih penjualan pengganti</option>
                                    <?php $__currentLoopData = $exchangeSales; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sale): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <option
                                            value="<?php echo e($sale->id); ?>"
                                            data-customer="<?php echo e($sale->patient?->name ?: 'Umum'); ?>"
                                            data-branch="<?php echo e($sale->branch_id); ?>"
                                            data-patient="<?php echo e($sale->patient_id); ?>"
                                            data-paid="<?php echo e($sale->status === App\Enums\SaleStatus::Paid ? 1 : 0); ?>"
                                            data-status="<?php echo e($sale->status?->value); ?>"
                                            data-status-label="<?php echo e($sale->status?->label()); ?>"
                                            data-grand-total="<?php echo e($sale->grand_total); ?>"
                                            data-grand-total-label="<?php echo e(currency($sale->grand_total)); ?>"
                                            data-sale-date-label="<?php echo e($sale->sale_date ? date_id($sale->sale_date) : '-'); ?>"
                                        ><?php echo e($sale->sale_number); ?> - <?php echo e($sale->patient?->name ?: 'Umum'); ?> - <?php echo e(date_id($sale->sale_date)); ?> - <?php echo e(currency($sale->grand_total)); ?></option>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </select>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="exchange_sale_id"></p>
                            </div>
                            <div class="md:col-span-2">
                                <div class="rounded border border-emerald-200 bg-white p-3" data-customer-eligibility-card>
                                    <div class="mb-3 flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-emerald-950">Kelayakan Retur Pelanggan</p>
                                        <span class="rounded border border-slate-200 px-2 py-1 text-xs font-semibold text-slate-600" data-eligibility-status>Belum Dicek</span>
                                    </div>
                                    <div class="grid gap-3 text-xs md:grid-cols-3">
                                        <div><span class="font-semibold text-emerald-900">Status Faktur</span><br><span data-eligibility-invoice-status>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Paid Status</span><br><span data-eligibility-paid-status>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Same Day Status</span><br><span data-eligibility-same-day-status>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Checklist Status</span><br><span data-eligibility-checklist-status>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Returnable Qty</span><br><span data-eligibility-returnable-qty>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Pelanggan</span><br><span data-eligibility-customer>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Tanggal Penjualan</span><br><span data-eligibility-sale-date>-</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <div class="rounded border border-emerald-200 bg-white p-3" data-exchange-summary-card>
                                    <div class="mb-3 flex items-center justify-between gap-3">
                                        <p class="text-sm font-semibold text-emerald-950">Ringkasan Penukaran</p>
                                        <span class="rounded border border-slate-200 px-2 py-1 text-xs font-semibold text-slate-600" data-exchange-summary-status>Belum Dihitung</span>
                                    </div>
                                    <div class="grid gap-3 text-xs md:grid-cols-3">
                                        <div><span class="font-semibold text-emerald-900">Total Retur</span><br><span data-exchange-return-total>Rp0</span></div>
                                        <div><span class="font-semibold text-emerald-900">Total Pengganti</span><br><span data-exchange-total>Rp0</span></div>
                                        <div><span class="font-semibold text-emerald-900">Selisih</span><br><span data-exchange-difference>Rp0</span></div>
                                        <div><span class="font-semibold text-emerald-900">Jenis Selisih</span><br><span data-exchange-difference-type>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Status Penyelesaian</span><br><span data-exchange-settlement-status>-</span></div>
                                        <div><span class="font-semibold text-emerald-900">Penjualan Pengganti</span><br><span data-exchange-sale-number>-</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-2">
                                <label class="mb-2 block text-sm font-medium text-emerald-950">Checklist Kelengkapan Retur Pelanggan</label>
                                <div class="grid gap-2 rounded border border-emerald-200 bg-white p-3 text-sm text-emerald-950 md:grid-cols-3">
                                    <?php $__currentLoopData = [
                                        'invoice' => 'Faktur',
                                        'receipt' => 'Struk',
                                        'packaging' => 'Kemasan',
                                        'seal' => 'Segel',
                                        'box' => 'Kotak',
                                        'accessories' => 'Seluruh Komponen',
                                    ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                        <label class="flex items-center gap-2">
                                            <input type="hidden" name="customer_checklist[<?php echo e($key); ?>]" value="0">
                                            <input type="checkbox" name="customer_checklist[<?php echo e($key); ?>]" value="1" data-customer-checklist="<?php echo e($key); ?>" class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500">
                                            <span><?php echo e($label); ?></span>
                                        </label>
                                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                                </div>
                                <p class="mt-1 hidden text-sm text-red-600" data-error-for="customer_checklist"></p>
                            </div>
                        </div>
                    </fieldset>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Retur</p>
                        <button type="button" data-return-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">Tambah Item</button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-return-items class="space-y-3"></div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Lampiran</label>
                    <input name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov,.webm" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 text-xs text-gray-500">Foto barang, video, surat retur, invoice supplier, atau dokumen pendukung. Maksimal 5 file.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="attachments"></p>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan Dokumen</label>
                    <textarea name="document_notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="document_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-return-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <template data-return-item-template>
        <div data-return-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <div class="grid gap-3 md:grid-cols-[1fr_160px_1fr_auto]">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Item Penjualan</label>
                    <select name="items[__INDEX__][sale_item_id]" data-sale-item-select aria-label="Item penjualan yang diretur" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih transaksi penjualan terlebih dahulu</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][quantity]" aria-label="Jumlah item yang diretur" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Item Penerimaan Barang</label>
                    <select name="items[__INDEX__][goods_receipt_item_id]" data-purchase-item-select aria-label="Item penerimaan barang yang diretur" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih pembelian atau penerimaan barang terlebih dahulu</option>
                    </select>
                </div>
                <div class="flex items-end">
                    <button type="button" data-return-remove-item class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>
                </div>
            </div>
            <div data-return-item-info class="mt-3 hidden rounded border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900">
                <div class="grid gap-2 md:grid-cols-4">
                    <div><span class="font-semibold">Faktur</span><br><span data-info-invoice>-</span></div>
                    <div><span class="font-semibold">Tanggal</span><br><span data-info-date>-</span></div>
                    <div><span class="font-semibold">Produk</span><br><span data-info-product>-</span></div>
                    <div><span class="font-semibold">Harga</span><br><span data-info-price>-</span></div>
                    <div><span class="font-semibold">Qty Transaksi</span><br><span data-info-quantity>-</span></div>
                    <div><span class="font-semibold">Sudah Retur</span><br><span data-info-returned>-</span></div>
                    <div><span class="font-semibold">Maks Retur</span><br><span data-info-max>-</span></div>
                    <div><span class="font-semibold">Batch / Kedaluwarsa</span><br><span data-info-batch>-</span></div>
                </div>
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600" data-return-reason-label>Alasan Retur</label>
                    <select name="items[__INDEX__][reason_code]" aria-label="Alasan retur item" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih alasan</option>
                        <?php $__currentLoopData = $reasons; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $reason): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($reason->code); ?>"><?php echo e($reason->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.reason_code"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Catatan Item</label>
                    <input name="items[__INDEX__][notes]" type="text" placeholder="Kondisi barang, dokumen, atau catatan batch" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>
            <textarea name="items[__INDEX__][reason]" rows="1" placeholder="Alasan tambahan" class="mt-3 w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
        </div>
    </template>

    <script src="<?php echo e(asset('js/modules/return.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/returns/index.blade.php ENDPATH**/ ?>