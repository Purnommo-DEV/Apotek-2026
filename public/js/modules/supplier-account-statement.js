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

    const config = window.SupplierAccountStatementModule || {};
    const palettes = {
        financial: [
            'from-emerald-600 to-emerald-700 text-white',
            'from-blue-600 to-blue-700 text-white',
            'from-amber-500 to-amber-600 text-white',
            'from-slate-700 to-slate-900 text-white',
        ],
        neutral: [
            'border-emerald-200 bg-emerald-50 text-emerald-900',
            'border-blue-200 bg-blue-50 text-blue-900',
            'border-amber-200 bg-amber-50 text-amber-900',
            'border-sky-200 bg-sky-50 text-sky-900',
        ],
    };

    function escapeHtml(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value ?? '').html();
    }

    function number(value) {
        return window.App?.formatNumber ? window.App.formatNumber(value || 0) : String(value || 0);
    }

    function filters() {
        return {
            supplier_id: $('#statement-supplier-id').val() || config.selectedSupplierId || '',
            date_from: $('#statement-date-from').val() || '',
            date_to: $('#statement-date-to').val() || '',
        };
    }

    function queryString() {
        return new URLSearchParams(filters()).toString();
    }

    function reportUrl(baseUrl) {
        const params = queryString();
        return params ? baseUrl + '?' + params : baseUrl;
    }

    function setLoading(isLoading) {
        $('[data-statement-refresh]').prop('disabled', isLoading).toggleClass('opacity-70', isLoading).text(isLoading ? 'Memuat...' : 'Terapkan');
    }

    function updateLinks() {
        const hasSupplier = Boolean(filters().supplier_id);
        const exportPdf = $('[data-statement-export-pdf]');
        const exportExcel = $('[data-statement-export-excel]');

        exportPdf.attr('href', hasSupplier ? reportUrl(config.exportPdfUrl) : '#').toggleClass('pointer-events-none opacity-50', !hasSupplier);
        exportExcel.attr('href', hasSupplier ? reportUrl(config.exportExcelUrl) : '#').toggleClass('pointer-events-none opacity-50', !hasSupplier);
    }

    function metricCard(metric, index, mode) {
        const palette = mode === 'financial' ? palettes.financial : palettes.neutral;
        const style = palette[index % palette.length];
        const isFinancial = mode === 'financial';
        const baseClass = isFinancial
            ? 'rounded border border-white/10 bg-gradient-to-br p-4 shadow-sm ' + style
            : 'rounded border p-4 shadow-sm ' + style;
        const hintClass = isFinancial ? 'text-white/75' : 'text-slate-500';

        return '<div class="' + baseClass + '">' +
            '<p class="text-xs font-bold uppercase tracking-wide">' + escapeHtml(metric.label) + '</p>' +
            '<p class="mt-2 text-xl font-black tracking-tight">' + escapeHtml(metric.value) + '</p>' +
            '<p class="mt-1 text-xs ' + hintClass + '">' + escapeHtml(metric.hint || '') + '</p>' +
            '</div>';
    }

    function renderMetrics(selector, rows, mode) {
        $(selector).html((rows || []).map(function (row, index) {
            return metricCard(row, index, mode);
        }).join(''));
    }

    function renderSupplier(statement) {
        const supplier = statement.supplier || {};
        $('[data-statement-supplier-name]').text(supplier.name || '-');
        $('[data-statement-supplier-code]').text((supplier.code || '-') + ' / ' + (supplier.email || '-'));
        $('[data-statement-supplier-status]').text(supplier.status_label || '-');
        $('[data-statement-supplier-pic]').text(supplier.pic_name || '-');
        $('[data-statement-supplier-contact]').text(supplier.contact || '-');
        $('[data-statement-period]').text(statement.period?.label || '-');
        $('[data-statement-generated-at]').text(statement.generated_at || '-');
        $('[data-statement-generated-by]').text(statement.generated_by || '-');
    }

    function renderPurchaseReturn(statement) {
        const purchaseRows = (statement.purchase_summary || []).map(function (row, index) {
            return metricCard(row, index, 'neutral');
        }).join('');
        const returnRows = (statement.return_summary || []).map(function (row, index) {
            return metricCard(row, index + 2, 'neutral');
        }).join('');

        $('[data-statement-purchase-return]').html(purchaseRows + returnRows);
    }

    function renderAging(rows) {
        const html = (rows || []).map(function (row) {
            return '<div class="rounded border border-slate-200 bg-slate-50 p-3">' +
                '<p class="text-xs font-bold uppercase text-slate-500">' + escapeHtml(row.label) + '</p>' +
                '<p class="mt-2 text-base font-black text-slate-900">' + escapeHtml(row.amount_label) + '</p>' +
                '<p class="mt-1 text-xs font-semibold text-slate-500">' + escapeHtml(row.count_label) + '</p>' +
                '</div>';
        }).join('');

        $('[data-statement-aging]').html(html);
    }

    function renderTimeline(rows) {
        const html = (rows || []).map(function (row) {
            return '<div class="border-l-4 border-emerald-500 pl-3">' +
                '<div class="flex items-center justify-between gap-3">' +
                    '<p class="font-bold text-slate-900">' + escapeHtml(row.label) + '</p>' +
                    '<span class="text-xs font-semibold text-slate-500">' + escapeHtml(row.date) + '</span>' +
                '</div>' +
                '<p class="mt-1 text-sm text-slate-600">' + escapeHtml(row.description) + '</p>' +
            '</div>';
        }).join('');

        $('[data-statement-timeline]').html(html);
    }

    function renderLedger(rows) {
        const html = (rows || []).map(function (row) {
            return '<tr class="border-b border-slate-100 hover:bg-slate-50">' +
                '<td class="px-3 py-3">' + escapeHtml(row.entry_date) + '</td>' +
                '<td class="px-3 py-3 font-semibold text-slate-900">' + escapeHtml(row.document) + '</td>' +
                '<td class="px-3 py-3">' + escapeHtml(row.entry_type) + '</td>' +
                '<td class="px-3 py-3">' + escapeHtml(row.notes) + '</td>' +
                '<td class="px-3 py-3 text-right font-semibold text-rose-700">' + escapeHtml(row.debit_amount_label) + '</td>' +
                '<td class="px-3 py-3 text-right font-semibold text-emerald-700">' + escapeHtml(row.credit_amount_label) + '</td>' +
                '<td class="px-3 py-3 text-right font-black text-slate-900">' + escapeHtml(row.running_balance_label) + '</td>' +
            '</tr>';
        }).join('');

        $('[data-statement-ledger]').html(html || '<tr><td colspan="7" class="px-3 py-8 text-center text-slate-500">Belum ada ledger credit note untuk supplier ini.</td></tr>');
    }

    function renderActions(rows) {
        const html = (rows || []).map(function (row) {
            return '<a class="block rounded border border-slate-200 px-3 py-2 text-sm font-bold text-slate-700 hover:border-emerald-300 hover:bg-emerald-50 hover:text-emerald-700" href="' + escapeHtml(row.url) + '">' +
                escapeHtml(row.label) +
            '</a>';
        }).join('');

        $('[data-statement-actions]').html(html || '<p class="text-sm text-slate-500">Tidak ada quick action untuk permission saat ini.</p>');
    }

    function renderAnalytics(context) {
        const rows = [
            ['Revenue Periode Sistem', context?.revenue_total_label || 'Rp 0'],
            ['Low Stock', number(context?.low_stock_count || 0)],
            ['Expired Stock', number(context?.expired_stock_count || 0)],
        ];

        $('[data-statement-analytics]').html(rows.map(function (row) {
            return '<div class="flex items-center justify-between rounded border border-slate-100 px-3 py-2">' +
                '<span class="text-slate-500">' + escapeHtml(row[0]) + '</span>' +
                '<strong class="text-slate-900">' + escapeHtml(row[1]) + '</strong>' +
            '</div>';
        }).join(''));
    }

    function render(statement) {
        renderSupplier(statement);
        renderMetrics('[data-statement-financial]', statement.financial_summary || [], 'financial');
        renderPurchaseReturn(statement);
        renderMetrics('[data-statement-credit-note]', statement.credit_note_summary || [], 'neutral');
        renderAging(statement.aging || []);
        renderTimeline(statement.timeline || []);
        renderLedger(statement.credit_note_ledger || []);
        renderActions(statement.quick_actions || []);
        renderAnalytics(statement.analytics_context || {});
        updateLinks();
    }

    function loadStatement() {
        if (!filters().supplier_id) {
            updateLinks();
            return;
        }

        setLoading(true);
        $.get(config.summaryUrl, filters())
            .done(function (response) {
                render(response.data || {});
            })
            .fail(function (xhr) {
                const message = xhr.responseJSON?.message || 'Gagal memuat Supplier Account Statement.';
                if (window.toastr) {
                    window.toastr.error(message);
                    return;
                }
                alert(message);
            })
            .always(function () {
                setLoading(false);
            });
    }

    function openReport(baseUrl) {
        if (!filters().supplier_id) {
            return;
        }

        window.open(reportUrl(baseUrl), '_blank', 'noopener');
    }

    $(function () {
        if (!config.summaryUrl || !$('#statement-supplier-id').length) {
            return;
        }

        $('#statement-supplier-id').val(config.selectedSupplierId || $('#statement-supplier-id option:first').val());
        $('#statement-date-from').val(config.dateFrom || $('#statement-date-from').val());
        $('#statement-date-to').val(config.dateTo || $('#statement-date-to').val());

        $('[data-statement-refresh]').on('click', loadStatement);
        $('[data-statement-preview]').on('click', function () { openReport(config.previewUrl); });
        $('[data-statement-print]').on('click', function () { openReport(config.printUrl); });
        $('#statement-supplier-id, #statement-date-from, #statement-date-to').on('change', loadStatement);

        updateLinks();
        loadStatement();
    });
});
