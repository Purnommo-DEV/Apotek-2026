<?php $__env->startSection('breadcrumb', 'Master / Produk'); ?>
<?php $__env->startSection('page-title', 'Produk'); ?>

<?php $__env->startSection('content'); ?>
    <script>
        window.MedicineModule = {
            datatableUrl: <?php echo json_encode(route('products.datatable'), 15, 512) ?>,
            storeUrl: <?php echo json_encode(route('products.store'), 15, 512) ?>,
            baseUrl: <?php echo json_encode(url('products'), 15, 512) ?>,
            pricingSimulationUrl: <?php echo json_encode(route('products.pricing-simulation'), 15, 512) ?>,
            purchaseHistoryUrl: <?php echo json_encode(route('products.purchase-history', ['medicine' => '__ID__']), 512) ?>,
            supportBaseUrl: <?php echo json_encode(url('product-supports'), 15, 512) ?>,
            supportOptionsUrl: <?php echo json_encode(url('product-supports/__TYPE__/options'), 15, 512) ?>,
            supportDefinitions: <?php echo json_encode(collect($supportDefinitions)->map(fn ($definition) => ['label' => $definition['label']]), 15, 512) ?>,
            pricingConfig: <?php echo json_encode($pricingConfig, 15, 512) ?>,
        };
    </script>

    <section class="space-y-4">
        <div class="flex flex-col gap-3 rounded border border-gray-200 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Master Produk</h2>
                <p class="mt-1 text-sm text-gray-500">Kelola produk farmasi, alat kesehatan, BMHP, vitamin, herbal, kosmetik, barcode, unit, harga, dan master pendukung.</p>
            </div>

            <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Medicine::class)): ?>
                <button type="button" data-medicine-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    Tambah Produk
                </button>
            <?php endif; ?>
        </div>

        <div class="rounded border border-gray-200 bg-white shadow-sm">
            <div class="border-b border-gray-200 px-4 py-3">
                <div class="flex gap-2 overflow-x-auto">
                    <button type="button" data-medicine-tab="medicines" class="whitespace-nowrap rounded bg-blue-50 px-3 py-2 text-sm font-medium text-blue-700">
                        Produk
                    </button>
                    <button type="button" data-medicine-tab="supports" class="whitespace-nowrap rounded px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        Master Pendukung
                    </button>
                </div>
            </div>

            <div data-medicine-panel="medicines" class="p-4">
                <div class="mb-4 grid gap-3 md:grid-cols-4">
                    <div>
                        <label for="medicine-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="medicine-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="medicine-category-filter" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                        <select id="medicine-category-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($category->id); ?>"><?php echo e($category->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>

                    <div>
                        <label for="medicine-group-filter" class="mb-1 block text-sm font-medium text-gray-700">Golongan</label>
                        <select id="medicine-group-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Semua</option>
                            <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($group->id); ?>"><?php echo e($group->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table id="medicines-table" class="w-full min-w-[1380px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Barcode</th>
                                <th class="px-3 py-3">Jenis</th>
                                <th class="px-3 py-3">Klasifikasi</th>
                                <th class="px-3 py-3">Nama Produk</th>
                                <th class="px-3 py-3">Generik</th>
                                <th class="px-3 py-3">Brand</th>
                                <th class="px-3 py-3">Kategori</th>
                                <th class="px-3 py-3">Golongan</th>
                                <th class="px-3 py-3">Bentuk</th>
                                <th class="px-3 py-3">Satuan</th>
                                <th class="px-3 py-3">Produsen</th>
                                <th class="px-3 py-3">Harga Pokok Acuan</th>
                                <th class="px-3 py-3">Harga Jual</th>
                                <th class="px-3 py-3">Min. Stok</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>

            <div data-medicine-panel="supports" class="hidden p-4">
                <div class="mb-4 flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                    <div class="grid gap-3 md:grid-cols-[260px_180px]">
                        <div>
                            <label for="medicine-support-type" class="mb-1 block text-sm font-medium text-gray-700">Master Pendukung</label>
                            <select id="medicine-support-type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-type>
                                <?php $__currentLoopData = $supportDefinitions; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type => $definition): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($type); ?>"><?php echo e($definition['label']); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>

                        <div>
                            <label for="medicine-support-status-filter" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                            <select id="medicine-support-status-filter" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                <option value="">Semua</option>
                                <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                        </div>
                    </div>

                    <?php if (app(\Illuminate\Contracts\Auth\Access\Gate::class)->check('create', App\Models\Medicine::class)): ?>
                        <button type="button" data-support-create class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                            Tambah Master
                        </button>
                    <?php endif; ?>
                </div>

                <div class="overflow-x-auto">
                    <table id="medicine-supports-table" class="w-full min-w-[920px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500">
                                <th class="px-3 py-3">Kode</th>
                                <th class="px-3 py-3">Nama</th>
                                <th class="px-3 py-3">Info</th>
                                <th class="px-3 py-3">Status</th>
                                <th class="px-3 py-3">Diperbarui</th>
                                <th class="px-3 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div data-medicine-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-6xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <div class="flex items-center gap-3">
                    <span class="ui-form-section-icon ui-form-section-icon-blue"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'package','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'package','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-blue-600">Master Data</p>
                        <h3 class="text-base font-semibold text-gray-900" data-medicine-modal-title>Tambah Produk</h3>
                    </div>
                </div>
                <button type="button" data-medicine-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" action="<?php echo e(route('products.store')); ?>" data-medicine-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-medicine-method>
                <input type="hidden" name="margin_mode" value="auto" data-medicine-margin-mode>

                <section class="ui-form-section" data-form-section="general">
                    <div class="ui-form-section-header">
                        <span class="ui-form-section-icon ui-form-section-icon-blue"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'database','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'database','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="ui-form-section-title">Informasi Produk</h4>
                            <p class="ui-form-section-description">Identitas utama yang digunakan pada pencarian, barcode, transaksi, dan pelaporan.</p>
                        </div>
                    </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medicine-code" class="mb-1 block text-sm font-medium text-gray-700">Kode Produk</label>
                        <input id="medicine-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Otomatis jika kosong">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>
                    <div>
                        <label for="medicine-barcode" class="mb-1 block text-sm font-medium text-gray-700">Barcode Internal</label>
                        <input id="medicine-barcode" name="barcode" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Barcode internal toko">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="barcode"></p>
                    </div>

                    <div>
                        <label for="medicine-manufacturer-barcode" class="mb-1 block text-sm font-medium text-gray-700">Barcode Pabrik</label>
                        <input id="medicine-manufacturer-barcode" name="manufacturer_barcode" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Barcode dari kemasan/pabrik">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="manufacturer_barcode"></p>
                    </div>
                    <div class="md:col-span-2">
                        <label for="medicine-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Produk</label>
                        <input id="medicine-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Contoh: Paracetamol 500 mg Strip">
                        <p class="mt-1 text-xs text-gray-500">Gunakan nama yang mudah dicari kasir, termasuk kekuatan/dosis bila relevan.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>
                    <div data-medicine-only-field>
                        <label for="medicine-generic-name" class="mb-1 block text-sm font-medium text-gray-700">Nama Generik</label>
                        <input id="medicine-generic-name" name="generic_name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Nama zat aktif/generik">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="generic_name"></p>
                    </div>
                    <div>
                        <label for="medicine-brand" class="mb-1 block text-sm font-medium text-gray-700">Brand</label>
                        <input id="medicine-brand" name="brand" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Brand dagang">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="brand"></p>
                    </div>
                    <div>
                        <label for="medicine-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="medicine-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="ui-form-section-icon ui-form-section-icon-amber"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'filter','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'filter','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Klasifikasi</h4>
                            <p class="mt-1 text-xs text-gray-500">Kelompokkan produk agar pencarian, kebijakan obat, dan laporan tetap konsisten.</p>
                        </div>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medicine-product-type" class="mb-1 block text-sm font-medium text-gray-700">Jenis Produk</label>
                        <select id="medicine-product-type" name="product_type" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $productTypes; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $type): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($type->value); ?>"><?php echo e($type->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="product_type"></p>
                    </div>
                    <div>
                        <label for="medicine-category" class="mb-1 block text-sm font-medium text-gray-700">Kategori</label>
                        <select id="medicine-category" name="medicine_category_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih kategori</option>
                            <?php $__currentLoopData = $categories; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $category): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($category->id); ?>"><?php echo e($category->code); ?> - <?php echo e($category->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_category_id"></p>
                    </div>
                    <div>
                        <label for="medicine-sub-category" class="mb-1 block text-sm font-medium text-gray-700">Sub Kategori</label>
                        <input id="medicine-sub-category" name="sub_category" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Contoh: analgesik, antiseptik">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="sub_category"></p>
                    </div>
                    <div data-medicine-only-field>
                        <label for="medicine-group" class="mb-1 block text-sm font-medium text-gray-700">Golongan Obat</label>
                        <select id="medicine-group" name="medicine_group_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih golongan</option>
                            <?php $__currentLoopData = $groups; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $group): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($group->id); ?>"><?php echo e($group->code); ?> - <?php echo e($group->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_group_id"></p>
                    </div>
                    <div>
                        <label for="medicine-classification" class="mb-1 block text-sm font-medium text-gray-700">Klasifikasi</label>
                        <select id="medicine-classification" name="classification" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $classifications; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $value => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($value); ?>"><?php echo e($label); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="classification"></p>
                    </div>
                    <div data-medicine-only-field>
                        <label for="medicine-dosage-form" class="mb-1 block text-sm font-medium text-gray-700">Bentuk Sediaan</label>
                        <select id="medicine-dosage-form" name="dosage_form_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih bentuk</option>
                            <?php $__currentLoopData = $dosageForms; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $dosageForm): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($dosageForm->id); ?>"><?php echo e($dosageForm->code); ?> - <?php echo e($dosageForm->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="dosage_form_id"></p>
                    </div>
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-5">
                    <div class="mb-4 flex items-center gap-3">
                        <span class="ui-form-section-icon ui-form-section-icon-blue"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'boxes','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'boxes','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="text-sm font-semibold text-gray-900">Satuan</h4>
                            <p class="mt-1 text-xs text-gray-500">Tentukan satuan dasar, pembelian, dan penjualan tanpa mengubah penyimpanan stok dasar.</p>
                        </div>
                    </div>
                    <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medicine-unit" class="mb-1 block text-sm font-medium text-gray-700">Unit Dasar</label>
                        <select id="medicine-unit" name="medicine_unit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Pilih unit dasar</option>
                            <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $unit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($unit->id); ?>"><?php echo e($unit->code); ?> - <?php echo e($unit->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_unit_id"></p>
                    </div>

                    <div>
                        <label for="medicine-purchase-unit" class="mb-1 block text-sm font-medium text-gray-700">Unit Pembelian</label>
                        <select id="medicine-purchase-unit" name="purchase_unit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Ikuti unit dasar</option>
                            <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $unit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($unit->id); ?>"><?php echo e($unit->code); ?> - <?php echo e($unit->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_unit_id"></p>
                    </div>

                    <div>
                        <label for="medicine-selling-unit" class="mb-1 block text-sm font-medium text-gray-700">Unit Penjualan</label>
                        <select id="medicine-selling-unit" name="selling_unit_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <option value="">Ikuti unit dasar</option>
                            <?php $__currentLoopData = $units; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $unit): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($unit->id); ?>"><?php echo e($unit->code); ?> - <?php echo e($unit->name); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="selling_unit_id"></p>
                    </div>
                    </div>
                </div>

                <div class="rounded border border-emerald-200 bg-emerald-50/60 p-4 shadow-sm">
                    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h4 class="text-sm font-semibold text-emerald-950">Konversi Satuan</h4>
                            <p class="mt-1 text-xs text-emerald-800">Stok tetap disimpan dalam unit dasar. Masukkan jumlah unit dasar di dalam satu kemasan.</p>
                        </div>
                        <div class="flex items-center gap-2 text-xs font-semibold text-emerald-900" aria-label="Contoh konversi satuan">
                            <span class="rounded border border-emerald-200 bg-white px-2 py-1">1 Strip</span>
                            <?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'arrow-right','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'arrow-right','class' => 'size-4 text-emerald-600']); ?>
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
                            <span class="rounded border border-emerald-200 bg-white px-2 py-1">10 Tablet</span>
                        </div>
                    </div>

                    <div class="grid gap-4 md:grid-cols-2">
                        <div class="rounded border border-emerald-100 bg-white p-3">
                            <input type="hidden" name="unit_conversions[0][unit_id]" data-conversion-unit="purchase">
                            <input type="hidden" name="unit_conversions[0][status]" value="active">

                            <label for="medicine-purchase-conversion" class="mb-1 block text-sm font-medium text-gray-700">
                                1 <span data-conversion-label="purchase">unit pembelian</span> =
                            </label>
                            <div class="flex items-center gap-2">
                                <input id="medicine-purchase-conversion" name="unit_conversions[0][conversion_factor]" type="number" min="0.000001" step="0.000001" value="1" data-numeric-decimals="6" data-conversion-factor="purchase" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <span class="shrink-0 text-sm font-medium text-gray-600" data-conversion-base-label>unit dasar</span>
                            </div>
                        </div>

                        <div class="rounded border border-emerald-100 bg-white p-3">
                            <input type="hidden" name="unit_conversions[1][unit_id]" data-conversion-unit="selling">
                            <input type="hidden" name="unit_conversions[1][status]" value="active">

                            <label for="medicine-selling-conversion" class="mb-1 block text-sm font-medium text-gray-700">
                                1 <span data-conversion-label="selling">unit penjualan</span> =
                            </label>
                            <div class="flex items-center gap-2">
                                <input id="medicine-selling-conversion" name="unit_conversions[1][conversion_factor]" type="number" min="0.000001" step="0.000001" value="1" data-numeric-decimals="6" data-conversion-factor="selling" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100">
                                <span class="shrink-0 text-sm font-medium text-gray-600" data-conversion-base-label>unit dasar</span>
                            </div>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-emerald-800">Unit penjualan menjadi satuan utama yang tampil di POS. Gunakan faktor 1 bila satuannya sama dengan unit dasar.</p>
                    <p class="mt-2 hidden text-sm text-red-600" data-error-for="unit_conversions"></p>
                </div>

                <div data-product-type-help class="hidden rounded border border-sky-100 bg-sky-50 px-4 py-3 text-sm text-sky-800">
                    Field khusus obat disembunyikan untuk jenis produk ini. Gunakan Brand, Produsen, Sub Kategori, Batch/Expired, Unit, Pricing, dan Notes sesuai kebutuhan produk.
                </div>

                </section>

                <section class="ui-form-section" data-form-section="inventory">
                    <div class="ui-form-section-header">
                        <span class="ui-form-section-icon ui-form-section-icon-amber"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'boxes','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'boxes','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="ui-form-section-title">Inventory &amp; Policy</h4>
                            <p class="ui-form-section-description">Lokasi penyimpanan, batas stok, batch, expired, dan resep.</p>
                        </div>
                    </div>

                <div class="rounded border border-slate-200 bg-slate-50 p-4">
                    <div class="mb-3">
                        <h4 class="text-sm font-semibold text-gray-900">Lokasi, Stok, dan Policy Produk</h4>
                        <p class="mt-1 text-xs text-gray-500">Policy ini dipakai POS, stok, retur, FEFO, dan validasi resep.</p>
                    </div>

                    <div class="grid gap-4 md:grid-cols-5">
                        <div>
                            <label for="medicine-manufacturer" class="mb-1 block text-sm font-medium text-gray-700">Produsen</label>
                            <select id="medicine-manufacturer" name="medicine_manufacturer_id" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                                <option value="">Tidak ada</option>
                                <?php $__currentLoopData = $manufacturers; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $manufacturer): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                    <option value="<?php echo e($manufacturer->id); ?>"><?php echo e($manufacturer->code); ?> - <?php echo e($manufacturer->name); ?></option>
                                <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                            </select>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="medicine_manufacturer_id"></p>
                        </div>

                        <div>
                            <label for="medicine-rack" class="mb-1 block text-sm font-medium text-gray-700">Rak</label>
                            <input id="medicine-rack" name="rack" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Contoh: A-01">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="rack"></p>
                        </div>

                        <div>
                            <label for="medicine-minimum-stock" class="mb-1 block text-sm font-medium text-gray-700">Stok Minimum</label>
                            <input id="medicine-minimum-stock" name="minimum_stock" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 text-xs text-gray-500">Batas alert stok menipis.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="minimum_stock"></p>
                        </div>

                        <div>
                            <label for="medicine-maximum-stock" class="mb-1 block text-sm font-medium text-gray-700">Stok Maksimum</label>
                            <input id="medicine-maximum-stock" name="maximum_stock" type="number" min="0" value="0" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <p class="mt-1 text-xs text-gray-500">Opsional untuk rekomendasi pembelian.</p>
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="maximum_stock"></p>
                        </div>

                        <div class="flex items-end">
                            <label class="flex w-full items-center gap-2 rounded border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700">
                                <input type="hidden" name="allow_fraction_sale" value="0">
                                <input type="checkbox" name="allow_fraction_sale" value="1" class="size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500" checked>
                                Boleh jual pecahan
                            </label>
                        </div>
                    </div>

                    <div class="mt-4 grid gap-3 md:grid-cols-3">
                        <label class="flex items-start gap-2 rounded border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700">
                            <input type="hidden" name="uses_batch" value="0">
                            <input type="checkbox" name="uses_batch" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" checked>
                            <span><strong class="block text-gray-900">Gunakan Batch</strong><span class="text-xs text-gray-500">Stok dan retur menampilkan nomor batch.</span></span>
                        </label>
                        <label class="flex items-start gap-2 rounded border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700">
                            <input type="hidden" name="uses_expiry" value="0">
                            <input type="checkbox" name="uses_expiry" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-amber-600 focus:ring-amber-500" checked>
                            <span><strong class="block text-gray-900">Gunakan Expired</strong><span class="text-xs text-gray-500">FEFO memakai tanggal expired saat stok keluar.</span></span>
                        </label>
                        <label class="flex items-start gap-2 rounded border border-gray-200 bg-white px-3 py-2 text-sm text-gray-700" data-medicine-only-field>
                            <input type="hidden" name="requires_prescription" value="0">
                            <input type="checkbox" name="requires_prescription" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-rose-600 focus:ring-rose-500">
                            <span>
                                <strong class="flex items-center gap-1 text-gray-900">
                                    Wajib Resep
                                    <span title="Jika aktif, transaksi POS tanpa resep akan mengikuti Prescription Policy di System Setting: Reject menolak transaksi, Warning memberi peringatan, Approval membuat request approval." class="inline-flex size-4 items-center justify-center rounded-full bg-rose-50 text-[10px] font-bold text-rose-700">i</span>
                                </strong>
                                <span class="text-xs text-gray-500">Aktifkan untuk antibiotik, OOT, prekursor, psikotropika, narkotika, atau produk lain yang wajib resep. Policy di System Setting menentukan apakah POS menolak, memberi warning, atau meminta approval.</span>
                            </span>
                        </label>
                    </div>
                </div>

                </section>

                <section class="ui-form-section" data-form-section="pricing">
                    <div class="ui-form-section-header">
                        <span class="ui-form-section-icon ui-form-section-icon-emerald"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'badge-percent','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'badge-percent','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="ui-form-section-title">Pricing</h4>
                            <p class="ui-form-section-description">HPP acuan, harga jual, pajak, margin, dan simulasi harga.</p>
                        </div>
                    </div>

                <div class="grid gap-4 md:grid-cols-5">
                    <div>
                        <label for="medicine-cost-reference" class="mb-1 block text-sm font-medium text-gray-700">Harga Pokok Acuan</label>
                        <input id="medicine-cost-reference" name="cost_reference_value" type="number" min="0" step="0.01" value="0" readonly data-numeric-input class="w-full rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-semibold text-emerald-900 outline-none focus:border-emerald-300 focus:ring-2 focus:ring-emerald-100">
                        <p class="mt-1 text-xs text-gray-500" data-medicine-cost-reference-help>Diambil dari pembelian, stok awal, atau referensi manual.</p>
                    </div>

                    <div>
                        <label for="medicine-purchase-price" class="mb-1 block text-sm font-medium text-gray-700">Harga Beli Terakhir</label>
                        <input id="medicine-purchase-price" name="purchase_price" type="number" min="0" step="0.01" value="0" readonly data-numeric-input class="w-full rounded border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700 outline-none focus:border-slate-300 focus:ring-2 focus:ring-slate-100">
                        <p class="mt-1 text-xs text-gray-500">Read-only. Nilai ini otomatis berubah saat pembelian diterima.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="purchase_price"></p>
                    </div>

                    <div>
                        <label for="medicine-selling-price" class="mb-1 block text-sm font-medium text-gray-700">Harga Jual</label>
                        <input id="medicine-selling-price" name="selling_price" type="number" min="0" step="0.01" value="0" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="selling_price"></p>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label for="medicine-margin" class="block text-sm font-medium text-gray-700">Margin (%)</label>
                            <span data-medicine-margin-mode-label class="inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-emerald-700">Auto</span>
                        </div>
                        <input id="medicine-margin" name="margin_percent" type="number" min="0" step="0.01" value="0" data-numeric-input data-numeric-decimals="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <button type="button" data-medicine-margin-auto-button class="mt-2 rounded border border-emerald-200 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Ikuti Setting</button>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="margin_percent"></p>
                    </div>

                    <div>
                        <label for="medicine-tax-class" class="mb-1 block text-sm font-medium text-gray-700">Kelas Pajak</label>
                        <select id="medicine-tax-class" name="tax_class" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $taxClasses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $taxClass): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($taxClass->value); ?>"><?php echo e($taxClass->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Menentukan apakah produk termasuk objek pajak. Besaran tarif mengikuti Tax Engine dan System Setting.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="tax_class"></p>
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label for="medicine-manual-cost-reference" class="mb-1 block text-sm font-medium text-gray-700">Referensi HPP Manual</label>
                        <input id="medicine-manual-cost-reference" name="manual_cost_reference" type="number" min="0" step="0.01" data-numeric-input class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Opsional">
                        <p class="mt-1 text-xs text-gray-500">Dipakai hanya jika belum ada purchase history dan belum ada stok awal bernilai.</p>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="manual_cost_reference"></p>
                    </div>

                    <div>
                        <label for="medicine-manual-cost-reference-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan Referensi Manual</label>
                        <textarea id="medicine-manual-cost-reference-notes" name="manual_cost_reference_notes" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Contoh: harga acuan sebelum transaksi pembelian pertama"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="manual_cost_reference_notes"></p>
                    </div>
                </div>

                <div class="rounded border border-emerald-100 bg-white">
                    <div class="border-b border-emerald-100 bg-emerald-50 px-4 py-3">
                        <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 class="text-sm font-semibold text-emerald-950">Simulasi Harga</h4>
                                <p class="text-xs text-emerald-700">Cost Reference -> Tax Engine -> Margin -> Rounding Policy -> Harga Jual Default.</p>
                            </div>
                            <span data-medicine-pricing-policy class="inline-flex w-fit rounded border border-emerald-200 bg-white px-2 py-1 text-xs font-semibold text-emerald-700">-</span>
                        </div>
                    </div>
                    <div class="grid gap-3 p-4 md:grid-cols-4">
                        <?php $__currentLoopData = [
                            'cost-reference' => 'Harga Pokok',
                            'tax' => 'Nilai Pajak',
                            'margin' => 'Nilai Margin',
                            'raw-price' => 'Harga Jual',
                            'rounded-price' => 'Rounded',
                            'rounding' => 'Rounding',
                            'tax-percent' => 'PPN',
                            'margin-percent' => 'Margin',
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="rounded border border-slate-200 bg-slate-50 p-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500"><?php echo e($label); ?></p>
                                <p class="mt-1 text-sm font-bold text-slate-900" data-medicine-pricing-<?php echo e($key); ?>>-</p>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>

                </section>

                <section class="ui-form-section" data-form-section="other">
                    <div class="ui-form-section-header">
                        <span class="ui-form-section-icon ui-form-section-icon-slate"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                        <div>
                            <h4 class="ui-form-section-title">Other</h4>
                            <p class="ui-form-section-description">Catatan internal untuk operasional dan tim farmasi.</p>
                        </div>
                    </div>

                <div>
                    <label for="medicine-notes" class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
                    <textarea id="medicine-notes" name="notes" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" placeholder="Catatan internal produk, instruksi stok, atau perhatian khusus"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="notes"></p>
                </div>

                </section>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-medicine-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-support-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h3 class="text-base font-semibold text-gray-900" data-support-modal-title>Tambah Master</h3>
                <button type="button" data-support-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <form method="POST" data-support-form class="space-y-5 p-5">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="_method" value="POST" data-support-method>

                <div class="grid gap-4 md:grid-cols-3">
                    <div>
                        <label for="support-code" class="mb-1 block text-sm font-medium text-gray-700">Kode</label>
                        <input id="support-code" name="code" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="code"></p>
                    </div>

                    <div>
                        <label for="support-name" class="mb-1 block text-sm font-medium text-gray-700">Nama</label>
                        <input id="support-name" name="name" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="name"></p>
                    </div>

                    <div>
                        <label for="support-status" class="mb-1 block text-sm font-medium text-gray-700">Status</label>
                        <select id="support-status" name="status" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                            <?php $__currentLoopData = $statuses; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $status): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <option value="<?php echo e($status->value); ?>"><?php echo e($status->label()); ?></option>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </select>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="status"></p>
                    </div>
                </div>

                <div data-support-extra="groups" class="hidden">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="hidden" name="requires_prescription" value="0" data-support-extra-input="groups">
                        <input type="checkbox" name="requires_prescription" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500" data-support-extra-input="groups">
                        Wajib resep
                    </label>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="requires_prescription"></p>
                </div>

                <div data-support-extra="units" class="hidden">
                    <label for="support-symbol" class="mb-1 block text-sm font-medium text-gray-700">Simbol Satuan</label>
                    <input id="support-symbol" name="symbol" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="units">
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="symbol"></p>
                </div>

                <div data-support-extra="manufacturers" class="hidden">
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label for="support-phone" class="mb-1 block text-sm font-medium text-gray-700">Telepon</label>
                            <input id="support-phone" name="phone" type="text" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="phone"></p>
                        </div>
                        <div>
                            <label for="support-email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                            <input id="support-email" name="email" type="email" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers">
                            <p class="mt-1 hidden text-sm text-red-600" data-error-for="email"></p>
                        </div>
                    </div>
                    <div class="mt-4">
                        <label for="support-address" class="mb-1 block text-sm font-medium text-gray-700">Alamat</label>
                        <textarea id="support-address" name="address" rows="2" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" data-support-extra-input="manufacturers"></textarea>
                        <p class="mt-1 hidden text-sm text-red-600" data-error-for="address"></p>
                    </div>
                </div>

                <div>
                    <label for="support-description" class="mb-1 block text-sm font-medium text-gray-700">Deskripsi</label>
                    <textarea id="support-description" name="description" rows="3" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></textarea>
                    <p class="mt-1 hidden text-sm text-red-600" data-error-for="description"></p>
                </div>

                <div class="flex justify-end gap-2 border-t border-gray-200 pt-4">
                    <button type="button" data-support-close class="rounded border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Batal</button>
                    <button type="submit" data-loading-text="Menyimpan..." class="rounded bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-70">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    <div data-medicine-detail-modal class="fixed inset-0 z-40 hidden items-center justify-center bg-gray-900/50 px-4 py-6">
        <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded border border-gray-200 bg-white shadow-xl">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <div class="flex items-center gap-3">
                    <span class="ui-form-section-icon ui-form-section-icon-blue"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'package','class' => 'size-4']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'package','class' => 'size-4']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?></span>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-blue-600">Product Overview</p>
                        <h3 class="text-base font-semibold text-gray-900">Detail Produk</h3>
                    </div>
                </div>
                <button type="button" data-medicine-detail-close class="rounded px-2 py-1 text-sm text-gray-500 hover:bg-gray-100">Tutup</button>
            </div>

            <div class="space-y-4 p-5">
                <div class="ui-detail-hero">
                    <div class="min-w-0">
                        <p class="text-xs font-bold uppercase tracking-[0.14em] text-blue-700">Produk</p>
                        <p class="mt-1 truncate text-xl font-extrabold text-slate-950" data-medicine-detail-name>-</p>
                        <p class="mt-1 text-sm font-medium text-slate-500"><span data-medicine-detail-code>-</span><span class="px-2 text-slate-300">|</span><span data-medicine-detail-product-type>-</span></p>
                    </div>
                    <div class="shrink-0 text-left sm:text-right">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</p>
                        <p class="ui-status-badge ui-status-badge-blue mt-2" data-medicine-detail-status>-</p>
                    </div>
                </div>

                <section class="ui-detail-section">
                    <div class="ui-detail-section-header"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'database','class' => 'size-4 text-blue-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'database','class' => 'size-4 text-blue-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><div><h4>Identitas &amp; Klasifikasi</h4><p>Informasi pencarian dan klasifikasi produk.</p></div></div>
                    <div class="ui-detail-grid">
                        <?php $__currentLoopData = [
                            'barcode' => 'Barcode',
                            'manufacturer-barcode' => 'Barcode Pabrik',
                            'generic-name' => 'Generik',
                            'brand' => 'Brand',
                            'sub-category' => 'Sub Kategori',
                            'category' => 'Kategori',
                            'group' => 'Golongan',
                            'dosage-form' => 'Bentuk',
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="ui-detail-field"><p><?php echo e($label); ?></p><strong data-medicine-detail-<?php echo e($key); ?>>-</strong></div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </section>

                <section class="ui-detail-section">
                    <div class="ui-detail-section-header"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'boxes','class' => 'size-4 text-amber-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'boxes','class' => 'size-4 text-amber-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><div><h4>Unit &amp; Policy</h4><p>Unit transaksi dan aturan operasional produk.</p></div></div>
                    <div class="ui-detail-grid">
                        <?php $__currentLoopData = [
                            'unit' => 'Unit Dasar',
                            'purchase-unit' => 'Unit Pembelian',
                            'selling-unit' => 'Unit Penjualan',
                            'fraction' => 'Jual Pecahan',
                            'uses-batch' => 'Gunakan Batch',
                            'uses-expiry' => 'Gunakan Expired',
                            'requires-prescription' => 'Wajib Resep',
                            'manufacturer' => 'Produsen',
                            'rack' => 'Rak',
                            'minimum-stock' => 'Stok Minimum',
                            'maximum-stock' => 'Stok Maksimum',
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="ui-detail-field"><p><?php echo e($label); ?></p><strong data-medicine-detail-<?php echo e($key); ?>>-</strong></div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </section>

                <section class="ui-detail-section">
                    <div class="ui-detail-section-header"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'badge-percent','class' => 'size-4 text-emerald-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'badge-percent','class' => 'size-4 text-emerald-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><div><h4>Pricing</h4><p>Harga pokok, harga jual, margin, dan kelas pajak.</p></div></div>
                    <div class="ui-detail-grid">
                        <?php $__currentLoopData = [
                            'cost-reference' => 'Harga Pokok Acuan',
                            'cost-reference-source' => 'Sumber HPA',
                            'purchase-price' => 'Harga Beli Terakhir',
                            'selling-price' => 'Harga Jual',
                            'margin' => 'Margin',
                            'tax' => 'Kelas Pajak',
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div class="ui-detail-field"><p><?php echo e($label); ?></p><strong data-medicine-detail-<?php echo e($key); ?>>-</strong></div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </section>

                <section class="ui-detail-section">
                    <div class="ui-detail-section-header"><?php if (isset($component)) { $__componentOriginal56804098dcf376a0e2227cb77b6cd00a = $component; } ?>
<?php if (isset($attributes)) { $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a = $attributes; } ?>
<?php $component = Illuminate\View\AnonymousComponent::resolve(['view' => 'components.ui.icon','data' => ['name' => 'file-text','class' => 'size-4 text-slate-600']] + (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag ? $attributes->all() : [])); ?>
<?php $component->withName('ui.icon'); ?>
<?php if ($component->shouldRender()): ?>
<?php $__env->startComponent($component->resolveView(), $component->data()); ?>
<?php if (isset($attributes) && $attributes instanceof Illuminate\View\ComponentAttributeBag): ?>
<?php $attributes = $attributes->except(\Illuminate\View\AnonymousComponent::ignoredParameterNames()); ?>
<?php endif; ?>
<?php $component->withAttributes(['name' => 'file-text','class' => 'size-4 text-slate-600']); ?>
<?php echo $__env->renderComponent(); ?>
<?php endif; ?>
<?php if (isset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $attributes = $__attributesOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__attributesOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?>
<?php if (isset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a)): ?>
<?php $component = $__componentOriginal56804098dcf376a0e2227cb77b6cd00a; ?>
<?php unset($__componentOriginal56804098dcf376a0e2227cb77b6cd00a); ?>
<?php endif; ?><div><h4>Catatan</h4><p>Informasi tambahan untuk operasional.</p></div></div>
                    <p class="ui-detail-notes" data-medicine-detail-notes>-</p>
                </section>
            </div>

            <div class="border-t border-gray-200 p-5" data-medicine-cost-reference-section>
                <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h4 class="text-sm font-semibold text-gray-900">Harga Pokok Acuan</h4>
                        <p class="mt-1 text-xs text-gray-500">Sumber prioritas: purchase history, stok awal, referensi manual, lalu kosong jika belum tersedia.</p>
                    </div>
                    <button type="button" data-medicine-cost-reference-detail-button class="rounded border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">
                        Lihat Detail
                    </button>
                </div>

                <div class="grid gap-3 md:grid-cols-4">
                    <div class="rounded border border-emerald-100 bg-emerald-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Nilai</p>
                        <p class="mt-1 text-base font-bold text-emerald-950" data-medicine-cost-reference-value>-</p>
                    </div>
                    <div class="rounded border border-blue-100 bg-blue-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Sumber</p>
                        <p class="mt-1 font-semibold text-blue-950" data-medicine-cost-reference-source>-</p>
                    </div>
                    <div class="rounded border border-sky-100 bg-sky-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Tanggal</p>
                        <p class="mt-1 font-semibold text-sky-950" data-medicine-cost-reference-date>-</p>
                    </div>
                    <div class="rounded border border-amber-100 bg-amber-50 p-3">
                        <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Referensi</p>
                        <p class="mt-1 font-semibold text-amber-950" data-medicine-cost-reference-reference>-</p>
                    </div>
                </div>

                <div data-medicine-cost-reference-detail class="mt-4 hidden rounded border border-gray-200 bg-white p-4">
                    <div class="mb-3 flex items-center justify-between">
                        <p class="text-sm font-semibold text-gray-900">Detail Cost Reference</p>
                        <span data-medicine-cost-reference-badge class="rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-600">Belum Ada</span>
                    </div>
                    <div class="grid gap-3 text-sm md:grid-cols-4">
                        <?php $__currentLoopData = [
                            'supplier' => 'Supplier',
                            'invoice' => 'Nomor Dokumen',
                            'qty' => 'Qty',
                            'batch' => 'Batch',
                            'expired' => 'Expired Date',
                            'discount' => 'Diskon',
                            'tax' => 'Pajak',
                            'total' => 'Total',
                            'notes' => 'Catatan',
                        ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                            <div>
                                <p class="text-xs text-gray-500"><?php echo e($label); ?></p>
                                <p class="mt-1 font-semibold text-gray-900" data-medicine-cost-detail-<?php echo e($key); ?>>-</p>
                            </div>
                        <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                    </div>
                </div>
            </div>

            <div class="border-t border-gray-200 p-5">
                <div class="mb-4 flex flex-col gap-1">
                    <h4 class="text-sm font-semibold text-gray-900">Pricing Timeline</h4>
                    <p class="text-xs text-gray-500">Riwayat sumber HPP acuan. Timeline bersifat read-only.</p>
                </div>
                <div data-medicine-pricing-timeline-empty class="hidden rounded border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                    Belum ada sumber cost reference untuk produk ini.
                </div>
                <div data-medicine-pricing-timeline class="space-y-3"></div>
            </div>

            <div class="border-t border-gray-200 p-5" data-medicine-purchase-trace>
                <div class="mb-4 flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                    <div>
                        <h4 class="text-sm font-semibold text-gray-900">Transparansi Harga Beli Terakhir</h4>
                        <p class="mt-1 text-xs text-gray-500">Harga beli terakhir diambil dari transaksi pembelian yang sudah diterima, bukan dari input manual master produk.</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" data-medicine-last-purchase-detail-button class="rounded border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50" title="Lihat transaksi pembelian asal harga beli terakhir">
                            Lihat Detail
                        </button>
                        <button type="button" data-medicine-purchase-history-button class="rounded border border-blue-200 px-3 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50" title="Lihat seluruh histori pembelian produk ini">
                            Lihat Riwayat Pembelian
                        </button>
                    </div>
                </div>

                <div data-medicine-purchase-empty class="hidden rounded border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                    Belum ada transaksi pembelian diterima untuk produk ini.
                </div>

                <div data-medicine-purchase-loading class="rounded border border-blue-100 bg-blue-50 p-4 text-sm text-blue-700">
                    Memuat histori pembelian...
                </div>

                <div data-medicine-purchase-content class="hidden space-y-4">
                    <div class="grid gap-3 md:grid-cols-5">
                        <div class="rounded border border-emerald-100 bg-emerald-50 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Last Purchase Price</p>
                            <p class="mt-1 text-base font-bold text-emerald-950" data-medicine-last-purchase-price>-</p>
                        </div>
                        <div class="rounded border border-blue-100 bg-blue-50 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Tanggal</p>
                            <p class="mt-1 font-semibold text-blue-950" data-medicine-last-purchase-date>-</p>
                        </div>
                        <div class="rounded border border-sky-100 bg-sky-50 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Supplier</p>
                            <p class="mt-1 font-semibold text-sky-950" data-medicine-last-purchase-supplier>-</p>
                        </div>
                        <div class="rounded border border-amber-100 bg-amber-50 p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-amber-700">Nomor Faktur</p>
                            <p class="mt-1 font-semibold text-amber-950" data-medicine-last-purchase-invoice>-</p>
                        </div>
                        <div class="rounded border border-slate-200 bg-white p-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Qty</p>
                            <p class="mt-1 font-semibold text-slate-900" data-medicine-last-purchase-qty>-</p>
                        </div>
                    </div>

                    <div data-medicine-last-purchase-detail class="hidden rounded border border-gray-200 bg-white p-4">
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-semibold text-gray-900">Detail Transaksi Terakhir</p>
                            <span class="rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">Received</span>
                        </div>
                        <div class="grid gap-3 text-sm md:grid-cols-4">
                            <?php $__currentLoopData = [
                                'invoice' => 'Nomor Faktur',
                                'supplier' => 'Supplier',
                                'date' => 'Tanggal Pembelian',
                                'qty' => 'Qty',
                                'price' => 'Harga',
                                'discount' => 'Diskon',
                                'tax' => 'Pajak',
                                'batch' => 'Batch',
                                'expired' => 'Expired Date',
                                'total' => 'Grand Total',
                            ]; $__env->addLoop($__currentLoopData); foreach($__currentLoopData as $key => $label): $__env->incrementLoopIndices(); $loop = $__env->getLastLoop(); ?>
                                <div>
                                    <p class="text-xs text-gray-500"><?php echo e($label); ?></p>
                                    <p class="mt-1 font-semibold text-gray-900" data-medicine-last-detail-<?php echo e($key); ?>>-</p>
                                </div>
                            <?php endforeach; $__env->popLoop(); $loop = $__env->getLastLoop(); ?>
                        </div>
                    </div>

                    <div data-medicine-purchase-history class="hidden rounded border border-gray-200 bg-white p-4">
                        <div class="mb-3 flex items-center justify-between">
                            <p class="text-sm font-semibold text-gray-900">Riwayat Pembelian Produk</p>
                            <span class="rounded border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700" data-medicine-purchase-history-count>0 transaksi</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full min-w-[980px] text-left text-xs">
                                <thead>
                                    <tr class="border-b border-gray-200 text-gray-500">
                                        <th class="px-2 py-2">Tanggal</th>
                                        <th class="px-2 py-2">Supplier</th>
                                        <th class="px-2 py-2">Nomor Faktur</th>
                                        <th class="px-2 py-2">Qty</th>
                                        <th class="px-2 py-2">Harga</th>
                                        <th class="px-2 py-2">Diskon</th>
                                        <th class="px-2 py-2">Pajak</th>
                                        <th class="px-2 py-2">Batch</th>
                                        <th class="px-2 py-2">Expired</th>
                                    </tr>
                                </thead>
                                <tbody data-medicine-purchase-history-body></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php ($medicineScript = 'js/modules/medicine.js'); ?>
    <script src="<?php echo e(asset($medicineScript)); ?>?v=<?php echo e(filemtime(public_path($medicineScript))); ?>"></script>
<?php $__env->stopSection(); ?>

<?php echo $__env->make('layouts.app', array_diff_key(get_defined_vars(), ['__data' => 1, '__path' => 1]))->render(); ?><?php /**PATH D:\Pur\Product\Apotek-2026\resources\views/master/medicines/index.blade.php ENDPATH**/ ?>