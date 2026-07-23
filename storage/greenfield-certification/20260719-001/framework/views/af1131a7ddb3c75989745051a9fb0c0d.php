<?php $__env->startSection('breadcrumb', 'Master / Apoteker'); ?>
<?php $__env->startSection('page-title', 'Apoteker'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.PharmacistModule = {
            datatableUrl: <?php echo json_encode(route('pharmacists.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('pharmacists.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('pharmacists'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Apoteker</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola data apoteker, SIP, histori SIP, dan dokumen legalitas.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Pharmacist::class)): ?>
                <button type="button" data-pharmacist-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Apoteker
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="pharmacist-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="pharmacist-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="pharmacist-sip-filter" class="mb-1 block text-sm font-medium text-gray-700">SIP / STR</label>
                    <input id="pharmacist-sip-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="pharmacists-table" class="w-full min-w-[1080px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">SIP</th>
                            <th class="px-3 py-3">STR</th>
                            <th class="px-3 py-3">Telepon</th>
                            <th class="px-3 py-3">Akun Login</th>
                            <th class="px-3 py-3">Histori SIP</th>
                            <th class="px-3 py-3">Dokumen</th>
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

    <div data-pharmacist-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-pharmacist-modal-title>Tambah Apoteker</h3>
                <button type="button" data-pharmacist-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('pharmacists.store')); ?>" enctype="multipart/form-data" data-pharmacist-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-pharmacist-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="pharmacist-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Apoteker</label>
                        <input id="pharmacist-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="pharmacist-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Apoteker</label>
                        <input id="pharmacist-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="pharmacist-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="pharmacist-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="pharmacist-sip" class="mb-1 block text-sm font-medium text-gray-700">Nomor SIP</label>
                        <input id="pharmacist-sip" name="sip_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sip_number"></p>
                    </div>

                    <div>
                        <label for="pharmacist-str" class="mb-1 block text-sm font-medium text-gray-700">Nomor STR</label>
                        <input id="pharmacist-str" name="str_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="str_number"></p>
                    </div>

                    <div>
                        <label for="pharmacist-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input id="pharmacist-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>

                    <div>
                        <label for="pharmacist-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                        <input id="pharmacist-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <div>
                        <label for="pharmacist-user" class="mb-1 block text-sm font-medium text-gray-700">Akun Login</label>
                        <select id="pharmacist-user" name="user_id" class="w-full" data-pharmacist-user>
                            <option value="">Tidak dikaitkan</option>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="user_id"></p>
                    </div>

                    <div>
                        <label for="pharmacist-documents" class="mb-1 block text-sm font-medium text-gray-700">Upload Dokumen</label>
                        <input id="pharmacist-documents" name="documents[]" type="file" multiple accept=".pdf,image/*" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none file:mr-3 file:rounded file:border-0 file:bg-blue-50 file:px-3 file:py-1 file:text-sm file:font-medium file:text-blue-700 focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="documents"></p>
                    </div>
                </div>

                <div>
                    <label for="pharmacist-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                    <textarea id="pharmacist-address" name="address" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                </div>

                <div>
                    <label for="pharmacist-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="pharmacist-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-gray-700">Histori SIP</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="sip_histories"></p>
                        </div>
                        <button type="button" data-pharmacist-sip-add class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Histori
                        </button>
                    </div>

                    <div class="space-y-3" data-pharmacist-sip-histories></div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-pharmacist-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-pharmacist-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Apoteker</h3>
                <button type="button" data-pharmacist-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-pharmacist-detail-code>-</p>
                    </div>
                    <div class="md:col-span-2">
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-pharmacist-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-pharmacist-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">SIP</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-pharmacist-detail-sip>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">STR</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-pharmacist-detail-str>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Telepon</p>
                        <p class="mt-1 text-sm text-gray-800" data-pharmacist-detail-phone>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Email</p>
                        <p class="mt-1 text-sm text-gray-800" data-pharmacist-detail-email>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-gray-500">Akun Login</p>
                        <p class="mt-1 text-sm text-gray-800" data-pharmacist-detail-user>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Alamat</p>
                        <p class="mt-1 text-sm text-gray-800" data-pharmacist-detail-address>-</p>
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-sm text-gray-500">Histori SIP</p>
                    <div class="grid gap-2 md:grid-cols-2" data-pharmacist-detail-sip-histories></div>
                </div>

                <div>
                    <p class="mb-2 text-sm text-gray-500">Dokumen</p>
                    <div class="grid gap-2 md:grid-cols-2" data-pharmacist-detail-documents></div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan</p>
                    <p class="mt-1 text-sm text-gray-800" data-pharmacist-detail-notes>-</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/pharmacist.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/pharmacists/index.blade.php ENDPATH**/ ?>