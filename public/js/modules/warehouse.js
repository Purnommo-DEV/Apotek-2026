(function (factory) {
    function boot() {
        if (typeof window.jQuery !== 'function') {
            return;
        }

        factory(window.jQuery);
    }

    if (typeof window.jQuery === 'function') {
        boot();
        return;
    }

    window.addEventListener('app:ready', boot, { once: true });
})(function ($) {
    'use strict';

    const config = window.WarehouseModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $warehouseModal = $('[data-warehouse-modal]');
    const $mappingModal = $('[data-mapping-modal]');
    const $warehouseForm = $('[data-warehouse-form]');
    const $mappingForm = $('[data-mapping-form]');
    const $warehouseMethod = $('[data-warehouse-method]');
    const $mappingMethod = $('[data-mapping-method]');
    let warehouseTable = null;
    let mappingTable = null;
    let filterTimer = null;

    function notifySuccess(message) {
        if (message && window.toastr) {
            window.toastr.success(message);
        }
    }

    function notifyError(message) {
        if (window.toastr) {
            window.toastr.error(message || 'Terjadi kesalahan. Silakan coba lagi.');
            return;
        }
        alert(message || 'Terjadi kesalahan. Silakan coba lagi.');
    }

    function warehouseUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function mappingUrl(id) {
        return config.mappingBaseUrl + '/' + id;
    }

    function badge(value) {
        const classes = value === 'Aktif' || value === 'Default' || value === 'Primary'
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();
            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($form, isLoading) {
        const $button = $form.find('[type="submit"]');
        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function renderActions(prefix, row) {
        const buttons = [];
        if (row.can_edit) {
            buttons.push('<button type="button" data-' + prefix + '-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-' + prefix + '-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTables() {
        warehouseTable = $('#warehouses-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.type = $('#warehouse-type-filter').val();
                    params.branch_id = $('#warehouse-branch-filter').val();
                    params.status = $('#warehouse-status-filter').val();
                },
            },
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'type_label', name: 'type', orderable: false, searchable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'default_label', name: 'is_default', searchable: false, render: badge },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'mappings_count', name: 'mappings_count', searchable: false },
                { data: 'stocks_count', name: 'stocks_count', searchable: false },
                { data: 'phone', name: 'phone', defaultContent: '-' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions('warehouse', row); } },
            ],
            language: {
                emptyTable: 'Belum ada gudang.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });

        mappingTable = $('#warehouse-mappings-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.mappingDatatableUrl,
                data: function (params) {
                    params.branch_id = $('#mapping-branch-filter').val();
                },
            },
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'warehouse_code', name: 'warehouse.code', orderable: false },
                { data: 'warehouse_name', name: 'warehouse.name', orderable: false },
                { data: 'warehouse_type', name: 'warehouse.type', orderable: false, searchable: false },
                { data: 'primary_label', name: 'is_primary', searchable: false, render: badge },
                { data: 'notes', name: 'notes', defaultContent: '-' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions('mapping', row); } },
            ],
            language: {
                emptyTable: 'Belum ada mapping gudang.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });
    }

    function resetWarehouseForm() {
        clearErrors($warehouseForm);
        $warehouseForm[0].reset();
        $warehouseForm.attr('action', config.storeUrl);
        $warehouseMethod.val('POST');
        $warehouseForm.find('[name="type"]').val('branch');
        $warehouseForm.find('[name="status"]').val('active');
    }

    function resetMappingForm() {
        clearErrors($mappingForm);
        $mappingForm[0].reset();
        $mappingForm.attr('action', config.mappingStoreUrl);
        $mappingMethod.val('POST');
    }

    function fillForm($form, data) {
        Object.keys(data || {}).forEach(function (key) {
            const $field = $form.find('[name="' + key + '"]');
            if (!$field.length) {
                return;
            }
            if ($field.attr('type') === 'checkbox') {
                $field.prop('checked', Boolean(data[key]));
                return;
            }
            $field.val(data[key] || '');
        });
    }

    function load(url, callback) {
        $.ajax({
            url: url,
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function submitForm(event) {
        event.preventDefault();
        const $form = $(this);
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                $warehouseModal.addClass('hidden').removeClass('flex');
                $mappingModal.addClass('hidden').removeClass('flex');
                warehouseTable.ajax.reload(null, false);
                mappingTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($form, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($form, false); },
        });
    }

    function confirmDelete(url, title) {
        window.Swal.fire({
            title: title,
            text: 'Data akan dipindahkan ke arsip atau dihapus dari mapping.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Hapus',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: url,
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    warehouseTable.ajax.reload(null, false);
                    mappingTable.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function switchTab(tab) {
        $('[data-warehouse-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-warehouse-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-warehouse-panel]').addClass('hidden');
        $('[data-warehouse-panel="' + tab + '"]').removeClass('hidden');
        if (tab === 'warehouses' && warehouseTable) {
            warehouseTable.columns.adjust();
        }
        if (tab === 'mappings' && mappingTable) {
            mappingTable.columns.adjust();
        }
    }

    function reloadWithDelay(table) {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTables();

        $('[data-warehouse-tab]').on('click', function () { switchTab($(this).data('warehouse-tab')); });
        $('#warehouse-type-filter, #warehouse-branch-filter, #warehouse-status-filter').on('change input', function () { reloadWithDelay(warehouseTable); });
        $('#mapping-branch-filter').on('change input', function () { reloadWithDelay(mappingTable); });
        $('[data-warehouse-create]').on('click', function () {
            resetWarehouseForm();
            $('[data-warehouse-modal-title]').text('Tambah Gudang');
            $warehouseModal.removeClass('hidden').addClass('flex');
        });
        $('[data-mapping-create]').on('click', function () {
            resetMappingForm();
            $('[data-mapping-modal-title]').text('Tambah Mapping Gudang');
            $mappingModal.removeClass('hidden').addClass('flex');
        });
        $('[data-warehouse-close]').on('click', function () { $warehouseModal.addClass('hidden').removeClass('flex'); });
        $('[data-mapping-close]').on('click', function () { $mappingModal.addClass('hidden').removeClass('flex'); });
        $warehouseForm.on('submit', submitForm);
        $mappingForm.on('submit', submitForm);

        $('#warehouses-table').on('click', '[data-warehouse-edit]', function () {
            const id = $(this).data('warehouse-edit');
            load(warehouseUrl(id), function (warehouse) {
                resetWarehouseForm();
                $warehouseForm.attr('action', warehouseUrl(id));
                $warehouseMethod.val('PUT');
                fillForm($warehouseForm, warehouse);
                $('[data-warehouse-modal-title]').text('Edit Gudang');
                $warehouseModal.removeClass('hidden').addClass('flex');
            });
        });
        $('#warehouses-table').on('click', '[data-warehouse-delete]', function () {
            confirmDelete(warehouseUrl($(this).data('warehouse-delete')), 'Hapus gudang?');
        });
        $('#warehouse-mappings-table').on('click', '[data-mapping-edit]', function () {
            const id = $(this).data('mapping-edit');
            load(mappingUrl(id), function (mapping) {
                resetMappingForm();
                $mappingForm.attr('action', mappingUrl(id));
                $mappingMethod.val('PUT');
                fillForm($mappingForm, mapping);
                $('[data-mapping-modal-title]').text('Edit Mapping Gudang');
                $mappingModal.removeClass('hidden').addClass('flex');
            });
        });
        $('#warehouse-mappings-table').on('click', '[data-mapping-delete]', function () {
            confirmDelete(mappingUrl($(this).data('mapping-delete')), 'Hapus mapping gudang?');
        });
    });
});
