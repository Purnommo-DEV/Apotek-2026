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

    const config = window.ReportModule || {};
    let salesTable = null;
    let lowStocksTable = null;
    let nearExpiryTable = null;
    let registryTable = null;

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function filters() {
        return {
            date_from: $('#report-date-from').val(),
            date_to: $('#report-date-to').val(),
            branch_id: $('#report-branch-filter').val(),
            customer_type_id: $('#report-customer-type-filter').val(),
            medicine_id: $('#report-medicine-filter').val(),
            product_type: $('#report-product-type-filter').val(),
            category_id: $('#report-category-filter').val(),
            brand: $('#report-brand-filter').val(),
            manufacturer_id: $('#report-manufacturer-filter').val(),
            unit_id: $('#report-unit-filter').val(),
            batch_number: $('#report-batch-filter').val(),
            expired_to: $('#report-expired-to-filter').val(),
        };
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
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        };
    }

    function registryFilters() {
        return {
            category: $('#report-registry-category-filter').val(),
            source_module: $('#report-registry-module-filter').val(),
        };
    }

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function loadSummary() {
        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: filters(),
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data || {};
                $('[data-summary-sales-total]').text(money(data.sales_total));
                $('[data-summary-sales-count]').text((data.sales_count || 0) + ' transaksi');
                $('[data-summary-purchase-total]').text(money(data.purchase_total));
                $('[data-summary-purchase-count]').text((data.purchase_count || 0) + ' transaksi');
                $('[data-summary-prescription-count]').text(data.prescription_count || 0);
                $('[data-summary-prescription-status]').text((data.prescription_pending || 0) + ' pending / ' + (data.prescription_verified || 0) + ' verified');
                $('[data-summary-stock-alert]').text((data.low_stock_count || 0) + (data.near_expiry_count || 0));
                $('[data-summary-stock-detail]').text((data.low_stock_count || 0) + ' rendah / ' + (data.near_expiry_count || 0) + ' dekat expired');
                $('[data-summary-approval-pending]').text(data.approval_pending_count || 0);
                $('[data-summary-price-change]').text(data.price_change_count || 0);
                $('[data-summary-stock-minus]').text((data.stock_minus_count || 0) + ' stock minus');
            },
        });
    }

    function initSalesTable() {
        salesTable = $('#report-sales-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.salesUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [[1, 'desc']],
            columns: [
                { data: 'sale_number', name: 'sale_number' },
                { data: 'sale_date_label', name: 'sale_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'customer_type_name', name: 'customerType.name', orderable: false },
                { data: 'cashier_name', name: 'cashier.name', orderable: false },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'discount_total_label', name: 'discount_total', searchable: false },
                { data: 'tax_total_label', name: 'tax_total', searchable: false },
                { data: 'grand_total_label', name: 'grand_total', searchable: false },
            ],
            language: dataTableLanguage('Belum ada penjualan pada periode ini.'),
        });
    }

    function initLowStocksTable() {
        lowStocksTable = $('#report-low-stocks-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.lowStocksUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [[6, 'asc']],
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'product_type_label', name: 'medicines.product_type', orderable: false },
                { data: 'brand', name: 'medicines.brand', orderable: false },
                { data: 'manufacturer_name', name: 'medicine.manufacturer.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'quantity', name: 'quantity', searchable: false, render: function (value, _type, row) { return value + ' ' + (row.unit_symbol || ''); } },
                { data: 'minimum_stock', name: 'minimum_stock', searchable: false },
                { data: 'expired_at_label', name: 'expired_at', searchable: false },
            ],
            language: dataTableLanguage('Tidak ada stok rendah.'),
        });
    }

    function initNearExpiryTable() {
        nearExpiryTable = $('#report-near-expiry-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.nearExpiryUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [[7, 'asc']],
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'product_type_label', name: 'medicines.product_type', orderable: false },
                { data: 'brand', name: 'medicines.brand', orderable: false },
                { data: 'manufacturer_name', name: 'medicine.manufacturer.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'quantity', name: 'quantity', searchable: false, render: function (value, _type, row) { return value + ' ' + (row.unit_symbol || ''); } },
                { data: 'expired_at_label', name: 'expired_at', searchable: false },
            ],
            language: dataTableLanguage('Tidak ada stok dekat expired.'),
        });
    }

    function initRegistryTable() {
        if (!config.registryUrl || !$('#report-registry-table').length) {
            return;
        }

        registryTable = $('#report-registry-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.registryUrl,
                data: function (params) {
                    Object.assign(params, registryFilters());
                },
            },
            order: [[1, 'asc'], [0, 'asc']],
            columns: [
                { data: 'report_name', name: 'report_name' },
                { data: 'report_category', name: 'report_category' },
                { data: 'source_module', name: 'source_module' },
                { data: 'filters_label', name: 'available_filters', orderable: false, searchable: false },
                { data: 'export_formats_label', name: 'export_formats', orderable: false, searchable: false },
                { data: 'permission', name: 'permission' },
                { data: 'last_generated_at_label', name: 'last_generated_at' },
                { data: 'generated_by_name', name: 'generator.name', orderable: false },
                { data: 'last_exported_at_label', name: 'last_exported_at' },
                { data: 'last_exported_by_name', name: 'lastExporter.name', orderable: false },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    render: function (_data, _type, row) {
                        if (!config.canUniversalExport || !config.universalExportBaseUrl) {
                            return '-';
                        }

                        return '<div class="flex flex-wrap gap-1">' +
                            '<a href="' + universalExportUrl('reports', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>' +
                            '<a href="' + universalExportUrl('reports', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>' +
                        '</div>';
                    },
                },
            ],
            language: dataTableLanguage('Belum ada metadata report.'),
        });
    }

    function reloadReports() {
        loadSummary();
        salesTable.ajax.reload();
        lowStocksTable.ajax.reload();
        nearExpiryTable.ajax.reload();
        registryTable?.ajax.reload(null, false);
        updateExportUrl();
    }

    function updateExportUrl() {
        const params = new URLSearchParams(filters());
        $('[data-report-export-sales]').attr('href', config.salesExportUrl + '?' + params.toString());
    }

    $(function () {
        initSalesTable();
        initLowStocksTable();
        initNearExpiryTable();
        initRegistryTable();
        loadSummary();
        updateExportUrl();

        $('[data-report-refresh]').on('click', reloadReports);
        $('[data-report-registry-refresh]').on('click', function () {
            registryTable?.ajax.reload(null, false);
        });
        $('#report-registry-category-filter, #report-registry-module-filter').on('change', function () {
            registryTable?.ajax.reload(null, false);
        });
        $('#report-date-from, #report-date-to, #report-branch-filter, #report-customer-type-filter, #report-medicine-filter, #report-product-type-filter, #report-category-filter, #report-manufacturer-filter, #report-unit-filter, #report-expired-to-filter').on('change', reloadReports);
        $('#report-brand-filter, #report-batch-filter').on('input', function () {
            window.clearTimeout($(this).data('report-timer'));
            $(this).data('report-timer', window.setTimeout(reloadReports, 350));
        });
    });
});
