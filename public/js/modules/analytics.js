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

    const config = window.AnalyticsModule || {};
    const charts = {};
    let filterTimer = null;
    let summaryRequestSequence = 0;

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function count(value, digits) {
        return window.App?.formatNumber ? window.App.formatNumber(value, digits) : String(value || 0);
    }

    function percent(value) {
        return count(value || 0, 2) + '%';
    }

    function renderChart(key, selector, label, chartData, color) {
        const canvas = document.querySelector(selector);
        if (!canvas || typeof window.Chart !== 'function') {
            return;
        }

        if (charts[key]) {
            charts[key].destroy();
        }

        charts[key] = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: chartData.labels || [],
                datasets: [{
                    label: label,
                    data: chartData.data || [],
                    borderColor: color,
                    backgroundColor: color.replace('1)', '0.12)'),
                    tension: 0.35,
                    fill: true,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } },
            },
        });
    }

    function row(label, meta) {
        return '<div class="flex items-center justify-between border-b border-gray-100 py-2">' +
            '<span class="text-gray-700">' + label + '</span>' +
            '<span class="font-semibold text-gray-900">' + meta + '</span>' +
            '</div>';
    }

    function escapeHtml(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value || '').html();
    }

    function confidenceBadge(value) {
        const classes = {
            High: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            Medium: 'border-sky-200 bg-sky-50 text-sky-700',
            Low: 'border-amber-200 bg-amber-50 text-amber-700',
        }[value] || 'border-slate-200 bg-slate-50 text-slate-700';

        return '<span class="rounded border px-2 py-1 text-xs font-semibold ' + classes + '">' + escapeHtml(value || '-') + '</span>';
    }

    function renderRows(selector, rows, mapper) {
        if (!rows || !rows.length) {
            $(selector).html('<p class="text-sm text-gray-500">Belum ada data.</p>');
            return;
        }
        $(selector).html(rows.map(mapper).join(''));
    }

    function exportParams() {
        const params = new URLSearchParams();
        params.set('branch_id', $('#analytics-branch-filter').val() || '');
        params.set('from', $('#analytics-from-filter').val() || '');
        params.set('to', $('#analytics-to-filter').val() || '');
        params.set('cashier_id', $('#analytics-cashier-filter').val() || '');
        params.set('pharmacist_id', $('#analytics-pharmacist-filter').val() || '');
        params.set('medicine_id', $('#analytics-medicine-filter').val() || '');
        params.set('reason', $('#analytics-reason-filter').val() || '');
        params.set('return_status', $('#analytics-status-filter').val() || '');

        return params.toString();
    }

    function updateExportUrls() {
        const query = exportParams();
        $('[data-analytics-export-bi-excel]').attr('href', config.biExportExcelUrl + '?' + query);
        $('[data-analytics-export-bi-pdf]').attr('href', config.biExportPdfUrl + '?' + query);
        $('[data-analytics-export-dashboard-excel]').attr('href', config.dashboardExportExcelUrl + '?' + query);
        $('[data-analytics-export-dashboard-pdf]').attr('href', config.dashboardExportPdfUrl + '?' + query);
    }

    function renderRecommendations(items) {
        if (!items || !items.length) {
            $('[data-analytics-recommendations]').html('<p class="text-sm text-gray-500">Belum ada rekomendasi pada periode ini.</p>');
            return;
        }

        $('[data-analytics-recommendations]').html(items.map(function (item) {
            return '<article class="rounded border border-slate-200 bg-slate-50 p-3">' +
                '<div class="mb-2 flex items-start justify-between gap-2">' +
                '<h3 class="text-sm font-semibold text-slate-900">' + escapeHtml(item.recommendation || '-') + '</h3>' +
                confidenceBadge(item.confidence) +
                '</div>' +
                '<p class="text-xs font-semibold uppercase text-slate-500">Reason</p>' +
                '<p class="mt-1 text-sm text-slate-700">' + escapeHtml(item.reason || '-') + '</p>' +
                '<p class="mt-3 text-xs font-semibold uppercase text-slate-500">Evidence</p>' +
                '<p class="mt-1 text-sm text-slate-700">' + escapeHtml(item.evidence || '-') + '</p>' +
                '</article>';
        }).join(''));
    }

    function renderCards(items, selector) {
        if (!items || !items.length) {
            $(selector).html('<p class="text-sm text-gray-500">Belum ada data.</p>');
            return;
        }

        $(selector).html(items.map(function (item) {
            return '<article class="rounded border border-white/70 bg-white p-3 shadow-sm">' +
                '<div class="mb-2 flex items-start justify-between gap-2">' +
                '<h3 class="text-sm font-semibold text-slate-900">' + escapeHtml(item.title || item.recommendation || '-') + '</h3>' +
                confidenceBadge(item.confidence) +
                '</div>' +
                '<p class="text-sm text-slate-700">' + escapeHtml(item.message || item.reason || '-') + '</p>' +
                '<p class="mt-2 text-xs font-semibold uppercase text-slate-500">Evidence</p>' +
                '<p class="mt-1 text-sm text-slate-700">' + escapeHtml(item.evidence || '-') + '</p>' +
                '</article>';
        }).join(''));
    }

    function renderCustomerReturnDashboard(data) {
        const cr = data.customer_returns || {};
        const summary = cr.summary || {};
        const trendPeriod = $('#analytics-cr-trend-period').val() || 'daily';
        const trend = (cr.trend || {})[trendPeriod] || {};
        const kpi = cr.operational_kpi || {};
        const kpiSummary = kpi.summary || {};
        const kpiValues = kpi.kpi || {};
        const heatmap = cr.heatmap || {};
        const comparison = cr.comparison || {};

        $('[data-cr-bi-total]').text(summary.total_customer_return || 0);
        $('[data-cr-bi-exchange]').text(summary.total_exchange || 0);
        $('[data-cr-bi-return-value]').text(money(summary.total_return_value || 0));
        $('[data-cr-bi-exchange-value]').text(money(summary.total_exchange_value || 0));
        $('[data-cr-bi-net-impact]').text(money(summary.net_sales_impact || 0));
        $('[data-cr-bi-return-rate]').text(percent(summary.return_rate || 0));
        $('[data-cr-bi-completed]').text(summary.completed_return || 0);
        $('[data-cr-bi-pending]').text(summary.pending_return || 0);
        $('[data-cr-bi-rejected]').text(summary.rejected_return || 0);

        const trendLabels = trend.labels || [];
        renderChart('crReturn', '[data-chart-cr-return]', 'Retur Pelanggan', { labels: trendLabels, data: trend.return_count || [] }, 'rgba(79, 70, 229, 1)');
        renderChart('crExchange', '[data-chart-cr-exchange]', 'Exchange', { labels: trendLabels, data: trend.exchange_count || [] }, 'rgba(14, 165, 233, 1)');
        renderChart('crValue', '[data-chart-cr-value]', 'Return Value', { labels: trendLabels, data: trend.return_value || [] }, 'rgba(217, 119, 6, 1)');

        renderRows('[data-cr-bi-top-products]', cr.top_products || [], function (item) {
            return row(escapeHtml(item.product_name), count(item.return_count || 0) + ' | ' + money(item.return_value || 0));
        });
        renderRows('[data-cr-bi-top-reasons]', cr.top_reasons || [], function (item) {
            return row(escapeHtml(item.reason) + ' (' + escapeHtml(item.trend || '-') + ')', count(item.count || 0) + ' | ' + percent(item.percentage || 0));
        });
        renderRows('[data-cr-bi-top-cashiers]', cr.top_cashiers || [], function (item) {
            return row(escapeHtml(item.cashier_name), count(item.return_count || 0) + ' | ' + money(item.return_value || 0));
        });
        renderRows('[data-cr-bi-top-branches]', cr.top_branches || [], function (item) {
            return row(escapeHtml(item.branch_name), count(item.return_count || 0) + ' | Completion ' + percent(item.completion_rate || 0));
        });
        renderRows('[data-cr-bi-kpi]', [
            ['Menunggu Persetujuan', kpiSummary.waiting_approval || 0],
            ['Menunggu Pemeriksaan', kpiSummary.waiting_inspection || 0],
            ['Menunggu Penyelesaian', kpiSummary.waiting_completion || 0],
            ['Rata-rata Waktu Persetujuan', kpiValues.average_approval_label || '0 menit'],
            ['Rata-rata Waktu Pemeriksaan', kpiValues.average_inspection_label || '0 menit'],
            ['Rata-rata Waktu Penyelesaian', kpiValues.average_completion_label || '0 menit'],
            ['Rata-rata Waktu Resolusi', kpiSummary.average_resolution_time || '0 menit'],
        ], function (item) {
            return row(escapeHtml(item[0]), escapeHtml(item[1]));
        });
        renderRows('[data-cr-bi-heatmap]', [
            ['Hari', (heatmap.by_day || []).slice(0, 3).map(function (item) { return item.label + ': ' + item.count; }).join(', ') || '-'],
            ['Jam', (heatmap.by_hour || []).slice(0, 3).map(function (item) { return item.label + ': ' + item.count; }).join(', ') || '-'],
            ['Cabang', (heatmap.by_branch || []).slice(0, 3).map(function (item) { return item.label + ': ' + item.count; }).join(', ') || '-'],
        ], function (item) {
            return row(escapeHtml(item[0]), escapeHtml(item[1]));
        });
        renderRows('[data-cr-bi-comparison]', [
            ['Return Count', count(comparison.return_count?.current || 0) + ' / prev ' + count(comparison.return_count?.previous || 0) + ' / delta ' + count(comparison.return_count?.delta || 0)],
            ['Return Value', money(comparison.return_value?.current || 0) + ' / delta ' + money(comparison.return_value?.delta || 0)],
            ['Completion Rate', percent(comparison.completion_rate?.current || 0) + ' / delta ' + percent(comparison.completion_rate?.delta || 0)],
            ['Approval SLA', count(comparison.approval_sla?.current || 0, 2) + ' menit / delta ' + count(comparison.approval_sla?.delta || 0, 2)],
        ], function (item) {
            return row(escapeHtml(item[0]), escapeHtml(item[1]));
        });

        renderCards(cr.insights || [], '[data-cr-bi-insights]');
        renderCards(cr.recommendations || [], '[data-cr-bi-recommendations]');
    }

    function loadSummary() {
        const requestSequence = ++summaryRequestSequence;

        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: {
                branch_id: $('#analytics-branch-filter').val(),
                from: $('#analytics-from-filter').val(),
                to: $('#analytics-to-filter').val(),
                cashier_id: $('#analytics-cashier-filter').val(),
                pharmacist_id: $('#analytics-pharmacist-filter').val(),
                medicine_id: $('#analytics-medicine-filter').val(),
                reason: $('#analytics-reason-filter').val(),
                return_status: $('#analytics-status-filter').val(),
            },
            headers: { Accept: 'application/json' },
            success: function (response) {
                if (requestSequence !== summaryRequestSequence) {
                    return;
                }

                const data = response.data;
                $('[data-card-sales]').text(data.cards.sales_count);
                $('[data-card-revenue]').text(money(data.cards.revenue_total));
                $('[data-card-examinations]').text(data.cards.examinations_count);
                $('[data-card-patients]').text(data.cards.patients_count);
                $('[data-card-low-stock]').text(data.cards.low_stock_count);
                $('[data-card-expired]').text(data.cards.expired_stock_count);
                $('[data-card-over-delivery]').text(data.cards.over_delivery_count || 0);
                $('[data-card-partial-receive]').text(data.cards.partial_receive_count || 0);
                $('[data-card-outstanding-receive]').text(count(data.cards.outstanding_receive_qty || 0, 2));

                renderChart('sales', '[data-chart-sales]', 'Penjualan', data.charts.sales, 'rgba(37, 99, 235, 1)');
                renderChart('revenue', '[data-chart-revenue]', 'Pendapatan', data.charts.revenue, 'rgba(5, 150, 105, 1)');
                renderChart('examinations', '[data-chart-examinations]', 'Pemeriksaan', data.charts.examinations, 'rgba(2, 132, 199, 1)');
                renderChart('patients', '[data-chart-patients]', 'Pasien', data.charts.patients, 'rgba(217, 119, 6, 1)');

                renderRows('[data-table-top-medicines]', data.tables.top_medicines, function (item) {
                    return row(item.name, count(item.quantity || 0) + ' | ' + money(item.total));
                });
                renderRows('[data-table-top-doctors]', data.tables.top_doctors, function (item) {
                    return row(item.name, item.total + ' pemeriksaan');
                });
                renderRows('[data-table-low-stocks]', data.tables.low_stocks, function (item) {
                    return row(item.medicine_name + ' - ' + item.branch_name, count(item.quantity, 2) + ' / min ' + count(item.minimum_stock));
                });
                renderRows('[data-table-expired-stocks]', data.tables.expired_stocks, function (item) {
                    return row(item.medicine_name + ' - ' + item.branch_name, item.expired_at || '-');
                });
                renderRecommendations(data.recommendations || []);
                renderCustomerReturnDashboard(data);
            },
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            updateExportUrls();
            loadSummary();
        }, 250);
    }

    $(function () {
        $('#analytics-from-filter').val(config.from);
        $('#analytics-to-filter').val(config.to);
        $('#analytics-branch-filter, #analytics-from-filter, #analytics-to-filter, #analytics-cashier-filter, #analytics-pharmacist-filter, #analytics-medicine-filter, #analytics-reason-filter, #analytics-status-filter, #analytics-cr-trend-period').on('change input', reloadWithDelay);
        $('[data-analytics-refresh]').on('click', function () {
            updateExportUrls();
            loadSummary();
        });
        updateExportUrls();
        loadSummary();
    });
});
