<?php $__env->startSection('breadcrumb', 'Pembelian / Permintaan Pembelian'); ?>
<?php $__env->startSection('page-title', 'Permintaan Pembelian'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.PurchaseRequestModule = {
            datatableUrl: <?php echo json_encode(route('purchase-requests.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('purchase-requests.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('purchase-requests'), 15, 512) ?>,
            insightUrl: <?php echo json_encode(route('purchase-requests.products.insight', ['medicine' => '__ID__']), 512) ?>,
            exportUrl: <?php echo json_encode(url('purchase-requests/export'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
            canExport: <?php echo json_encode(auth()->user()?->hasPermission('purchase-requests.export') ?? false, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded-lg border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-xs font-semibold uppercase text-emerald-700">Perencanaan Pembelian</p>
                <h2 class="mt-1 text-lg font-semibold text-gray-950">Permintaan Pembelian</h2>
                <p class="mt-1 text-sm text-gray-500">Permintaan kebutuhan produk sebelum supplier dan ketentuan transaksi ditentukan pada Purchase Order.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'purchase-requests.export')): ?>
                    <a href="<?php echo e(route('purchase-requests.export', 'excel')); ?>" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50" title="Export Excel">Excel</a>
                    <a href="<?php echo e(route('purchase-requests.export', 'pdf')); ?>" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" title="Export PDF">PDF</a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\PurchaseRequest::class)): ?>
                    <button type="button" data-pr-create class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">Buat Permintaan</button>
                <?php endif; ?>
            </div>
        </div>

        <section aria-labelledby="pr-dashboard-title">
            <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="text-xs font-semibold uppercase text-sky-700">Dashboard Pembelian</p>
                    <h3 id="pr-dashboard-title" class="mt-1 text-base font-semibold text-gray-950">Ringkasan Permintaan Pembelian</h3>
                </div>
                <p class="text-xs text-gray-500">Informasi operasional hanya dibaca dan menggunakan data Purchase Request saat ini.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <article class="rounded-xl border border-sky-100 bg-white p-4 shadow-sm" title="Jumlah PR dengan tanggal permintaan hari ini.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-sky-50 p-2 text-sky-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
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
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($purchaseRequestKpis['today'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Total Permintaan Pembelian Hari Ini</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Total Permintaan Pembelian bertanggal hari ini.</p>
                </article>
                <article class="rounded-xl border border-amber-100 bg-white p-4 shadow-sm" title="PR yang sedang diajukan atau menunggu keputusan approver.">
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
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($purchaseRequestKpis['waiting_approval'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Menunggu Persetujuan</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Permintaan yang masih berada dalam proses persetujuan.</p>
                </article>
                <article class="rounded-xl border border-emerald-100 bg-white p-4 shadow-sm" title="PR yang telah disetujui dan belum berubah ke status lain.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-emerald-50 p-2 text-emerald-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'shield','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'shield','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($purchaseRequestKpis['approved'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Disetujui</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Permintaan yang telah memperoleh persetujuan.</p>
                </article>
                <article class="rounded-xl border border-rose-100 bg-white p-4 shadow-sm" title="PR yang ditolak melalui proses persetujuan existing.">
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
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($purchaseRequestKpis['rejected'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Ditolak</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Permintaan yang tidak disetujui oleh pengguna berwenang.</p>
                </article>
                <article class="rounded-xl border border-blue-100 bg-white p-4 shadow-sm" title="PR disetujui yang belum memiliki relasi Purchase Order.">
                    <div class="flex items-start justify-between gap-3"><span class="rounded-lg bg-blue-50 p-2 text-blue-700"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'shopping-cart','class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'shopping-cart','class' => 'size-5']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span><strong class="text-2xl text-gray-950"><?php echo e(number($purchaseRequestKpis['ready_for_purchase_order'], 0)); ?></strong></div>
                    <h4 class="mt-4 text-sm font-semibold text-gray-900">Siap Dibuatkan Purchase Order</h4>
                    <p class="mt-1 text-xs leading-5 text-gray-500">Permintaan disetujui yang siap diproses pada BA-PO-002.</p>
                </article>
            </div>
        </section>

        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div>
                    <label for="pr-search" class="mb-1 block text-sm font-medium text-gray-700">Pencarian</label>
                    <input id="pr-search" type="search" placeholder="Nomor PR, pemohon, cabang, gudang" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <div>
                    <label for="pr-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="pr-branch-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua cabang</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="pr-warehouse-filter" class="mb-1 block text-sm font-medium text-gray-700">Gudang</label>
                    <select id="pr-warehouse-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua gudang</option>
                        <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warehouse): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($warehouse->id); ?>"><?php echo e($warehouse->code); ?> - <?php echo e($warehouse->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="pr-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="pr-status-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua status</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="pr-priority-filter" class="mb-1 block text-sm font-medium text-gray-700">Prioritas</label>
                    <select id="pr-priority-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua prioritas</option>
                        <?php $__currentLoopData = $priorities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $priority): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($priority->value); ?>"><?php echo e($priority->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="pr-requester-filter" class="mb-1 block text-sm font-medium text-gray-700">Pemohon</label>
                    <select id="pr-requester-filter" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua pemohon</option>
                        <?php $__currentLoopData = $requesters; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $requester): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($requester->id); ?>"><?php echo e($requester->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="pr-date-from" class="mb-1 block text-sm font-medium text-gray-700">Tanggal mulai</label>
                    <input id="pr-date-from" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <div>
                    <label for="pr-date-to" class="mb-1 block text-sm font-medium text-gray-700">Tanggal akhir</label>
                    <input id="pr-date-to" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
            <div class="overflow-x-auto">
                <table id="purchase-requests-table" class="w-full min-w-[1280px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Nomor PR</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Pemohon</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Gudang</th>
                            <th class="px-3 py-3">Produk</th>
                            <th class="px-3 py-3">Total Qty</th>
                            <th class="px-3 py-3">Prioritas</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-pr-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[94vh] w-full max-w-7xl overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 shadow-xl">
            <div class="sticky top-0 z-10 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4">
                <div>
                    <h3 data-pr-modal-title class="text-base font-semibold text-gray-950">Buat Permintaan Pembelian</h3>
                    <p class="mt-1 text-xs text-gray-500">Supplier, harga transaksi, pajak, dan diskon ditentukan pada Purchase Order.</p>
                </div>
                <button type="button" data-pr-close class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-pr-form method="POST" action="<?php echo e(route('purchase-requests.store')); ?>" enctype="multipart/form-data" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-pr-method>
                <input type="hidden" name="idempotency_key" value="<?php echo e((string) \Illuminate\Support\Str::uuid()); ?>" data-pr-idempotency-key>
                <input type="hidden" name="lock_version" value="0" data-pr-lock-version>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4">
                        <h4 class="text-sm font-semibold text-gray-950">Informasi Permintaan</h4>
                        <p class="mt-1 text-xs text-gray-500">Nomor PR dapat dibuat otomatis. Gudang harus terhubung dengan cabang.</p>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                        <div>
                            <label for="pr-number" class="mb-1 block text-sm font-medium text-gray-700">Nomor PR</label>
                            <input id="pr-number" name="request_number" type="text" placeholder="Otomatis" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p data-error-for="request_number" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div>
                            <label for="pr-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Permintaan</label>
                            <input id="pr-date" name="request_date" type="date" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p data-error-for="request_date" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div>
                            <label for="pr-branch" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                            <select id="pr-branch" name="branch_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <option value="">Pilih cabang</option>
                                <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <p data-error-for="branch_id" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div>
                            <label for="pr-warehouse" class="mb-1 block text-sm font-medium text-gray-700">Gudang Tujuan</label>
                            <select id="pr-warehouse" name="warehouse_id" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <option value="">Pilih gudang</option>
                                <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warehouse): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($warehouse->id); ?>" data-branch-id="<?php echo e($warehouse->branch_id); ?>"><?php echo e($warehouse->code); ?> - <?php echo e($warehouse->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <p data-error-for="warehouse_id" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div>
                            <label for="pr-priority" class="mb-1 block text-sm font-medium text-gray-700">Prioritas</label>
                            <select id="pr-priority" name="priority" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <?php $__currentLoopData = $priorities; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $priority): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($priority->value); ?>" <?php if($priority->value === 'normal'): echo 'selected'; endif; ?>><?php echo e($priority->label()); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                        <div>
                            <label for="pr-needed-date" class="mb-1 block text-sm font-medium text-gray-700">Estimasi Dibutuhkan</label>
                            <input id="pr-needed-date" name="estimated_needed_date" type="date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p data-error-for="estimated_needed_date" class="mt-1 hidden text-xs text-rose-600"></p>
                        </div>
                        <div class="md:col-span-2">
                            <label for="pr-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                            <textarea id="pr-notes" name="notes" rows="2" placeholder="Kebutuhan, konteks, atau instruksi internal" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                        </div>
                    </div>
                </section>

                <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h4 class="text-sm font-semibold text-gray-950">Daftar Produk</h4>
                            <p class="mt-1 text-xs text-gray-500">Informasi stok, penjualan, dan pembelian bersifat readonly serta tidak menghalangi penyimpanan.</p>
                        </div>
                        <button type="button" data-pr-add-item class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Tambah Produk</button>
                    </div>
                    <div data-pr-items class="space-y-3"></div>
                    <p data-error-for="items" class="mt-2 hidden text-xs text-rose-600"></p>
                </section>

                <div class="grid gap-4 lg:grid-cols-[1fr_360px]">
                    <section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                        <h4 class="text-sm font-semibold text-gray-950">Lampiran</h4>
                        <p class="mt-1 text-xs text-gray-500">PDF, Excel, Word, atau foto pendukung. Maksimum 10 MB per file.</p>
                        <input name="attachments[]" type="file" multiple accept=".pdf,.xls,.xlsx,.doc,.docx,.jpg,.jpeg,.png,.webp" class="mt-3 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <div data-pr-existing-attachments class="mt-3 space-y-2"></div>
                    </section>
                    <section class="rounded-lg border border-emerald-200 bg-emerald-50 p-5 shadow-sm">
                        <h4 class="text-sm font-semibold text-emerald-950">Ringkasan (Hanya Dibaca)</h4>
                        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                            <div><dt class="text-xs text-emerald-700">Jumlah Produk</dt><dd data-pr-summary-products class="mt-1 font-bold text-emerald-950">0</dd></div>
                            <div><dt class="text-xs text-emerald-700">Total Qty</dt><dd data-pr-summary-qty class="mt-1 font-bold text-emerald-950">0</dd></div>
                            <div class="col-span-2"><dt class="text-xs text-emerald-700">Nilai Estimasi</dt><dd data-pr-summary-value class="mt-1 text-lg font-bold text-emerald-950">Rp 0</dd></div>
                            <div class="col-span-2"><dt class="text-xs text-emerald-700">Prioritas</dt><dd data-pr-summary-priority class="mt-1 font-bold text-emerald-950">Normal</dd></div>
                        </dl>
                    </section>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-pr-close class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-white">Batal</button>
                    <button type="submit" data-pr-save class="rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700">Simpan Draf</button>
                </div>
            </form>
        </div>
    </div>

    <template data-pr-item-template>
        <article data-pr-item-row class="rounded-lg border border-gray-200 bg-gray-50 p-4">
            <div class="grid gap-3 lg:grid-cols-[minmax(240px,1.5fr)_140px_160px_minmax(180px,1fr)_44px]">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">Produk</label>
                    <select name="items[__INDEX__][medicine_id]" required data-pr-product class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Pilih produk</option>
                        <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($medicine->id); ?>" data-unit-id="<?php echo e($medicine->purchase_unit_id ?: $medicine->medicine_unit_id); ?>" data-unit="<?php echo e($medicine->purchaseUnit?->symbol ?: $medicine->unit?->symbol); ?>" data-sku="<?php echo e($medicine->code ?: $medicine->barcode); ?>" data-category="<?php echo e($medicine->category?->name); ?>" data-rack="<?php echo e($medicine->rack); ?>"><?php echo e($medicine->code); ?> - <?php echo e($medicine->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <input type="hidden" name="items[__INDEX__][unit_id]" data-pr-unit-id>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">Qty Diminta</label>
                    <input name="items[__INDEX__][requested_quantity]" type="number" min="0.01" step="0.01" required data-pr-qty class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-right outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">Satuan</label>
                    <div data-pr-unit class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700">-</div>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-gray-600">Catatan Produk</label>
                    <input name="items[__INDEX__][notes]" type="text" placeholder="Opsional" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                </div>
                <button type="button" data-pr-remove-item class="mt-5 h-10 w-10 rounded-lg border border-rose-200 text-lg font-semibold text-rose-600 hover:bg-rose-50" title="Hapus produk" aria-label="Hapus produk">&times;</button>
            </div>
            <div data-pr-insight class="mt-3 hidden border-t border-gray-200 pt-3">
                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-lg border border-gray-200 bg-white p-3 text-xs"><p class="font-semibold text-gray-800">Produk</p><p data-pr-product-info class="mt-1 leading-5 text-gray-600">-</p></div>
                    <div class="rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs"><p class="font-semibold text-sky-900">Stok</p><p data-pr-stock-info class="mt-1 leading-5 text-sky-800">-</p></div>
                    <div class="rounded-lg border border-violet-200 bg-violet-50 p-3 text-xs"><p class="font-semibold text-violet-900">Penjualan</p><p data-pr-sales-info class="mt-1 leading-5 text-violet-800">-</p></div>
                    <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs"><p class="font-semibold text-amber-900">Pembelian</p><p data-pr-purchase-info class="mt-1 leading-5 text-amber-800">-</p></div>
                </div>
                <div data-pr-warnings class="mt-2 hidden rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900"></div>
                <section data-pr-recommendations class="mt-3 hidden rounded-xl border border-sky-200 bg-sky-50 p-3 shadow-sm" aria-label="Rekomendasi Sistem">
                    <div class="flex items-center gap-2 text-sky-950"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'circle-help','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'circle-help','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><h5 class="text-xs font-semibold">Rekomendasi Sistem</h5><span class="ml-auto rounded-full border border-sky-200 bg-white px-2 py-0.5 text-[10px] font-semibold text-sky-700" title="Dihitung dari data stok dan pembelian existing">Hanya Dibaca</span></div>
                    <div data-pr-recommendation-list class="mt-2 space-y-2"></div>
                </section>
            </div>
        </article>
    </template>

    <div data-pr-detail-modal class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-950/55 px-3 py-5">
        <div class="max-h-[94vh] w-full max-w-6xl overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
            <div class="sticky top-0 z-10 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4">
                <div><p class="text-xs font-semibold uppercase text-emerald-700">Detail Permintaan</p><h3 data-pr-detail-title class="mt-1 text-base font-semibold text-gray-950">-</h3></div>
                <button type="button" data-pr-detail-close class="rounded-lg px-3 py-2 text-sm font-semibold text-gray-600 hover:bg-gray-100">Tutup</button>
            </div>
            <div class="space-y-4 p-5">
                <div data-pr-detail-actions class="flex flex-wrap gap-2"></div>
                <section data-pr-detail-summary class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4"></section>
                <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Produk</h4><div data-pr-detail-items class="mt-3 overflow-x-auto"></div></section>
                <div class="grid gap-4 lg:grid-cols-2">
                    <section class="rounded-xl border border-gray-200 p-4 shadow-sm"><h4 class="text-sm font-semibold text-gray-950">Perjalanan Status</h4><p class="mt-1 text-xs text-gray-500">Tahapan dokumen dari draf hingga Purchase Order dibuat.</p><div data-pr-detail-timeline class="mt-4"></div></section>
                    <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Approval</h4><div data-pr-detail-approvals class="mt-3 space-y-3"></div></section>
                </div>
                <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Jejak Audit</h4><div data-pr-detail-audit class="mt-3 grid gap-2 md:grid-cols-2"></div></section>
                <section class="rounded-lg border border-gray-200 p-4"><h4 class="text-sm font-semibold text-gray-950">Lampiran</h4><div data-pr-detail-attachments class="mt-3 flex flex-wrap gap-2"></div></section>
                <section data-pr-conversion class="hidden rounded-lg border border-blue-200 bg-blue-50 p-4">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h4 class="text-sm font-semibold text-blue-950">Relasi Purchase Order</h4><p data-pr-conversion-note class="mt-1 text-xs text-blue-800"></p></div><div class="flex flex-wrap gap-2"><a data-pr-conversion-link href="#" class="hidden rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Buat Purchase Order</a><a data-pr-converted-link href="#" class="hidden rounded-lg border border-blue-200 bg-white px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">Lihat Purchase Order</a></div></div>
                </section>
            </div>
        </div>
    </div>

    <?php ($purchaseRequestScript = 'js/modules/purchase-request.js'); ?>
    <script src="<?php echo e(asset($purchaseRequestScript)); ?>?v=<?php echo e(filemtime(public_path($purchaseRequestScript))); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/purchase-requests/index.blade.php ENDPATH**/ ?>