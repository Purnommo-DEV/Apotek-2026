<?php $__env->startSection('breadcrumb', 'Dokumen / Template Dokumen'); ?>
<?php $__env->startSection('page-title', 'Pengelolaan Template Dokumen'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.DocumentTemplateModule = {
            datatableUrl: <?php echo json_encode(route('document-templates.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('document-templates.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('document-templates'), 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-emerald-100 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Document Template Management</h2>
                <p class="mt-1 text-sm text-slate-500">Upload template Excel resmi, versi, status aktif, mapping, dan history dokumen.</p>
            </div>
            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\DocumentTemplate::class)): ?>
                <button type="button" data-document-template-open class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Upload Template</button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-slate-200 bg-white p-4 shadow-sm">
            <div class="mb-4 grid gap-3 md:grid-cols-4">
                <div>
                    <label for="document-template-type-filter" class="mb-1 block text-sm font-medium text-slate-700">Document Type</label>
                    <select id="document-template-type-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($type->id); ?>"><?php echo e($type->name); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="document-template-category-filter" class="mb-1 block text-sm font-medium text-slate-700">Kategori</label>
                    <select id="document-template-category-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </select>
                </div>
                <div>
                    <label for="document-template-active-filter" class="mb-1 block text-sm font-medium text-slate-700">Status</label>
                    <select id="document-template-active-filter" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <option value="">Semua</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                    </select>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table id="document-templates-table" class="w-full min-w-[1280px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-slate-200 text-xs uppercase text-slate-500">
                            <th class="px-3 py-3">Template</th>
                            <th class="px-3 py-3">Document Type</th>
                            <th class="px-3 py-3">Kategori</th>
                            <th class="px-3 py-3">Key</th>
                            <th class="px-3 py-3">Versi</th>
                            <th class="px-3 py-3">Default</th>
                            <th class="px-3 py-3">Status</th>
                            <th class="px-3 py-3">File</th>
                            <th class="px-3 py-3">Uploaded</th>
                            <th class="px-3 py-3">Storage</th>
                            <th class="px-3 py-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </section>

    <div data-document-template-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-slate-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-slate-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <div>
                    <h3 class="text-base font-semibold text-slate-900" data-document-template-title>Upload Document Template</h3>
                    <p class="mt-1 text-xs text-slate-500">File sumber tetap Microsoft Excel. Layout tidak di-hardcode di aplikasi.</p>
                </div>
                <button type="button" data-document-template-close class="rounded px-2 py-1 text-sm text-slate-500 hover:bg-slate-100">Tutup</button>
            </div>
            <form data-document-template-form class="space-y-4 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Document Type</label>
                        <select name="document_type_id" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Pilih document type</option>
                            <?php $__currentLoopData = $documentTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->id); ?>" data-key="<?php echo e($type->code); ?>"><?php echo e($type->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="document_type_id"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Nama Template</label>
                        <input name="name" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="name"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Template Key</label>
                        <input name="template_key" type="text" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="template_key"></p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Kategori</label>
                        <select name="category" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                            <option value="">Pilih kategori</option>
                            <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($key); ?>"><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-slate-700">Paper Size</label>
                        <input name="paper_size" type="text" placeholder="A4 / Letter / Custom" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                    </div>
                    <div data-document-template-file-row>
                        <label class="mb-1 block text-sm font-medium text-slate-700">File Excel</label>
                        <input name="file" type="file" accept=".xls,.xlsx" class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
                        <p class="mt-1 hidden text-sm text-rose-600" data-error-for="file"></p>
                    </div>
                </div>
                <div class="grid gap-4 md:grid-cols-2">
                    <label class="flex items-center gap-2 rounded border border-emerald-100 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                        <input name="is_active" type="checkbox" value="1" class="rounded border-emerald-300" checked>
                        Aktifkan sebagai template berjalan
                    </label>
                    <label class="flex items-center gap-2 rounded border border-blue-100 bg-blue-50 px-3 py-2 text-sm text-blue-900">
                        <input name="is_default" type="checkbox" value="1" class="rounded border-blue-300" checked>
                        Jadikan default untuk document type
                    </label>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Mapping JSON</label>
                    <textarea name="mapping" rows="5" placeholder='{"invoice_number":"B12","date":"B13","items_start_row":20}' class="w-full rounded border border-slate-300 px-3 py-2 font-mono text-sm"></textarea>
                    <p class="mt-1 hidden text-sm text-rose-600" data-error-for="mapping"></p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                    <textarea name="notes" rows="3" class="w-full rounded border border-slate-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <button type="button" data-document-template-close class="rounded border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan</button>
                </div>
            </form>
        </div>
    </div>
<?php $__env->stopSection(); ?>

<?php $__env->startPush('scripts'); ?>
    <script src="<?php echo e(asset('js/modules/document-template.js')); ?>"></script>
<?php $__env->stopPush(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/document-templates/index.blade.php ENDPATH**/ ?>