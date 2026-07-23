<?php $__env->startSection('breadcrumb', 'Keuangan / Piutang Pasien'); ?>
<?php $__env->startSection('page-title', 'Piutang Pasien'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.PatientReceivableModule = {
            datatableUrl: <?php echo json_encode(route('patient-receivables.datatable'), 15, 512) ?>,
            paymentDatatableUrl: <?php echo json_encode(route('patient-receivables.payments.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('patient-receivables.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('patient-receivables'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Piutang Pasien</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola kredit pasien, cicilan, pembayaran, riwayat, dan status piutang.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\PatientReceivable::class)): ?>
                <button type="button" data-receivable-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Piutang
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-receivable-tab="receivables" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Daftar Piutang
                </button>
                <button type="button" data-receivable-tab="payments" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Riwayat Pembayaran
                </button>
            </div>

            <div data-receivable-panel="receivables" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="receivable-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="receivable-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="receivable-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="receivable-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="receivable-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="receivable-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="patient-receivables-table" class="w-full min-w-[1420px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Invoice</th>
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Sale</th>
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

            <div data-receivable-panel="payments" class="hidden space-y-4 p-4">
                <div class="overflow-x-auto">
                    <table id="patient-receivable-payments-table" class="w-full min-w-[960px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">Invoice</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Nominal</th>
                                <th class="px-3 py-3">Metode</th>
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

    <div data-receivable-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-receivable-modal-title>Piutang Pasien</h3>
                <button type="button" data-receivable-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-receivable-form method="POST" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-receivable-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Invoice</label>
                        <input name="invoice_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="invoice_number"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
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
                        <label class="mb-1 block text-sm font-medium text-gray-700">Sale</label>
                        <select name="sale_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa sale</option>
                            <?php $__currentLoopData = $sales; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $sale): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($sale->id); ?>"><?php echo e($sale->sale_number); ?> - <?php echo e(currency($sale->grand_total)); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sale_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tanggal Invoice</label>
                        <input name="invoice_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="invoice_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Termin (hari)</label>
                        <input name="term_days" type="number" min="0" value="14" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="term_days"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Jatuh Tempo</label>
                        <input name="due_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="due_date"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nominal Piutang</label>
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
                    <button type="button" data-receivable-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-receivable-payment-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Bayar Piutang Pasien</h3>
                <button type="button" data-receivable-payment-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-receivable-payment-form method="POST" class="space-y-4 p-5">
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
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer</option>
                            <option value="qris">QRIS</option>
                            <option value="card">Kartu</option>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_method"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Referensi</label>
                        <input name="reference_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="reference_number"></p>
                    </div>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-receivable-payment-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan Pembayaran</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/patient-receivable.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/patient-receivables/index.blade.php ENDPATH**/ ?>