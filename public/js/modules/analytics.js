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

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function count(value, digits) {
        return window.App?.formatNumber ? window.App.formatNumber(value, digits) : String(value || 0);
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

    function loadSummary() {
        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: {
                branch_id: $('#analytics-branch-filter').val(),
                from: $('#analytics-from-filter').val(),
                to: $('#analytics-to-filter').val(),
            },
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data;
                $('[data-card-sales]').text(data.cards.sales_count);
                $('[data-card-revenue]').text(money(data.cards.revenue_total));
                $('[data-card-examinations]').text(data.cards.examinations_count);
                $('[data-card-patients]').text(data.cards.patients_count);
                $('[data-card-low-stock]').text(data.cards.low_stock_count);
                $('[data-card-expired]').text(data.cards.expired_stock_count);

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
        $('#analytics-branch-filter, #analytics-from-filter, #analytics-to-filter').on('change input', reloadWithDelay);
        updateExportUrls();
        loadSummary();
    });
});
