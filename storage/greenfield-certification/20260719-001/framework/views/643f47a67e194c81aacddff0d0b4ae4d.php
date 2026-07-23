<?php $__env->startSection('breadcrumb', 'Stok / Gudang'); ?>
<?php $__env->startSection('page-title', 'Multi Gudang'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.WarehouseModule = {
            datatableUrl: <?php echo json_encode(route('warehouses.datatable'), 15, 512) ?>,
            mappingDatatableUrl: <?php echo json_encode(route('warehouses.mappings.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('warehouses.store'), 15, 512) ?>,
            mappingStoreUrl: <?php echo json_encode(route('warehouses.mappings.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('warehouses'), 15, 512) ?>,
            mappingBaseUrl: <?php echo json_encode(url('warehouses/mappings'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Multi Gudang</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola gudang pusat, gudang cabang, status, default gudang, dan mapping ke cabang.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Warehouse::class)): ?>
                <div class="flex flex-wrap gap-2">
                    <button type="button" data-mapping-create class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Tambah Mapping
                    </button>
                    <button type="button" data-warehouse-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Tambah Gudang
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-warehouse-tab="warehouses" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Master Gudang
                </button>
                <button type="button" data-warehouse-tab="mappings" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Mapping Gudang
                </button>
            </div>

            <div data-warehouse-panel="warehouses" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="warehouse-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                        <select id="warehouse-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="warehouse-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="warehouse-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label for="warehouse-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="warehouse-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="warehouses-table" class="w-full min-w-[1120px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Tipe</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Default</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Mapping</th>
                                <th class="px-3 py-3">Stok</th>
                                <th class="px-3 py-3">Telepon</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>

            <div data-warehouse-panel="mappings" class="hidden space-y-4 p-4">
                <div>
                    <label for="mapping-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="mapping-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 md:max-w-md">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div class="overflow-x-auto">
                    <table id="warehouse-mappings-table" class="w-full min-w-[920px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Kode Gudang</th>
                                <th class="px-3 py-3">Gudang</th>
                                <th class="px-3 py-3">Tipe</th>
                                <th class="px-3 py-3">Primary</th>
                                <th class="px-3 py-3">Catatan</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-warehouse-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-warehouse-modal-title>Gudang</h3>
                <button type="button" data-warehouse-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-warehouse-form method="POST" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-warehouse-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Kode</label>
                        <input name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>
                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-medium text-gray-700">Nama Gudang</label>
                        <input name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Tipe</label>
                        <select name="type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $types; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="type"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Gudang pusat</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>
                    <label class="mt-6 flex items-center gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">
                        <input name="is_default" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                        Default
                    </label>
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                    <textarea name="address" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-warehouse-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-mapping-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-mapping-modal-title>Mapping Gudang</h3>
                <button type="button" data-mapping-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form data-mapping-form method="POST" class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-mapping-method>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Gudang</label>
                        <select name="warehouse_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih gudang</option>
                            <?php $__currentLoopData = $warehouses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $warehouse): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($warehouse->id); ?>"><?php echo e($warehouse->code); ?> - <?php echo e($warehouse->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="warehouse_id"></p>
                    </div>
                </div>

                <label class="flex items-center gap-2 rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">
                    <input name="is_primary" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                    Jadikan mapping utama
                </label>

                <div>
                    <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-mapping-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/warehouse.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/warehouses/index.blade.php ENDPATH**/ ?>