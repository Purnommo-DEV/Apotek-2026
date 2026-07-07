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

    const config = window.OpeningStockModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-opening-stock-modal]');
    const $form = $('[data-opening-stock-form]');
    let table = null;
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

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]').first();

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
        });
    }

    function setLoading(isLoading) {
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

    function badge(value) {
        return '<span class="inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">' + (value || '-') + '</span>';
    }

    function initTable() {
        table = $('#opening-stocks-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#opening-stock-branch-filter').val();
                    params.medicine_id = $('#opening-stock-medicine-filter').val();
                    params.source = $('#opening-stock-source-filter').val();
                },
            },
            order: [],
            columns: [
                { data: 'opening_date_label', name: 'opening_date' },
                { data: 'opening_number', name: 'opening_number' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'warehouse_name', name: 'warehouse.name', orderable: false },
                { data: 'medicine_barcode', name: 'medicine.barcode', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'expired_at_label', name: 'expired_at' },
                { data: 'quantity_label', name: 'base_quantity', searchable: false },
                { data: 'unit_symbol', name: 'medicine.unit.symbol', orderable: false, searchable: false },
                { data: 'acquisition_cost_label', name: 'acquisition_cost', searchable: false },
                { data: 'inventory_value_label', name: 'inventory_value', searchable: false },
                { data: 'source_label', name: 'source', render: function (value) { return badge(value); } },
                { data: 'created_by_name', name: 'creator.name', orderable: false },
            ],
            language: {
                emptyTable: 'Belum ada opening stock.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: {
                    first: 'Pertama',
                    last: 'Terakhir',
                    next: 'Berikutnya',
                    previous: 'Sebelumnya',
                },
            },
        });
    }

    function filterWarehouses() {
        const branchId = String($form.find('[name="branch_id"]').val() || '');
        const $warehouse = $form.find('[name="warehouse_id"]');

        $warehouse.find('option').each(function () {
            const optionBranch = String($(this).data('branch-id') || '');
            const visible = !optionBranch || !branchId || optionBranch === branchId;
            $(this).prop('hidden', !visible);
        });

        const selected = $warehouse.find('option:selected');
        if (selected.prop('hidden')) {
            $warehouse.val('');
        }
    }

    function syncDefaultUnit() {
        const unitId = $form.find('[name="medicine_id"] option:selected').data('unit-id') || '';
        if (!$form.find('[name="unit_id"]').val()) {
            $form.find('[name="unit_id"]').val(unitId || '');
        }

        syncInventoryPolicyFields();
    }

    function selectedProductFlag(key, fallback) {
        const value = $form.find('[name="medicine_id"] option:selected').data(key);

        return value === undefined ? fallback : Number(value) === 1;
    }

    function syncInventoryPolicyFields() {
        const usesBatch = selectedProductFlag('uses-batch', true);
        const usesExpiry = selectedProductFlag('uses-expiry', true);

        $form.find('[data-inventory-batch-field]').toggleClass('hidden', !usesBatch)
            .find('input, select, textarea').prop('disabled', !usesBatch);
        $form.find('[data-inventory-expiry-field]').toggleClass('hidden', !usesExpiry)
            .find('input, select, textarea').prop('disabled', !usesExpiry);

        if (!usesBatch) {
            $form.find('[name="batch_number"]').val('');
        }

        if (!usesExpiry) {
            $form.find('[name="expired_at"]').val('');
        }
    }

    function openModal() {
        clearErrors();
        $form[0].reset();
        $form.find('[name="opening_date"]').val(config.today);
        $form.find('[name="acquisition_cost"]').val(0);

        if (window.App?.numeric) {
            window.App.numeric.init($form[0]);
            window.App.numeric.set($form.find('[name="quantity"]'), '');
            window.App.numeric.set($form.find('[name="acquisition_cost"]'), 0);
        }

        filterWarehouses();
        syncInventoryPolicyFields();
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        setLoading(true);

        $.ajax({
            url: config.storeUrl,
            method: 'POST',
            data: window.App?.numeric ? window.App.numeric.formData($form[0]) : new FormData($form[0]),
            processData: false,
            contentType: false,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors(response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading(false);
            },
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initTable();

        $('#opening-stock-branch-filter, #opening-stock-medicine-filter, #opening-stock-source-filter').on('change input', reloadWithDelay);
        $('[data-opening-stock-create]').on('click', openModal);
        $('[data-opening-stock-close]').on('click', closeModal);
        $form.on('change', '[name="branch_id"]', filterWarehouses);
        $form.on('change', '[name="medicine_id"]', syncDefaultUnit);
        $form.on('submit', submitForm);
    });
});
