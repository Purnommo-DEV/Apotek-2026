<?php $__env->startSection('breadcrumb', 'Keuangan / Hutang Supplier'); ?>
<?php $__env->startSection('page-title', 'Hutang Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SupplierDebtModule = {
            datatableUrl: <?php echo json_encode(route('supplier-debts.datatable'), 15, 512) ?>,
            paymentDatatableUrl: <?php echo json_encode(route('supplier-debts.payments.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('supplier-debts.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('supplier-debts'), 15, 512) ?>,
            supplierCreditBalanceUrl: <?php echo json_encode(url('credit-notes/suppliers'), 15, 512) ?>,
            universalExportBaseUrl: <?php echo json_encode(url('import-export/export'), 15, 512) ?>,
            canUniversalExport: <?php echo json_encode(auth()->user()?->hasPermission('import-export.export') ?? false, 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Hutang Supplier</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola termin, jatuh tempo, pembayaran bertahap, riwayat pembayaran, dan status lunas.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'import-export.export')): ?>
                    <a href="<?php echo e(route('import-export.export', ['supplier-debts', 'excel'])); ?>" class="rounded border border-emerald-200 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Export Excel</a>
                    <a href="<?php echo e(route('import-export.export', ['supplier-debts', 'pdf'])); ?>" class="rounded border border-rose-200 px-4 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Export PDF</a>
                <?php endif; ?>
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\SupplierDebt::class)): ?>
                    <button type="button" data-debt-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Tambah Hutang
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-debt-tab="debts" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Daftar Hutang
                </button>
                <button type="button" data-debt-tab="payments" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Riwayat Pembayaran
                </button>
            </div>

            <div data-debt-panel="debts" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="debt-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="debt-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="debt-supplier-filter" class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                        <select id="debt-supplier-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="debt-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="debt-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="supplier-debts-table" class="w-full min-w-[1420px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Invoice</th>
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">Supplier</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">PO</th>
                                <th class="px-3 py-3">Termin</th>
                                <th class="px-3 py-3">Jatuh Tempo</th>
                                <th class="px-3 py-3">Total</th>
                                <th class="px-3 py-3">Dibayar</th>
                                <th class="px-3 py-3">Sisa</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div data-debt-panel="payments" class="hidden space-y-4 p-4">
                <div class="overflow-x-auto">
                    <table id="supplier-debt-payments-table" class="w-full min-w-[1120px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">Invoice</th>
                                <th class="px-3 py-3">Supplier</th>
                                <th class="px-3 py-3">Nominal</th>
                                <th class="px-3 py-3">Metode</th>
                                <th class="px-3 py-3">Credit Note</th>
                                <th class="px-3 py-3">Referensi</th>
                                <th class="px-3 py-3">Dibayar Oleh</th>
                                <th class="px-3 py-3">Catatan</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-debt-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-debt-modal-title>Hutang Supplier</h3>
                <button type="button" data-debt-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-debt-form method="POST" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-debt-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Invoice</label>
                        <input name="invoice_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="invoice_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Supplier</label>
                        <select name="supplier_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih supplier</option>
                            <?php $__currentLoopData = $suppliers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $supplier): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($supplier->id); ?>"><?php echo e($supplier->code); ?> - <?php echo e($supplier->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="supplier_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Purchase Order</label>
                        <select name="purchase_order_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa PO</option>
                            <?php $__currentLoopData = $purchases; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $purchase): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($purchase->id); ?>"><?php echo e($purchase->purchase_number); ?> - <?php echo e(currency($purchase->grand_total)); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_order_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Invoice</label>
                        <input name="invoice_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="invoice_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Termin (hari)</label>
                        <input name="term_days" type="number" min="0" value="30" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="term_days"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Jatuh Tempo</label>
                        <input name="due_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="due_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nominal Hutang</label>
                        <input name="amount" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="amount"></p>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-debt-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-payment-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Bayar Hutang Supplier</h3>
                <button type="button" data-payment-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-payment-form method="POST" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Bayar</label>
                        <input name="payment_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nominal</label>
                        <input name="amount" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="amount"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Metode</label>
                        <select name="payment_method" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="transfer">Transfer</option>
                            <option value="cash">Tunai</option>
                            <option value="qris">QRIS</option>
                            <option value="card">Kartu</option>
                            <option value="credit_note">Credit Note</option>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_method"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Referensi</label>
                        <input name="reference_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="reference_number"></p>
                    </div>
                </div>
                <div class="rounded border border-emerald-100 bg-emerald-50 p-3">
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-semibold text-emerald-950">Credit Note Supplier</p>
                            <p class="mt-1 text-xs text-emerald-800">Credit note hanya dapat digunakan untuk supplier yang sama.</p>
                        </div>
                        <span class="rounded bg-white px-2 py-1 text-xs font-semibold text-emerald-700" data-payment-credit-balance>Rp0</span>
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-emerald-900">Penggunaan</label>
                            <select name="credit_note_usage_mode" class="w-full rounded border border-emerald-200 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <option value="none">Tidak menggunakan</option>
                                <option value="all">Gunakan seluruh saldo tersedia</option>
                                <option value="partial">Gunakan sebagian</option>
                            </select>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="credit_note_usage_mode"></p>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-emerald-900">Nominal Credit Note</label>
                            <input name="credit_note_usage_amount" type="number" min="0" step="0.01" value="0" class="w-full rounded border border-emerald-200 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="credit_note_usage_amount"></p>
                        </div>
                    </div>
                    <div class="mt-3 space-y-1 text-xs text-emerald-800" data-payment-credit-note-list>
                        <p>Belum ada credit note aktif untuk supplier ini.</p>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-payment-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/supplier-debt.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/supplier-debts/index.blade.php ENDPATH**/ ?>