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

    const config = window.PurchaseModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-purchase-modal]');
    const $detailModal = $('[data-purchase-detail-modal]');
    const $receiveModal = $('[data-purchase-receive-modal]');
    const $form = $('[data-purchase-form]');
    const $receiveForm = $('[data-purchase-receive-form]');
    const $method = $('[data-purchase-method]');
    const $items = $('[data-purchase-items]');
    const itemTemplate = $('[data-purchase-item-template]').html();
    const $procurementLetter = $('#purchase-procurement-letter-id');

    let table = null;
    let filterTimer = null;
    let itemIndex = 0;
    let purchasePreviewTimer = null;
    let purchasePreviewRequest = null;
    let procurementLetterTouched = false;
    let activeDetailPurchaseId = null;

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

    function purchaseUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function purchaseActionUrl(id, action) {
        return purchaseUrl(id) + '/' + action;
    }

    function productInsightUrl(template, id) {
        return String(template || '').replace('__ID__', encodeURIComponent(id));
    }

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function exportActionLinks(target, id) {
        if (!config.canUniversalExport || !id) {
            return '-';
        }

        return '<div class="flex flex-wrap gap-1">' +
            '<a href="' + universalExportUrl(target, id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>' +
            '<a href="' + universalExportUrl(target, id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>' +
        '</div>';
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function setNumericValue($input, value) {
        if ($input?.jquery && $input.length > 1) {
            $input.each(function () {
                setNumericValue($(this), value);
            });
            return;
        }

        if (window.App?.numeric) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function numericValue($input) {
        if (window.App?.numeric) {
            return window.App.numeric.number($input);
        }

        const raw = String($input.val() || '').replace(/\./g, '').replace(',', '.');

        return Number(raw) || 0;
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function formatNumberValue(value, digits = 2) {
        return window.App?.formatNumber ? window.App.formatNumber(Number(value || 0), digits) : String(value || 0);
    }

    function formatDateValue(value) {
        return window.App?.formatDate ? window.App.formatDate(value) : (value || '-');
    }

    function selectedProductTypes() {
        const types = [];

        $items.find('select[name$="[medicine_id]"]').each(function () {
            const type = $(this).find('option:selected').data('product-type');

            if (type && !types.includes(type)) {
                types.push(type);
            }
        });

        return types;
    }

    function letterSupportsTypes(letter, types) {
        const supported = letter?.product_types || [];

        return types.every(function (type) {
            return supported.includes(type);
        });
    }

    function defaultProcurementLetterId(types) {
        const defaults = config.procurementLetterDefaults || {};
        const letters = config.procurementLetters || [];

        if (!types.length) {
            return Object.values(defaults)[0] || '';
        }

        for (const type of types) {
            const candidate = defaults[type];
            const letter = letters.find(function (item) { return Number(item.id) === Number(candidate); });

            if (candidate && (!letter || letterSupportsTypes(letter, types))) {
                return candidate;
            }
        }

        const compatible = letters.find(function (letter) {
            return letterSupportsTypes(letter, types);
        });

        return compatible?.id || '';
    }

    function syncDefaultProcurementLetter(force = false) {
        if (!$procurementLetter.length || (procurementLetterTouched && !force)) {
            return;
        }

        $procurementLetter.val(defaultProcurementLetterId(selectedProductTypes()));
    }

    function taxModeLabel(mode) {
        return {
            include: 'Include Tax',
            exclude: 'Exclude Tax',
            none: 'Non Tax',
        }[mode] || 'Default System';
    }

    function effectivePurchaseTaxMode() {
        if (config.purchaseTax?.enabled === false) {
            return 'none';
        }

        const $supplier = $('#purchase-supplier-id').find('option:selected');
        const supplierMode = config.purchaseTax?.overrideEnabled === false ? null : $supplier.data('tax-mode');

        return supplierMode || config.purchaseTax?.policy || 'exclude';
    }

    function supplierIsPkp() {
        return Number($('#purchase-supplier-id').find('option:selected').data('pkp') || 0) === 1;
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const name = String(field).split('.').reduce(function (carry, part, index) {
                return index === 0 ? part : carry + '[' + part + ']';
            }, '');
            const $input = $targetForm.find('[name="' + name + '"]').first();
            const $fallback = $targetForm.find('[data-error-for="' + field.split('.')[0] + '"]');

            ($error.length ? $error : $fallback).text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($targetForm, isLoading) {
        const $button = $targetForm.find('[type="submit"]');
        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function emptyRow(colspan, message) {
        return '<tr><td colspan="' + colspan + '" class="px-2 py-3 text-gray-500">' + escapeHtml(message) + '</td></tr>';
    }

    function clearMedicineInsights($row) {
        $row.find('[data-purchase-market-insight]').addClass('hidden');
        $row.find('[data-purchase-comparison-status], [data-purchase-history-status]').text('Pilih produk');
        $row.find('[data-purchase-comparison-body]').html(emptyRow(6, 'Pilih produk untuk melihat supplier.'));
        $row.find('[data-purchase-history-body]').html(emptyRow(6, 'Pilih produk untuk melihat histori.'));
    }

    function setMedicineInsightLoading($row) {
        $row.find('[data-purchase-market-insight]').removeClass('hidden');
        $row.find('[data-purchase-comparison-status], [data-purchase-history-status]').text('Memuat...');
        $row.find('[data-purchase-comparison-body]').html(emptyRow(6, 'Memuat supplier comparison...'));
        $row.find('[data-purchase-history-body]').html(emptyRow(6, 'Memuat price history...'));
    }

    function renderSupplierComparison($row, suppliers) {
        const $body = $row.find('[data-purchase-comparison-body]');
        const $status = $row.find('[data-purchase-comparison-status]');

        if (!suppliers.length) {
            $status.text('Belum ada histori');
            $body.html(emptyRow(6, 'Belum ada data supplier untuk produk ini.'));
            return;
        }

        $status.text(suppliers.length + ' supplier');
        $body.html(suppliers.map(function (supplier) {
            const supplierLabel = [supplier.supplier_code, supplier.supplier_name].filter(Boolean).join(' - ') || '-';
            const favorite = supplier.is_favorite
                ? '<span class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-bold text-amber-700">Favorit</span>'
                : '';
            const price = supplier.last_purchase_price ?? '';

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-2 py-2 font-medium text-gray-800">' + escapeHtml(supplierLabel) + favorite + '<div class="text-[11px] text-gray-500">' + escapeHtml(supplier.last_purchase_date_label || '-') + '</div></td>' +
                '<td class="px-2 py-2">' + escapeHtml(supplier.last_purchase_price_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(supplier.average_purchase_price_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(supplier.lowest_purchase_price_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(supplier.lead_time_days ?? 0) + ' hari</td>' +
                '<td class="px-2 py-2"><button type="button" data-purchase-use-supplier data-supplier-id="' + escapeHtml(supplier.supplier_id) + '" data-price="' + escapeHtml(price) + '" class="rounded border border-blue-200 px-2 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-50">Pakai</button></td>' +
                '</tr>';
        }).join(''));
    }

    function renderPriceHistory($row, histories) {
        const $body = $row.find('[data-purchase-history-body]');
        const $status = $row.find('[data-purchase-history-status]');

        if (!histories.length) {
            $status.text('Belum ada histori');
            $body.html(emptyRow(6, 'Belum ada histori harga untuk produk ini.'));
            return;
        }

        $status.text(histories.length + ' histori terakhir');
        $body.html(histories.map(function (history) {
            const supplierLabel = [history.supplier_code, history.supplier_name].filter(Boolean).join(' - ') || '-';

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-2 py-2">' + escapeHtml(history.effective_date_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(supplierLabel) + '<div class="text-[11px] text-gray-500">' + escapeHtml(history.changed_by_name || '-') + '</div></td>' +
                '<td class="px-2 py-2">' + escapeHtml(history.old_purchase_price_label || '-') + '</td>' +
                '<td class="px-2 py-2 font-medium text-gray-800">' + escapeHtml(history.new_purchase_price_label || '-') + '</td>' +
                '<td class="px-2 py-2 text-emerald-700">' + escapeHtml(history.recommended_selling_price_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(history.purchase_number || '-') + '</td>' +
                '</tr>';
        }).join(''));
    }

    function loadMedicineInsights($row, medicineId) {
        if (!medicineId) {
            clearMedicineInsights($row);
            return;
        }

        setMedicineInsightLoading($row);

        $.ajax({
            url: productInsightUrl(config.supplierComparisonUrl, medicineId),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                renderSupplierComparison($row, response.data || []);
            },
            error: function () {
                $row.find('[data-purchase-comparison-status]').text('Gagal');
                $row.find('[data-purchase-comparison-body]').html(emptyRow(6, 'Gagal memuat supplier comparison.'));
            },
        });

        $.ajax({
            url: productInsightUrl(config.priceHistoryUrl, medicineId),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                renderPriceHistory($row, response.data || []);
            },
            error: function () {
                $row.find('[data-purchase-history-status]').text('Gagal');
                $row.find('[data-purchase-history-body]').html(emptyRow(6, 'Gagal memuat price history.'));
            },
        });
    }

    function badge(value) {
        const classes = {
            Draft: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Submitted: 'bg-blue-50 text-blue-700 border-blue-200',
            Approved: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            Ordered: 'bg-sky-50 text-sky-700 border-sky-200',
            'Partially Received': 'bg-amber-50 text-amber-700 border-amber-200',
            'Fully Received': 'bg-green-50 text-green-700 border-green-200',
            Closed: 'bg-slate-50 text-slate-700 border-slate-200',
            Menunggu: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Disetujui: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            'Dikirim ke Supplier': 'bg-sky-50 text-sky-700 border-sky-200',
            Selesai: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderWorkflowTimeline($target, timeline) {
        const items = timeline?.length ? timeline : (config.workflowTimeline || []);

        $target.html(items.map(function (item) {
            const stateClass = item.is_active
                ? 'border-blue-500 bg-white text-blue-800 shadow-sm'
                : (item.is_completed ? 'border-emerald-200 bg-white text-emerald-800' : 'border-gray-200 bg-white text-gray-500');
            const dotClass = item.is_active
                ? 'bg-blue-600'
                : (item.is_completed ? 'bg-emerald-500' : 'bg-gray-300');

            return '<div class="rounded border px-3 py-2 ' + stateClass + '">' +
                '<div class="flex items-center gap-2">' +
                    '<span class="size-2 rounded-full ' + dotClass + '"></span>' +
                    '<span class="text-xs font-semibold">' + escapeHtml(item.label || '-') + '</span>' +
                '</div>' +
            '</div>';
        }).join(''));
    }

    function renderStatusHistory(histories) {
        const rows = (histories || []).map(function (history) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(history.changed_at || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(history.from_status_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(history.to_status_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(history.user_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(history.notes || '-') + '</td>' +
            '</tr>';
        });

        $('[data-purchase-detail-status-history]').html(rows.join('') || '<tr><td colspan="5" class="px-3 py-3 text-gray-500">Belum ada status history.</td></tr>');
    }

    function renderReceiveHistory(receipts) {
        const rows = (receipts || []).map(function (receipt) {
            const notes = [
                receipt.notes || '-',
                (receipt.attachments || []).length ? (receipt.attachments || []).length + ' lampiran' : null,
            ].filter(Boolean).join(' | ');

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.receipt_date_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(receipt.receipt_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.supplier_invoice_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.delivery_note_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.total_received_qty_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.total_returned_qty_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.total_returnable_qty_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.received_by_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(notes) + '</td>' +
                '<td class="px-3 py-2">' + exportActionLinks('receives', receipt.id) + '</td>' +
            '</tr>';
        });

        $('[data-purchase-detail-receive-history]').html(rows.join('') || '<tr><td colspan="10" class="px-3 py-3 text-gray-500">Belum ada receive history.</td></tr>');
    }

    function renderReturnHistory(returns) {
        const rows = (returns || []).map(function (returnOrder) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(returnOrder.return_date_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(returnOrder.return_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(returnOrder.goods_receipt_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(returnOrder.item_count ?? 0) + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(returnOrder.quantity_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(returnOrder.subtotal_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + badge(returnOrder.status_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + exportActionLinks('supplier-returns', returnOrder.id) + '</td>' +
            '</tr>';
        });

        $('[data-purchase-detail-return-history]').html(rows.join('') || '<tr><td colspan="8" class="px-3 py-3 text-gray-500">Belum ada supplier return.</td></tr>');
    }

    function reconciliationStatusClass(status) {
        return {
            matched: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            partial_match: 'border-amber-200 bg-amber-50 text-amber-700',
            mismatch: 'border-rose-200 bg-rose-50 text-rose-700',
            pending: 'border-slate-200 bg-slate-50 text-slate-700',
        }[status] || 'border-slate-200 bg-slate-50 text-slate-700';
    }

    function reconciliationBadge(status, label) {
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-semibold ' + reconciliationStatusClass(status) + '">' + escapeHtml(label || '-') + '</span>';
    }

    function renderReconciliation(reconciliation) {
        const summary = reconciliation?.summary || {};
        const $status = $('[data-purchase-reconciliation-status]');
        const warnings = summary.warnings || [];

        $status
            .attr('class', 'rounded border px-2 py-1 text-xs font-semibold ' + reconciliationStatusClass(summary.status))
            .text(summary.status_label || 'Pending');
        $('[data-purchase-reconciliation-total-item]').text(summary.total_item ?? 0);
        $('[data-purchase-reconciliation-qty-purchase]').text(summary.total_qty_purchase_label || '0.00');
        $('[data-purchase-reconciliation-qty-receive]').text(summary.total_qty_receive_label || '0.00');
        $('[data-purchase-reconciliation-qty-invoice]').text(summary.total_qty_invoice_label || '-');
        $('[data-purchase-reconciliation-qty-difference]').text(summary.total_qty_difference_label || '-');
        $('[data-purchase-reconciliation-value-difference]').text(summary.total_value_difference_label || '-');
        $('[data-purchase-reconciliation-warnings]')
            .toggleClass('hidden', warnings.length === 0)
            .text(warnings.join(' '));

        const detailRows = (reconciliation?.details || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_purchase_label || '0.00') + ' ' + escapeHtml(item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_receive_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_invoice_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.price_purchase_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.price_invoice_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.discount_purchase_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.tax_purchase_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_difference_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.price_difference_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + reconciliationBadge(item.status, item.status_label) + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.notes || '-') + '</td>' +
            '</tr>';
        });
        $('[data-purchase-reconciliation-details]').html(detailRows.join('') || '<tr><td colspan="12" class="px-3 py-3 text-gray-500">Belum ada detail reconciliation.</td></tr>');

        const historyRows = (reconciliation?.history || []).map(function (history) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(history.created_at_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + reconciliationBadge(history.status, history.status_label) + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(history.user_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(history.notes || history.description || '-') + '</td>' +
            '</tr>';
        });
        $('[data-purchase-reconciliation-history]').html(historyRows.join('') || '<tr><td colspan="4" class="px-3 py-3 text-gray-500">Belum ada history verifikasi.</td></tr>');
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-purchase-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (config.canUniversalExport && config.universalExportBaseUrl) {
            buttons.push('<a href="' + universalExportUrl('purchases', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
            buttons.push('<a href="' + universalExportUrl('purchases', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');
        }

        if (row.can_edit) {
            buttons.push('<button type="button" data-purchase-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_submit) {
            buttons.push('<button type="button" data-purchase-workflow="submit" data-purchase-workflow-id="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Submit</button>');
        }

        if (row.can_approve) {
            buttons.push('<button type="button" data-purchase-workflow="approve" data-purchase-workflow-id="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Approve</button>');
        }

        if (row.can_order) {
            buttons.push('<button type="button" data-purchase-workflow="order" data-purchase-workflow-id="' + row.id + '" class="rounded border border-sky-200 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50">Ordered</button>');
        }

        if (row.can_receive) {
            buttons.push('<button type="button" data-purchase-receive="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Receive</button>');
        }

        if (row.can_close) {
            buttons.push('<button type="button" data-purchase-workflow="close" data-purchase-workflow-id="' + row.id + '" class="rounded border border-slate-200 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Close</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-purchase-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data pembelian.',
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

    function initTable() {
        table = $('#purchases-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#purchase-branch-filter').val();
                    params.supplier_id = $('#purchase-supplier-filter').val();
                    params.status = $('#purchase-status-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'purchase_number', name: 'purchase_number' },
                { data: 'procurement_letter_label', name: 'procurementLetter.name', orderable: false },
                { data: 'order_method_label', name: 'order_method', orderable: false },
                { data: 'supplier_invoice_number_label', name: 'supplier_invoice_number', orderable: false },
                { data: 'purchase_date_label', name: 'purchase_date' },
                { data: 'invoice_date_label', name: 'invoice_date', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'discount_total_label', name: 'discount_total', searchable: false },
                { data: 'tax_total_label', name: 'tax_total', searchable: false },
                { data: 'grand_total_label', name: 'grand_total', searchable: false },
                { data: 'payment_method_label', name: 'payment_method', orderable: false, searchable: false },
                { data: 'payment_status_label', name: 'payment_status', orderable: false, searchable: false },
                { data: 'paid_amount_label', name: 'paid_amount', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'received_at_label', name: 'received_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function purchasePreviewPayload() {
        const items = [];

        $items.find('[data-purchase-item-row]').each(function (index) {
            const $row = $(this);

            items.push({
                row_index: index,
                medicine_id: $row.find('select[name$="[medicine_id]"]').val() || null,
                quantity: numericValue($row.find('input[name$="[quantity]"]')),
                unit_price: numericValue($row.find('input[name$="[unit_price]"]')),
                discount_percent: numericValue($row.find('input[name$="[discount_percent]"]')),
            });
        });

        return {
            supplier_id: $('#purchase-supplier-id').val() || null,
            admin_fee: numericValue($form.find('[name="admin_fee"]')),
            shipping_cost: numericValue($form.find('[name="shipping_cost"]')),
            paid_amount: numericValue($form.find('[name="paid_amount"]')),
            cash_amount: numericValue($form.find('[name="cash_amount"]')),
            bank_amount: numericValue($form.find('[name="bank_amount"]')),
            credit_note_usage_mode: $form.find('[name="credit_note_usage_mode"]').val() || 'none',
            credit_note_usage_amount: numericValue($form.find('[name="credit_note_usage_amount"]')),
            items,
        };
    }

    function resetPurchasePreview() {
        $('[data-purchase-summary-qty]').text(window.App?.formatNumber ? window.App.formatNumber(0, 2) : '0');
        $('[data-purchase-summary-subtotal], [data-purchase-summary-discount], [data-purchase-summary-dpp], [data-purchase-summary-tax], [data-purchase-summary-admin], [data-purchase-summary-shipping], [data-purchase-summary-total], [data-purchase-summary-paid], [data-purchase-summary-cash], [data-purchase-summary-bank], [data-purchase-summary-outstanding]').text(money(0));
        $('[data-purchase-summary-payment-status]').text('Belum Bayar')
            .toggleClass('border-emerald-200 bg-emerald-50 text-emerald-700', false)
            .toggleClass('border-blue-200 bg-blue-50 text-blue-700', false)
            .toggleClass('border-amber-200 bg-amber-50 text-amber-700', true);
        $items.find('[data-purchase-item-row]').each(function () {
            const $row = $(this);
            $row.find('[data-purchase-line-subtotal], [data-purchase-line-tax], [data-purchase-line-total]').text(money(0));
            $row.find('[data-purchase-line-tax-info]').text('Non Tax');
        });
    }

    function renderPurchasePreview(data) {
        const $rows = $items.find('[data-purchase-item-row]');

        (data.items || []).forEach(function (line) {
            const $row = $rows.eq(Number(line.row_index || 0));

            $row.find('[data-purchase-line-subtotal]').text(line.subtotal_label || money(0));
            $row.find('[data-purchase-line-tax]').text(line.tax_amount_label || money(0));
            $row.find('[data-purchase-line-total]').text(line.line_total_label || money(0));
            $row.find('[data-purchase-line-tax-info]').text(line.tax_info || 'Non Tax');
        });

        $('[data-purchase-summary-qty]').text(data.total_qty_label || (window.App?.formatNumber ? window.App.formatNumber(0, 2) : '0'));
        $('[data-purchase-summary-subtotal]').text(data.subtotal_label || money(0));
        $('[data-purchase-summary-discount]').text(data.discount_total_label || money(0));
        $('[data-purchase-summary-dpp]').text(data.tax_base_total_label || money(0));
        $('[data-purchase-summary-tax]').text(data.tax_total_label || money(0));
        $('[data-purchase-summary-admin]').text(data.admin_fee_label || money(0));
        $('[data-purchase-summary-shipping]').text(data.shipping_cost_label || money(0));
        $('[data-purchase-summary-total]').text(data.grand_total_label || money(0));
        $('[data-purchase-summary-paid]').text(data.paid_amount_label || money(0));
        $('[data-purchase-summary-cash]').text(data.cash_amount_label || money(0));
        $('[data-purchase-summary-bank]').text(data.bank_amount_label || money(0));
        $('[data-purchase-summary-outstanding]').text(data.outstanding_amount_label || money(0));

        const status = data.payment_status_label || 'Belum Bayar';
        $('[data-purchase-summary-payment-status]')
            .text(status)
            .toggleClass('border-emerald-200 bg-emerald-50 text-emerald-700', status === 'Lunas')
            .toggleClass('border-blue-200 bg-blue-50 text-blue-700', status === 'Sebagian')
            .toggleClass('border-amber-200 bg-amber-50 text-amber-700', status === 'Belum Bayar');
    }

    function renderSupplierCreditBalance(data) {
        const balance = Number(data.balance || 0);
        $('[data-purchase-credit-balance]').text(money(balance));

        const notes = (data.credit_notes || []).map(function (note) {
            return '<div class="flex items-center justify-between rounded border border-emerald-100 bg-white/80 px-2 py-1">' +
                '<span>' + escapeHtml(note.credit_note_number || '-') + ' | Exp: ' + escapeHtml(note.expired_at || '-') + '</span>' +
                '<strong>' + money(note.balance || 0) + '</strong>' +
                '</div>';
        }).join('');

        $('[data-purchase-credit-note-list]').html(notes || '<p>Belum ada credit note aktif untuk supplier ini.</p>');
        if (($form.find('[name="credit_note_usage_mode"]').val() || 'none') === 'all') {
            setNumericValue($form.find('[name="credit_note_usage_amount"]'), balance);
        }
    }

    function loadSupplierCreditBalance() {
        const supplierId = $('#purchase-supplier-id').val();

        if (!config.supplierCreditBalanceUrl || !supplierId) {
            renderSupplierCreditBalance({ balance: 0, credit_notes: [] });
            return;
        }

        $.get(config.supplierCreditBalanceUrl + '/' + supplierId + '/balance')
            .done(function (response) {
                renderSupplierCreditBalance(response.data || {});
            })
            .fail(function () {
                renderSupplierCreditBalance({ balance: 0, credit_notes: [] });
            });
    }

    function loadPurchasePreview() {
        const payload = purchasePreviewPayload();

        if (!config.taxPreviewUrl || !payload.items.length) {
            resetPurchasePreview();
            return;
        }

        if (purchasePreviewRequest) {
            purchasePreviewRequest.abort();
        }

        purchasePreviewRequest = $.ajax({
            url: config.taxPreviewUrl,
            method: 'POST',
            data: JSON.stringify(payload),
            processData: false,
            contentType: 'application/json',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                renderPurchasePreview(response.data || {});
            },
            error: function (xhr) {
                if (xhr.statusText !== 'abort') {
                    notifyError('Preview pajak gagal dihitung. Periksa data pembelian.');
                }
            },
            complete: function () {
                purchasePreviewRequest = null;
            },
        });
    }

    function updatePurchaseSummary() {
        window.clearTimeout(purchasePreviewTimer);
        purchasePreviewTimer = window.setTimeout(loadPurchasePreview, 150);
    }

    function updateSupplierTaxInfo() {
        const $supplier = $('#purchase-supplier-id').find('option:selected');
        const hasSupplier = Boolean($supplier.val());
        const pkp = supplierIsPkp();
        const mode = effectivePurchaseTaxMode();
        const taxNumber = $supplier.data('tax-number') || '-';
        const taxPercent = Number(config.purchaseTax?.percent || 0);
        const taxDescription = !hasSupplier
            ? 'Pilih supplier agar sistem dapat menentukan status pajak pembelian.'
            : (config.purchaseTax?.enabled === false
                ? 'Pajak pembelian sedang dinonaktifkan di System Setting.'
                : (pkp
                ? 'Supplier PKP. Produk taxable akan memakai PPN ' + taxPercent + '% dengan mode ' + taxModeLabel(mode) + '.'
                : 'Supplier Non PKP. Pembelian dari supplier ini tidak dikenakan PPN.'));

        $('[data-purchase-supplier-pkp]').text(hasSupplier ? (pkp ? 'PKP' : 'Non PKP') : 'Pilih supplier');
        $('[data-purchase-supplier-tax-mode]').text(hasSupplier ? taxModeLabel(mode) : 'Default System');
        $('[data-purchase-supplier-npwp]').text(hasSupplier ? taxNumber : '-');
        $('[data-purchase-tax-type]').text(config.purchaseTax?.enabled === false ? 'Non Tax' : (pkp ? 'PPN ' + taxPercent + '%' : 'Non Tax'));
        $('[data-purchase-tax-description]').text(taxDescription);
        updatePurchaseSummary();
    }

    function addItem(item) {
        const html = itemTemplate.replaceAll('__INDEX__', String(itemIndex));
        const $row = $(html);

        if (item) {
            $row.find('[name="items[' + itemIndex + '][medicine_id]"]').val(item.medicine_id);
            $row.find('[name="items[' + itemIndex + '][unit_id]"]').val(item.unit_id || '');
            $row.find('[name="items[' + itemIndex + '][batch_number]"]').val(item.batch_number || '');
            $row.find('[name="items[' + itemIndex + '][expired_at]"]').val(item.expired_at || '');
            $row.find('[name="items[' + itemIndex + '][quantity]"]').val(item.quantity || '');
            $row.find('[name="items[' + itemIndex + '][unit_price]"]').val(item.unit_price || '');
            $row.find('[name="items[' + itemIndex + '][discount_percent]"]').val(item.discount_percent || 0);
            $row.find('[name="items[' + itemIndex + '][notes]"]').val(item.notes || '');
        }

        $items.append($row);
        if (window.App?.numeric) {
            window.App.numeric.init($row[0]);
        }
        if (item?.medicine_id) {
            loadMedicineInsights($row, item.medicine_id);
        } else {
            clearMedicineInsights($row);
        }
        syncInventoryPolicyFields($row);
        syncDefaultProcurementLetter();
        itemIndex += 1;
        updatePurchaseSummary();
    }

    function optionFlag($option, key, fallback) {
        const value = $option.data(key);

        return value === undefined ? fallback : Number(value) === 1;
    }

    function syncInventoryPolicyFields($row) {
        const $option = $row.find('select[name$="[medicine_id]"] option:selected');
        const usesBatch = optionFlag($option, 'uses-batch', true);
        const usesExpiry = optionFlag($option, 'uses-expiry', true);

        $row.find('[data-inventory-batch-field]').toggleClass('hidden', !usesBatch)
            .find('input, select, textarea').prop('disabled', !usesBatch);
        $row.find('[data-inventory-expiry-field]').toggleClass('hidden', !usesExpiry)
            .find('input, select, textarea').prop('disabled', !usesExpiry);

        if (!usesBatch) {
            $row.find('input[name$="[batch_number]"]').val('');
        }

        if (!usesExpiry) {
            $row.find('input[name$="[expired_at]"]').val('');
        }
    }

    function applySelectedMedicine($select) {
        const $option = $select.find('option:selected');
        const $row = $select.closest('[data-purchase-item-row]');
        setNumericValue($row.find('input[name$="[unit_price]"]'), $option.data('price') || 0);
        $row.find('select[name$="[unit_id]"]').val($option.data('unit') || '');
        syncInventoryPolicyFields($row);
        loadMedicineInsights($row, $select.val());
        syncDefaultProcurementLetter();
        updatePurchaseSummary();
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="purchase_date"]').val(config.today);
        $form.find('[name="invoice_date"]').val(config.today);
        $form.find('[name="received_date"], [name="due_date"]').val('');
        $form.find('[name="supplier_invoice_number"], [name="delivery_note_number"], [name="salesman_name"]').val('');
        $form.find('[name="order_method"]').val('sales_visit');
        $form.find('[name="payment_method"]').val('credit');
        procurementLetterTouched = false;
        setNumericValue($form.find('[name="paid_amount"], [name="cash_amount"], [name="bank_amount"], [name="credit_note_usage_amount"], [name="admin_fee"], [name="shipping_cost"]'), 0);
        $form.find('[name="credit_note_usage_mode"]').val('none');
        $form.find('[name="payment_reference_number"]').val('');
        $items.empty();
        itemIndex = 0;
        addItem();
        syncDefaultProcurementLetter(true);
        renderWorkflowTimeline($('[data-purchase-form-timeline]'), config.workflowTimeline || []);
        updateSupplierTaxInfo();
        renderSupplierCreditBalance({ balance: 0, credit_notes: [] });
    }

    function openModal(title) {
        if (window.App?.numeric) {
            window.App.numeric.init($form[0]);
        }
        $('[data-purchase-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function loadPurchase(id, callback) {
        $.ajax({
            url: purchaseUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function fillForm(purchase) {
        $form.find('[name="purchase_number"]').val(purchase.purchase_number);
        $form.find('[name="supplier_invoice_number"]').val(purchase.supplier_invoice_number || '');
        $form.find('[name="delivery_note_number"]').val(purchase.delivery_note_number || '');
        $form.find('[name="purchase_date"]').val(purchase.purchase_date);
        $form.find('[name="invoice_date"]').val(purchase.invoice_date || purchase.purchase_date);
        $form.find('[name="received_date"]').val(purchase.received_date || '');
        $form.find('[name="due_date"]').val(purchase.due_date || '');
        $form.find('[name="salesman_name"]').val(purchase.salesman_name || '');
        $form.find('[name="order_method"]').val(purchase.order_method || 'sales_visit');
        $form.find('[name="branch_id"]').val(purchase.branch_id);
        $form.find('[name="supplier_id"]').val(purchase.supplier_id);
        procurementLetterTouched = Boolean(purchase.procurement_letter_id);
        $procurementLetter.val(purchase.procurement_letter_id || purchase.default_procurement_letter_id || '');
        $form.find('[name="payment_method"]').val(purchase.payment_method || 'credit');
        setNumericValue($form.find('[name="paid_amount"]'), purchase.paid_amount || 0);
        setNumericValue($form.find('[name="cash_amount"]'), purchase.cash_amount || 0);
        setNumericValue($form.find('[name="bank_amount"]'), purchase.bank_amount || 0);
        setNumericValue($form.find('[name="credit_note_usage_amount"]'), purchase.credit_note_amount || 0);
        $form.find('[name="credit_note_usage_mode"]').val(Number(purchase.credit_note_amount || 0) > 0 ? 'partial' : 'none');
        setNumericValue($form.find('[name="admin_fee"]'), purchase.admin_fee || 0);
        setNumericValue($form.find('[name="shipping_cost"]'), purchase.shipping_cost || 0);
        $form.find('[name="payment_reference_number"]').val(purchase.payment_reference_number || '');
        $form.find('[name="notes"]').val(purchase.notes || '');
        $items.empty();
        itemIndex = 0;
        (purchase.items || []).forEach(addItem);
        syncDefaultProcurementLetter(!procurementLetterTouched);
        renderWorkflowTimeline($('[data-purchase-form-timeline]'), purchase.workflow_timeline || config.workflowTimeline || []);
        updateSupplierTaxInfo();
        loadSupplierCreditBalance();
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors($form);
        setLoading($form, true);
        const payload = window.App?.numeric ? window.App.numeric.formData($form[0]) : new FormData($form[0]);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: payload,
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($form, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($form, false); },
        });
    }

    function showDetail(purchase) {
        activeDetailPurchaseId = purchase.id;
        $('[data-purchase-detail-number]').text(purchase.purchase_number || '-');
        $('[data-purchase-detail-procurement-letter]').text(purchase.procurement_letter_label || '-');
        $('[data-purchase-detail-order-method]').text(purchase.order_method_label || '-');
        $('[data-purchase-detail-invoice]').text(purchase.supplier_invoice_number || '-');
        $('[data-purchase-detail-delivery-note]').text(purchase.delivery_note_number || '-');
        $('[data-purchase-detail-date]').text(purchase.purchase_date_label || '-');
        $('[data-purchase-detail-invoice-date]').text(purchase.invoice_date_label || '-');
        $('[data-purchase-detail-received-date]').text(purchase.received_date_label || '-');
        $('[data-purchase-detail-due-date]').text(purchase.due_date_label || '-');
        $('[data-purchase-detail-salesman]').text(purchase.salesman_name || '-');
        $('[data-purchase-detail-branch]').text([purchase.branch_code, purchase.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-detail-status]').text(purchase.status_label || '-');
        $('[data-purchase-detail-supplier]').text([purchase.supplier_code, purchase.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-detail-subtotal]').text(purchase.subtotal_label || '-');
        $('[data-purchase-detail-discount]').text(purchase.discount_total_label || '-');
        $('[data-purchase-detail-dpp]').text(purchase.tax_base_total_label || '-');
        $('[data-purchase-detail-tax]').text(purchase.tax_total_label || '-');
        $('[data-purchase-detail-admin]').text(purchase.admin_fee_label || '-');
        $('[data-purchase-detail-shipping]').text(purchase.shipping_cost_label || '-');
        $('[data-purchase-detail-total]').text(purchase.grand_total_label || '-');
        $('[data-purchase-detail-payment-method]').text(purchase.payment_method_label || '-');
        $('[data-purchase-detail-payment-status]').text(purchase.payment_status_label || '-');
        $('[data-purchase-detail-paid]').text(purchase.paid_amount_label || '-');
        $('[data-purchase-detail-cash]').text(purchase.cash_amount_label || '-');
        $('[data-purchase-detail-bank]').text(purchase.bank_amount_label || '-');
        $('[data-purchase-detail-payment-reference]').text(purchase.payment_reference_number || '-');
        $('[data-purchase-detail-creator]').text(purchase.created_by_name || '-');
        $('[data-purchase-detail-receiver]').text(purchase.received_by_name || '-');
        $('[data-purchase-detail-received]').text(purchase.received_at || '-');
        $('[data-purchase-detail-notes]').text(purchase.notes || '-');
        $('[data-purchase-detail-current-status]').text(purchase.status_label || '-');
        renderWorkflowTimeline($('[data-purchase-detail-timeline]'), purchase.workflow_timeline || []);
        renderStatusHistory(purchase.status_histories || []);
        renderReceiveHistory(purchase.goods_receipts || []);
        renderReturnHistory(purchase.supplier_returns || []);
        renderReconciliation(purchase.reconciliation || {});

        const rows = (purchase.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.batch_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.expired_at_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.quantity_label || item.quantity || '-') + ' ' + escapeHtml(item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.received_quantity_label || item.received_quantity || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.returned_quantity_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.returnable_quantity_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.remaining_quantity_label || item.remaining_quantity || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.discount_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_base_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (item.line_total_label || '-') + '</td>' +
                '</tr>';
        });
        $('[data-purchase-detail-items]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="13">Tidak ada item.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function verifyReconciliation() {
        if (!activeDetailPurchaseId) {
            notifyError('Data pembelian belum dipilih.');
            return;
        }

        window.Swal.fire({
            title: 'Verifikasi rekonsiliasi?',
            input: 'textarea',
            inputLabel: 'Catatan',
            inputPlaceholder: 'Opsional',
            showCancelButton: true,
            confirmButtonText: 'Verifikasi',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0284c7',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const $button = $('[data-purchase-reconciliation-verify]');
            $button.prop('disabled', true).text('Memverifikasi...');
            $.ajax({
                url: purchaseActionUrl(activeDetailPurchaseId, 'reconciliation/verify'),
                method: 'POST',
                data: { notes: result.value || '' },
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    renderReconciliation(response.data || {});
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
                complete: function () {
                    $button.prop('disabled', false).text('Verifikasi');
                },
            });
        });
    }

    function renderReceiveItems(purchase) {
        const summary = purchase.receive_summary || {};
        let rowIndex = 0;

        const rows = (purchase.items || []).map(function (item) {
            const ordered = Number(item.quantity || 0);
            const alreadyReceived = Number(item.received_quantity || 0);
            const remaining = Number(item.remaining_quantity ?? Math.max(ordered - alreadyReceived, 0));

            if (remaining <= 0.000001) {
                return '';
            }

            const index = rowIndex++;

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + formatNumberValue(ordered, 2) + '</td>' +
                '<td class="px-3 py-2">' + formatNumberValue(alreadyReceived, 2) + '</td>' +
                '<td class="px-3 py-2">' + formatNumberValue(remaining, 2) + '</td>' +
                '<td class="px-3 py-2">' +
                    '<input type="hidden" name="items[' + index + '][purchase_order_item_id]" value="' + escapeHtml(item.id) + '">' +
                    '<input type="number" min="0" max="' + escapeHtml(remaining) + '" step="0.01" name="items[' + index + '][received_quantity]" value="' + escapeHtml(remaining) + '" data-receive-qty data-receive-max="' + escapeHtml(remaining) + '" class="w-28 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">' +
                '</td>' +
                '<td class="px-3 py-2"><input type="text" name="items[' + index + '][batch_number]" value="' + escapeHtml(item.batch_number || '') + '" required class="w-36 rounded border border-gray-300 px-2 py-1.5 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '<td class="px-3 py-2"><input type="date" name="items[' + index + '][expired_at]" value="' + escapeHtml(item.expired_at || '') + '" required class="w-36 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.unit_symbol || '-') + '</td>' +
                '<td class="px-3 py-2">' +
                    '<select name="items[' + index + '][item_condition]" class="w-32 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">' +
                        '<option value="good">Baik</option>' +
                        '<option value="hold">Perlu Cek</option>' +
                        '<option value="damaged">Rusak</option>' +
                    '</select>' +
                '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2"><input type="text" name="items[' + index + '][notes]" placeholder="Opsional" class="w-44 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '</tr>';
        });

        $('[data-purchase-receive-items]').html(rows.join('') || '<tr><td colspan="11" class="px-3 py-3 text-gray-500">Tidak ada item pembelian.</td></tr>');
        $('[data-purchase-receive-item-count]').text(summary.total_item ?? (purchase.items || []).length);
        $('[data-purchase-receive-ordered-qty]').text(summary.total_qty_label || formatNumberValue(0, 2));
        $('[data-purchase-receive-received-qty]').text(summary.total_qty_received_label || formatNumberValue(0, 2));
        $('[data-purchase-receive-value]').text(purchase.grand_total_label || money(0));
        $receiveForm.data('remaining-before', Number(summary.total_qty_remaining || 0));
        recalculateReceiveSummary();
    }

    function recalculateReceiveSummary() {
        let currentReceive = 0;

        $receiveForm.find('[data-receive-qty]').each(function () {
            currentReceive += Number($(this).val() || 0);
        });

        const remainingBefore = Number($receiveForm.data('remaining-before') || 0);
        const remainingAfter = Math.max(Number((remainingBefore - currentReceive).toFixed(2)), 0);

        $('[data-purchase-receive-difference-qty]').text(formatNumberValue(remainingAfter, 2));
    }

    function openReceiveModal(purchase) {
        clearErrors($receiveForm);
        $receiveForm[0].reset();
        $receiveForm.find('input[type="checkbox"]').prop('checked', false);
        $receiveForm.attr('action', purchaseUrl(purchase.id) + '/receive');
        $receiveForm.find('[name="receipt_date"]').val(config.today);
        $receiveForm.find('[name="receipt_number"]').val('');
        $receiveForm.find('[name="supplier_invoice_number"]').val(purchase.supplier_invoice_number || '');
        $receiveForm.find('[name="delivery_note_number"]').val(purchase.delivery_note_number || '');
        $('[data-purchase-receive-supplier]').text([purchase.supplier_code, purchase.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-receive-invoice]').text(purchase.supplier_invoice_number || '-');
        $('[data-purchase-receive-number]').text(purchase.purchase_number || '-');
        $('[data-purchase-receive-invoice-date]').text(purchase.invoice_date_label || '-');
        $('[data-purchase-receive-date]').text(formatDateValue(config.today));
        $('[data-purchase-receive-payment-status]').text(purchase.payment_status_label || '-');
        $('[data-purchase-receive-status]').text(purchase.status_label || '-');
        $('[data-purchase-receive-total]').text(purchase.grand_total_label || money(0));
        $('[data-purchase-receive-payment-note]').toggleClass('hidden', !['unpaid', 'partial'].includes(purchase.payment_status));
        renderReceiveItems(purchase);
        $receiveModal.removeClass('hidden').addClass('flex');
    }

    function closeReceiveModal() {
        $receiveModal.addClass('hidden').removeClass('flex');
    }

    function submitReceiveForm(event) {
        event.preventDefault();
        clearErrors($receiveForm);
        setLoading($receiveForm, true);
        const formData = new FormData($receiveForm[0]);
        $.ajax({
            url: $receiveForm.attr('action'),
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeReceiveModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($receiveForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($receiveForm, false); },
        });
    }

    function processWorkflowAction(id, action) {
        const labels = {
            submit: 'Submit pembelian?',
            approve: 'Approve pembelian?',
            order: 'Tandai pembelian sebagai ordered?',
            close: 'Tutup pembelian?',
        };

        window.Swal.fire({
            title: labels[action] || 'Proses workflow?',
            input: 'textarea',
            inputLabel: 'Catatan',
            inputPlaceholder: 'Opsional',
            showCancelButton: true,
            confirmButtonText: 'Proses',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
            showLoaderOnConfirm: true,
            preConfirm: function (notes) {
                return $.ajax({
                    url: purchaseActionUrl(id, action),
                    method: 'POST',
                    data: { notes: notes || '' },
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                }).catch(function (xhr) {
                    const response = xhr.responseJSON || {};
                    window.Swal.showValidationMessage(response.message || 'Workflow gagal diproses.');
                });
            },
            allowOutsideClick: function () { return !window.Swal.isLoading(); },
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            notifySuccess(result.value?.message || 'Workflow berhasil diproses.');
            table.ajax.reload(null, false);
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Batalkan pembelian?',
            text: 'Draft pembelian akan dibatalkan dan dipindahkan ke arsip.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Batalkan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: purchaseUrl(id),
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTable();

        $('#purchase-branch-filter, #purchase-supplier-filter, #purchase-status-filter').on('change input', reloadWithDelay);
        $('[data-purchase-create]').on('click', function () {
            resetForm();
            openModal('Buat Draft Pembelian');
        });
        $('[data-purchase-close]').on('click', closeModal);
        $('[data-purchase-detail-close]').on('click', function () {
            activeDetailPurchaseId = null;
            $detailModal.addClass('hidden').removeClass('flex');
        });
        $('[data-purchase-receive-close]').on('click', closeReceiveModal);
        $('[data-purchase-reconciliation-verify]').on('click', verifyReconciliation);
        $('[data-purchase-add-item]').on('click', function () { addItem(); });
        $items.on('click', '[data-purchase-remove-item]', function () {
            if ($items.find('[data-purchase-item-row]').length > 1) {
                $(this).closest('[data-purchase-item-row]').remove();
            }
            syncDefaultProcurementLetter();
            updatePurchaseSummary();
        });
        $items.on('change', 'select[name$="[medicine_id]"]', function () { applySelectedMedicine($(this)); });
        $items.on('input change', 'input[name$="[quantity]"], input[name$="[unit_price]"], input[name$="[discount_percent]"]', updatePurchaseSummary);
        $form.on('input change', '[name="payment_method"], [name="paid_amount"], [name="cash_amount"], [name="bank_amount"], [name="credit_note_usage_amount"], [name="admin_fee"], [name="shipping_cost"]', updatePurchaseSummary);
        $form.on('change', '[name="credit_note_usage_mode"]', function () {
            if ($(this).val() === 'none') {
                setNumericValue($form.find('[name="credit_note_usage_amount"]'), 0);
            }
            loadSupplierCreditBalance();
            updatePurchaseSummary();
        });
        $procurementLetter.on('change', function () { procurementLetterTouched = true; });
        $('#purchase-supplier-id').on('change', function () {
            updateSupplierTaxInfo();
            loadSupplierCreditBalance();
        });
        $items.on('click', '[data-purchase-use-supplier]', function () {
            const $button = $(this);
            const $row = $button.closest('[data-purchase-item-row]');
            const supplierId = $button.data('supplier-id');
            const price = $button.data('price');

            $('#purchase-supplier-id').val(supplierId).trigger('change');
            if (price !== undefined && price !== null && price !== '') {
                setNumericValue($row.find('input[name$="[unit_price]"]'), price);
            }
            updateSupplierTaxInfo();
            notifySuccess('Supplier dan harga terakhir digunakan.');
        });
        $form.on('submit', submitForm);
        $receiveForm.on('submit', submitReceiveForm);
        $receiveForm.on('input change', '[data-receive-qty]', recalculateReceiveSummary);

        $('#purchases-table').on('click', '[data-purchase-detail]', function () {
            loadPurchase($(this).data('purchase-detail'), showDetail);
        });
        $('#purchases-table').on('click', '[data-purchase-edit]', function () {
            const id = $(this).data('purchase-edit');
            loadPurchase(id, function (purchase) {
                resetForm();
                $form.attr('action', purchaseUrl(id));
                $method.val('PUT');
                fillForm(purchase);
                openModal('Edit Draft Pembelian');
            });
        });
        $('#purchases-table').on('click', '[data-purchase-receive]', function () {
            loadPurchase($(this).data('purchase-receive'), openReceiveModal);
        });
        $('#purchases-table').on('click', '[data-purchase-workflow]', function () {
            processWorkflowAction($(this).data('purchase-workflow-id'), $(this).data('purchase-workflow'));
        });
        $('#purchases-table').on('click', '[data-purchase-delete]', function () {
            confirmDelete($(this).data('purchase-delete'));
        });
    });
});
