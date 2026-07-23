<?php $__env->startSection('breadcrumb', 'Master / Dokter'); ?>
<?php $__env->startSection('page-title', 'Dokter'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.DoctorModule = {
            datatableUrl: <?php echo json_encode(route('doctors.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('doctors.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('doctors'), 15, 512) ?>,
            branches: <?php echo json_encode($branches->map(fn ($branch) => ['id' => $branch->id, 'label' => $branch->code.' - '.$branch->name])->values(), 512) ?>,
            days: <?php echo json_encode($days, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Daftar Dokter</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola data dokter, legalitas praktik, tarif, dan jadwal per cabang.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Doctor::class)): ?>
                <button type="button" data-doctor-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Dokter
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="doctor-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="doctor-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="doctor-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="doctor-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="doctor-specialization-filter" class="mb-1 block text-sm font-medium text-gray-700">Spesialisasi</label>
                    <input id="doctor-specialization-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="doctors-table" class="w-full min-w-[1160px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">Kode</th>
                            <th class="px-3 py-3">Nama</th>
                            <th class="px-3 py-3">Spesialisasi</th>
                            <th class="px-3 py-3">SIP</th>
                            <th class="px-3 py-3">STR</th>
                            <th class="px-3 py-3">Tarif</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">Jadwal</th>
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

    <div data-doctor-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-doctor-modal-title>Tambah Dokter</h3>
                <button type="button" data-doctor-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('doctors.store')); ?>" data-doctor-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-doctor-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="doctor-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Dokter</label>
                        <input id="doctor-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="doctor-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Dokter</label>
                        <input id="doctor-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="doctor-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="doctor-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="doctor-specialization" class="mb-1 block text-sm font-medium text-gray-700">Spesialisasi</label>
                        <input id="doctor-specialization" name="specialization" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="specialization"></p>
                    </div>

                    <div>
                        <label for="doctor-sip" class="mb-1 block text-sm font-medium text-gray-700">Nomor SIP</label>
                        <input id="doctor-sip" name="sip_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sip_number"></p>
                    </div>

                    <div>
                        <label for="doctor-str" class="mb-1 block text-sm font-medium text-gray-700">Nomor STR</label>
                        <input id="doctor-str" name="str_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="str_number"></p>
                    </div>

                    <div>
                        <label for="doctor-service-fee" class="mb-1 block text-sm font-medium text-gray-700">Tarif Jasa</label>
                        <input id="doctor-service-fee" name="service_fee" type="number" min="0" step="100" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="service_fee"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="doctor-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input id="doctor-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>

                    <div>
                        <label for="doctor-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                        <input id="doctor-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="doctor-user" class="mb-1 block text-sm font-medium text-gray-700">Akun Login</label>
                        <select id="doctor-user" name="user_id" class="w-full" data-doctor-user>
                            <option value="">Tidak dikaitkan</option>
                            <?php $__currentLoopData = $users; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $user): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($user->id); ?>"><?php echo e($user->name); ?> - <?php echo e($user->email); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="user_id"></p>
                    </div>
                </div>

                <div>
                    <label for="doctor-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="doctor-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div>
                    <div class="mb-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-sm font-medium text-gray-700">Jadwal Praktik</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="schedules"></p>
                        </div>
                        <button type="button" data-doctor-schedule-add class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Jadwal
                        </button>
                    </div>

                    <div class="space-y-3" data-doctor-schedules></div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-doctor-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-doctor-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Dokter</h3>
                <button type="button" data-doctor-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Kode</p>
                        <p class="mt-1 font-semibold text-gray-900" data-doctor-detail-code>-</p>
                    </div>
                    <div class="md:col-span-2">
                        <p class="text-sm text-gray-500">Nama</p>
                        <p class="mt-1 font-semibold text-gray-900" data-doctor-detail-name>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Status</p>
                        <p class="mt-1 font-semibold text-gray-900" data-doctor-detail-status>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <p class="text-sm text-gray-500">Spesialisasi</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-doctor-detail-specialization>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">SIP</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-doctor-detail-sip>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">STR</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-doctor-detail-str>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Tarif</p>
                        <p class="mt-1 text-sm font-medium text-gray-900" data-doctor-detail-service-fee>-</p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <p class="text-sm text-gray-500">Telepon</p>
                        <p class="mt-1 text-sm text-gray-800" data-doctor-detail-phone>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Email</p>
                        <p class="mt-1 text-sm text-gray-800" data-doctor-detail-email>-</p>
                    </div>
                    <div>
                        <p class="text-sm text-gray-500">Akun Login</p>
                        <p class="mt-1 text-sm text-gray-800" data-doctor-detail-user>-</p>
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-sm text-gray-500">Jadwal Praktik</p>
                    <div class="grid gap-2 md:grid-cols-2" data-doctor-detail-schedules></div>
                </div>

                <div>
                    <p class="text-sm text-gray-500">Catatan</p>
                    <p class="mt-1 text-sm text-gray-800" data-doctor-detail-notes>-</p>
                </div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/doctor.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/doctors/index.blade.php ENDPATH**/ ?>