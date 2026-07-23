<?php $__env->startSection('breadcrumb', 'Klinik / Resep'); ?>
<?php $__env->startSection('page-title', 'Resep'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.PrescriptionModule = {
            datatableUrl: <?php echo json_encode(route('prescriptions.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('prescriptions.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('prescriptions'), 15, 512) ?>,
            today: <?php echo json_encode(now()->toDateString(), 15, 512) ?>,
            stockMinusPolicy: <?php echo json_encode($stockMinusPolicy, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Resep</h2>
                <p class="mt-1 text-sm text-gray-500">Input resep, dosis, aturan pakai, lama pemakaian, dan verifikasi apoteker.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Prescription::class)): ?>
                <button type="button" data-prescription-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Buat Resep
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="prescription-branch-filter" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                    <select id="prescription-branch-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="prescription-patient-filter" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                    <select id="prescription-patient-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>

                <div>
                    <label for="prescription-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                    <select id="prescription-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="prescriptions-table" class="w-full min-w-[1380px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                            <th class="px-3 py-3">No. Resep</th>
                            <th class="px-3 py-3">Tanggal</th>
                            <th class="px-3 py-3">Cabang</th>
                            <th class="px-3 py-3">No. RM</th>
                            <th class="px-3 py-3">Pasien</th>
                            <th class="px-3 py-3">Pemeriksaan</th>
                            <th class="px-3 py-3">Dokter</th>
                            <th class="px-3 py-3">Apoteker</th>
                            <th class="px-3 py-3">Item</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">Verifikasi</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-prescription-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-prescription-modal-title>Buat Resep</h3>
                <button type="button" data-prescription-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('prescriptions.store')); ?>" data-prescription-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-prescription-method>

                <div class="grid gap-4 md:grid-cols-4">
                    <div>
                        <label for="prescription-number" class="mb-1 block text-sm font-medium text-gray-700">No. Resep</label>
                        <input id="prescription-number" name="prescription_number" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="prescription_number"></p>
                    </div>

                    <div>
                        <label for="prescription-date" class="mb-1 block text-sm font-medium text-gray-700">Tanggal</label>
                        <input id="prescription-date" name="prescription_date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="prescription_date"></p>
                    </div>

                    <div>
                        <label for="prescription-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="prescription-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <?php if(in_array($status->value, ['draft', 'pending_verification'], true)): ?>
                                    <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                                <?php endif; ?>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>

                    <div>
                        <label for="prescription-branch-id" class="mb-1 block text-sm font-medium text-gray-700">Cabang</label>
                        <select id="prescription-branch-id" name="branch_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih cabang</option>
                            <?php $__currentLoopData = $branches; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $branch): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($branch->id); ?>"><?php echo e($branch->code); ?> - <?php echo e($branch->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="branch_id"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-5">
                    <div>
                        <label for="prescription-patient-id" class="mb-1 block text-sm font-medium text-gray-700">Pasien</label>
                        <select id="prescription-patient-id" name="patient_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih pasien</option>
                            <?php $__currentLoopData = $patients; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $patient): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($patient->id); ?>"><?php echo e($patient->patient_number); ?> - <?php echo e($patient->name); ?> - <?php echo e($patient->phone ?: '-'); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_id"></p>
                    </div>

                    <div>
                        <label for="prescription-examination-id" class="mb-1 block text-sm font-medium text-gray-700">Pemeriksaan</label>
                        <select id="prescription-examination-id" name="medical_examination_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa pemeriksaan</option>
                            <?php $__currentLoopData = $examinations; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $examination): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($examination->id); ?>" data-patient="<?php echo e($examination->patient_id); ?>" data-branch="<?php echo e($examination->branch_id); ?>" data-visit="<?php echo e($examination->patient_visit_id); ?>" data-doctor="<?php echo e($examination->doctor_id); ?>" data-plan="<?php echo e($examination->plan_medication); ?>">
                                    <?php echo e($examination->examination_number); ?> - <?php echo e($examination->patient?->name); ?> - <?php echo e(datetime_id($examination->examination_date)); ?>

                                </option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medical_examination_id"></p>
                    </div>

                    <div>
                        <label for="prescription-visit-id" class="mb-1 block text-sm font-medium text-gray-700">Kunjungan</label>
                        <select id="prescription-visit-id" name="patient_visit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Tanpa kunjungan</option>
                            <?php $__currentLoopData = $visits; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $visit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($visit->id); ?>" data-patient="<?php echo e($visit->patient_id); ?>" data-branch="<?php echo e($visit->branch_id); ?>"><?php echo e($visit->visit_number); ?> - <?php echo e($visit->patient?->name); ?> - <?php echo e(datetime_id($visit->visit_date)); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="patient_visit_id"></p>
                    </div>

                    <div>
                        <label for="prescription-doctor-id" class="mb-1 block text-sm font-medium text-gray-700">Dokter</label>
                        <select id="prescription-doctor-id" name="doctor_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih dokter</option>
                            <?php $__currentLoopData = $doctors; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $doctor): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($doctor->id); ?>"><?php echo e($doctor->code); ?> - <?php echo e($doctor->name); ?> - <?php echo e($doctor->specialization ?: '-'); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="doctor_id"></p>
                    </div>

                    <div>
                        <label for="prescription-pharmacist-id" class="mb-1 block text-sm font-medium text-gray-700">Apoteker</label>
                        <select id="prescription-pharmacist-id" name="pharmacist_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih apoteker</option>
                            <?php $__currentLoopData = $pharmacists; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pharmacist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($pharmacist->id); ?>"><?php echo e($pharmacist->code); ?> - <?php echo e($pharmacist->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="pharmacist_id"></p>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Item Resep</p>
                        <button type="button" data-prescription-add-item class="rounded border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700 hover:bg-blue-50">
                            Tambah Item
                        </button>
                    </div>
                    <p class="mb-2 hidden text-sm text-red-600" data-error-for="items"></p>
                    <div data-prescription-items class="space-y-3"></div>
                </div>

                <div>
                    <label for="prescription-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="prescription-notes" name="notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-prescription-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                        Batal
                    </button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">
                        Simpan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <template data-prescription-item-template>
        <div data-prescription-item-row class="rounded border border-gray-200 bg-gray-50 p-3">
            <div class="grid gap-3 md:grid-cols-6">
                <div class="md:col-span-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Produk</label>
                    <select name="items[__INDEX__][medicine_id]" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Pilih produk</option>
                        <?php $__currentLoopData = $medicines; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $medicine): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option
                                value="<?php echo e($medicine['id']); ?>"
                                data-stock="<?php echo e($medicine['stock_total']); ?>"
                                data-stock-label="<?php echo e($medicine['stock_label']); ?>"
                                data-batch="<?php echo e($medicine['batch_number'] ?: '-'); ?>"
                                data-expired="<?php echo e($medicine['expired_at_label']); ?>"
                                data-unit="<?php echo e($medicine['unit_symbol'] ?: '-'); ?>"
                                data-allow-fraction="<?php echo e($medicine['allow_fraction_sale'] ? '1' : '0'); ?>"
                            ><?php echo e($medicine['barcode'] ?: '-'); ?> - <?php echo e($medicine['name']); ?> - Stok <?php echo e($medicine['stock_label']); ?> <?php echo e($medicine['unit_symbol']); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.medicine_id"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Qty</label>
                    <input name="items[__INDEX__][quantity]" type="number" min="0.01" step="0.01" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.quantity"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Dosis</label>
                    <input name="items[__INDEX__][dose]" type="text" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.dose"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Aturan Pakai</label>
                    <input name="items[__INDEX__][usage_rule]" type="text" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.usage_rule"></p>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600">Lama</label>
                    <input name="items[__INDEX__][duration]" type="text" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="items.__INDEX__.duration"></p>
                </div>
            </div>
            <div data-prescription-stock-info class="mt-3 hidden rounded border border-blue-100 bg-blue-50 p-3 text-xs text-blue-900">
                <div class="grid gap-2 md:grid-cols-5">
                    <div><span class="font-semibold">Stok</span><br><span data-prescription-stock>-</span></div>
                    <div><span class="font-semibold">Batch Aktif</span><br><span data-prescription-batch>-</span></div>
                    <div><span class="font-semibold">Expired Terdekat</span><br><span data-prescription-expired>-</span></div>
                    <div><span class="font-semibold">Satuan</span><br><span data-prescription-unit>-</span></div>
                    <div><span class="font-semibold">Qty Maksimal</span><br><span data-prescription-max>-</span></div>
                </div>
                <p class="mt-2 font-semibold" data-prescription-stock-policy>Policy stok belum dihitung.</p>
            </div>
            <div class="mt-3 grid gap-3 md:grid-cols-[1fr_auto]">
                <textarea name="items[__INDEX__][notes]" rows="1" placeholder="Catatan item" class="w-full rounded border border-gray-300 px-2 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                <button type="button" data-prescription-remove-item class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                    Hapus
                </button>
            </div>
        </div>
    </template>

    <div data-prescription-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Detail Resep</h3>
                <button type="button" data-prescription-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <div class="space-y-5 p-5">
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">No. Resep</p><p class="mt-1 font-semibold text-gray-900" data-prescription-detail-number>-</p></div>
                    <div><p class="text-sm text-gray-500">Tanggal</p><p class="mt-1 font-semibold text-gray-900" data-prescription-detail-date>-</p></div>
                    <div><p class="text-sm text-gray-500">Cabang</p><p class="mt-1 font-semibold text-gray-900" data-prescription-detail-branch>-</p></div>
                    <div><p class="text-sm text-gray-500">Status</p><p class="mt-1 font-semibold text-gray-900" data-prescription-detail-status>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-5">
                    <div><p class="text-sm text-gray-500">Pasien</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-patient>-</p></div>
                    <div><p class="text-sm text-gray-500">Pemeriksaan</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-examination>-</p></div>
                    <div><p class="text-sm text-gray-500">Kunjungan</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-visit>-</p></div>
                    <div><p class="text-sm text-gray-500">Dokter</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-doctor>-</p></div>
                    <div><p class="text-sm text-gray-500">Apoteker</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-pharmacist>-</p></div>
                </div>
                <div class="grid gap-4 md:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Dibuat Oleh</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-creator>-</p></div>
                    <div><p class="text-sm text-gray-500">Diverifikasi Oleh</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-verifier>-</p></div>
                    <div><p class="text-sm text-gray-500">Waktu Verifikasi</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-verified>-</p></div>
                    <div><p class="text-sm text-gray-500">Catatan Verifikasi</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-verification-notes>-</p></div>
                </div>
                <div><p class="text-sm text-gray-500">Catatan</p><p class="mt-1 text-sm text-gray-800" data-prescription-detail-notes>-</p></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[860px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Obat</th>
                                <th class="px-3 py-3">Qty</th>
                                <th class="px-3 py-3">Dosis</th>
                                <th class="px-3 py-3">Aturan Pakai</th>
                                <th class="px-3 py-3">Lama</th>
                                <th class="px-3 py-3">Catatan</th>
                            </tr>
                        </thead>
                        <tbody data-prescription-detail-items></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div data-prescription-verify-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="w-full max-w-xl rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900">Verifikasi Resep</h3>
                <button type="button" data-prescription-verify-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>
            <form method="POST" data-prescription-verify-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <p class="text-sm text-gray-600" data-prescription-verify-summary>-</p>
                <div>
                    <label for="prescription-verify-pharmacist-id" class="mb-1 block text-sm font-medium text-gray-700">Apoteker</label>
                    <select id="prescription-verify-pharmacist-id" name="pharmacist_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <option value="">Gunakan apoteker resep</option>
                        <?php $__currentLoopData = $pharmacists; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $pharmacist): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($pharmacist->id); ?>"><?php echo e($pharmacist->code); ?> - <?php echo e($pharmacist->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="pharmacist_id"></p>
                </div>
                <div>
                    <label for="prescription-verification-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Verifikasi</label>
                    <textarea id="prescription-verification-notes" name="verification_notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="verification_notes"></p>
                </div>
                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-prescription-verify-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Memproses..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Verifikasi</button>
                </div>
            </form>
        </div>
    </div>

    <script src="<?php echo e(asset('js/modules/prescription.js')); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/prescriptions/index.blade.php ENDPATH**/ ?>