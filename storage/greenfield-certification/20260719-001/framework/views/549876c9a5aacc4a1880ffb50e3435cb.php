<?php $__env->startSection('breadcrumb', 'Dashboard'); ?>
<?php $__env->startSection('page-title', 'Dashboard'); ?>

<?php $__env->startSection('content'); ?>
    <?php
        $user = auth()->user();
        $primaryBranch = $user?->branches()->wherePivot('is_primary', true)->first() ?? $user?->branches()->first();
        $routeExists = fn (string $route): bool => \Illuminate\Support\Facades\Route::has($route);
        $canOpen = fn (string $permission): bool => collect(explode('|', $permission))
            ->contains(fn (string $item): bool => $user?->can('permission', $item) ?? false);

        $shortcuts = collect([
            ['label' => 'Penjualan', 'description' => 'Transaksi kasir dan riwayat sale.', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt'],
            ['label' => 'Antrian', 'description' => 'Pantau kunjungan pasien hari ini.', 'route' => 'queues.index', 'permission' => 'queues.view', 'icon' => 'users'],
            ['label' => 'Pemeriksaan', 'description' => 'Kelola proses klinik dan tindakan.', 'route' => 'examinations.index', 'permission' => 'examinations.view', 'icon' => 'stethoscope'],
            ['label' => 'Persediaan', 'description' => 'Cek stok, mutasi, dan opname.', 'route' => 'stocks.index', 'permission' => 'stocks.view', 'icon' => 'package'],
            ['label' => 'Kas', 'description' => 'Buka, tutup, dan approval kas.', 'route' => 'cash.index', 'permission' => 'cash.view', 'icon' => 'cash'],
            ['label' => 'Analitik', 'description' => 'Grafik performa operasional.', 'route' => 'analytics.index', 'permission' => 'analytics.view', 'icon' => 'analytics'],
        ])->filter(fn (array $item): bool => $routeExists($item['route']) && $canOpen($item['permission']))->values();

        $systemCards = [
            ['label' => 'Status Akun', 'value' => $user?->status->label(), 'caption' => 'Akses pengguna', 'icon' => 'shield', 'gradient' => 'ui-gradient-emerald'],
            ['label' => 'Cabang Aktif', 'value' => $primaryBranch?->name ?? 'Semua Cabang', 'caption' => $primaryBranch?->code ?? 'Global access', 'icon' => 'building', 'gradient' => 'ui-gradient-blue'],
            ['label' => 'Login Terakhir', 'value' => datetime_id($user?->last_login_at), 'caption' => 'Audit aktivitas', 'icon' => 'activity', 'gradient' => 'ui-gradient-amber'],
            ['label' => 'Session', 'value' => config('session.lifetime').' menit', 'caption' => 'Durasi keamanan', 'icon' => 'calendar', 'gradient' => 'ui-gradient-slate'],
        ];

        $brandCards = collect([
            ['label' => 'Penjualan', 'value' => 'Kasir', 'caption' => 'Transaksi & pendapatan', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt', 'gradient' => 'ui-gradient-emerald'],
            ['label' => 'Pasien', 'value' => 'Klinik', 'caption' => 'Data pasien & kunjungan', 'route' => 'patients.index', 'permission' => 'patients.view', 'icon' => 'users', 'gradient' => 'ui-gradient-blue'],
            ['label' => 'Produk', 'value' => 'Farmasi', 'caption' => 'Master produk & stok', 'route' => 'products.index', 'permission' => 'medicines.view', 'icon' => 'pill', 'gradient' => 'ui-gradient-amber'],
            ['label' => 'Dokter', 'value' => 'Jadwal', 'caption' => 'Tenaga medis & layanan', 'route' => 'doctors.index', 'permission' => 'doctors.view', 'icon' => 'stethoscope', 'gradient' => 'ui-gradient-sky'],
            ['label' => 'Supplier', 'value' => 'Vendor', 'caption' => 'Pembelian & hutang', 'route' => 'suppliers.index', 'permission' => 'suppliers.view', 'icon' => 'truck', 'gradient' => 'ui-gradient-slate'],
            ['label' => 'Kas', 'value' => 'Keuangan', 'caption' => 'Shift kas & approval', 'route' => 'cash.index', 'permission' => 'cash.view', 'icon' => 'cash', 'gradient' => 'ui-gradient-rose'],
        ])->filter(fn (array $item): bool => $routeExists($item['route']) && $canOpen($item['permission']))->values();

        $workflows = collect([
            ['label' => 'Penjualan Hari Ini', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt'],
            ['label' => 'Antrian Hari Ini', 'route' => 'queues.index', 'permission' => 'queues.view', 'icon' => 'users'],
            ['label' => 'Produk Hampir Habis', 'route' => 'reports.index', 'permission' => 'reports.view', 'icon' => 'package'],
            ['label' => 'Hutang Supplier', 'route' => 'supplier-debts.index', 'permission' => 'supplier-debts.view', 'icon' => 'receipt'],
            ['label' => 'Piutang Pasien', 'route' => 'patient-receivables.index', 'permission' => 'patient-receivables.view', 'icon' => 'receipt'],
        ])->filter(fn (array $item): bool => $routeExists($item['route']) && $canOpen($item['permission']))->values();

        $todayCards = collect([
            ['label' => 'Purchase Hari Ini', 'value' => number($operationalSummary['purchases'] ?? 0).' dokumen', 'caption' => 'Purchase Order dibuat hari ini', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'shopping-cart', 'gradient' => 'ui-gradient-blue'],
            ['label' => 'Receive Hari Ini', 'value' => number($operationalSummary['receipts'] ?? 0).' dokumen', 'caption' => 'Penerimaan barang hari ini', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'package', 'gradient' => 'ui-gradient-emerald'],
            ['label' => 'Sales Hari Ini', 'value' => number($operationalSummary['sales'] ?? 0).' transaksi', 'caption' => 'Transaksi penjualan hari ini', 'route' => 'sales.index', 'permission' => 'sales.view', 'icon' => 'receipt', 'gradient' => 'ui-gradient-sky'],
            ['label' => 'Retur Supplier', 'value' => number($operationalSummary['supplier_returns'] ?? 0).' dokumen', 'caption' => 'Retur supplier dibuat hari ini', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat', 'gradient' => 'ui-gradient-amber'],
            ['label' => 'Retur Pelanggan', 'value' => number($operationalSummary['customer_returns'] ?? 0).' dokumen', 'caption' => 'Retur pelanggan dibuat hari ini', 'route' => 'returns.index', 'permission' => 'returns.view', 'icon' => 'repeat', 'gradient' => 'ui-gradient-rose'],
            ['label' => 'Approval Pending', 'value' => number($operationalSummary['pending_approvals'] ?? 0).' permintaan', 'caption' => 'Menunggu keputusan pengguna berwenang', 'route' => 'approvals.index', 'permission' => 'stocks.approve|sales.approve|returns.approve', 'icon' => 'shield', 'gradient' => 'ui-gradient-slate'],
            ['label' => 'Outstanding Receive', 'value' => number($operationalSummary['outstanding_receive'] ?? 0, 2).' unit', 'caption' => 'Jumlah pesanan yang belum diterima', 'route' => 'purchases.index', 'permission' => 'purchases.view', 'icon' => 'boxes', 'gradient' => 'ui-gradient-amber'],
        ])->filter(fn (array $item): bool => $routeExists($item['route']) && $canOpen($item['permission']))->values();
    ?>

    <div class="space-y-6">
        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <div class="grid gap-0 lg:grid-cols-[minmax(0,1fr)_360px]">
                <div class="bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 p-6 text-white sm:p-8">
                    <div class="inline-flex items-center gap-2 rounded-full border border-emerald-300/30 bg-emerald-400/15 px-3 py-1 text-xs font-extrabold uppercase tracking-wide text-emerald-100">
                        <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'activity','class' => 'size-3.5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'activity','class' => 'size-3.5']); ?>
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
                        Workspace Aktif
                    </div>
                    <h2 class="mt-5 max-w-3xl text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                        Selamat bekerja, <?php echo e($user?->name); ?>.
                    </h2>
                    <p class="mt-3 max-w-2xl text-sm leading-6 text-slate-300">
                        Gunakan dashboard ini sebagai pintu masuk cepat untuk farmasi, klinik, keuangan, persediaan, dan laporan operasional.
                    </p>

                    <div class="mt-6 flex flex-wrap gap-2">
                        <?php $__currentLoopData = $shortcuts->take(4); $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $shortcut): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <a href="<?php echo e(route($shortcut['route'])); ?>" class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3 py-2 text-sm font-bold text-white transition hover:border-emerald-200/60 hover:bg-emerald-500">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $shortcut['icon'],'class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($shortcut['icon']),'class' => 'size-4']); ?>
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
                                <?php echo e($shortcut['label']); ?>

                            </a>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        <?php if($canOpen('import-export.export')): ?>
                            <a href="<?php echo e(route('import-export.export', ['dashboard', 'excel'])); ?>" class="inline-flex items-center gap-2 rounded-xl border border-emerald-200/40 bg-emerald-400/15 px-3 py-2 text-sm font-bold text-emerald-50 transition hover:bg-emerald-500">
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
<?php endif; ?>
                                Export Excel
                            </a>
                            <a href="<?php echo e(route('import-export.export', ['dashboard', 'pdf'])); ?>" class="inline-flex items-center gap-2 rounded-xl border border-rose-200/40 bg-rose-400/15 px-3 py-2 text-sm font-bold text-rose-50 transition hover:bg-rose-500">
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
<?php endif; ?>
                                Export PDF
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="border-t border-slate-200 bg-slate-50 p-6 lg:border-l lg:border-t-0">
                    <p class="text-xs font-extrabold uppercase tracking-wide text-slate-500">Konteks Operasional</p>
                    <div class="mt-4 space-y-3">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4">
                            <p class="text-xs font-bold text-slate-500">Cabang</p>
                            <p class="mt-1 truncate text-base font-extrabold text-slate-950"><?php echo e($primaryBranch?->name ?? 'Semua Cabang'); ?></p>
                            <p class="mt-1 text-xs font-semibold text-slate-500"><?php echo e($primaryBranch?->code ?? 'Global access'); ?></p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-white p-4">
                            <p class="text-xs font-bold text-slate-500">Tanggal & Waktu</p>
                            <p class="mt-1 text-base font-extrabold text-slate-950" data-current-time><?php echo e(datetime_id(now())); ?></p>
                            <p class="mt-1 text-xs font-semibold text-slate-500"><?php echo e(formatter()->javascriptConfig()['timezone']); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <?php if($todayCards->isNotEmpty()): ?>
            <section aria-labelledby="today-summary-title">
                <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="text-xs font-extrabold uppercase text-emerald-700">Operasional</p>
                        <h2 id="today-summary-title" class="mt-1 text-lg font-extrabold text-slate-950">Ringkasan Hari Ini</h2>
                    </div>
                    <p class="text-xs font-semibold text-slate-500">Angka mengikuti cabang aktif dan data transaksi existing.</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-7">
                    <?php $__currentLoopData = $todayCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                        <?php if (isset($component)) { $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.stat-card','data' => ['label' => $card['label'],'value' => $card['value'],'caption' => $card['caption'],'icon' => $card['icon'],'gradient' => $card['gradient'],'href' => route($card['route'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.stat-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['label']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['value']),'caption' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['caption']),'icon' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['icon']),'gradient' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['gradient']),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route($card['route']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $attributes = $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $component = $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                </div>
            </section>
        <?php endif; ?>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <?php $__currentLoopData = $systemCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                <?php if (isset($component)) { $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.stat-card','data' => ['label' => $card['label'],'value' => $card['value'],'caption' => $card['caption'],'icon' => $card['icon'],'gradient' => $card['gradient']]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.stat-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['label']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['value']),'caption' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['caption']),'icon' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['icon']),'gradient' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['gradient'])]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $attributes = $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $component = $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
        </div>

        <?php if($brandCards->isNotEmpty()): ?>
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-6">
                <?php $__currentLoopData = $brandCards; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $card): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                    <?php if (isset($component)) { $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42 = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.stat-card','data' => ['label' => $card['label'],'value' => $card['value'],'caption' => $card['caption'],'icon' => $card['icon'],'gradient' => $card['gradient'],'href' => route($card['route'])]] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.stat-card'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['label' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['label']),'value' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['value']),'caption' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['caption']),'icon' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['icon']),'gradient' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($card['gradient']),'href' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute(route($card['route']))]); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $attributes = $__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__attributesOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42)): ?>
<?php $component = $__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42; ?>
<?php unset($__componentOriginal51ca8f9b5f2319ee98f72ec28ea4da42); ?>
<?php endif; ?>
                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
            </div>
        <?php endif; ?>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_390px]">
            <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-base font-extrabold text-slate-950">Shortcut Menu</h2>
                        <p class="mt-1 text-sm text-slate-500">Akses modul yang paling sering dipakai dari satu tempat.</p>
                    </div>
                    <?php if($routeExists('analytics.index') && $canOpen('analytics.view')): ?>
                        <a href="<?php echo e(route('analytics.index')); ?>" class="inline-flex items-center gap-2 rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-bold text-blue-700 hover:bg-blue-100">
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'analytics','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'analytics','class' => 'size-4']); ?>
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
                            Lihat Analitik
                        </a>
                    <?php endif; ?>
                </div>

                <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <?php $__empty_1 = true; $__currentLoopData = $shortcuts; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $shortcut): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                        <a href="<?php echo e(route($shortcut['route'])); ?>" class="group rounded-2xl border border-slate-200 bg-white p-4 transition hover:-translate-y-0.5 hover:border-emerald-200 hover:bg-emerald-50">
                            <span class="flex size-10 items-center justify-center rounded-xl bg-gradient-to-br from-emerald-50 to-blue-50 text-emerald-700 shadow-sm group-hover:bg-emerald-600 group-hover:text-white">
                                <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $shortcut['icon'],'class' => 'size-5']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($shortcut['icon']),'class' => 'size-5']); ?>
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
                            <p class="mt-4 text-sm font-extrabold text-slate-950"><?php echo e($shortcut['label']); ?></p>
                            <p class="mt-1 text-xs leading-5 text-slate-500"><?php echo e($shortcut['description']); ?></p>
                        </a>
                    <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                        <div class="ui-empty-state sm:col-span-2 xl:col-span-3">
                            <p class="font-bold">Belum ada shortcut tersedia.</p>
                            <p class="mt-1 text-sm">Akses menu akan muncul mengikuti permission pengguna.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <aside class="space-y-6">
                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-extrabold text-slate-950">Prioritas Hari Ini</h2>
                    <div class="mt-4 space-y-2">
                        <?php $__empty_1 = true; $__currentLoopData = $workflows; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $workflow): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); $__empty_1 = false; ?>
                            <a href="<?php echo e(route($workflow['route'])); ?>" class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3 text-sm font-bold text-slate-700 transition hover:border-emerald-200 hover:bg-emerald-50 hover:text-emerald-700">
                                <span class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700">
                                    <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => $workflow['icon'],'class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => \Illuminate\View\Compilers\BladeCompiler::sanitizeComponentAttribute($workflow['icon']),'class' => 'size-4']); ?>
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
                                <span><?php echo e($workflow['label']); ?></span>
                            </a>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); if ($__empty_1): ?>
                            <div class="ui-empty-state">
                                <p class="font-bold">Belum ada prioritas.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h2 class="text-base font-extrabold text-slate-950">Informasi Sistem</h2>
                    <div class="mt-4 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <span class="font-semibold text-slate-500">Role</span>
                            <span class="text-right font-extrabold text-slate-950"><?php echo e($user?->roles->pluck('display_name')->filter()->join(', ') ?: $user?->roles->pluck('name')->join(', ') ?: '-'); ?></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <span class="font-semibold text-slate-500">Password</span>
                            <span class="font-extrabold <?php echo e($user?->force_password_change ? 'text-amber-700' : 'text-emerald-700'); ?>">
                                <?php echo e($user?->force_password_change ? 'Perlu diganti' : 'Aktif'); ?>

                            </span>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <span class="font-semibold text-slate-500">Mode</span>
                            <span class="font-extrabold text-slate-950"><?php echo e(app()->environment()); ?></span>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/dashboard.blade.php ENDPATH**/ ?>