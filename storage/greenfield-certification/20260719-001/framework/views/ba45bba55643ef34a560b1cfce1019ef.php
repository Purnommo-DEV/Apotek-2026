<?php $__env->startSection('breadcrumb', 'Pengaturan / Jenis Pelanggan'); ?>
<?php $__env->startSection('page-title', 'Jenis Pelanggan'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.CustomerTypeModule = {
            datatableUrl: <?php echo json_encode(route('customer-types.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('customer-types.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('customer-types'), 15, 512) ?>,
            canCreate: <?php echo json_encode(auth()->user()?->hasPermission('settings.create') ?? false, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Daftar Customer Type</h2>
                <p class="mt-1 text-sm text-slate-500">Kelola tipe pelanggan untuk pricing engine, POS, dan laporan penjualan.</p>
            </div>

            <?php if(auth()->user()?->hasPermission('settings.create')): ?>
                <button type="button" data-customer-type-create class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    Tambah Customer Type
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="customer-type-active-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="customer-type-active-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="customer-types-table" class="w-full min-w-[980px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Diskon Default</th>
                            <th class="px-3 py-3">Default</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Harga Khusus</th>
                            <th class="px-3 py-3">Catatan</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-customer-type-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 class="text-base font-semibold text-slate-900" data-customer-type-modal-title>Tambah Customer Type</h3>
                <button type="button" data-customer-type-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>

            <form data-customer-type-form method="POST" action="<?php echo e(route('customer-types.store')); ?>" class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-customer-type-method>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="customer-type-code" class="mb-1 block text-sm font-medium text-slate-700">Kode</label>
                        <input id="customer-type-code" name="code" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm uppercase outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="customer-type-name" class="mb-1 block text-sm font-medium text-slate-700">Nama Customer Type</label>
                        <input id="customer-type-name" name="name" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="customer-type-discount" class="mb-1 block text-sm font-medium text-slate-700">Diskon Default (%)</label>
                        <input id="customer-type-discount" name="default_discount_percent" type="number" min="0" max="100" step="0.01" value="0" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="default_discount_percent"></p>
                    </div>

                    <label class="mt-6 flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input name="is_default" type="checkbox" value="1" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Jadikan default
                    </label>

                    <label class="mt-6 flex items-center gap-2 rounded border border-slate-200 px-3 py-2 text-sm text-slate-700">
                        <input name="is_active" type="checkbox" value="1" checked class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                        Status aktif
                    </label>
                </div>

                <div>
                    <label for="customer-type-notes" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                    <textarea id="customer-type-notes" name="notes" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-customer-type-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/customer-type.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/customer-types/index.blade.php ENDPATH**/ ?>