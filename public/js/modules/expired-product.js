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

    const config = window.ExpiredProductModule || {};
    let table = null;
    let filterTimer = null;

    function filters() {
        return {
            supplier_id: $('#ed-supplier-filter').val(),
            category_id: $('#ed-category-filter').val(),
            product_type: $('#ed-product-type-filter').val(),
            status_ed: $('#ed-status-filter').val(),
            branch_id: $('#ed-branch-filter').val(),
            warehouse_id: $('#ed-warehouse-filter').val(),
            expired_from: $('#ed-expired-from-filter').val(),
            expired_to: $('#ed-expired-to-filter').val(),
        };
    }

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function badge(value, palette) {
        const classes = {
            green: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            amber: 'bg-amber-50 text-amber-700 border-amber-200',
            rose: 'bg-rose-50 text-rose-700 border-rose-200',
            slate: 'bg-slate-50 text-slate-700 border-slate-200',
            blue: 'bg-blue-50 text-blue-700 border-blue-200',
        }[palette] || 'bg-slate-50 text-slate-700 border-slate-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-semibold ' + classes + '">' + escapeHtml(value) + '</span>';
    }

    function statusBadge(_data, _type, row) {
        if (row.status_ed === 'expired') {
            return badge(row.status_label, 'rose');
        }

        if (row.status_ed === 'near_expired') {
            return badge(row.status_label, 'amber');
        }

        return badge(row.status_label || 'Normal', 'green');
    }

    function returnBadge(value) {
        return value === 'Masih bisa diretur' ? badge(value, 'blue') : badge(value || 'Retur Tidak Tersedia', 'slate');
    }

    function recommendationBadges(value) {
        const items = Array.isArray(value) ? value : [];

        if (items.length === 0) {
            return '-';
        }

        return '<div class="flex flex-wrap gap-1">' + items.map(function (item) {
            const palette = item === 'Pemusnahan' || item === 'Karantina'
                ? 'rose'
                : item === 'Diskon'
                    ? 'amber'
                    : item === 'Retur ke Supplier'
                        ? 'blue'
                        : 'slate';

            return badge(item, palette);
        }).join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Tidak ada batch sesuai filter.',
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

    function loadSummary() {
        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: filters(),
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data || {};

                $('[data-ed-threshold]').text(data.threshold_days || config.nearExpiredDays || 90);
                $('[data-ed-summary-normal]').text(data.normal_count || 0);
                $('[data-ed-summary-near]').text(data.near_expired_count || 0);
                $('[data-ed-summary-expired]').text(data.expired_count || 0);
                $('[data-ed-summary-near-value]').text(data.near_expired_value_label || 'Rp0');
                $('[data-ed-summary-expired-value]').text(data.expired_value_label || 'Rp0');
            },
        });
    }

    function initTable() {
        table = $('#expired-products-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [],
            columns: [
                { data: 'medicine_name', name: 'medicines.name', orderable: false },
                { data: 'product_type_label', name: 'medicines.product_type', orderable: false, searchable: false },
                { data: 'category_name', orderable: false, searchable: false },
                { data: 'batch_number', name: 'medicine_stocks.batch_number' },
                { data: 'expired_at_label', name: 'medicine_stocks.expired_at' },
                { data: 'days_remaining_label', name: 'medicine_stocks.expired_at', searchable: false },
                { data: 'quantity_label', name: 'medicine_stocks.quantity', searchable: false },
                { data: 'location_label', orderable: false, searchable: false },
                { data: 'supplier_name', orderable: false, searchable: false },
                { data: null, name: 'medicine_stocks.expired_at', orderable: false, searchable: false, render: statusBadge },
                { data: 'return_status', orderable: false, searchable: false, render: function (value) { return returnBadge(value); } },
                { data: 'stock_value_label', name: 'medicines.purchase_price', searchable: false },
                { data: 'recommendations', orderable: false, searchable: false, render: recommendationBadges },
            ],
            createdRow: function (row, data) {
                $(row).removeClass('bg-rose-50 bg-amber-50');

                if (data.status_ed === 'expired') {
                    $(row).addClass('bg-rose-50');
                    return;
                }

                if (data.status_ed === 'near_expired') {
                    $(row).addClass('bg-amber-50');
                }
            },
            language: dataTableLanguage(),
        });
    }

    function syncWarehouseOptions() {
        const branchId = $('#ed-branch-filter').val();
        const $warehouse = $('#ed-warehouse-filter');

        $warehouse.find('option').each(function () {
            const optionBranch = String($(this).data('branch') || '');
            const shouldShow = !branchId || !optionBranch || optionBranch === String(branchId);

            $(this).prop('disabled', !shouldShow);
        });

        const selectedBranch = String($warehouse.find('option:selected').data('branch') || '');
        if (branchId && selectedBranch && selectedBranch !== String(branchId)) {
            $warehouse.val('');
        }
    }

    function reload() {
        loadSummary();

        if (table) {
            table.ajax.reload();
        }
    }

    function delayedReload() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(reload, 250);
    }

    $(function () {
        syncWarehouseOptions();
        initTable();
        loadSummary();

        $('#ed-supplier-filter, #ed-category-filter, #ed-product-type-filter, #ed-status-filter, #ed-warehouse-filter, #ed-expired-from-filter, #ed-expired-to-filter').on('change', reload);
        $('#ed-branch-filter').on('change', function () {
            syncWarehouseOptions();
            reload();
        });

        $('[data-ed-filter-reset]').on('click', function () {
            $('#ed-supplier-filter, #ed-category-filter, #ed-product-type-filter, #ed-status-filter, #ed-branch-filter, #ed-warehouse-filter, #ed-expired-from-filter, #ed-expired-to-filter').val('');
            syncWarehouseOptions();
            delayedReload();
        });
    });
});
