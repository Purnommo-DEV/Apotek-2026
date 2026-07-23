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
    let customerReturnsTable = null;
    let lowStocksTable = null;
    let nearExpiryTable = null;
    let registryTable = null;
    let summaryRequestSequence = 0;
    let customerReturnSummaryRequestSequence = 0;

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function filters() {
        return {
            date_from: $('#report-date-from').val(),
            date_to: $('#report-date-to').val(),
            branch_id: $('#report-branch-filter').val(),
            customer_type_id: $('#report-customer-type-filter').val(),
            patient_id: $('#report-patient-filter').val(),
            cashier_id: $('#report-cashier-filter').val(),
            pharmacist_id: $('#report-pharmacist-filter').val(),
            medicine_id: $('#report-medicine-filter').val(),
            product_type: $('#report-product-type-filter').val(),
            category_id: $('#report-category-filter').val(),
            brand: $('#report-brand-filter').val(),
            manufacturer_id: $('#report-manufacturer-filter').val(),
            unit_id: $('#report-unit-filter').val(),
            batch_number: $('#report-batch-filter').val(),
            expired_to: $('#report-expired-to-filter').val(),
            return_status: $('#report-return-status-filter').val(),
            reason: $('#report-return-reason-filter').val(),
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

    function escapeHtml(value) {
        return $('<div>').text(value ?? '').html();
    }

    function percent(value) {
        return (Number(value || 0)).toFixed(2) + '%';
    }

    function cells(values) {
        return '<tr class="border-b border-slate-100">' + values.map(function (value) {
            return '<td class="px-3 py-2 align-top">' + escapeHtml(value) + '</td>';
        }).join('') + '</tr>';
    }

    function renderRows(selector, rows, mapper, emptyText) {
        const html = (rows || []).map(mapper).join('');
        $(selector).html(html || cells([emptyText || '-', '-', '-']));
    }

    function loadSummary() {
        const requestSequence = ++summaryRequestSequence;

        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: filters(),
            headers: { Accept: 'application/json' },
            success: function (response) {
                if (requestSequence !== summaryRequestSequence) {
                    return;
                }

                const data = response.data || {};
                $('[data-summary-sales-total]').text(money(data.sales_total));
                $('[data-summary-sales-count]').text((data.sales_count || 0) + ' transaksi');
                $('[data-summary-customer-return-total]').text(money(data.customer_return_total));
                $('[data-summary-customer-return-count]').text((data.customer_return_count || 0) + ' retur / ' + (data.customer_return_item_count || 0) + ' item');
                $('[data-summary-net-sales-total]').text(money(data.net_sales_total));
                $('[data-summary-net-sales-tax]').text('Tax net ' + money(data.net_sales_tax_total));
                $('[data-summary-purchase-total]').text(money(data.purchase_total));
                $('[data-summary-purchase-count]').text((data.purchase_count || 0) + ' transaksi');
                $('[data-summary-goods-receive-ordered]').text(data.goods_receive_ordered_qty || 0);
                $('[data-summary-goods-receive-received]').text(data.goods_receive_received_qty || 0);
                $('[data-summary-goods-receive-returned]').text(data.goods_receive_returned_qty || 0);
                $('[data-summary-goods-receive-net]').text(data.goods_receive_net_qty || 0);
                $('[data-summary-goods-receive-outstanding]').text(data.goods_receive_outstanding_qty || 0);
                $('[data-summary-goods-receive-exception]').text((data.goods_receive_over_delivery_count || 0) + ' over / ' + (data.goods_receive_partial_receive_count || 0) + ' partial');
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

    function loadCustomerReturnSummary() {
        if (!config.customerReturnSummaryUrl) {
            return;
        }

        const requestSequence = ++customerReturnSummaryRequestSequence;

        $.ajax({
            url: config.customerReturnSummaryUrl,
            method: 'GET',
            data: filters(),
            headers: { Accept: 'application/json' },
            success: function (response) {
                if (requestSequence !== customerReturnSummaryRequestSequence) {
                    return;
                }

                const data = response.data || {};
                const summary = data.summary || {};
                const netSales = data.net_sales || {};
                const aging = data.aging || {};
                const agingSummary = aging.summary || {};
                const agingKpi = aging.kpi || {};
                const agingBreakdown = aging.breakdown || {};

                $('[data-cr-total-return]').text(summary.total_customer_return || 0);
                $('[data-cr-total-return-value]').text(money(summary.total_return_value || 0));
                $('[data-cr-total-exchange]').text(money(summary.total_exchange || 0));
                $('[data-cr-net-sales-impact]').text(money(summary.net_sales_impact || 0));
                $('[data-cr-return-percentage]').text(percent(summary.return_percentage || 0));
                $('[data-cr-completed-return]').text(summary.completed_return || 0);
                $('[data-cr-pending-return]').text(summary.pending_return || 0);
                $('[data-cr-aging-waiting-approval]').text(agingSummary.waiting_approval || 0);
                $('[data-cr-aging-waiting-inspection]').text(agingSummary.waiting_inspection || 0);
                $('[data-cr-aging-waiting-completion]').text(agingSummary.waiting_completion || 0);
                $('[data-cr-aging-average-resolution]').text(agingSummary.average_resolution_time || '0 menit');

                renderRows('[data-cr-summary-rows]', [
                    ['Total Retur Pelanggan', summary.total_customer_return || 0],
                    ['Total Nilai Retur', money(summary.total_return_value || 0)],
                    ['Total Exchange', money(summary.total_exchange || 0)],
                    ['Net Sales Impact', money(summary.net_sales_impact || 0)],
                    ['Persentase Retur', percent(summary.return_percentage || 0)],
                    ['Retur Selesai', summary.completed_return || 0],
                    ['Retur Menunggu', summary.pending_return || 0],
                ], function (row) {
                    return cells(row);
                }, 'Belum ada summary');

                const statusRows = data.statuses || [];
                renderRows('[data-cr-status-rows]', statusRows, function (row) {
                    return cells([row.label, row.count, money(row.return_value)]);
                }, 'Belum ada status');
                renderRows('[data-cr-status-tab-rows]', statusRows, function (row) {
                    return cells([row.label, row.count, money(row.return_value)]);
                }, 'Belum ada status');

                renderRows('[data-cr-aging-summary-rows]', [
                    ['Menunggu Persetujuan', agingSummary.waiting_approval || 0],
                    ['Menunggu Pemeriksaan', agingSummary.waiting_inspection || 0],
                    ['Menunggu Posting Inventory', agingSummary.waiting_inventory_posting || 0],
                    ['Menunggu Penyelesaian', agingSummary.waiting_completion || 0],
                    ['Selesai Hari Ini', agingSummary.completed_today || 0],
                    ['Selesai Minggu Ini', agingSummary.completed_this_week || 0],
                    ['Rata-rata Waktu Resolusi', agingSummary.average_resolution_time || '0 menit'],
                ], function (row) {
                    return cells(row);
                }, 'Belum ada aging');

                renderRows('[data-cr-aging-kpi-rows]', [
                    ['Average Approval Time', agingKpi.average_approval_label || '0 menit'],
                    ['Average Inspection Time', agingKpi.average_inspection_label || '0 menit'],
                    ['Average Inventory Posting Time', agingKpi.average_inventory_posting_label || '0 menit'],
                    ['Average Completion Time', agingKpi.average_completion_label || '0 menit'],
                ], function (row) {
                    return cells(row);
                }, 'Belum ada KPI');

                renderRows('[data-cr-aging-sla-rows]', aging.sla || [], function (row) {
                    return cells([row.label, row.count, money(row.return_value)]);
                }, 'Belum ada SLA');

                ['status', 'branch', 'cashier', 'pharmacist'].forEach(function (breakdown) {
                    renderRows('[data-cr-aging-' + breakdown + '-rows]', agingBreakdown[breakdown] || [], function (row) {
                        return cells([row.label, row.count, row.open_count, row.average_age_label, money(row.return_value)]);
                    }, 'Belum ada breakdown');
                });

                renderRows('[data-cr-exchange-rows]', data.exchange || [], function (row) {
                    return cells([row.return_number, row.old_items, row.new_items, money(row.return_total), money(row.exchange_total), money(row.difference_amount), row.settlement_status]);
                }, 'Belum ada exchange');

                renderRows('[data-cr-net-sales-rows]', [netSales], function (row) {
                    return cells([money(row.sales_total || 0), money(row.return_total || 0), money(row.net_sales_total || 0), percent(row.return_percentage || 0), row.source || '-']);
                }, 'Belum ada net sales');

                renderRows('[data-cr-cashier-rows]', data.cashiers || [], function (row) {
                    return cells([row.cashier_name, row.return_count, money(row.return_value), money(row.exchange_value), money(row.net_difference)]);
                }, 'Belum ada kasir');

                renderRows('[data-cr-product-rows]', data.products || [], function (row) {
                    return cells([row.product_name, row.quantity_returned, money(row.return_value), row.qty_return]);
                }, 'Belum ada produk');

                renderRows('[data-cr-reason-rows]', data.reasons || [], function (row) {
                    return cells([row.reason, row.count, percent(row.percentage)]);
                }, 'Belum ada reason');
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
                { data: 'customer_return_total_label', name: 'customer_return_total', searchable: false, orderable: false },
                { data: 'net_total_label', name: 'net_total', searchable: false, orderable: false },
            ],
            language: dataTableLanguage('Belum ada penjualan pada periode ini.'),
        });
    }

    function initCustomerReturnsTable() {
        customerReturnsTable = $('#report-customer-returns-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.customerReturnsUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [[1, 'desc']],
            columns: [
                { data: 'return_number', name: 'return_orders.return_number' },
                { data: 'return_date_label', name: 'return_orders.return_date' },
                { data: 'branch_name', name: 'returnOrder.branch.name', orderable: false, searchable: false },
                { data: 'sale_number', name: 'returnOrder.sale.sale_number', orderable: false, searchable: false },
                { data: 'exchange_sale_number', name: 'returnOrder.exchangeSale.sale_number', orderable: false, searchable: false },
                { data: 'customer_name', name: 'returnOrder.patient.name', orderable: false, searchable: false },
                { data: 'cashier_name', name: 'returnOrder.sale.cashier.name', orderable: false, searchable: false },
                { data: 'pharmacist_name', name: 'returnOrder.pharmacistApprover.name', orderable: false, searchable: false },
                { data: 'medicine_name', name: 'medicine.name', orderable: false, searchable: false },
                { data: 'batch_number', name: 'return_order_items.medicine_stock_id', orderable: false, searchable: false },
                { data: 'quantity_label', name: 'return_order_items.quantity', searchable: false },
                { data: 'reason_label', name: 'return_order_items.reason', orderable: false },
                { data: 'line_total_label', name: 'return_order_items.line_total', searchable: false },
                { data: 'return_amount_label', name: 'return_orders.return_amount', searchable: false },
                { data: 'exchange_amount_label', name: 'return_orders.exchange_amount', searchable: false },
                { data: 'difference_amount_label', name: 'return_orders.difference_amount', searchable: false },
                { data: 'settlement_status_label', name: 'return_orders.settlement_status' },
                { data: 'status_label', name: 'return_orders.status' },
                { data: 'inspection_status_label', name: 'return_orders.inspection_status' },
                { data: 'document_status_label', name: 'document_status_label', orderable: false, searchable: false },
            ],
            language: dataTableLanguage('Belum ada Retur Pelanggan yang berdampak pada periode ini.'),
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
        loadCustomerReturnSummary();
        salesTable.ajax.reload();
        customerReturnsTable.ajax.reload();
        lowStocksTable.ajax.reload();
        nearExpiryTable.ajax.reload();
        registryTable?.ajax.reload(null, false);
        updateExportUrl();
    }

    function updateExportUrl() {
        const params = new URLSearchParams(filters());
        $('[data-report-export-sales]').attr('href', config.salesExportUrl + '?' + params.toString());
        $('[data-report-export-customer-returns]').attr('href', config.customerReturnsExportUrl + '?' + params.toString());
        $('[data-report-export-customer-returns-excel]').attr('href', String(config.customerReturnsExportFormatBaseUrl || '').replace(/\/$/, '') + '/excel?' + params.toString());
        $('[data-report-export-customer-returns-pdf]').attr('href', String(config.customerReturnsExportFormatBaseUrl || '').replace(/\/$/, '') + '/pdf?' + params.toString());
    }

    function activateCustomerReturnTab(tab) {
        $('[data-cr-panel]').toggleClass('hidden', true);
        $('[data-cr-panel="' + tab + '"]').toggleClass('hidden', false);
        $('[data-cr-tab]').removeClass('border-indigo-200 bg-indigo-50 text-indigo-700').addClass('border-slate-200 text-slate-700');
        $('[data-cr-tab="' + tab + '"]').addClass('border-indigo-200 bg-indigo-50 text-indigo-700').removeClass('border-slate-200 text-slate-700');
    }

    $(function () {
        initSalesTable();
        initCustomerReturnsTable();
        initLowStocksTable();
        initNearExpiryTable();
        initRegistryTable();
        activateCustomerReturnTab('summary');
        loadSummary();
        loadCustomerReturnSummary();
        updateExportUrl();

        $('[data-report-refresh]').on('click', reloadReports);
        $('[data-report-registry-refresh]').on('click', function () {
            registryTable?.ajax.reload(null, false);
        });
        $('#report-registry-category-filter, #report-registry-module-filter').on('change', function () {
            registryTable?.ajax.reload(null, false);
        });
        $('[data-cr-tab]').on('click', function () {
            activateCustomerReturnTab($(this).data('cr-tab'));
        });
        $('#report-date-from, #report-date-to, #report-branch-filter, #report-customer-type-filter, #report-patient-filter, #report-cashier-filter, #report-pharmacist-filter, #report-medicine-filter, #report-product-type-filter, #report-category-filter, #report-manufacturer-filter, #report-unit-filter, #report-expired-to-filter, #report-return-status-filter, #report-return-reason-filter').on('change', reloadReports);
        $('#report-brand-filter, #report-batch-filter').on('input', function () {
            window.clearTimeout($(this).data('report-timer'));
            $(this).data('report-timer', window.setTimeout(reloadReports, 350));
        });
    });
});
