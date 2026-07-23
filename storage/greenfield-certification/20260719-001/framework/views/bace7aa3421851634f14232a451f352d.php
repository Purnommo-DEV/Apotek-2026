<?php $__env->startSection('breadcrumb', 'Master / Supplier'); ?>
<?php $__env->startSection('page-title', 'Supplier'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.SupplierModule = {
            datatableUrl: <?php echo json_encode(route('suppliers.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('suppliers.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('suppliers'), 15, 512) ?>,
            defaultSupplierIsPkp: <?php echo json_encode($defaultSupplierIsPkp, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Supplier</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola data supplier, PIC, kontak, termin pembayaran, dan status.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Supplier::class)): ?>
                <button type="button" data-supplier-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Supplier
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="supplier-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="supplier-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="supplier-city-filter" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                    <input id="supplier-city-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="suppliers-table" class="w-full min-w-[1160px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">PIC</th>
                            <th class="px-3 py-3">Telepon</th>
                            <th class="px-3 py-3">Email</th>
                            <th class="px-3 py-3">Kota</th>
                            <th class="px-3 py-3">Termin</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Diperbarui</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-supplier-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-supplier-modal-title>Tambah Supplier</h3>
                <button type="button" data-supplier-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('suppliers.store')); ?>" data-supplier-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-supplier-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="supplier-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Supplier</label>
                        <input id="supplier-code" name="code" type="text" placeholder="Kosongkan untuk kode otomatis" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="supplier-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Supplier</label>
                        <input id="supplier-name" name="name" type="text" placeholder="Masukkan nama supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="supplier-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="supplier-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="supplier-pic" class="mb-1 block text-sm font-medium text-gray-700">PIC</label>
                        <input id="supplier-pic" name="pic_name" type="text" placeholder="Masukkan nama PIC" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="pic_name"></p>
                    </div>

                    <div>
                        <label for="supplier-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input id="supplier-phone" name="phone" type="text" placeholder="Masukkan nomor telepon" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>

                    <div>
                        <label for="supplier-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                        <input id="supplier-email" name="email" type="email" placeholder="Masukkan email supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                    </div>

                    <div>
                        <label for="supplier-payment-term" class="mb-1 block text-sm font-medium text-gray-700">Termin Bayar (hari)</label>
                        <input id="supplier-payment-term" name="payment_term_days" type="number" min="0" max="365" value="0" placeholder="0 untuk COD" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="payment_term_days"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="supplier-city" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                        <input id="supplier-city" name="city" type="text" placeholder="Masukkan kota supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="city"></p>
                    </div>

                    <div>
                        <label for="supplier-province" class="mb-1 block text-sm font-medium text-gray-700">Provinsi</label>
                        <input id="supplier-province" name="province" type="text" placeholder="Masukkan provinsi supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="province"></p>
                    </div>

                    <div>
                        <label for="supplier-postal-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Pos</label>
                        <input id="supplier-postal-code" name="postal_code" type="text" placeholder="Masukkan kode pos" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="postal_code"></p>
                    </div>

                    <div>
                        <label for="supplier-tax-number" class="mb-1 block text-sm font-medium text-gray-700">NPWP</label>
                        <input id="supplier-tax-number" name="tax_number" type="text" placeholder="Masukkan nomor NPWP" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="tax_number"></p>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Status Pajak</label>
                        <input type="hidden" name="is_pkp" value="0">
                        <label class="flex items-center gap-2 rounded border border-gray-300 px-3 py-2 text-sm text-gray-700">
                            <input id="supplier-is-pkp" name="is_pkp" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500" <?php if($defaultSupplierIsPkp): echo 'checked'; endif; ?>>
                            PKP
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Menentukan apakah supplier merupakan Pengusaha Kena Pajak. Supplier PKP dapat menerbitkan Faktur Pajak sehingga transaksi pembelian dapat dikenakan PPN.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="is_pkp"></p>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Retur ED</label>
                        <input type="hidden" name="supports_expired_return" value="0">
                        <label class="flex items-center gap-2 rounded border border-gray-300 px-3 py-2 text-sm text-gray-700">
                            <input id="supplier-supports-expired-return" name="supports_expired_return" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            Mendukung Retur ED
                        </label>
                        <p class="mt-1 text-xs text-gray-500">Aktifkan bila supplier menerima retur barang expired atau near expired sesuai perjanjian.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="supports_expired_return"></p>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700">Return Expired Allowed</label>
                        <input type="hidden" name="return_expired_allowed" value="0">
                        <label class="flex items-center gap-2 rounded border border-gray-300 px-3 py-2 text-sm text-gray-700">
                            <input id="supplier-return-expired-allowed" name="return_expired_allowed" type="checkbox" value="1" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            Allowed
                        </label>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_expired_allowed"></p>
                    </div>

                    <div>
                        <label for="supplier-minimal-remaining-ed-days" class="mb-1 block text-sm font-medium text-gray-700">Minimal Remaining ED</label>
                        <input id="supplier-minimal-remaining-ed-days" name="minimal_remaining_ed_days" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 text-xs text-gray-500">Hari minimal sebelum ED agar retur masih diterima supplier.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="minimal_remaining_ed_days"></p>
                    </div>

                    <div>
                        <label for="supplier-return-window-days" class="mb-1 block text-sm font-medium text-gray-700">Return Window</label>
                        <input id="supplier-return-window-days" name="return_window_days" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 text-xs text-gray-500">Batas hari retur sejak barang diterima. 0 berarti tidak dibatasi.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="return_window_days"></p>
                    </div>

                    <div>
                        <label for="supplier-maximum-return-days" class="mb-1 block text-sm font-medium text-gray-700">Maximum Return Days</label>
                        <input id="supplier-maximum-return-days" name="maximum_return_days" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="maximum_return_days"></p>
                    </div>

                    <div>
                        <label for="supplier-default-tax-mode" class="mb-1 block text-sm font-medium text-gray-700">Default Tax Mode</label>
                        <select id="supplier-default-tax-mode" name="default_tax_mode" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Default System</option>
                            <option value="include">Include Tax</option>
                            <option value="exclude">Exclude Tax</option>
                            <option value="none">Tanpa Pajak</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Default System mengikuti System Setting. Include Tax berarti harga pada faktur supplier sudah termasuk pajak. Exclude Tax berarti harga pada faktur supplier belum termasuk pajak. Non Tax berarti secara default transaksi supplier ini tidak dikenakan pajak.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="default_tax_mode"></p>
                    </div>
                </div>

                <div>
                    <label for="supplier-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                    <textarea id="supplier-address" name="address" rows="3" placeholder="Masukkan alamat supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                </div>

                <div>
                    <label for="supplier-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="supplier-notes" name="notes" rows="2" placeholder="Catatan internal supplier" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="supplier-required-return-documents" class="mb-1 block text-sm font-medium text-gray-700">Required Document</label>
                        <textarea id="supplier-required-return-documents" name="required_return_documents" rows="2" placeholder="Pisahkan dengan koma atau baris baru" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="required_return_documents"></p>
                    </div>
                    <div>
                        <label for="supplier-special-return-note" class="mb-1 block text-sm font-medium text-gray-700">Special Return Note</label>
                        <textarea id="supplier-special-return-note" name="special_return_note" rows="2" placeholder="Kebutuhan khusus supplier untuk retur" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="special_return_note"></p>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-supplier-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-supplier-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Supplier</h3>
                <div class="flex items-center gap-2">
                    <a data-supplier-360-link href="#" class="inline-flex items-center gap-2 rounded border border-emerald-200 px-3 py-1.5 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">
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
                        Supplier 360
                    </a>
                    <button type="button" data-supplier-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
                </div>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-supplier-detail-code>-</p>
                    </div>
                    <div class="md:col-span-2">
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-supplier-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-supplier-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">PIC</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-pic>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Telepon</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-phone>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Email</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-email>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Termin</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-payment-term>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Kota</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-city>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Provinsi</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-province>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Kode Pos</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-postal-code>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">NPWP</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-tax-number>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">PKP</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-pkp>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Default Tax Mode</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-tax-mode>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Retur ED</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-expired-return>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Minimal Remaining ED</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-minimal-ed>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Return Window</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-return-window>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Maximum Return Days</p>
                        <p class="mt-1 text-sm text-gray-800" data-supplier-detail-max-return-days>-</p>
                    </div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Required Document</p>
                    <p class="mt-1 text-sm text-gray-800" data-supplier-detail-required-documents>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Special Return Note</p>
                    <p class="mt-1 text-sm text-gray-800" data-supplier-detail-special-return-note>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Alamat</p>
                    <p class="mt-1 text-sm text-gray-800" data-supplier-detail-address>-</p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan</p>
                    <p class="mt-1 text-sm text-gray-800" data-supplier-detail-notes>-</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/supplier.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/suppliers/index.blade.php ENDPATH**/ ?>