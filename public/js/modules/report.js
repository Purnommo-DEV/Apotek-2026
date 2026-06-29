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

    function money(value) {
        return 'Rp ' + Math.round(Number(value || 0)).toLocaleString('id-ID');
    }

    function filters() {
        return {
            date_from: $('#report-date-from').val(),
            date_to: $('#report-date-to').val(),
            branch_id: $('#report-branch-filter').val(),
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
                    params.branch_id = $('#report-branch-filter').val();
                },
            },
            order: [[3, 'asc']],
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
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
                    params.branch_id = $('#report-branch-filter').val();
                },
            },
            order: [[4, 'asc']],
            columns: [
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false },
                { data: 'batch_number', name: 'batch_number' },
                { data: 'quantity', name: 'quantity', searchable: false, render: function (value, _type, row) { return value + ' ' + (row.unit_symbol || ''); } },
                { data: 'expired_at_label', name: 'expired_at', searchable: false },
            ],
            language: dataTableLanguage('Tidak ada stok dekat expired.'),
        });
    }

    function reloadReports() {
        loadSummary();
        salesTable.ajax.reload();
        lowStocksTable.ajax.reload();
        nearExpiryTable.ajax.reload();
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
        loadSummary();
        updateExportUrl();

        $('[data-report-refresh]').on('click', reloadReports);
        $('#report-date-from, #report-date-to, #report-branch-filter').on('change', reloadReports);
    });
});
