<?php $__env->startSection('breadcrumb', 'Persediaan / Stok'); ?>
<?php $__env->startSection('page-title', 'Stok'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.StockModule = {
            datatableUrl: <?php echo json_encode(route('stocks.datatable'), 15, 512) ?>,
            movementDatatableUrl: <?php echo json_encode(route('stocks.movements.datatable'), 15, 512) ?>,
            adjustmentStoreUrl: <?php echo json_encode(route('stocks.adjustments.store'), 15, 512) ?>,
            opnameStoreUrl: <?php echo json_encode(route('stocks.opnames.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('stocks'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Manajemen Stok</h2>
                <p class="mt-1 text-sm text-gray-500">Pantau stok per cabang, gudang, batch, tanggal kedaluwarsa, strategi FEFO/FIFO, opname, dan riwayat mutasi.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('permission', 'stocks.edit')): ?>
                <button type="button" data-stock-adjustment-open class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Penyesuaian Stok
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-stock-tab="stocks" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Saldo Stok
                </button>
                <button type="button" data-stock-tab="movements" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Riwayat Mutasi
                </button>
            </div>

            <div data-stock-panel="stocks" class="space-y-4 p-4">
                <div class="rounded border border-blue-100 bg-blue-50 p-4 text-sm text-blue-950">
                    <p class="font-semibold">Stok dipisahkan berdasarkan batch dan tanggal kedaluwarsa</p>
                    <p class="mt-1 text-blue-800">Produk yang sama dapat muncul beberapa baris apabila gudang, batch, atau expired berbeda. Stok karantina/ditahan dan expired tetap terlihat untuk audit, tetapi tidak tersedia untuk penjualan.</p>
                </div>

                <div class="grid gap-3 md:grid-cols-5">
                    <div>
                        <label for="stock-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="stock-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="stock-medicine-filter" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                        <select id="stock-medicine-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($medicine->id); ?>"><?php echo e($medicine->barcode ?: '-'); ?> - <?php echo e($medicine->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="stock-expiry-filter" class="mb-1 block text-sm font-medium text-gray-700">Expired</label>
                        <select id="stock-expiry-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <option value="available">Aktif</option>
                            <option value="near_expiry">Mendekati Expired</option>
                            <option value="expired">Expired</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Expired tetap tampil untuk histori inventory, tetapi tidak dipakai sebagai stok jual.</p>
                    </div>

                    <div>
                        <label for="stock-strategy-filter" class="mb-1 block text-sm font-medium text-gray-700">Strategi</label>
                        <select id="stock-strategy-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="fefo">FEFO</option>
                            <option value="fifo">FIFO</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="stocks-table" class="w-full min-w-[1540px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Gudang / Lokasi</th>
                                <th class="px-3 py-3">Barcode</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Tanggal Expired</th>
                                <th class="px-3 py-3">Tanggal Masuk</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Min</th>
                                <th class="px-3 py-3">Satuan</th>
                                <th class="px-3 py-3">Status Stok</th>
                                <th class="px-3 py-3">Status Expired</th>
                                <th class="px-3 py-3">Ketersediaan</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-stock-panel="movements" class="hidden space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="movement-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="movement-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="movement-medicine-filter" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                        <select id="movement-medicine-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($medicine->id); ?>"><?php echo e($medicine->barcode ?: '-'); ?> - <?php echo e($medicine->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="movement-type-filter" class="mb-1 block text-sm font-medium text-gray-700">Jenis Mutasi</label>
                        <select id="movement-type-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $movementTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="stock-movements-table" class="w-full min-w-[1500px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Waktu</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Gudang / Lokasi</th>
                                <th class="px-3 py-3">Barcode</th>
                                <th class="px-3 py-3">Produk</th>
                                <th class="px-3 py-3">Batch</th>
                                <th class="px-3 py-3">Expired</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Ref</th>
                                <th class="px-3 py-3">Sebelum</th>
                                <th class="px-3 py-3">Mutasi</th>
                                <th class="px-3 py-3">Sesudah</th>
                                <th class="px-3 py-3">User</th>
                                <th class="px-3 py-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-stock-adjustment-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Penyesuaian Stok</h3>
                <button type="button" data-stock-adjustment-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('stocks.adjustments.store')); ?>" data-stock-adjustment-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="idempotency_key" value="<?php echo e((string) \Illuminate\Support\Str::uuid()); ?>" data-stock-adjustment-idempotency-key>
                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="adjustment-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="adjustment-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>

                    <div>
                        <label for="adjustment-medicine-id" class="mb-1 block text-sm font-medium text-gray-700">Produk</label>
                        <select id="adjustment-medicine-id" name="medicine_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih produk</option>
                            <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($medicine->id); ?>"
                                    data-uses-batch="<?php echo e($medicine->uses_batch ? 1 : 0); ?>"
                                    data-uses-expiry="<?php echo e($medicine->uses_expiry ? 1 : 0); ?>">
                                    <?php echo e($medicine->barcode ?: '-'); ?> - <?php echo e($medicine->name); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_id"></p>
                    </div>

                    <div>
                        <label for="adjustment-movement-type" class="mb-1 block text-sm font-medium text-gray-700">Jenis Penyesuaian</label>
                        <select id="adjustment-movement-type" name="movement_type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $adjustmentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="movement_type"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-5">
                    <div data-inventory-batch-field>
                        <label for="adjustment-batch-number" class="mb-1 block text-sm font-medium text-gray-700">Batch</label>
                        <input id="adjustment-batch-number" name="batch_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="batch_number"></p>
                    </div>

                    <div data-inventory-expiry-field>
                        <label for="adjustment-expired-at" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Kedaluwarsa</label>
                        <input id="adjustment-expired-at" name="expired_at" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="expired_at"></p>
                    </div>

                    <div>
                        <label for="adjustment-received-at" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Masuk</label>
                        <input id="adjustment-received-at" name="received_at" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="received_at"></p>
                    </div>

                    <div>
                        <label for="adjustment-quantity" class="mb-1 block text-sm font-medium text-gray-700">Qty</label>
                        <input id="adjustment-quantity" name="quantity" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="quantity"></p>
                    </div>

                    <div>
                        <label for="adjustment-reference-number" class="mb-1 block text-sm font-medium text-gray-700">Nomor Referensi <span class="text-red-600">*</span></label>
                        <input id="adjustment-reference-number" name="reference_number" type="text" required aria-describedby="adjustment-reference-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p id="adjustment-reference-help" class="ui-helper-text mt-1 text-xs text-gray-500">Nomor berita acara, tiket, atau dokumen pemeriksaan.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="reference_number"></p>
                    </div>
                </div>

                <div>
                    <label for="adjustment-notes" class="mb-1 block text-sm font-medium text-gray-700">Alasan Penyesuaian <span class="text-red-600">*</span></label>
                    <textarea id="adjustment-notes" name="notes" rows="3" required aria-describedby="adjustment-notes-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p id="adjustment-notes-help" class="ui-helper-text mt-1 text-xs text-gray-500">Jelaskan hasil pemeriksaan dan alasan saldo harus ditambah, dikurangi, atau dikoreksi.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-stock-adjustment-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-stock-opname-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-2xl rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Stok Opname</h3>
                <button type="button" data-stock-opname-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('stocks.opnames.store')); ?>" data-stock-opname-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="idempotency_key" value="<?php echo e((string) \Illuminate\Support\Str::uuid()); ?>" data-stock-opname-idempotency-key>
                <input type="hidden" name="medicine_stock_id">
                <p class="text-sm text-gray-600" data-stock-opname-summary>-</p>
                <p class="rounded border border-blue-100 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-800">
                    Opname mencocokkan stok sistem dengan stok fisik pada batch yang dipilih. Selisih akan dicatat sebagai penyesuaian stok dan tetap meninggalkan histori mutasi.
                </p>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="opname-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Opname</label>
                        <input id="opname-date" name="opname_date" type="date" value="<?php echo e(now()->toDateString()); ?>" aria-describedby="opname-date-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p id="opname-date-help" class="ui-helper-text mt-1 text-xs text-gray-500">Tanggal saat stok fisik dihitung.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="opname_date"></p>
                    </div>

                    <div>
                        <p class="mb-1 text-sm font-medium text-gray-700">Stok Sistem</p>
                        <p class="rounded border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-semibold text-gray-900" data-stock-opname-system>0,00</p>
                        <p class="mt-1 text-xs text-gray-500">Saldo stok yang tercatat di sistem untuk batch ini.</p>
                    </div>

                    <div>
                        <label for="opname-counted-quantity" class="mb-1 block text-sm font-medium text-gray-700">Stok Fisik</label>
                        <input id="opname-counted-quantity" name="counted_quantity" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 text-xs text-gray-500">Jumlah nyata hasil hitung fisik di rak/gudang.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="counted_quantity"></p>
                    </div>
                </div>

                <div class="grid gap-3 rounded border border-gray-200 bg-gray-50 p-3 text-sm md:grid-cols-2">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Selisih</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-opname-difference>0</p>
                        <p class="mt-1 text-xs text-gray-500">Stok fisik dikurangi stok sistem.</p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Penyesuaian</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-opname-adjustment>Tidak ada penyesuaian</p>
                        <p class="mt-1 text-xs text-gray-500">Sistem akan membuat mutasi koreksi sesuai selisih.</p>
                    </div>
                </div>

                <div>
                    <label for="opname-notes" class="mb-1 block text-sm font-medium text-gray-700">Hasil Pemeriksaan <span class="text-red-600">*</span></label>
                    <textarea id="opname-notes" name="notes" rows="3" required aria-describedby="opname-notes-help" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p id="opname-notes-help" class="ui-helper-text mt-1 text-xs text-gray-500">Catat lokasi hitung, kondisi fisik, dan penyebab selisih bila ada.</p>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-stock-opname-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan Opname
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-stock-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Stok</h3>
                <button type="button" data-stock-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-5">
                    <div>
                        <p class="text-sm text-gray-500">Cabang</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-detail-branch>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Gudang / Lokasi</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-detail-warehouse>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Produk</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-detail-medicine>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Barcode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-detail-barcode>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Batch</p>
                        <p class="mt-1 font-semibold text-gray-900" data-stock-detail-batch>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Expired</p>
                        <p class="mt-1 text-sm text-gray-800" data-stock-detail-expired>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Tanggal Masuk</p>
                        <p class="mt-1 text-sm text-gray-800" data-stock-detail-received>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Qty</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-stock-detail-quantity>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Minimum</p>
                        <p class="mt-1 text-sm text-gray-800" data-stock-detail-minimum>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <p class="text-sm text-gray-500">Status Stok</p>
                        <p class="mt-1 text-sm text-gray-800" data-stock-detail-stock-status>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status Expired</p>
                        <p class="mt-1 text-sm text-gray-800" data-stock-detail-expiry-status>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Ketersediaan Operasional</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900" data-stock-detail-availability>-</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/stock.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/stocks/index.blade.php ENDPATH**/ ?>