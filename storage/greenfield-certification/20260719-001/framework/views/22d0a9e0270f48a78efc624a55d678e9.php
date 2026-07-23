<?php $__env->startSection('breadcrumb', 'Klinik / Pasien'); ?>
<?php $__env->startSection('page-title', 'Pasien'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.PatientModule = {
            datatableUrl: <?php echo json_encode(route('patients.datatable'), 15, 512) ?>,
            visitDatatableUrl: <?php echo json_encode(route('patients.visits.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('patients.store'), 15, 512) ?>,
            visitStoreUrl: <?php echo json_encode(route('patients.visits.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('patients'), 15, 512) ?>,
            visitBaseUrl: <?php echo json_encode(url('patients/visits'), 15, 512) ?>,
            nowInput: <?php echo json_encode(input_datetime(now()), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Manajemen Pasien</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola biodata, kontak, alergi, riwayat kunjungan, dan dasar riwayat resep pasien.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Patient::class)): ?>
                    <button type="button" data-patient-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                        Tambah Pasien
                    </button>
                    <button type="button" data-visit-create class="rounded border border-blue-200 px-4 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                        Catat Kunjungan
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="flex flex-wrap gap-2 border-b border-gray-200 px-4 pt-4">
                <button type="button" data-patient-tab="patients" class="border-b-2 border-blue-600 px-3 py-2 text-sm font-semibold text-blue-700">
                    Data Pasien
                </button>
                <button type="button" data-patient-tab="visits" class="border-b-2 border-transparent px-3 py-2 text-sm font-semibold text-gray-600 hover:text-gray-900">
                    Riwayat Kunjungan
                </button>
            </div>

            <div data-patient-panel="patients" class="space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="patient-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="patient-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="patient-gender-filter" class="mb-1 block text-sm font-medium text-gray-700">Gender</label>
                        <select id="patient-gender-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $genders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gender): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($gender->value); ?>"><?php echo e($gender->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="patient-city-filter" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                        <input id="patient-city-filter" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="patients-table" class="w-full min-w-[1280px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Gender</th>
                                <th class="px-3 py-3">Tanggal Lahir</th>
                                <th class="px-3 py-3">Usia</th>
                                <th class="px-3 py-3">Telepon</th>
                                <th class="px-3 py-3">Email</th>
                                <th class="px-3 py-3">Kota</th>
                                <th class="px-3 py-3">Kunjungan</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-patient-panel="visits" class="hidden space-y-4 p-4">
                <div class="grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="visit-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="visit-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="visit-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="visit-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="visit-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="visit-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $visitStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="patient-visits-table" class="w-full min-w-[1360px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Tanggal</th>
                                <th class="px-3 py-3">No. Kunjungan</th>
                                <th class="px-3 py-3">No. RM</th>
                                <th class="px-3 py-3">Pasien</th>
                                <th class="px-3 py-3">Telepon</th>
                                <th class="px-3 py-3">Cabang</th>
                                <th class="px-3 py-3">Dokter</th>
                                <th class="px-3 py-3">Keluhan</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Dibuat Oleh</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-patient-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-patient-modal-title>Tambah Pasien</h3>
                <button type="button" data-patient-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('patients.store')); ?>" data-patient-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-patient-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="patient-number" class="mb-1 block text-sm font-medium text-gray-700">No. Rekam Medis</label>
                        <input id="patient-number" name="patient_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_number"></p>
                    </div>

                    <div class="md:col-span-2">
                        <label for="patient-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Pasien</label>
                        <input id="patient-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="patient-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="patient-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="patient-gender" class="mb-1 block text-sm font-medium text-gray-700">Gender</label>
                        <select id="patient-gender" name="gender" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $genders; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $gender): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($gender->value); ?>"><?php echo e($gender->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="gender"></p>
                    </div>

                    <div>
                        <label for="patient-birth-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Lahir</label>
                        <input id="patient-birth-date" name="birth_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="birth_date"></p>
                    </div>

                    <div>
                        <label for="patient-identity-number" class="mb-1 block text-sm font-medium text-gray-700">NIK / Identitas</label>
                        <input id="patient-identity-number" name="identity_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="identity_number"></p>
                    </div>

                    <div>
                        <label for="patient-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                        <input id="patient-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="patient-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                        <input id="patient-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                    </div>

                    <div>
                        <label for="patient-city" class="mb-1 block text-sm font-medium text-gray-700">Kota</label>
                        <input id="patient-city" name="city" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="city"></p>
                    </div>

                    <div>
                        <label for="patient-province" class="mb-1 block text-sm font-medium text-gray-700">Provinsi</label>
                        <input id="patient-province" name="province" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="province"></p>
                    </div>

                    <div>
                        <label for="patient-postal-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Pos</label>
                        <input id="patient-postal-code" name="postal_code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="postal_code"></p>
                    </div>
                </div>

                <div>
                    <label for="patient-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                    <textarea id="patient-address" name="address" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="patient-emergency-contact-name" class="mb-1 block text-sm font-medium text-gray-700">Kontak Darurat</label>
                        <input id="patient-emergency-contact-name" name="emergency_contact_name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="emergency_contact_name"></p>
                    </div>

                    <div>
                        <label for="patient-emergency-contact-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon Kontak Darurat</label>
                        <input id="patient-emergency-contact-phone" name="emergency_contact_phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="emergency_contact_phone"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="patient-allergy-notes" class="mb-1 block text-sm font-medium text-gray-700">Alergi</label>
                        <textarea id="patient-allergy-notes" name="allergy_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="allergy_notes"></p>
                    </div>

                    <div>
                        <label for="patient-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                        <textarea id="patient-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                    </div>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-patient-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-visit-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Catat Kunjungan</h3>
                <button type="button" data-visit-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('patients.visits.store')); ?>" data-visit-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="visit-number" class="mb-1 block text-sm font-medium text-gray-700">No. Kunjungan</label>
                        <input id="visit-number" name="visit_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="visit_number"></p>
                    </div>

                    <div>
                        <label for="visit-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal Kunjungan</label>
                        <input id="visit-date" name="visit_date" type="datetime-local" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="visit_date"></p>
                    </div>

                    <div>
                        <label for="visit-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="visit-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $visitStatuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>

                    <div>
                        <label for="visit-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="visit-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="visit-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="visit-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?> - <?php echo e($patient->phone ?: '-'); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>

                    <div>
                        <label for="visit-doctor-id" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                        <select id="visit-doctor-id" name="doctor_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa dokter</option>
                            <?php $__currentLoopData = $doctors; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doctor): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($doctor->id); ?>"><?php echo e($doctor->code); ?> - <?php echo e($doctor->name); ?> (<?php echo e($doctor->specialization); ?>)</option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="doctor_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="visit-complaint" class="mb-1 block text-sm font-medium text-gray-700">Keluhan</label>
                        <textarea id="visit-complaint" name="complaint" rows="4" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="complaint"></p>
                    </div>

                    <div>
                        <label for="visit-diagnosis" class="mb-1 block text-sm font-medium text-gray-700">Diagnosis</label>
                        <textarea id="visit-diagnosis" name="diagnosis" rows="4" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="diagnosis"></p>
                    </div>

                    <div>
                        <label for="visit-treatment-notes" class="mb-1 block text-sm font-medium text-gray-700">Tindakan</label>
                        <textarea id="visit-treatment-notes" name="treatment_notes" rows="4" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="treatment_notes"></p>
                    </div>
                </div>

                <div>
                    <label for="visit-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="visit-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-visit-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan Kunjungan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div data-patient-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Pasien</h3>
                <button type="button" data-patient-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. RM</p><p class="mt-1 font-semibold text-gray-900" data-patient-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Nama</p><p class="mt-1 font-semibold text-gray-900" data-patient-detail-name>-</p></div>
                    <div><p class="text-sm text-gray-500">Gender</p><p class="mt-1 font-semibold text-gray-900" data-patient-detail-gender>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-patient-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Tanggal Lahir</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-birth>-</p></div>
                    <div><p class="text-sm text-gray-500">Usia</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-age>-</p></div>
                    <div><p class="text-sm text-gray-500">NIK</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-identity>-</p></div>
                    <div><p class="text-sm text-gray-500">Kunjungan</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-visits>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Telepon</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-phone>-</p></div>
                    <div><p class="text-sm text-gray-500">Email</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-email>-</p></div>
                    <div><p class="text-sm text-gray-500">Kota</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-city>-</p></div>
                    <div><p class="text-sm text-gray-500">Provinsi</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-province>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Alamat</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-address>-</p></div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div><p class="text-sm text-gray-500">Kontak Darurat</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-emergency>-</p></div>
                    <div><p class="text-sm text-gray-500">Alergi</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-allergy>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-patient-detail-notes>-</p></div>
            </div>
        </div>
    </div>

    <div data-visit-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Kunjungan</h3>
                <button type="button" data-visit-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. Kunjungan</p><p class="mt-1 font-semibold text-gray-900" data-visit-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal</p><p class="mt-1 font-semibold text-gray-900" data-visit-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Pasien</p><p class="mt-1 font-semibold text-gray-900" data-visit-detail-patient>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-visit-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-3">
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-branch>-</p></div>
                    <div><p class="text-sm text-gray-500">Dokter</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-doctor>-</p></div>
                    <div><p class="text-sm text-gray-500">Dibuat Oleh</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-creator>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Keluhan</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-complaint>-</p></div>
                <div><p class="text-sm text-gray-500">Diagnosis</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-diagnosis>-</p></div>
                <div><p class="text-sm text-gray-500">Tindakan</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-treatment>-</p></div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-visit-detail-notes>-</p></div>
            </div>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/patient.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/patients/index.blade.php ENDPATH**/ ?>