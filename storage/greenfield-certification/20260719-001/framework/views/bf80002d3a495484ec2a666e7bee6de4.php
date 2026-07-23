<?php $__env->startSection('breadcrumb', 'Operasional / Kas'); ?>
<?php $__env->startSection('page-title', 'Kas'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.CashModule = {
            datatableUrl: <?php echo json_encode(route('cash.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('cash.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('cash'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Manajemen Kas</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola opening cash, closing cash, selisih kas, dan approval supervisor per shift harian.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'shifts.view')): ?>
                    <a href="<?php echo e(route('shifts.index')); ?>" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
                        Master Shift
                    </a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'cash.create')): ?>
                    <button type="button" data-cash-open class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Buka Kas
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="cash-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="cash-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="cash-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="cash-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="cash-date-filter" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Kas</label>
                    <input id="cash-date-filter" type="date" value="<?php echo e(now()->toDateString()); ?>" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="cash-table" class="w-full min-w-[1360px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Shift</th>
                            <th class="px-3 py-3">Jam</th>
                            <th class="px-3 py-3">Petugas Shift</th>
                            <th class="px-3 py-3">Opening</th>
                            <th class="px-3 py-3">Expected</th>
                            <th class="px-3 py-3">Aktual</th>
                            <th class="px-3 py-3">Selisih</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Dibuka</th>
                            <th class="px-3 py-3">Ditutup</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-cash-open-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Buka Kas</h3>
                <button type="button" data-cash-open-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('cash.store')); ?>" data-cash-open-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <div>
                    <label for="cash-shift-session-id" class="mb-1 flex items-center gap-2 text-sm font-medium text-gray-700">
                        Shift Harian Aktif
                        <span title="Daftar ini berasal dari sesi shift yang sudah dibuka di menu Shift dan belum memiliki kas." class="inline-flex size-4 items-center justify-center rounded-full bg-blue-50 text-[10px] font-bold text-blue-700">i</span>
                    </label>
                    <select id="cash-shift-session-id" name="shift_session_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih shift harian</option>
                        <?php $__currentLoopData = $openShiftSessions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $session): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($session->id); ?>">
                                <?php echo e(date_id($session->shift_date)); ?> | <?php echo e($session->branch?->code); ?> - <?php echo e($session->branch?->name); ?> | <?php echo e($session->shift?->name); ?> | <?php echo e($session->user?->name); ?>

                            </option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <div class="mt-2 rounded border border-blue-100 bg-blue-50 px-3 py-2 text-xs text-blue-900">
                        <p><strong>Alur:</strong> Master Shift menentukan jam kerja, lalu shift harian dibuka untuk cabang dan petugas shift. Buka Kas hanya bisa dilakukan untuk shift harian berstatus aktif dan belum punya kas.</p>
                        <p class="mt-1"><strong>Lokasi konfigurasi:</strong> menu Shift untuk master shift/sesi shift, menu Kas untuk opening dan closing cash.</p>
                    </div>
                    <?php if($openShiftSessions->isEmpty()): ?>
                        <p class="mt-2 rounded border border-amber-100 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-800">
                            Belum ada shift harian aktif yang bisa dibuka kasnya. Buka sesi shift terlebih dahulu di menu Shift.
                        </p>
                    <?php endif; ?>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="shift_session_id"></p>
                </div>

                <div>
                    <label for="cash-opening-cash" class="mb-1 block text-sm font-medium text-gray-700">Opening Cash</label>
                    <input id="cash-opening-cash" name="opening_cash" type="number" min="0" step="0.01" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="opening_cash"></p>
                </div>

                <div>
                    <label for="cash-opening-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Pembukaan</label>
                    <textarea id="cash-opening-notes" name="opening_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="opening_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-cash-open-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Membuka..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Buka Kas
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-cash-close-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Tutup Kas</h3>
                <button type="button" data-cash-close-cancel class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-cash-close-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <p class="text-sm text-gray-600" data-cash-close-summary>-</p>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="cash-expected-cash" class="mb-1 block text-sm font-medium text-gray-700">Expected Cash</label>
                        <input id="cash-expected-cash" name="expected_cash" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="expected_cash"></p>
                    </div>

                    <div>
                        <label for="cash-actual-cash" class="mb-1 block text-sm font-medium text-gray-700">Actual Cash</label>
                        <input id="cash-actual-cash" name="actual_cash" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="actual_cash"></p>
                    </div>

                    <div>
                        <p class="mb-1 text-sm font-medium text-gray-700">Selisih</p>
                        <p class="rounded border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-semibold text-gray-900" data-cash-variance-preview><?php echo e(currency(0)); ?></p>
                    </div>
                </div>

                <div>
                    <label for="cash-closing-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Penutupan</label>
                    <textarea id="cash-closing-notes" name="closing_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="closing_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-cash-close-cancel class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menutup..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Tutup Kas
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-cash-approval-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-xl rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-cash-approval-title>Approval Kas</h3>
                <button type="button" data-cash-approval-cancel class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-cash-approval-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <p class="text-sm text-gray-600" data-cash-approval-summary>-</p>

                <div>
                    <label for="cash-approval-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Approval</label>
                    <textarea id="cash-approval-notes" name="approval_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="approval_notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-cash-approval-cancel class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Memproses..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Proses
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-cash-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Kas</h3>
                <button type="button" data-cash-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Tanggal</p>
                        <p class="mt-1 font-semibold text-gray-900" data-cash-detail-date>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Cabang</p>
                        <p class="mt-1 font-semibold text-gray-900" data-cash-detail-branch>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Shift</p>
                        <p class="mt-1 font-semibold text-gray-900" data-cash-detail-shift>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-cash-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Opening</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-cash-detail-opening>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Expected</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-cash-detail-expected>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Aktual</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-cash-detail-actual>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Selisih</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-cash-detail-variance>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Dibuka Oleh</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-opener>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Ditutup Oleh</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-closer>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Supervisor</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-approver>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Petugas Shift</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-shift-user>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Dibuka</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-opened>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Ditutup</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-closed>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Disetujui</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-approved>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Ditolak</p>
                        <p class="mt-1 text-sm text-gray-800" data-cash-detail-rejected>-</p>
                    </div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Pembukaan</p>
                    <p class="mt-1 text-sm text-gray-800" data-cash-detail-opening-notes>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Penutupan</p>
                    <p class="mt-1 text-sm text-gray-800" data-cash-detail-closing-notes>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan Approval</p>
                    <p class="mt-1 text-sm text-gray-800" data-cash-detail-approval-notes>-</p>
                </div>

                <section class="rounded border border-emerald-100 bg-emerald-50/60 p-4">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <p class="text-sm font-semibold text-emerald-950">Ringkasan Penjualan Harian</p>
                            <p class="mt-1 text-xs text-emerald-800">Diambil dari transaksi penjualan yang terhubung ke sesi kas ini dan belum dibatalkan.</p>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-xs sm:min-w-[420px] sm:grid-cols-4">
                            <div class="rounded border border-emerald-100 bg-white p-2">
                                <p class="font-semibold text-emerald-700">Total Qty</p>
                                <p class="mt-1 font-bold text-gray-900" data-cash-sales-total-qty>0</p>
                            </div>
                            <div class="rounded border border-emerald-100 bg-white p-2">
                                <p class="font-semibold text-emerald-700">Penjualan</p>
                                <p class="mt-1 font-bold text-gray-900" data-cash-sales-total><?php echo e(currency(0)); ?></p>
                            </div>
                            <div class="rounded border border-emerald-100 bg-white p-2">
                                <p class="font-semibold text-emerald-700">Diskon</p>
                                <p class="mt-1 font-bold text-gray-900" data-cash-sales-discount><?php echo e(currency(0)); ?></p>
                            </div>
                            <div class="rounded border border-emerald-100 bg-white p-2">
                                <p class="font-semibold text-emerald-700">Grand Total</p>
                                <p class="mt-1 font-bold text-gray-900" data-cash-sales-grand-total><?php echo e(currency(0)); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_280px]">
                        <div class="overflow-x-auto rounded border border-emerald-100 bg-white">
                            <table class="w-full min-w-[720px] text-left text-sm">
                                <thead>
                                    <tr class="border-b border-emerald-100 text-xs uppercase text-emerald-700">
                                        <th class="px-3 py-3">Produk Terjual</th>
                                        <th class="px-3 py-3">Qty</th>
                                        <th class="px-3 py-3">Harga</th>
                                        <th class="px-3 py-3">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody data-cash-sales-products>
                                    <tr><td colspan="4" class="px-3 py-3 text-gray-500">Belum ada penjualan pada sesi kas ini.</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="rounded border border-emerald-100 bg-white p-3 text-sm">
                            <p class="font-semibold text-gray-900">Metode Pembayaran</p>
                            <div class="mt-3 space-y-2" data-cash-sales-payments>
                                <p class="text-gray-500">Belum ada pembayaran.</p>
                            </div>
                            <div class="mt-3 border-t border-emerald-100 pt-3">
                                <div class="flex items-center justify-between gap-3">
                                    <span class="text-gray-500">Pajak</span>
                                    <strong data-cash-sales-tax><?php echo e(currency(0)); ?></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/cash.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/cash/index.blade.php ENDPATH**/ ?>