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

    const config = window.StockModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $adjustmentModal = $('[data-stock-adjustment-modal]');
    const $opnameModal = $('[data-stock-opname-modal]');
    const $detailModal = $('[data-stock-detail-modal]');
    const $adjustmentForm = $('[data-stock-adjustment-form]');
    const $opnameForm = $('[data-stock-opname-form]');

    let stockTable = null;
    let movementTable = null;
    let filterTimer = null;

    function newCommandKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }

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

    function stockUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]').first();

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

    function numericValue($input) {
        if (window.App?.numeric) {
            return window.App.numeric.number($input);
        }

        return Number(String($input.val() || '').replace(/\./g, '').replace(',', '.')) || 0;
    }

    function formatNumberValue(value) {
        return window.App?.formatNumber ? window.App.formatNumber(Number(value || 0), 2) : String(value || 0);
    }

    function badge(value, palette) {
        const classes = {
            green: 'bg-green-50 text-green-700 border-green-200',
            yellow: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            red: 'bg-red-50 text-red-700 border-red-200',
            gray: 'bg-gray-50 text-gray-700 border-gray-200',
            blue: 'bg-blue-50 text-blue-700 border-blue-200',
        }[palette] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderStockStatus(value) {
        if (value === 'Aman') {
            return badge(value, 'green');
        }

        if (value === 'Menipis') {
            return badge(value, 'yellow');
        }

        return badge(value, 'red');
    }

    function renderExpiryStatus(value) {
        if (value === 'Aktif') {
            return badge(value, 'green');
        }

        if (value === 'Mendekati Expired') {
            return badge(value, 'yellow');
        }

        if (value === 'Expired') {
            return badge(value, 'red');
        }

        return badge(value || '-', 'gray');
    }

    function renderMovementType(value) {
        const palette = value === 'Penyesuaian Keluar' || value === 'Penjualan' || value === 'Transfer Keluar'
            ? 'red'
            : value === 'Stok Opname'
                ? 'blue'
                : 'green';

        return badge(value, palette);
    }

    function renderAvailability(_data, _type, row) {
        const palette = {
            sellable: 'green',
            quarantine: 'yellow',
            expired: 'red',
            empty: 'gray',
        }[row.availability_status] || 'gray';

        return badge(row.availability_status_label || '-', palette);
    }

    function renderChange(_data, _type, row) {
        const value = String(row.quantity_change || '0');
        const classes = value.charAt(0) === '-'
            ? 'text-red-700'
            : value !== '0,00'
                ? 'text-green-700'
                : 'text-gray-700';

        return '<span class="font-semibold ' + classes + '">' + row.quantity_change_label + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-stock-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_opname) {
            buttons.push('<button type="button" data-stock-opname="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Opname</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage(emptyTable) {
        return {
            emptyTable: emptyTable,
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
        };
    }

    function initStockTable() {
        stockTable = $('#stocks-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#stock-branch-filter').val();
                    params.medicine_id = $('#stock-medicine-filter').val();
                    params.expiry_status = $('#stock-expiry-filter').val();
                    params.strategy = $('#stock-strategy-filter').val();
                },
            },
            order: [],
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'warehouse_name', name: 'warehouse.name', orderable: false },
                { data: 'medicine_barcode', name: 'medicine.barcode', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'expired_at_label', name: 'expired_at' },
                { data: 'received_at_label', name: 'received_at' },
                { data: 'quantity_label', name: 'quantity', searchable: false },
                { data: 'minimum_stock_label', name: 'medicine.minimum_stock', orderable: false, searchable: false },
                { data: 'unit_symbol', name: 'medicine.unit.symbol', orderable: false, searchable: false },
                { data: 'stock_status_label', name: 'quantity', orderable: false, searchable: false, render: renderStockStatus },
                { data: 'expiry_status_label', name: 'expired_at', orderable: false, searchable: false, render: renderExpiryStatus },
                { data: 'availability_status_label', orderable: false, searchable: false, render: renderAvailability },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage('Belum ada saldo stok.'),
        });
    }

    function initMovementTable() {
        movementTable = $('#stock-movements-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.movementDatatableUrl,
                data: function (params) {
                    params.branch_id = $('#movement-branch-filter').val();
                    params.medicine_id = $('#movement-medicine-filter').val();
                    params.movement_type = $('#movement-type-filter').val();
                },
            },
            order: [],
            columns: [
                { data: 'movement_at_label', name: 'movement_at' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'warehouse_name', name: 'warehouse.name', orderable: false },
                { data: 'medicine_barcode', name: 'medicine.barcode', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'expired_at_label', name: 'expired_at' },
                { data: 'movement_type_label', name: 'movement_type', orderable: false, searchable: false, render: renderMovementType },
                { data: 'reference_number', name: 'reference_number', defaultContent: '-' },
                { data: 'quantity_before_label', name: 'quantity_before', searchable: false },
                { data: 'quantity_change_label', name: 'quantity_change', searchable: false, render: renderChange },
                { data: 'quantity_after_label', name: 'quantity_after', searchable: false },
                { data: 'created_by_name', name: 'creator.name', orderable: false },
                { data: 'notes', name: 'notes', defaultContent: '-' },
            ],
            language: dataTableLanguage('Belum ada mutasi stok.'),
        });
    }

    function openAdjustmentModal() {
        clearErrors($adjustmentForm);
        $adjustmentForm[0].reset();
        $('[data-stock-adjustment-idempotency-key]').val(newCommandKey());
        $adjustmentForm.find('[name="received_at"]').val(config.today);
        syncAdjustmentInventoryFields();
        $adjustmentModal.removeClass('hidden').addClass('flex');
    }

    function selectedAdjustmentFlag(key, fallback) {
        const value = $adjustmentForm.find('[name="medicine_id"] option:selected').data(key);

        return value === undefined ? fallback : Number(value) === 1;
    }

    function syncAdjustmentInventoryFields() {
        const usesBatch = selectedAdjustmentFlag('uses-batch', true);
        const usesExpiry = selectedAdjustmentFlag('uses-expiry', true);

        $adjustmentForm.find('[data-inventory-batch-field]').toggleClass('hidden', !usesBatch)
            .find('input, select, textarea').prop('disabled', !usesBatch);
        $adjustmentForm.find('[data-inventory-expiry-field]').toggleClass('hidden', !usesExpiry)
            .find('input, select, textarea').prop('disabled', !usesExpiry);

        if (!usesBatch) {
            $adjustmentForm.find('[name="batch_number"]').val('');
        }

        if (!usesExpiry) {
            $adjustmentForm.find('[name="expired_at"]').val('');
        }
    }

    function closeAdjustmentModal() {
        $adjustmentModal.addClass('hidden').removeClass('flex');
    }

    function submitAdjustmentForm(event) {
        event.preventDefault();
        clearErrors($adjustmentForm);

        const movementType = $adjustmentForm.find('[name="movement_type"] option:selected').text().trim();
        const reference = String($adjustmentForm.find('[name="reference_number"]').val() || '-');
        const quantity = formatNumberValue(numericValue($adjustmentForm.find('[name="quantity"]')));

        window.Swal.fire({
            title: 'Konfirmasi penyesuaian stok?',
            text: movementType + ' sebesar ' + quantity + ' akan dicatat dengan referensi ' + reference + '. Mutasi tidak dapat dihapus dari riwayat ledger.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, proses',
            cancelButtonText: 'Periksa kembali',
        }).then(function (result) {
            if (result.isConfirmed) {
                performAdjustmentSubmit();
            }
        });
    }

    function performAdjustmentSubmit() {
        setLoading($adjustmentForm, true);

        $.ajax({
            url: config.adjustmentStoreUrl,
            method: 'POST',
            data: $adjustmentForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeAdjustmentModal();
                stockTable.ajax.reload(null, false);
                movementTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($adjustmentForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($adjustmentForm, false);
            },
        });
    }

    function openOpnameModal(row) {
        clearErrors($opnameForm);
        $opnameForm[0].reset();
        $('[data-stock-opname-idempotency-key]').val(newCommandKey());
        $opnameForm.find('[name="medicine_stock_id"]').val(row.id);
        $opnameForm.find('[name="opname_date"]').val(config.today);
        if (window.App?.numeric) {
            window.App.numeric.set($opnameForm.find('[name="counted_quantity"]'), row.quantity || 0);
        } else {
            $opnameForm.find('[name="counted_quantity"]').val(row.quantity || 0);
        }
        $opnameForm.data('system-quantity', Number(row.quantity || 0));
        $('[data-stock-opname-summary]').text(row.branch_name + ' | ' + row.warehouse_name + ' | ' + row.medicine_name + ' | Batch ' + row.batch_number + ' | Exp ' + row.expired_at_label);
        $('[data-stock-opname-system]').text(row.quantity_label + ' ' + (row.unit_symbol || ''));
        updateOpnamePreview();
        $opnameModal.removeClass('hidden').addClass('flex');
    }

    function updateOpnamePreview() {
        const systemQuantity = Number($opnameForm.data('system-quantity') || 0);
        const countedQuantity = numericValue($opnameForm.find('[name="counted_quantity"]'));
        const difference = Number((countedQuantity - systemQuantity).toFixed(2));
        const action = difference > 0
            ? 'Tambah stok ' + formatNumberValue(difference)
            : (difference < 0 ? 'Kurangi stok ' + formatNumberValue(Math.abs(difference)) : 'Tidak ada penyesuaian');

        $('[data-stock-opname-difference]').text(formatNumberValue(difference));
        $('[data-stock-opname-adjustment]').text(action);
    }

    function closeOpnameModal() {
        $opnameModal.addClass('hidden').removeClass('flex');
    }

    function submitOpnameForm(event) {
        event.preventDefault();
        clearErrors($opnameForm);

        const systemQuantity = Number($opnameForm.data('system-quantity') || 0);
        const countedQuantity = numericValue($opnameForm.find('[name="counted_quantity"]'));
        const difference = Number((countedQuantity - systemQuantity).toFixed(2));

        window.Swal.fire({
            title: 'Simpan hasil stok opname?',
            text: 'Selisih ' + formatNumberValue(difference) + ' akan dicatat. Jika ada selisih, perubahan saldo menunggu persetujuan dan snapshot lama ditolak bila ledger sudah berubah.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, simpan hasil',
            cancelButtonText: 'Periksa kembali',
        }).then(function (result) {
            if (result.isConfirmed) {
                performOpnameSubmit();
            }
        });
    }

    function performOpnameSubmit() {
        setLoading($opnameForm, true);

        $.ajax({
            url: config.opnameStoreUrl,
            method: 'POST',
            data: $opnameForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeOpnameModal();
                stockTable.ajax.reload(null, false);
                movementTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($opnameForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($opnameForm, false);
            },
        });
    }

    function loadStock(id, callback) {
        $.ajax({
            url: stockUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                callback(response.data);
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function showDetail(stock) {
        $('[data-stock-detail-branch]').text([stock.branch_code, stock.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-stock-detail-warehouse]').text([stock.warehouse_code, stock.warehouse_name].filter(Boolean).join(' - ') || '-');
        $('[data-stock-detail-medicine]').text(stock.medicine_name || '-');
        $('[data-stock-detail-barcode]').text(stock.medicine_barcode || '-');
        $('[data-stock-detail-batch]').text(stock.batch_number || '-');
        $('[data-stock-detail-expired]').text(stock.expired_at_label || '-');
        $('[data-stock-detail-received]').text(stock.received_at_label || '-');
        $('[data-stock-detail-quantity]').text((stock.quantity_label || '-') + ' ' + (stock.unit_symbol || ''));
        $('[data-stock-detail-minimum]').text((stock.minimum_stock_label || '-') + ' ' + (stock.unit_symbol || ''));
        $('[data-stock-detail-stock-status]').text(stock.stock_status_label || '-');
        $('[data-stock-detail-expiry-status]').text(stock.expiry_status_label || '-');
        $('[data-stock-detail-availability]').text(stock.availability_status_label || '-');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function switchTab(tab) {
        $('[data-stock-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-stock-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-stock-panel]').addClass('hidden');
        $('[data-stock-panel="' + tab + '"]').removeClass('hidden');

        if (tab === 'stocks' && stockTable) {
            stockTable.columns.adjust();
        }

        if (tab === 'movements' && movementTable) {
            movementTable.columns.adjust();
        }
    }

    function reloadStockWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            stockTable.ajax.reload();
        }, 300);
    }

    function reloadMovementWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            movementTable.ajax.reload();
        }, 300);
    }

    $(function () {
        initStockTable();
        initMovementTable();

        $('[data-stock-tab]').on('click', function () {
            switchTab($(this).data('stock-tab'));
        });

        $('#stock-branch-filter, #stock-medicine-filter, #stock-expiry-filter, #stock-strategy-filter').on('change input', reloadStockWithDelay);
        $('#movement-branch-filter, #movement-medicine-filter, #movement-type-filter').on('change input', reloadMovementWithDelay);

        $('[data-stock-adjustment-open]').on('click', openAdjustmentModal);
        $('[data-stock-adjustment-close]').on('click', closeAdjustmentModal);
        $('[data-stock-opname-close]').on('click', closeOpnameModal);
        $('[data-stock-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $adjustmentForm.on('submit', submitAdjustmentForm);
        $adjustmentForm.on('change', '[name="medicine_id"]', syncAdjustmentInventoryFields);
        $opnameForm.on('submit', submitOpnameForm);
        $opnameForm.on('input change', '[name="counted_quantity"]', updateOpnamePreview);

        $('#stocks-table').on('click', '[data-stock-detail]', function () {
            loadStock($(this).data('stock-detail'), showDetail);
        });

        $('#stocks-table').on('click', '[data-stock-opname]', function () {
            openOpnameModal(stockTable.row($(this).closest('tr')).data());
        });
    });
});
