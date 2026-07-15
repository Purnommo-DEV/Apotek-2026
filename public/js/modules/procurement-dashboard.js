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

    const config = window.ProcurementDashboardModule || {};
    let trendChart = null;
    let activeRequest = null;
    let filterTimer = null;
    let period = config.defaults?.period || 'daily';

    const toneStyles = {
        blue: ['border-blue-200', 'bg-blue-50', 'text-blue-700', 'bg-blue-500'],
        indigo: ['border-indigo-200', 'bg-indigo-50', 'text-indigo-700', 'bg-indigo-500'],
        emerald: ['border-emerald-200', 'bg-emerald-50', 'text-emerald-700', 'bg-emerald-500'],
        cyan: ['border-cyan-200', 'bg-cyan-50', 'text-cyan-700', 'bg-cyan-500'],
        teal: ['border-teal-200', 'bg-teal-50', 'text-teal-700', 'bg-teal-500'],
        amber: ['border-amber-200', 'bg-amber-50', 'text-amber-700', 'bg-amber-500'],
        yellow: ['border-yellow-200', 'bg-yellow-50', 'text-yellow-700', 'bg-yellow-500'],
        violet: ['border-violet-200', 'bg-violet-50', 'text-violet-700', 'bg-violet-500'],
        rose: ['border-rose-200', 'bg-rose-50', 'text-rose-700', 'bg-rose-500'],
        slate: ['border-slate-200', 'bg-slate-50', 'text-slate-700', 'bg-slate-500'],
    };

    function escapeHtml(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value ?? '').html();
    }

    function number(value, digits) {
        return window.App?.formatNumber ? window.App.formatNumber(value || 0, digits) : Number(value || 0).toLocaleString('id-ID', { maximumFractionDigits: digits ?? 2 });
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value || 0) : 'Rp' + number(value || 0, 2);
    }

    function metricValue(metric) {
        const value = Number(metric?.value || 0);

        return metric?.format === 'money' ? money(value) : number(value, Number.isInteger(value) ? 0 : 2);
    }

    function tone(metric, index) {
        const fallback = ['blue', 'indigo', 'emerald', 'cyan', 'teal', 'amber', 'violet', 'rose', 'slate'];
        return toneStyles[metric?.tone] ? metric.tone : fallback[index % fallback.length];
    }

    function empty(message) {
        return '<p class="py-5 text-center text-sm text-slate-500">' + escapeHtml(message || 'Belum ada data pada periode ini.') + '</p>';
    }

    function filters() {
        return {
            branch_id: $('[data-proc-branch]').val() || '',
            from: $('[data-proc-from]').val() || config.defaults?.from || '',
            to: $('[data-proc-to]').val() || config.defaults?.to || '',
            period: period,
        };
    }

    function queryString() {
        const params = new URLSearchParams(filters());
        return params.toString();
    }

    function updateActionUrls() {
        const query = queryString();
        $('[data-proc-export-excel]').attr('href', config.exportExcelUrl + '?' + query);
        $('[data-proc-export-pdf]').attr('href', config.exportPdfUrl + '?' + query);
        $('[data-proc-preview]').attr('href', config.previewUrl + '?' + query);
        $('[data-proc-print]').attr('href', config.printUrl + '?' + query);
    }

    function renderExecutive(items) {
        const html = (items || []).map(function (item, index) {
            const palette = toneStyles[tone(item, index)] || toneStyles.slate;
            return '<article class="min-h-32 rounded-lg border bg-white p-4 shadow-sm ' + palette[0] + '">' +
                '<div class="flex items-start justify-between gap-3">' +
                    '<p class="text-xs font-semibold leading-5 text-slate-600">' + escapeHtml(item.label) + '</p>' +
                    '<span class="size-2.5 shrink-0 rounded-full ' + palette[3] + '"></span>' +
                '</div>' +
                '<p class="mt-3 break-words text-xl font-bold text-slate-950">' + escapeHtml(metricValue(item)) + '</p>' +
                '<p class="mt-2 text-xs leading-5 text-slate-500">' + escapeHtml(item.caption || '') + '</p>' +
            '</article>';
        }).join('');
        $('[data-proc-executive]').html(html || empty());
    }

    function renderCompactMetrics(selector, items) {
        const html = (items || []).map(function (item, index) {
            const palette = toneStyles[tone(item, index)] || toneStyles.slate;
            return '<div class="min-h-20 min-w-0 rounded-lg border p-3 ' + palette[0] + ' ' + palette[1] + '">' +
                '<p class="break-words text-xs font-semibold text-slate-600">' + escapeHtml(item.label) + '</p>' +
                '<p class="mt-2 break-words text-sm font-bold text-slate-950">' + escapeHtml(metricValue(item)) + '</p>' +
            '</div>';
        }).join('');
        $(selector).html(html || empty());
    }

    function renderPipeline(items) {
        const html = (items || []).map(function (item, index) {
            const palette = toneStyles[tone(item, index)] || toneStyles.slate;
            const progress = Math.max(0, Math.min(100, Number(item.progress || 0)));
            return '<article class="relative min-h-40 rounded-lg border bg-white p-4 ' + palette[0] + '">' +
                '<div class="flex items-center justify-between gap-2">' +
                    '<span class="flex size-8 items-center justify-center rounded-full text-xs font-bold ' + palette[1] + ' ' + palette[2] + '">' + (index + 1) + '</span>' +
                    '<span class="text-xs font-semibold ' + palette[2] + '">' + escapeHtml(number(progress, 1)) + '%</span>' +
                '</div>' +
                '<h3 class="mt-3 text-sm font-bold leading-5 text-slate-950">' + escapeHtml(item.label) + '</h3>' +
                '<p class="mt-1 text-xs text-slate-500">' + escapeHtml(number(item.completed || 0, 0)) + ' selesai dari ' + escapeHtml(number(item.total || 0, 0)) + '</p>' +
                '<div class="mt-4 h-1.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full ' + palette[3] + '" style="width:' + progress + '%"></div></div>' +
            '</article>';
        }).join('');
        $('[data-proc-pipeline]').html(html || empty());
    }

    function renderModules(modules) {
        const html = (modules || []).map(function (module, index) {
            const palette = toneStyles[tone(module, index)] || toneStyles.slate;
            const rows = (module.items || []).map(function (item) {
                return '<div class="flex min-h-9 items-center justify-between gap-3 border-t border-slate-100 py-2 first:border-t-0">' +
                    '<span class="text-xs font-medium text-slate-600">' + escapeHtml(item.label) + '</span>' +
                    '<span class="shrink-0 rounded border px-2 py-1 text-xs font-bold ' + palette[0] + ' ' + palette[1] + ' ' + palette[2] + '">' + escapeHtml(number(item.value || 0, 0)) + '</span>' +
                '</div>';
            }).join('');
            return '<article class="min-h-56 rounded-lg border bg-white p-4 shadow-sm ' + palette[0] + '">' +
                '<div class="flex items-center gap-3"><span class="size-2.5 rounded-full ' + palette[1].replace('50', '500') + '"></span><h3 class="text-sm font-bold text-slate-950">' + escapeHtml(module.label) + '</h3></div>' +
                '<div class="mt-3">' + rows + '</div>' +
            '</article>';
        }).join('');
        $('[data-proc-modules]').html(html || empty());
    }

    function renderTrend(trend) {
        const canvas = document.querySelector('[data-proc-trend]');
        if (!canvas || typeof window.Chart !== 'function') {
            return;
        }
        if (trendChart) {
            trendChart.destroy();
        }
        trendChart = new window.Chart(canvas, {
            type: 'line',
            data: {
                labels: trend?.labels || [],
                datasets: (trend?.series || []).map(function (series) {
                    return {
                        label: series.label,
                        data: series.data || [],
                        borderColor: series.color,
                        backgroundColor: series.color,
                        borderWidth: 2,
                        pointRadius: 2,
                        pointHoverRadius: 5,
                        tension: 0.28,
                        fill: false,
                    };
                }),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true, padding: 16 } },
                    tooltip: { enabled: true },
                },
                scales: {
                    x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 12 } },
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(148, 163, 184, 0.16)' } },
                },
            },
        });
    }

    function renderSuppliers(items) {
        const html = (items || []).map(function (item) {
            return '<tr class="text-slate-700">' +
                '<td class="px-3 py-3"><p class="font-semibold text-slate-950">' + escapeHtml(item.supplier_name) + '</p><p class="mt-1 text-xs text-slate-500">' + escapeHtml(item.performance_label || '-') + '</p></td>' +
                '<td class="px-3 py-3 text-right"><p class="font-semibold">' + escapeHtml(money(item.purchase_total)) + '</p><p class="mt-1 text-xs text-slate-500">' + escapeHtml(number(item.purchase_count, 0)) + ' PO</p></td>' +
                '<td class="px-3 py-3 text-right font-semibold">' + escapeHtml(item.average_lead_time_label || '-') + '</td>' +
                '<td class="px-3 py-3 text-right font-semibold">' + escapeHtml(item.on_time_delivery_label || '-') + '</td>' +
                '<td class="px-3 py-3 text-right"><p class="font-semibold">' + escapeHtml(item.return_rate_label || '-') + '</p><p class="mt-1 text-xs text-slate-500">' + escapeHtml(number(item.supplier_returns, 0)) + ' dokumen</p></td>' +
                '<td class="px-3 py-3 text-right font-semibold text-indigo-700">' + escapeHtml(item.rating_label || '-') + '</td>' +
            '</tr>';
        }).join('');
        $('[data-proc-suppliers]').html(html || '<tr><td colspan="6">' + empty() + '</td></tr>');
    }

    function renderAging(items) {
        const maximum = Math.max.apply(null, (items || []).map(function (item) { return Number(item.amount || 0); }).concat([1]));
        const html = (items || []).map(function (item, index) {
            const palette = toneStyles[tone(item, index)] || toneStyles.slate;
            const width = Math.max(3, Math.round((Number(item.amount || 0) / maximum) * 100));
            return '<div>' +
                '<div class="flex items-center justify-between gap-3 text-xs"><span class="font-semibold text-slate-700">' + escapeHtml(item.label) + '</span><span class="font-bold text-slate-950">' + escapeHtml(number(item.value, 0)) + ' invoice</span></div>' +
                '<div class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full ' + palette[1].replace('50', '500') + '" style="width:' + width + '%"></div></div>' +
                '<p class="mt-1 text-right text-xs text-slate-500">' + escapeHtml(money(item.amount || 0)) + '</p>' +
            '</div>';
        }).join('');
        $('[data-proc-aging]').html(html || empty());
    }

    function renderProductList(selector, items, mode) {
        const html = (items || []).map(function (item, index) {
            const primary = mode === 'stockouts' ? number(item.events || 0, 0) + ' kejadian' : number(item.quantity || 0, 2) + ' unit';
            const secondary = mode === 'stockouts' ? (item.document_count_label || '') : money(item.value || 0);
            return '<div class="flex min-h-16 items-center gap-3 py-3">' +
                '<span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-xs font-bold text-slate-600">' + (index + 1) + '</span>' +
                '<div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold text-slate-950" title="' + escapeHtml(item.product_name) + '">' + escapeHtml(item.product_name) + '</p><p class="mt-1 text-xs text-slate-500">' + escapeHtml(item.document_count_label || secondary) + '</p></div>' +
                '<div class="shrink-0 text-right"><p class="text-xs font-bold text-slate-800">' + escapeHtml(primary) + '</p>' + (mode === 'stockouts' ? '' : '<p class="mt-1 text-xs text-slate-500">' + escapeHtml(secondary) + '</p>') + '</div>' +
            '</div>';
        }).join('');
        $(selector).html(html || empty());
    }

    function renderStock(stock) {
        const badges = [
            ['Produk Minimum', stock?.minimum_count || 0, 'amber'],
            ['Produk Habis', stock?.out_count || 0, 'rose'],
            ['Overstock', stock?.over_count || 0, 'blue'],
        ].map(function (item) {
            const palette = toneStyles[item[2]];
            return '<span class="rounded-lg border px-3 py-1.5 text-xs font-semibold ' + palette.join(' ') + '">' + escapeHtml(item[0]) + ': ' + escapeHtml(number(item[1], 0)) + '</span>';
        }).join('');
        $('[data-proc-stock-summary]').html(badges);

        const rows = (stock?.items || []).map(function (item) {
            const palette = item.status === 'out' ? toneStyles.rose : (item.status === 'over' ? toneStyles.blue : toneStyles.amber);
            return '<tr>' +
                '<td class="px-3 py-3"><p class="font-semibold text-slate-950">' + escapeHtml(item.product_name) + '</p><p class="mt-1 text-xs text-slate-500">' + escapeHtml(item.code || '-') + '</p></td>' +
                '<td class="px-3 py-3 text-right font-semibold">' + escapeHtml(number(item.quantity, 2)) + '</td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(number(item.minimum_stock, 2)) + '</td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(number(item.maximum_stock, 2)) + '</td>' +
                '<td class="px-3 py-3"><span class="rounded border px-2 py-1 text-xs font-semibold ' + palette.join(' ') + '">' + escapeHtml(item.status_label) + '</span></td>' +
            '</tr>';
        }).join('');
        $('[data-proc-stock-items]').html(rows || '<tr><td colspan="5">' + empty('Tidak ada stok yang memerlukan perhatian.') + '</td></tr>');
    }

    function renderInformation(selector, items) {
        const toneMap = { success: 'emerald', info: 'blue', warning: 'amber', danger: 'rose' };
        const html = (items || []).map(function (item) {
            const palette = toneStyles[toneMap[item.tone] || 'slate'];
            return '<article class="rounded-lg border p-4 ' + palette[0] + ' ' + palette[1] + '">' +
                '<h3 class="text-sm font-bold ' + palette[2] + '">' + escapeHtml(item.title) + '</h3>' +
                '<p class="mt-2 text-sm leading-6 text-slate-700">' + escapeHtml(item.message) + '</p>' +
            '</article>';
        }).join('');
        $(selector).html(html || empty());
    }

    function render(data) {
        renderExecutive(data.executive);
        renderCompactMetrics('[data-proc-today]', data.today);
        renderCompactMetrics('[data-proc-month]', data.month);
        renderPipeline(data.pipeline);
        renderModules(data.modules);
        renderCompactMetrics('[data-proc-outstanding]', data.outstanding);
        renderCompactMetrics('[data-proc-payment-health]', data.payment_health);
        renderTrend(data.trend);
        renderSuppliers(data.supplier_performance);
        renderAging(data.invoice_aging);
        renderProductList('[data-proc-products-purchased]', data.top_products?.purchased, 'purchased');
        renderProductList('[data-proc-products-returned]', data.top_products?.returned, 'returned');
        renderProductList('[data-proc-products-stockouts]', data.top_products?.stockouts, 'stockouts');
        renderStock(data.stock);
        renderInformation('[data-proc-insights]', data.insights);
        renderInformation('[data-proc-recommendations]', data.recommendations);
        $('[data-proc-meta]').text((data.meta?.branch_name || 'Semua Cabang') + ' | ' + (data.meta?.from || '-') + ' s.d. ' + (data.meta?.to || '-'));
    }

    function showError(message) {
        $('[data-proc-error]').removeClass('hidden').text(message || 'Dashboard tidak dapat dimuat.');
    }

    function load() {
        const current = filters();
        updateActionUrls();
        $('[data-proc-error]').addClass('hidden').text('');
        if (current.from && current.to && current.from > current.to) {
            showError('Tanggal awal tidak boleh melewati tanggal akhir.');
            return;
        }
        if (activeRequest) {
            activeRequest.abort();
        }
        $('[data-proc-loading]').removeClass('hidden');
        $('[data-proc-content]').addClass('hidden');
        $('[data-proc-refresh]').prop('disabled', true).addClass('opacity-50');

        activeRequest = $.get(config.summaryUrl, current)
            .done(function (response) {
                render(response.data || {});
                $('[data-proc-content]').removeClass('hidden');
            })
            .fail(function (xhr, status) {
                if (status === 'abort') {
                    return;
                }
                const errors = xhr.responseJSON?.errors;
                const firstError = errors ? Object.values(errors).flat()[0] : null;
                showError(firstError || xhr.responseJSON?.message || 'Dashboard Procurement tidak dapat dimuat.');
            })
            .always(function () {
                $('[data-proc-loading]').addClass('hidden');
                $('[data-proc-refresh]').prop('disabled', false).removeClass('opacity-50');
                activeRequest = null;
            });
    }

    function scheduleLoad() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(load, 250);
    }

    $(document)
        .on('change', '[data-proc-branch], [data-proc-from], [data-proc-to]', scheduleLoad)
        .on('click', '[data-proc-refresh]', load)
        .on('click', '[data-proc-period]', function () {
            period = String($(this).data('proc-period') || 'daily');
            $('[data-proc-period]').removeClass('bg-slate-950 text-white').addClass('bg-white text-slate-600');
            $(this).removeClass('bg-white text-slate-600').addClass('bg-slate-950 text-white');
            load();
        });

    updateActionUrls();
    load();
});
