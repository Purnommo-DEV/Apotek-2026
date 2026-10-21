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
    const $documentModal = $('[data-purchase-document-modal]');
    const $documentPreview = $('[data-purchase-document-preview]');
    const $supplierComparisonModal = $('[data-purchase-supplier-comparison-modal]');
    const $receiveModal = $('[data-purchase-receive-modal]');
    const $form = $('[data-purchase-form]');
    const $receiveForm = $('[data-purchase-receive-form]');
    const $method = $('[data-purchase-method]');
    const $items = $('[data-purchase-items]');
    const itemTemplate = $('[data-purchase-item-template]').html();
    const $procurementLetter = $('#purchase-procurement-letter-id');
    const $procurementLetterType = $('#purchase-procurement-letter-type');

    let table = null;
    let filterTimer = null;
    let itemIndex = 0;
    let purchasePreviewTimer = null;
    let purchasePreviewRequest = null;
    let procurementLetterTouched = false;
    let activeDetailPurchaseId = null;
    let activeSupplierInvoices = [];
    let documentPrepareRequest = null;
    let documentPreviewRequest = null;
    let preparedDocuments = [];
    let activePreparedDocumentId = null;
    const supplierComparisonCache = {};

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

    function documentPlatformUrl(template, replacements) {
        let url = String(template || '');

        Object.entries(replacements || {}).forEach(function ([placeholder, value]) {
            url = url.replace(placeholder, encodeURIComponent(String(value)));
        });

        return url;
    }

    function documentPrepareUrl(purchaseId) {
        return documentPlatformUrl(config.documentPlatformPrepareUrl, { __PURCHASE__: purchaseId });
    }

    function documentDownloadUrl(documentId, format) {
        return documentPlatformUrl(config.documentPlatformDownloadUrl, {
            __DOCUMENT__: documentId,
            __FORMAT__: format,
        });
    }

    function documentPreviewUrl(documentId) {
        return documentPlatformUrl(config.documentPlatformPreviewUrl, { __DOCUMENT__: documentId }) + '?format=print_html';
    }

    function documentPrintUrl(documentId) {
        return documentPlatformUrl(config.documentPlatformPrintUrl, { __DOCUMENT__: documentId });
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

    function procurementLetterTypeDefinition(value) {
        return (config.procurementLetterTypes || []).find(function (type) {
            return type.value === value;
        }) || null;
    }

    function dominantSelectedProductType() {
        const totals = {};

        $items.find('[data-purchase-item-row]').each(function () {
            const $row = $(this);
            const productType = $row.find('select[name$="[medicine_id]"] option:selected').data('product-type');
            if (!productType) {
                return;
            }

            const quantity = Math.max(numericValue($row.find('input[name$="[quantity]"]')), 0.01);
            totals[productType] = Number(totals[productType] || 0) + quantity;
        });

        return Object.keys(totals).sort(function (left, right) {
            return totals[right] - totals[left];
        })[0] || null;
    }

    function syncProcurementLetterTypeWarning() {
        const definition = procurementLetterTypeDefinition($procurementLetterType.val());
        const dominantType = dominantSelectedProductType();
        const expectedTypes = definition?.expected_product_types || [];
        const $warning = $('[data-purchase-letter-type-warning]');

        if (!definition || !dominantType || expectedTypes.includes(dominantType)) {
            $warning.addClass('hidden');
            $('[data-purchase-letter-type-warning-text]').text('');
            return;
        }

        const productLabel = (config.productTypeLabels || {})[dominantType] || dominantType;
        $('[data-purchase-letter-type-warning-text]').text(
            'Produk pada Purchase Order didominasi kategori ' + productLabel + '. Pastikan Jenis Surat Pesanan yang dipilih sudah benar.'
        );
        $warning.removeClass('hidden');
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
        const originalText = $button.attr('data-original-text') || $button.text().trim();
        $button.attr('data-original-text', originalText);
        if (isLoading) {
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }
        $button.text(originalText);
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
                supplierComparisonCache[String(medicineId)] = response.data || [];
                renderSupplierComparison($row, supplierComparisonCache[String(medicineId)]);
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

    function performanceBadgeClasses(key) {
        return {
            very_good: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            good: 'border-lime-200 bg-lime-50 text-lime-700',
            attention: 'border-amber-200 bg-amber-50 text-amber-700',
            low: 'border-rose-200 bg-rose-50 text-rose-700',
        }[key] || 'border-gray-200 bg-gray-50 text-gray-600';
    }

    function selectedSupplierSnapshot() {
        const supplierId = String($('#purchase-supplier-id').val() || '');

        return supplierId ? (config.supplierSnapshots?.[supplierId] || config.supplierSnapshots?.[Number(supplierId)] || null) : null;
    }

    function renderSupplierSnapshot() {
        const snapshot = selectedSupplierSnapshot();
        const $performance = $('[data-purchase-supplier-performance]');

        if (!snapshot) {
            $('[data-purchase-supplier-name]').text('Pilih supplier');
            $('[data-purchase-supplier-status], [data-purchase-supplier-last-purchase], [data-purchase-supplier-lead-time]').text('-');
            $('[data-purchase-supplier-active-po], [data-purchase-supplier-outstanding], [data-purchase-supplier-credit-note]').text('0');
            $performance.attr('class', 'mt-1 inline-flex rounded-full border border-gray-200 bg-gray-50 px-2 py-1 text-xs font-semibold text-gray-600').text('Belum ada data');
            $('[data-purchase-supplier-warnings]').empty();
            return;
        }

        $('[data-purchase-supplier-name]').text([snapshot.supplier_code, snapshot.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-supplier-status]').text(snapshot.status_label || '-');
        $('[data-purchase-supplier-last-purchase]').text(snapshot.last_purchase_date_label || '-');
        $('[data-purchase-supplier-active-po]').text(formatNumberValue(snapshot.active_purchase_orders || 0, 0));
        $('[data-purchase-supplier-outstanding]').text(formatNumberValue(snapshot.outstanding_invoices || 0, 0) + ' invoice · ' + (snapshot.outstanding_amount_label || money(0)));
        $('[data-purchase-supplier-credit-note]').text(formatNumberValue(snapshot.active_credit_notes || 0, 0) + ' dokumen');
        $('[data-purchase-supplier-lead-time]').text(snapshot.average_lead_time_label || '-');
        $performance
            .attr('class', 'mt-1 inline-flex rounded-full border px-2 py-1 text-xs font-semibold ' + performanceBadgeClasses(snapshot.performance_key))
            .text((snapshot.performance_label || '-') + ' · ' + (snapshot.rating_label || '-'));

        const warnings = [];
        if (Number(snapshot.outstanding_invoices || 0) > 0) {
            warnings.push('<span class="rounded-full border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-800">Masih memiliki tagihan.</span>');
        }
        if (Number(snapshot.active_credit_notes || 0) > 0) {
            warnings.push('<span class="rounded-full border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-semibold text-sky-800">Memiliki Credit Note.</span>');
        }
        if (Number(snapshot.active_purchase_orders || 0) > 0) {
            warnings.push('<span class="rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-800">Sedang memproses Purchase Order.</span>');
        }
        $('[data-purchase-supplier-warnings]').html(warnings.join(''));
    }

    function average(values) {
        const numeric = values.map(Number).filter(function (value) { return Number.isFinite(value) && value > 0; });

        return numeric.length ? numeric.reduce(function (sum, value) { return sum + value; }, 0) / numeric.length : null;
    }

    function openSupplierComparison() {
        const medicineIds = $items.find('select[name$="[medicine_id]"]').map(function () {
            return String($(this).val() || '');
        }).get().filter(Boolean);
        const snapshots = Object.values(config.supplierSnapshots || {});
        const rows = snapshots.map(function (snapshot) {
            const profiles = medicineIds.flatMap(function (medicineId) {
                return (supplierComparisonCache[medicineId] || []).filter(function (profile) {
                    return Number(profile.supplier_id) === Number(snapshot.supplier_id);
                });
            });
            const lastPrice = average(profiles.map(function (profile) { return profile.last_purchase_price; }));
            const averagePrice = average(profiles.map(function (profile) { return profile.average_purchase_price; }));
            const profileLeadTime = average(profiles.map(function (profile) { return profile.lead_time_days; }));
            const lastPurchaseDates = profiles.map(function (profile) { return profile.last_purchase_date || ''; }).filter(Boolean).sort().reverse();

            return {
                snapshot: snapshot,
                lastPrice: lastPrice,
                averagePrice: averagePrice,
                leadTime: profileLeadTime ?? Number(snapshot.average_lead_time_days || 0),
                lastPurchase: lastPurchaseDates[0] ? formatDateValue(lastPurchaseDates[0]) : (snapshot.last_purchase_date_label || '-'),
            };
        }).sort(function (left, right) {
            return Number(right.snapshot.rating || 0) - Number(left.snapshot.rating || 0)
                || Number(left.lastPrice || Number.MAX_SAFE_INTEGER) - Number(right.lastPrice || Number.MAX_SAFE_INTEGER);
        });

        const body = rows.map(function (row) {
            const snapshot = row.snapshot;
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-3"><div class="font-semibold text-gray-950">' + escapeHtml([snapshot.supplier_code, snapshot.supplier_name].filter(Boolean).join(' - ') || '-') + '</div><div class="mt-1 text-xs text-gray-500">' + escapeHtml(snapshot.status_label || '-') + '</div></td>' +
                '<td class="px-3 py-3 text-right font-medium text-gray-900">' + escapeHtml(row.lastPrice === null ? '-' : money(row.lastPrice)) + '</td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(row.averagePrice === null ? '-' : money(row.averagePrice)) + '</td>' +
                '<td class="px-3 py-3">' + escapeHtml(formatNumberValue(row.leadTime, 1) + ' hari') + '</td>' +
                '<td class="px-3 py-3">' + escapeHtml(snapshot.delivery_accuracy_label || '-') + '</td>' +
                '<td class="px-3 py-3">' + escapeHtml(formatNumberValue(snapshot.supplier_returns || 0, 0) + ' retur · ' + (snapshot.return_rate_label || '0%')) + '</td>' +
                '<td class="px-3 py-3"><span class="inline-flex rounded-full border px-2 py-1 text-xs font-semibold ' + performanceBadgeClasses(snapshot.performance_key) + '">' + escapeHtml((snapshot.performance_label || '-') + ' · ' + (snapshot.rating_label || '-')) + '</span></td>' +
                '<td class="px-3 py-3">' + escapeHtml(row.lastPurchase) + '</td>' +
            '</tr>';
        }).join('');

        $('[data-purchase-comparison-summary]').text(
            medicineIds.length
                ? 'Membandingkan histori untuk ' + medicineIds.length + ' produk pada Purchase Order.'
                : 'Belum ada produk terpilih; metrik performa umum supplier tetap ditampilkan.'
        );
        $('[data-purchase-supplier-comparison-body]').html(body || '<tr><td colspan="8" class="px-3 py-5 text-center text-gray-500">Belum ada data supplier.</td></tr>');
        $supplierComparisonModal.removeClass('hidden').addClass('flex');
    }

    function closeSupplierComparison() {
        $supplierComparisonModal.addClass('hidden').removeClass('flex');
    }

    function badge(value) {
        const classes = {
            Draf: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Draft: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Diajukan: 'bg-blue-50 text-blue-700 border-blue-200',
            Disetujui: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            Dipesan: 'bg-sky-50 text-sky-700 border-sky-200',
            'Diterima Sebagian': 'bg-amber-50 text-amber-700 border-amber-200',
            'Diterima Penuh': 'bg-green-50 text-green-700 border-green-200',
            Ditutup: 'bg-slate-50 text-slate-700 border-slate-200',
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

    function procurementLetterTypeBadge(value, label, tone) {
        const classes = {
            blue: 'border-blue-200 bg-blue-50 text-blue-700',
            violet: 'border-violet-200 bg-violet-50 text-violet-700',
            cyan: 'border-cyan-200 bg-cyan-50 text-cyan-700',
            emerald: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            gray: 'border-gray-200 bg-gray-50 text-gray-700',
        }[tone] || 'border-gray-200 bg-gray-50 text-gray-700';

        return '<span data-letter-type="' + escapeHtml(value || '') + '" class="inline-flex rounded border px-2 py-1 text-xs font-semibold ' + classes + '">' + escapeHtml(label || 'BELUM DIPILIH') + '</span>';
    }

    function renderWorkflowTimeline($target, timeline) {
        const items = timeline?.length ? timeline : (config.workflowTimeline || []);

        $target.html(items.map(function (item) {
            const stateClass = item.is_active
                ? 'border-blue-400 bg-white text-blue-900 shadow-sm'
                : (item.is_completed ? 'border-emerald-200 bg-white text-emerald-900' : 'border-gray-200 bg-white text-gray-500');
            const iconClass = item.is_active
                ? 'border-blue-500 bg-blue-600 text-white'
                : (item.is_completed ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-gray-300 bg-white text-gray-400');
            const icon = item.is_completed || item.is_active ? '✓' : '○';
            const stateLabel = item.is_active ? 'Tahap Saat Ini' : (item.is_completed ? 'Selesai' : 'Berikutnya');
            const meta = [item.date, item.user_name].filter(Boolean).join(' · ');

            return '<div class="rounded-xl border px-3 py-3 ' + stateClass + '">' +
                '<div class="flex items-start gap-2">' +
                    '<span class="inline-flex size-6 shrink-0 items-center justify-center rounded-full border text-xs font-bold ' + iconClass + '">' + icon + '</span>' +
                    '<div class="min-w-0"><span class="block text-xs font-semibold leading-5">' + escapeHtml(item.label || '-') + '</span><span class="mt-0.5 block text-[10px] font-semibold uppercase text-current opacity-70">' + stateLabel + '</span></div>' +
                '</div>' +
                (meta ? '<p class="mt-2 text-[11px] leading-4 opacity-80">' + escapeHtml(meta) + '</p>' : '') +
                (item.notes ? '<p class="mt-1 text-[11px] leading-4 opacity-80">' + escapeHtml(item.notes) + '</p>' : '') +
            '</div>';
        }).join(''));
    }

    function renderAuditLogs(logs) {
        const rows = (logs || []).map(function (log) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2 whitespace-nowrap">' + escapeHtml(log.created_at || '-') + '</td>' +
                '<td class="px-3 py-2 font-medium text-gray-900">' + escapeHtml(log.event || log.action || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(log.user_name || 'System') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(log.description || '-') + '</td>' +
            '</tr>';
        });

        $('[data-purchase-detail-audit]').html(rows.join('') || '<tr><td colspan="4" class="px-3 py-3 text-gray-500">Belum ada aktivitas audit.</td></tr>');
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
            const officialInvoice = activeSupplierInvoices.find(function (invoice) { return Number(invoice.goods_receipt_id) === Number(receipt.id); });
            const notes = [
                receipt.notes || '-',
                (receipt.attachments || []).length ? (receipt.attachments || []).length + ' lampiran' : null,
            ].filter(Boolean).join(' | ');

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + escapeHtml(receipt.receipt_date_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(receipt.receipt_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + (officialInvoice ? '<a href="' + escapeHtml(officialInvoice.detail_url) + '" class="font-semibold text-teal-700 hover:underline">' + escapeHtml(officialInvoice.invoice_number) + '</a><p class="mt-1 text-xs text-gray-500">' + escapeHtml(officialInvoice.status_label) + ' | ' + escapeHtml(officialInvoice.outstanding_amount_label) + '</p>' : escapeHtml(receipt.supplier_invoice_number || '-')) + '</td>' +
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

    function renderOfficialSupplierInvoices(purchase, invoices) {
        activeSupplierInvoices = invoices || [];
        const $summaryLink = $('[data-purchase-detail-invoice-summary-link]');
        const first = activeSupplierInvoices[0] || null;

        if (first) {
            $summaryLink
                .text(activeSupplierInvoices.length === 1 ? first.invoice_number : activeSupplierInvoices.length + ' dokumen')
                .attr('href', first.detail_url)
                .removeClass('pointer-events-none')
                .addClass('hover:underline');
            $('[data-purchase-detail-invoice]').text(first.invoice_number);
            $('[data-purchase-detail-invoice-date]').text(first.invoice_date_label || '-');
            $('[data-purchase-detail-invoice-badge], [data-purchase-detail-invoice-helper]').addClass('hidden');
            $('[data-purchase-detail-official-invoices]').html(activeSupplierInvoices.map(function (invoice) {
                return '<a href="' + escapeHtml(invoice.detail_url) + '" class="block rounded-lg border border-amber-200 bg-white p-3 hover:bg-amber-50"><div class="flex flex-wrap items-start justify-between gap-2"><div><p class="text-xs text-gray-500">Invoice Supplier</p><strong class="mt-1 block text-sm text-gray-950">' + escapeHtml(invoice.invoice_number) + '</strong></div>' + badge(invoice.status_label || '-') + '</div><div class="mt-3 grid gap-2 text-xs sm:grid-cols-3"><span>Tanggal: <strong>' + escapeHtml(invoice.invoice_date_label || '-') + '</strong></span><span>Grand Total: <strong>' + escapeHtml(invoice.grand_total_label || '-') + '</strong></span><span>Outstanding: <strong class="text-rose-700">' + escapeHtml(invoice.outstanding_amount_label || '-') + '</strong></span></div></a>';
            }).join(''));
        } else {
            $summaryLink.text(purchase.procurement_summary?.supplier_invoice_label || 'Belum Dicatat').attr('href', '#').addClass('pointer-events-none').removeClass('hover:underline');
            $('[data-purchase-detail-official-invoices]').html('<p class="text-xs text-amber-800">Belum ada dokumen Invoice Supplier resmi. Registrasikan dari menu Pembelian / Invoice Supplier setelah Goods Receiving selesai.</p>');
        }

        renderReceiveHistory(purchase.goods_receipts || []);
    }

    function loadOfficialSupplierInvoices(purchase) {
        activeSupplierInvoices = [];
        renderOfficialSupplierInvoices(purchase, []);
        if (!config.canViewSupplierInvoices || !config.supplierInvoiceLookupUrl) {
            return;
        }

        $.getJSON(config.supplierInvoiceLookupUrl, { purchase_order_id: purchase.id })
            .done(function (response) {
                if (Number(activeDetailPurchaseId) !== Number(purchase.id)) return;
                renderOfficialSupplierInvoices(purchase, response.data || []);
            });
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

        $('[data-purchase-detail-return-history]').html(rows.join('') || '<tr><td colspan="8" class="px-3 py-3 text-gray-500">Belum ada retur supplier.</td></tr>');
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
            .text(summary.status_label || 'Menunggu Invoice');
        $('[data-purchase-reconciliation-total-item]').text(summary.total_item ?? 0);
        $('[data-purchase-reconciliation-qty-purchase]').text(summary.total_qty_purchase_label || '0.00');
        $('[data-purchase-reconciliation-qty-receive]').text(summary.total_qty_receive_label || '0.00');
        $('[data-purchase-reconciliation-qty-returned]').text(summary.total_qty_returned_label || '0.00');
        $('[data-purchase-reconciliation-qty-net-receive]').text(summary.total_qty_net_receive_label || '0.00');
        $('[data-purchase-reconciliation-qty-remaining]').text(summary.total_qty_remaining_label || '0.00');
        $('[data-purchase-reconciliation-qty-over-receive]').text(summary.total_qty_over_receive_label || '0.00');
        $('[data-purchase-reconciliation-qty-invoice]').text(summary.total_qty_invoice_label || '-');
        $('[data-purchase-reconciliation-qty-reconciled]').text(summary.total_qty_reconciled_label || '-');
        $('[data-purchase-reconciliation-qty-difference]').text(summary.total_qty_difference_label || '-');
        $('[data-purchase-reconciliation-value-difference]').text(summary.total_value_difference_label || '-');
        $('[data-purchase-reconciliation-invoice-total]').text(formatNumberValue(summary.supplier_invoice_count || 0, 0) + ' dokumen | ' + (summary.supplier_invoice_grand_total_label || money(0)));
        $('[data-purchase-reconciliation-return-total]').text(formatNumberValue(summary.supplier_return_count || 0, 0) + ' dokumen | ' + (summary.supplier_return_amount_label || money(0)));
        $('[data-purchase-reconciliation-credit-total]').text(formatNumberValue(summary.credit_note_count || 0, 0) + ' dokumen | ' + (summary.credit_note_amount_label || money(0)));
        $('[data-purchase-reconciliation-outstanding]').text(summary.outstanding_amount_label || money(0));
        $('[data-purchase-reconciliation-payment-status]').text(summary.payment_status_label || 'Belum Dibayar');
        $('[data-purchase-supplier-return-shortcut]').toggleClass('hidden', Number(summary.total_qty_over_receive || 0) <= 0);
        $('[data-purchase-reconciliation-warnings]')
            .toggleClass('hidden', warnings.length === 0)
            .text(warnings.join(' '));

        const detailRows = (reconciliation?.details || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2 font-semibold text-gray-900">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_purchase_label || '0.00') + ' ' + escapeHtml(item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_receive_label || '0.00') + '</td>' +
                '<td class="px-3 py-2 text-amber-700">' + escapeHtml(item.qty_returned_label || '0.00') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-emerald-700">' + escapeHtml(item.qty_net_receive_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_remaining_label || '0.00') + '</td>' +
                '<td class="px-3 py-2 text-amber-700">' + escapeHtml(item.qty_over_receive_label || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.qty_invoice_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold text-blue-700">' + escapeHtml(item.qty_reconciled_label || '-') + '</td>' +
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
        $('[data-purchase-reconciliation-details]').html(detailRows.join('') || '<tr><td colspan="17" class="px-3 py-3 text-gray-500">Belum ada detail reconciliation.</td></tr>');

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

    function loadSupplierPaymentReconciliation(purchaseId) {
        $('[data-purchase-reconciliation-payment-total]').text('-');
        $('[data-purchase-reconciliation-payment-latest]').text('-');
        if (!config.canViewSupplierPayments || !config.supplierPaymentSummaryUrl || !purchaseId) return;
        $.getJSON(String(config.supplierPaymentSummaryUrl).replace('__ID__', purchaseId))
            .done(function (response) {
                const data = response.data || {};
                $('[data-purchase-reconciliation-invoice-total]').text(formatNumberValue(data.invoice_count || 0, 0) + ' dokumen | ' + (data.invoice_total_label || money(0)));
                $('[data-purchase-reconciliation-payment-total]').text(data.total_payment_label || money(0));
                $('[data-purchase-reconciliation-outstanding]').text(data.outstanding_amount_label || money(0));
                $('[data-purchase-reconciliation-payment-status]').text(data.payment_status_label || 'Belum Dibayar');
                $('[data-purchase-reconciliation-payment-latest]').text(data.latest_payment_number ? (data.latest_payment_number + ' | ' + data.latest_payment_date_label) : 'Belum ada settlement');
            })
            .fail(function () {
                $('[data-purchase-reconciliation-payment-total]').text('Belum dapat dimuat');
            });
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-purchase-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (config.canPrepareOperationalDocument && config.documentPlatformPrepareUrl) {
            buttons.push('<button type="button" data-purchase-documents="' + row.id + '" data-purchase-source-number="' + escapeHtml(row.purchase_number || '') + '" class="rounded border border-teal-200 px-2 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50">Surat Pesanan</button>');
        }

        if (config.canUniversalExport && config.universalExportBaseUrl) {
            buttons.push('<a href="' + universalExportUrl('purchases', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
            buttons.push('<a href="' + universalExportUrl('purchases', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');
        }

        if (row.can_edit) {
            buttons.push('<button type="button" data-purchase-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_submit) {
            buttons.push('<button type="button" data-purchase-workflow="submit" data-purchase-workflow-id="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Ajukan</button>');
        }

        if (row.can_approve) {
            buttons.push('<button type="button" data-purchase-workflow="approve" data-purchase-workflow-id="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Setujui</button>');
        }

        if (row.can_order) {
            buttons.push('<button type="button" data-purchase-workflow="order" data-purchase-workflow-id="' + row.id + '" class="rounded border border-sky-200 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50">Kirim Purchase Order</button>');
        }

        if (row.can_receive) {
            if (config.receivingReady) {
                buttons.push('<button type="button" data-purchase-receive="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Proses Penerimaan</button>');
            } else {
                const receivingUrl = config.receivingUrl + '&purchase_id=' + encodeURIComponent(row.id) + '&open=receive';
                buttons.push('<a href="' + escapeHtml(receivingUrl) + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Buka Goods Receiving</a>');
            }
        }

        if (row.can_close) {
            buttons.push('<button type="button" data-purchase-workflow="close" data-purchase-workflow-id="' + row.id + '" class="rounded border border-slate-200 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Tutup</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-purchase-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: config.receivingReady ? 'Tidak ada Purchase Order yang siap diterima.' : 'Belum ada data pembelian.',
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
                    params.receiving_ready = config.receivingReady ? 1 : 0;
                    params.purchase_id = config.receivingReady && config.focusedPurchaseId ? config.focusedPurchaseId : '';
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'purchase_number', name: 'purchase_number' },
                { data: 'procurement_letter_type_label', name: 'procurement_letter_type', render: function (_data, _type, row) {
                    return procurementLetterTypeBadge(row.procurement_letter_type, row.procurement_letter_type_label, row.procurement_letter_type_tone);
                } },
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
        renderSupplierSnapshot();
        updatePurchaseSummary();
    }

    function purchaseRequestById(id) {
        return (config.purchaseRequests || []).find(function (purchaseRequest) {
            return Number(purchaseRequest.id) === Number(id);
        }) || null;
    }

    function currentSourceMode() {
        return String($form.find('[name="source_mode"]:checked').val() || 'manual');
    }

    function setPurchaseRequestStructureLocked(locked) {
        $form.data('purchase-request-locked', locked ? 1 : 0);
        $('#purchase-branch-id, [data-purchase-item-row] select[name$="[medicine_id]"], [data-purchase-item-row] select[name$="[unit_id]"]')
            .toggleClass('pointer-events-none bg-gray-100 text-gray-600', locked)
            .attr('aria-readonly', locked ? 'true' : 'false');
        $items.find('input[name$="[quantity]"], textarea[name$="[notes]"]').prop('readonly', locked)
            .toggleClass('bg-gray-100 text-gray-600', locked);
        $('[data-purchase-add-item], [data-purchase-remove-item]').toggleClass('hidden', locked);
    }

    function renderPurchaseRequestInformation(purchaseRequest) {
        if (!purchaseRequest) {
            $('[data-purchase-request-information]').addClass('hidden');
            return;
        }

        $('[data-purchase-request-number]').text(purchaseRequest.request_number || '-');
        $('[data-purchase-request-status]').text(purchaseRequest.status_label || '-');
        $('[data-purchase-request-requester]').text(purchaseRequest.requester_name || '-');
        $('[data-purchase-request-branch]').text([purchaseRequest.branch_code, purchaseRequest.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-request-warehouse]').text([purchaseRequest.warehouse_code, purchaseRequest.warehouse_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-request-priority]').text(purchaseRequest.priority_label || '-');
        $('[data-purchase-request-needed]').text(purchaseRequest.estimated_needed_date_label || '-');
        $('[data-purchase-request-products]').text(formatNumberValue(purchaseRequest.product_count || (purchaseRequest.items || []).length, 0));
        $('[data-purchase-request-quantity]').text(purchaseRequest.total_quantity_label || formatNumberValue(purchaseRequest.total_quantity || 0, 2));
        $('[data-purchase-request-notes]').text(purchaseRequest.notes || '-');
        $('[data-purchase-request-detail-link]').attr('href', purchaseRequest.detail_url || '#');
        $('[data-purchase-request-information]').removeClass('hidden');
    }

    function applyPurchaseRequestSource(purchaseRequest) {
        if (!purchaseRequest) {
            renderPurchaseRequestInformation(null);
            setPurchaseRequestStructureLocked(false);
            return;
        }

        $form.data('active-purchase-request-id', Number(purchaseRequest.id));
        $form.find('[name="purchase_request_id"]').val(purchaseRequest.id);
        $form.find('[name="branch_id"]').val(purchaseRequest.branch_id || '');
        $form.find('[name="notes"]').val(purchaseRequest.notes || '');
        $items.empty();
        itemIndex = 0;
        (purchaseRequest.items || []).forEach(addItem);
        renderPurchaseRequestInformation(purchaseRequest);
        setPurchaseRequestStructureLocked(true);
        syncDefaultProcurementLetter(true);
        updatePurchaseSummary();
    }

    function resetManualStructure() {
        $form.removeData('active-purchase-request-id');
        $form.find('[name="purchase_request_id"], [name="branch_id"], [name="notes"]').val('');
        $items.empty();
        itemIndex = 0;
        addItem();
        renderPurchaseRequestInformation(null);
        setPurchaseRequestStructureLocked(false);
    }

    function syncSourceMode(resetStructure) {
        const mode = currentSourceMode();
        const isPurchaseRequest = mode === 'purchase_request';
        $('[data-purchase-request-picker]').toggleClass('hidden', !isPurchaseRequest);

        if (!isPurchaseRequest) {
            if (resetStructure && $form.data('active-purchase-request-id')) {
                resetManualStructure();
            } else {
                renderPurchaseRequestInformation(null);
                setPurchaseRequestStructureLocked(false);
            }
            return;
        }

        const purchaseRequest = purchaseRequestById($form.find('[name="purchase_request_id"]').val());
        if (purchaseRequest) {
            applyPurchaseRequestSource(purchaseRequest);
        } else if (resetStructure && $form.data('active-purchase-request-id')) {
            resetManualStructure();
            $form.find('[name="source_mode"][value="purchase_request"]').prop('checked', true);
            $('[data-purchase-request-picker]').removeClass('hidden');
        } else {
            renderPurchaseRequestInformation(null);
            setPurchaseRequestStructureLocked(false);
        }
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
        syncProcurementLetterTypeWarning();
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
        syncProcurementLetterTypeWarning();
        updatePurchaseSummary();
    }

    function resetForm() {
        setLoading($form, false);
        clearErrors($form);
        $form[0].reset();
        $('[data-purchase-idempotency-key]').val(newCommandKey());
        $form.removeData('active-purchase-request-id');
        $('[data-purchase-source-section]').removeClass('hidden');
        $form.find('[data-purchase-source-mode]').prop('disabled', false);
        $form.find('[name="purchase_request_id"]').val('');
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="purchase_date"]').val(config.today);
        $form.find('[name="invoice_date"]').val(config.today);
        $form.find('[name="received_date"], [name="due_date"]').val('');
        $form.find('[name="supplier_invoice_number"], [name="delivery_note_number"], [name="salesman_name"]').val('');
        $form.find('[name="order_method"]').val('sales_visit');
        $procurementLetterType.val('');
        $form.find('[name="payment_method"]').val('credit');
        procurementLetterTouched = false;
        setNumericValue($form.find('[name="paid_amount"], [name="cash_amount"], [name="bank_amount"], [name="credit_note_usage_amount"], [name="admin_fee"], [name="shipping_cost"]'), 0);
        $form.find('[name="credit_note_usage_mode"]').val('none');
        $form.find('[name="payment_reference_number"]').val('');
        $items.empty();
        itemIndex = 0;
        addItem();
        renderPurchaseRequestInformation(null);
        setPurchaseRequestStructureLocked(false);
        syncSourceMode(false);
        syncDefaultProcurementLetter(true);
        syncProcurementLetterTypeWarning();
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

    function documentArtifact(entry, format) {
        return (entry?.artifacts || []).find(function (artifact) {
            return artifact.format === format;
        }) || null;
    }

    function preparedDocument(documentId) {
        return preparedDocuments.find(function (entry) {
            return Number(entry?.document?.id) === Number(documentId);
        }) || null;
    }

    function documentNumberLabel(document) {
        return document?.official_document_number || 'Belum bernomor';
    }

    function documentStatusClasses(status) {
        return {
            previewed: 'border-sky-200 bg-sky-50 text-sky-700',
            generated: 'border-blue-200 bg-blue-50 text-blue-700',
            in_review: 'border-amber-200 bg-amber-50 text-amber-700',
            approved: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            issued: 'border-teal-200 bg-teal-50 text-teal-700',
            archived: 'border-gray-300 bg-gray-100 text-gray-700',
        }[status] || 'border-gray-200 bg-gray-50 text-gray-600';
    }

    function documentFailureMessage(xhr) {
        const response = xhr.responseJSON || {};
        const details = Object.values(response.errors || {}).flat().filter(Boolean);
        const reason = response.reason_code ? 'Kode: ' + response.reason_code : '';

        return [response.message || 'Surat Pesanan belum dapat disiapkan.', ...details, reason]
            .filter(Boolean)
            .join(' ');
    }

    function resetDocumentModal(purchaseNumber) {
        preparedDocuments = [];
        activePreparedDocumentId = null;
        $('[data-purchase-document-source]').text('Purchase Order ' + (purchaseNumber || '-'));
        $('[data-purchase-document-count]').text('0 dokumen');
        $('[data-purchase-document-error]').addClass('hidden').text('');
        $('[data-purchase-document-loading]').removeClass('hidden').addClass('flex').text('Menyiapkan dokumen dari Purchase Order...');
        $('[data-purchase-document-content]').addClass('hidden');
        $('[data-purchase-document-list], [data-purchase-document-actions]').empty();
        $('[data-purchase-document-title]').text('Pilih dokumen');
        $('[data-purchase-document-number]').text('Nomor: -');
        $('[data-purchase-document-preview-loading]').removeClass('hidden').text('Memuat preview...');
        $documentPreview.addClass('hidden').removeAttr('srcdoc');
    }

    function renderPreparedDocumentList() {
        const rows = preparedDocuments.map(function (entry) {
            const document = entry.document || {};
            const active = Number(document.id) === Number(activePreparedDocumentId);
            const activeClasses = active
                ? 'border-teal-300 bg-white shadow-sm'
                : 'border-gray-200 bg-gray-50 hover:border-teal-200 hover:bg-white';

            return '<article class="rounded border p-3 ' + activeClasses + '">' +
                '<div class="flex items-start justify-between gap-2">' +
                    '<div class="min-w-0"><p class="text-sm font-semibold text-gray-950">' + escapeHtml(document.document_type_name || document.document_type_code || 'Surat Pesanan') + '</p>' +
                    '<p class="mt-1 truncate text-xs text-gray-500">' + escapeHtml(documentNumberLabel(document)) + '</p></div>' +
                    '<span class="shrink-0 rounded border px-2 py-1 text-[11px] font-semibold ' + documentStatusClasses(document.status) + '">' + escapeHtml(document.status_label || 'Preview') + '</span>' +
                '</div>' +
                '<button type="button" data-purchase-document-preview="' + escapeHtml(document.id) + '" class="mt-3 w-full rounded border border-teal-200 px-3 py-2 text-xs font-semibold text-teal-700 hover:bg-teal-50">Preview Surat</button>' +
            '</article>';
        });

        $('[data-purchase-document-list]').html(rows.join(''));
    }

    function renderPreparedDocumentActions(entry) {
        const document = entry?.document || {};
        const actions = [
            '<button type="button" data-purchase-document-refresh="' + escapeHtml(document.id) + '" class="rounded border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50">Preview Surat</button>',
        ];
        const pdf = documentArtifact(entry, 'pdf');
        const excel = documentArtifact(entry, 'xlsx');
        const print = documentArtifact(entry, 'print_html');

        if (config.canDownloadOperationalDocument && pdf) {
            actions.push('<a href="' + escapeHtml(pdf.download_url || documentDownloadUrl(document.id, 'pdf')) + '" class="rounded border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">Download PDF</a>');
        }
        if (config.canDownloadOperationalDocument && excel) {
            actions.push('<a href="' + escapeHtml(excel.download_url || documentDownloadUrl(document.id, 'xlsx')) + '" class="rounded border border-emerald-200 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Download Excel</a>');
        }
        if (config.canPrintOperationalDocument && print) {
            actions.push('<button type="button" data-purchase-document-print="' + escapeHtml(document.id) + '" class="rounded bg-teal-700 px-3 py-2 text-xs font-semibold text-white hover:bg-teal-800">Cetak Browser</button>');
        }

        $('[data-purchase-document-actions]').html(actions.join(''));
    }

    function selectPreparedDocument(documentId) {
        const entry = preparedDocument(documentId);
        if (!entry) {
            return;
        }
        const document = entry.document || {};
        const printArtifact = documentArtifact(entry, 'print_html');
        activePreparedDocumentId = document.id;
        renderPreparedDocumentList();
        renderPreparedDocumentActions(entry);
        $('[data-purchase-document-title]').text(document.document_type_name || document.document_type_code || 'Surat Pesanan');
        $('[data-purchase-document-number]').text('Nomor: ' + documentNumberLabel(document));
        $('[data-purchase-document-preview-loading]').removeClass('hidden').text('Memuat preview...');
        $documentPreview.addClass('hidden').removeAttr('srcdoc');

        if (!config.canPrepareOperationalDocument || !printArtifact) {
            $('[data-purchase-document-preview-loading]').text('Preview tidak tersedia untuk hak akses ini.');
            return;
        }
        if (documentPreviewRequest) {
            documentPreviewRequest.abort();
        }

        documentPreviewRequest = $.ajax({
            url: documentPreviewUrl(document.id),
            method: 'GET',
            dataType: 'html',
            headers: { Accept: 'text/html' },
            success: function (html) {
                $documentPreview
                    .off('load.purchaseDocument')
                    .one('load.purchaseDocument', function () {
                        $('[data-purchase-document-preview-loading]').addClass('hidden');
                        $documentPreview.removeClass('hidden');
                    })
                    .attr('srcdoc', html);
            },
            error: function (xhr, status) {
                if (status !== 'abort') {
                    $('[data-purchase-document-preview-loading]').text(documentFailureMessage(xhr));
                }
            },
            complete: function () {
                documentPreviewRequest = null;
            },
        });
    }

    function renderPreparedDocuments(documents) {
        preparedDocuments = Array.isArray(documents) ? documents : [];
        $('[data-purchase-document-loading]').addClass('hidden').removeClass('flex');
        $('[data-purchase-document-count]').text(preparedDocuments.length + ' dokumen');

        if (!preparedDocuments.length) {
            $('[data-purchase-document-error]').removeClass('hidden').text('Template Resolver tidak menghasilkan dokumen untuk Purchase Order ini.');
            return;
        }

        $('[data-purchase-document-content]').removeClass('hidden');
        selectPreparedDocument(preparedDocuments[0].document.id);
    }

    function openPurchaseDocuments(purchaseId, purchaseNumber) {
        if (!config.canPrepareOperationalDocument || !purchaseId) {
            notifyError('Anda tidak memiliki akses untuk menyiapkan Surat Pesanan.');
            return;
        }
        if (documentPrepareRequest) {
            documentPrepareRequest.abort();
        }
        resetDocumentModal(purchaseNumber);
        $documentModal.removeClass('hidden').addClass('flex');

        documentPrepareRequest = $.ajax({
            url: documentPrepareUrl(purchaseId),
            method: 'POST',
            data: { formats: ['pdf', 'xlsx', 'print_html'] },
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                renderPreparedDocuments(response.data?.documents || []);
            },
            error: function (xhr, status) {
                if (status === 'abort') {
                    return;
                }
                const message = documentFailureMessage(xhr);
                $('[data-purchase-document-loading]').addClass('hidden').removeClass('flex');
                $('[data-purchase-document-error]').removeClass('hidden').text(message);
                notifyError(message);
            },
            complete: function () {
                documentPrepareRequest = null;
            },
        });
    }

    function closePurchaseDocuments() {
        if (documentPrepareRequest) {
            documentPrepareRequest.abort();
        }
        if (documentPreviewRequest) {
            documentPreviewRequest.abort();
        }
        documentPrepareRequest = null;
        documentPreviewRequest = null;
        $documentPreview.removeAttr('srcdoc').addClass('hidden');
        $documentModal.addClass('hidden').removeClass('flex');
    }

    function printPreparedDocument(documentId) {
        const entry = preparedDocument(documentId);
        if (!entry || !config.canPrintOperationalDocument) {
            notifyError('Dokumen tidak tersedia untuk dicetak.');
            return;
        }
        const printWindow = window.open('', '_blank');
        if (!printWindow) {
            notifyError('Browser memblokir jendela cetak. Izinkan pop-up untuk ERP ini.');
            return;
        }
        printWindow.document.write('<!doctype html><title>Menyiapkan cetak...</title><p style="font-family:Arial,sans-serif;padding:24px">Menyiapkan Surat Pesanan...</p>');
        printWindow.document.close();

        $.ajax({
            url: documentPrintUrl(entry.document.id),
            method: 'GET',
            dataType: 'html',
            headers: { Accept: 'text/html' },
            success: function (html) {
                let printStarted = false;
                const startPrint = function () {
                    if (printStarted || printWindow.closed) {
                        return;
                    }
                    printStarted = true;
                    printWindow.focus();
                    printWindow.print();
                };
                printWindow.onload = function () { window.setTimeout(startPrint, 250); };
                printWindow.document.open();
                printWindow.document.write(html);
                printWindow.document.close();
                window.setTimeout(startPrint, 1000);
            },
            error: function (xhr) {
                printWindow.close();
                notifyError(documentFailureMessage(xhr));
            },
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
        $procurementLetterType.val(purchase.procurement_letter_type || '');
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
        if (purchase.purchase_request) {
            $('[data-purchase-source-section]').removeClass('hidden');
            $form.find('[name="source_mode"][value="purchase_request"]').prop('checked', true);
            $form.find('[data-purchase-source-mode]').prop('disabled', true);
            $('[data-purchase-request-picker]').addClass('hidden');
            $form.data('active-purchase-request-id', Number(purchase.purchase_request.id));
            renderPurchaseRequestInformation(purchase.purchase_request);
            setPurchaseRequestStructureLocked(true);
        } else {
            $('[data-purchase-source-section]').addClass('hidden');
            setPurchaseRequestStructureLocked(false);
        }
        syncDefaultProcurementLetter(!procurementLetterTouched);
        syncProcurementLetterTypeWarning();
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
        $('[data-purchase-detail-letter-type]').html(procurementLetterTypeBadge(
            purchase.procurement_letter_type,
            purchase.procurement_letter_type_short_label,
            purchase.procurement_letter_type_tone
        ));
        $('[data-purchase-detail-letter-warning]').toggleClass('hidden', !purchase.procurement_letter_type_warning);
        $('[data-purchase-detail-letter-warning-text]').text(purchase.procurement_letter_type_warning || '');
        $('[data-purchase-detail-order-method]').text(purchase.order_method_label || '-');
        const hasSupplierInvoice = Boolean(String(purchase.supplier_invoice_number || '').trim());
        $('[data-purchase-detail-invoice]').text(hasSupplierInvoice ? purchase.supplier_invoice_number : 'Belum Diregistrasi');
        $('[data-purchase-detail-invoice-badge], [data-purchase-detail-invoice-helper]').toggleClass('hidden', hasSupplierInvoice);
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
        const procurement = purchase.procurement_summary || {};
        const purchaseRequest = purchase.purchase_request || null;
        const $purchaseRequestLink = $('[data-purchase-detail-pr-link]');
        $purchaseRequestLink
            .text(purchaseRequest?.request_number || 'PO Manual')
            .attr('href', purchaseRequest?.detail_url || '#')
            .toggleClass('pointer-events-none text-gray-500', !purchaseRequest)
            .toggleClass('text-indigo-950', Boolean(purchaseRequest));
        $('[data-purchase-detail-supplier-summary]').text([purchase.supplier_code, purchase.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-detail-receipt-summary]').text(formatNumberValue(procurement.goods_receipt_count || 0, 0) + ' dokumen · ' + (procurement.goods_receipt_quantity_label || '0,00') + ' unit');
        $('[data-purchase-detail-invoice-summary-link]').text(procurement.supplier_invoice_label || 'Belum Dicatat').attr('href', '#').addClass('pointer-events-none');
        $('[data-purchase-detail-return-summary]').text(formatNumberValue(procurement.supplier_return_count || 0, 0) + ' dokumen');
        $('[data-purchase-detail-credit-summary]').text(formatNumberValue(procurement.credit_note_count || 0, 0) + ' dokumen · ' + (procurement.credit_note_amount_label || money(0)));
        $('[data-purchase-detail-procurement-status]').text(procurement.status_label || purchase.status_label || '-');
        $('[data-purchase-detail-audit-summary]').text(formatNumberValue(procurement.audit_count || 0, 0) + ' aktivitas');
        renderWorkflowTimeline($('[data-purchase-detail-timeline]'), purchase.procurement_timeline || purchase.workflow_timeline || []);
        renderStatusHistory(purchase.status_histories || []);
        renderAuditLogs(purchase.audit_logs || []);
        renderReceiveHistory(purchase.goods_receipts || []);
        loadOfficialSupplierInvoices(purchase);
        renderReturnHistory(purchase.supplier_returns || []);
        renderReconciliation(purchase.reconciliation || {});
        loadSupplierPaymentReconciliation(purchase.id);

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
            title: 'Catat hasil review rekonsiliasi?',
            html: '<div class="space-y-2 text-left text-sm"><p>Snapshot perbandingan Purchase Order, Goods Receiving, Retur Supplier, dan Invoice Supplier akan dicatat ke Audit Trail.</p><p class="font-semibold text-slate-800">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Tidak mengubah qty, stok, invoice, atau pembayaran.</li><li>Status hasil matching saat ini disimpan sebagai bukti review.</li><li>Review dapat dicatat lagi bila data sumber berubah.</li></ul></div>',
            input: 'textarea',
            inputLabel: 'Catatan review',
            inputPlaceholder: 'Opsional, jelaskan tindak lanjut selisih',
            showCancelButton: true,
            confirmButtonText: 'Catat Hasil Review',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#0284c7',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const $button = $('[data-purchase-reconciliation-verify]');
            $button.prop('disabled', true).text('Mencatat...');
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
                    $button.prop('disabled', false).text('Catat Hasil Review');
                },
            });
        });
    }

    function supplierReturnShortcut() {
        if (!activeDetailPurchaseId) {
            notifyError('Data pembelian belum dipilih.');
            return;
        }

        const $button = $('[data-purchase-supplier-return-shortcut]');
        $button.prop('disabled', true).text('Menyiapkan...');

        $.ajax({
            url: purchaseActionUrl(activeDetailPurchaseId, 'supplier-return-shortcut'),
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                const data = response.data || {};
                const prefill = data.prefill || {};
                const params = new URLSearchParams();
                params.set('prefill', 'supplier_return');
                params.set('purchase_order_id', prefill.purchase_order_id || '');
                params.set('goods_receipt_id', prefill.goods_receipt_id || '');
                params.set('reason_code', prefill.reason_code || '');
                params.set('reason', prefill.reason || 'Over Delivery');
                params.set('notes', prefill.notes || '');
                params.set('items', JSON.stringify(prefill.items || []));

                window.location.href = (data.url || '/returns') + '?' + params.toString();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
            complete: function () {
                $button.prop('disabled', false).text('Buat Retur Supplier dari Selisih');
            },
        });
    }

    function renderReceiveItems(purchase) {
        const summary = purchase.receive_summary || {};
        const minimumExpiryDate = $receiveForm.find('[name="receipt_date"]').val() || config.today;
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
                    '<input type="number" min="0" step="0.01" name="items[' + index + '][received_quantity]" value="' + escapeHtml(remaining) + '" data-receive-qty data-receive-ordered="' + escapeHtml(ordered) + '" data-receive-previous="' + escapeHtml(alreadyReceived) + '" data-receive-returned="' + escapeHtml(item.returned_quantity || 0) + '" data-receive-remaining="' + escapeHtml(remaining) + '" class="w-28 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">' +
                '</td>' +
                '<td class="px-3 py-2"><input type="text" name="items[' + index + '][batch_number]" value="' + escapeHtml(item.batch_number || '') + '" required class="w-36 rounded border border-gray-300 px-2 py-1.5 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '<td class="px-3 py-2"><input type="date" name="items[' + index + '][expired_at]" value="' + escapeHtml(item.expired_at || '') + '" min="' + escapeHtml(minimumExpiryDate) + '" required class="w-36 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '<td class="px-3 py-2">' + escapeHtml(item.unit_symbol || '-') + '</td>' +
                '<td class="px-3 py-2">' +
                    '<input type="hidden" name="items[' + index + '][item_condition]" value="good">' +
                    '<span class="inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-700">Baik</span>' +
                '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2"><input type="text" name="items[' + index + '][notes]" placeholder="Opsional" class="w-44 rounded border border-gray-300 px-2 py-1.5 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100"></td>' +
                '</tr>';
        });

        $('[data-purchase-receive-items]').html(rows.join('') || '<tr><td colspan="11" class="px-3 py-3 text-gray-500">Tidak ada item pembelian.</td></tr>');
        $('[data-purchase-receive-item-count]').text(summary.total_item ?? (purchase.items || []).length);
        $('[data-purchase-receive-ordered-qty]').text(summary.total_qty_label || formatNumberValue(0, 2));
        $('[data-purchase-receive-received-qty]').text(summary.total_qty_received_label || formatNumberValue(0, 2));
        $('[data-purchase-receive-returned-qty]').text(summary.total_qty_returned_label || formatNumberValue(0, 2));
        $('[data-purchase-receive-net-qty]').text(summary.total_qty_net_receive_label || formatNumberValue(0, 2));
        $receiveForm.data('remaining-before', Number(summary.total_qty_remaining || 0));
        $receiveForm.data('ordered-total', Number(summary.total_qty || 0));
        $receiveForm.data('previous-received-total', Number(summary.total_qty_received || 0));
        $receiveForm.data('returned-total', Number(summary.total_qty_returned || 0));
        recalculateReceiveSummary();
    }

    function receiveExceptionSummary() {
        let currentReceive = 0;

        $receiveForm.find('[data-receive-qty]').each(function () {
            currentReceive += Number($(this).val() || 0);
        });

        const ordered = Number($receiveForm.data('ordered-total') || 0);
        const previousReceived = Number($receiveForm.data('previous-received-total') || 0);
        const returned = Number($receiveForm.data('returned-total') || 0);
        const afterReceive = Number((previousReceived + currentReceive).toFixed(2));
        const netReceive = Math.max(Number((afterReceive - returned).toFixed(2)), 0);
        const outstanding = Math.max(Number((ordered - netReceive).toFixed(2)), 0);
        const over = Math.max(Number((netReceive - ordered).toFixed(2)), 0);
        const difference = Number((netReceive - ordered).toFixed(2));
        const status = over > 0 ? 'over_received' : (outstanding > 0 && afterReceive > 0 ? 'partial_receive' : (ordered > 0 && netReceive >= ordered ? 'completed' : 'pending'));

        return { ordered, previousReceived, returned, currentReceive, afterReceive, netReceive, outstanding, over, difference, status };
    }

    function recalculateReceiveSummary() {
        const summary = receiveExceptionSummary();
        const statusLabel = {
            over_received: 'Diterima Lebih',
            partial_receive: 'Diterima Sebagian',
            completed: 'Diterima Penuh',
            pending: 'Menunggu Penerimaan',
        }[summary.status] || 'Menunggu Penerimaan';
        const $warning = $('[data-purchase-receive-warning]');

        $('[data-purchase-receive-difference-qty]').text(formatNumberValue(summary.outstanding, 2));
        $('[data-purchase-receive-net-qty]').text(formatNumberValue(summary.netReceive, 2));
        $('[data-purchase-receive-over-qty]').text((summary.difference > 0 ? '+' : '') + formatNumberValue(summary.difference, 2));
        $('[data-purchase-receive-status-summary]').text(statusLabel);
        $('[data-purchase-receive-qty-check-label]').text(summary.over > 0 ? 'Tidak sesuai Purchase Order' : 'Qty sudah diverifikasi');

        if (summary.over > 0) {
            $warning
                .removeClass('hidden border-emerald-200 bg-emerald-50 text-emerald-900 border-amber-200 bg-amber-50 text-amber-900')
                .addClass('border-amber-200 bg-amber-50 text-amber-900')
                .text('Pengiriman Lebih (Over Delivery): supplier mengirim barang melebihi Purchase Order. Silakan lakukan konfirmasi kepada supplier.');
            return;
        }

        if (summary.outstanding > 0 && summary.currentReceive > 0) {
            $warning
                .removeClass('hidden border-emerald-200 bg-emerald-50 text-emerald-900 border-amber-200 bg-amber-50 text-amber-900')
                .addClass('border-amber-200 bg-amber-50 text-amber-900')
                .text('Pengiriman Kurang (Under Delivery): masih terdapat barang yang belum diterima. Purchase masih dapat diproses kembali.');
            return;
        }

        $warning.addClass('hidden').text('');
    }

    function syncReceiveExpiryMinimum() {
        const minimumExpiryDate = $receiveForm.find('[name="receipt_date"]').val() || config.today;
        $receiveForm.find('input[name$="[expired_at]"]').attr('min', minimumExpiryDate);
    }

    function openReceiveModal(purchase) {
        clearErrors($receiveForm);
        $receiveForm[0].reset();
        $('[data-purchase-receive-idempotency-key]').val(newCommandKey());
        $receiveForm.find('input[type="checkbox"]').prop('checked', false);
        $receiveForm.attr('action', purchaseUrl(purchase.id) + '/receive');
        $receiveForm.find('[data-purchase-receive-exception-action]').val('');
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

    function capReceiveToOutstanding() {
        $receiveForm.find('[data-receive-qty]').each(function () {
            const $input = $(this);
            const remaining = Number($input.data('receive-remaining') || 0);
            const value = Number($input.val() || 0);

            if (value > remaining) {
                $input.val(remaining);
            }
        });

        recalculateReceiveSummary();
    }

    function sendReceiveForm() {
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

    function submitReceiveForm(event) {
        event.preventDefault();
        const summary = receiveExceptionSummary();

        if (summary.over <= 0) {
            $receiveForm.find('[data-purchase-receive-exception-action]').val('');
            const statusAfter = summary.outstanding > 0 ? 'Diterima Sebagian' : 'Diterima Penuh';
            window.Swal.fire({
                title: 'Konfirmasi Goods Receiving',
                html:
                    '<div class="space-y-3 text-left text-sm">' +
                        '<div class="grid grid-cols-2 gap-2 rounded border border-slate-200 bg-slate-50 p-3">' +
                            '<div><span class="text-slate-500">Qty diterima saat ini</span><br><strong>' + escapeHtml(formatNumberValue(summary.currentReceive, 2)) + '</strong></div>' +
                            '<div><span class="text-slate-500">Status setelah proses</span><br><strong>' + escapeHtml(statusAfter) + '</strong></div>' +
                            '<div><span class="text-slate-500">Net diterima</span><br><strong>' + escapeHtml(formatNumberValue(summary.netReceive, 2)) + '</strong></div>' +
                            '<div><span class="text-slate-500">Outstanding</span><br><strong>' + escapeHtml(formatNumberValue(summary.outstanding, 2)) + '</strong></div>' +
                        '</div>' +
                        '<p class="font-semibold text-slate-800">Dampak:</p>' +
                        '<ul class="list-disc space-y-1 pl-5"><li>Goods Receipt dan Audit Trail akan dicatat.</li><li>Stok bertambah sesuai qty dan batch yang diterima.</li><li>Settlement pembayaran tidak berubah.</li></ul>' +
                        '<p>Pastikan qty, batch, expired, dan dokumen supplier sudah benar.</p>' +
                    '</div>',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Simpan Penerimaan',
                cancelButtonText: 'Periksa Kembali',
                confirmButtonColor: '#059669',
            }).then(function (result) {
                if (result.isConfirmed) sendReceiveForm();
            });
            return;
        }

        window.Swal.fire({
            title: 'Jumlah barang yang diterima melebihi Purchase Order',
            html:
                '<div class="space-y-2 text-left text-sm">' +
                    '<div class="grid grid-cols-2 gap-2 rounded border border-slate-200 bg-slate-50 p-3">' +
                        '<div><span class="text-slate-500">Qty PO</span><br><strong>' + escapeHtml(formatNumberValue(summary.ordered, 2)) + '</strong></div>' +
                        '<div><span class="text-slate-500">Qty Receive</span><br><strong>' + escapeHtml(formatNumberValue(summary.afterReceive, 2)) + '</strong></div>' +
                        '<div><span class="text-slate-500">Selisih</span><br><strong>+' + escapeHtml(formatNumberValue(summary.over, 2)) + '</strong></div>' +
                        '<div><span class="text-slate-500">Status</span><br><strong>Diterima Lebih</strong></div>' +
                    '</div>' +
                    '<p class="font-semibold text-slate-800">Dampak:</p>' +
                    '<ul class="list-disc space-y-1 pl-5"><li>Goods Receipt dan Audit Trail akan dicatat.</li><li>Stok bertambah sesuai pilihan qty dan batch.</li><li>Settlement pembayaran tidak berubah.</li></ul>' +
                    '<p>Pilih Terima Seluruh Barang hanya setelah selisih dikonfirmasi kepada supplier.</p>' +
                '</div>',
            icon: 'warning',
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonText: 'Terima Seluruh Barang',
            denyButtonText: 'Terima Sesuai PO',
            cancelButtonText: 'Periksa Kembali',
            confirmButtonColor: '#d97706',
            denyButtonColor: '#2563eb',
        }).then(function (result) {
            if (result.isConfirmed) {
                $receiveForm.find('[data-purchase-receive-exception-action]').val('accept_full');
                sendReceiveForm();
                return;
            }

            if (result.isDenied) {
                capReceiveToOutstanding();
                $receiveForm.find('[data-purchase-receive-exception-action]').val('accept_po');
                sendReceiveForm();
            }
        });
    }

    function processWorkflowAction(id, action) {
        const actions = {
            submit: {
                title: 'Ajukan Purchase Order?',
                description: 'Purchase Order akan diajukan untuk peninjauan dan tidak lagi diperlakukan sebagai draf operasional.',
                impacts: ['Status berubah menjadi Diajukan.', 'Stok dan keuangan belum berubah.', 'Audit Trail mencatat pengajuan.'],
                confirm: 'Ajukan',
            },
            approve: {
                title: 'Setujui Purchase Order?',
                description: 'Purchase Order dinyatakan telah ditinjau dan siap dikirim kepada supplier.',
                impacts: ['Status berubah menjadi Disetujui.', 'Stok dan keuangan belum berubah.', 'Audit Trail mencatat persetujuan.'],
                confirm: 'Setujui',
            },
            order: {
                title: 'Konfirmasi Kirim Purchase Order',
                description: 'Purchase Order akan ditandai telah dikirim atau dikonfirmasi kepada supplier.',
                impacts: ['Status berubah menjadi Dipesan.', 'Barang siap diproses melalui Goods Receiving.', 'Stok dan keuangan belum berubah.', 'Audit Trail mencatat konfirmasi pesanan.'],
                confirm: 'Kirim Purchase Order',
            },
            close: {
                title: 'Tutup Purchase Order?',
                description: 'Purchase Order akan ditutup sesuai kondisi lifecycle saat ini.',
                impacts: ['Status berubah menjadi Ditutup.', 'Penerimaan baru tidak dapat diproses.', 'Data stok dan keuangan yang sudah tercatat tidak dibatalkan.', 'Audit Trail mencatat penutupan.'],
                confirm: 'Tutup Purchase Order',
            },
        };
        const copy = actions[action] || { title: 'Proses Purchase Order?', description: 'Aksi workflow akan diproses.', impacts: ['Audit Trail akan dicatat.'], confirm: 'Proses' };

        window.Swal.fire({
            title: copy.title,
            html: '<div class="space-y-2 text-left text-sm"><p>' + escapeHtml(copy.description) + '</p><p class="font-semibold text-slate-800">Dampak:</p><ul class="list-disc space-y-1 pl-5">' + copy.impacts.map(function (impact) { return '<li>' + escapeHtml(impact) + '</li>'; }).join('') + '</ul><p>Pastikan data sudah benar sebelum melanjutkan.</p></div>',
            input: 'textarea',
            inputLabel: 'Catatan',
            inputPlaceholder: 'Opsional',
            showCancelButton: true,
            confirmButtonText: copy.confirm,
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
            html: '<div class="space-y-2 text-left text-sm"><p>Draf Purchase Order akan dibatalkan dan tidak dapat dilanjutkan ke approval atau Goods Receiving.</p><p class="font-semibold text-slate-800">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Dibatalkan.</li><li>Stok dan keuangan tidak berubah.</li><li>Audit Trail mencatat pembatalan.</li></ul></div>',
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
        const quickParams = new URLSearchParams(window.location.search);
        const quickSupplierId = quickParams.get('supplier_id') || '';
        if (quickSupplierId) {
            $('#purchase-supplier-filter').val(quickSupplierId);
        }

        initTable();

        $('#purchase-branch-filter, #purchase-supplier-filter, #purchase-status-filter').on('change input', reloadWithDelay);
        $('[data-purchase-create]').on('click', function () {
            resetForm();
            openModal('Buat Purchase Order');
        });
        $('[data-purchase-close]').on('click', closeModal);
        $('[data-purchase-compare-suppliers]').on('click', openSupplierComparison);
        $('[data-purchase-supplier-comparison-close]').on('click', closeSupplierComparison);
        $('[data-purchase-detail-close]').on('click', function () {
            activeDetailPurchaseId = null;
            $detailModal.addClass('hidden').removeClass('flex');
        });
        $('[data-purchase-document-open]').on('click', function () {
            openPurchaseDocuments(activeDetailPurchaseId, $('[data-purchase-detail-number]').first().text());
        });
        $('[data-purchase-document-close]').on('click', closePurchaseDocuments);
        $documentModal.on('click', '[data-purchase-document-preview], [data-purchase-document-refresh]', function () {
            selectPreparedDocument($(this).data('purchase-document-preview') || $(this).data('purchase-document-refresh'));
        });
        $documentModal.on('click', '[data-purchase-document-print]', function () {
            printPreparedDocument($(this).data('purchase-document-print'));
        });
        $('[data-purchase-receive-close]').on('click', closeReceiveModal);
        $('[data-purchase-reconciliation-verify]').on('click', verifyReconciliation);
        $('[data-purchase-supplier-return-shortcut]').on('click', supplierReturnShortcut);
        $('[data-purchase-add-item]').on('click', function () { addItem(); });
        $form.on('change', '[data-purchase-source-mode]', function () { syncSourceMode(true); });
        $form.on('change', '[name="purchase_request_id"]', function () {
            const purchaseRequest = purchaseRequestById($(this).val());
            if (purchaseRequest) {
                applyPurchaseRequestSource(purchaseRequest);
                return;
            }
            resetManualStructure();
            $form.find('[name="source_mode"][value="purchase_request"]').prop('checked', true);
            $('[data-purchase-request-picker]').removeClass('hidden');
        });
        $form.on('mousedown keydown', '#purchase-branch-id, [data-purchase-item-row] select[name$="[medicine_id]"], [data-purchase-item-row] select[name$="[unit_id]"]', function (event) {
            if (Number($form.data('purchase-request-locked') || 0) === 1) {
                event.preventDefault();
            }
        });
        $items.on('click', '[data-purchase-remove-item]', function () {
            if ($items.find('[data-purchase-item-row]').length > 1) {
                $(this).closest('[data-purchase-item-row]').remove();
            }
            syncDefaultProcurementLetter();
            syncProcurementLetterTypeWarning();
            updatePurchaseSummary();
        });
        $items.on('change', 'select[name$="[medicine_id]"]', function () { applySelectedMedicine($(this)); });
        $items.on('input change', 'input[name$="[quantity]"]', function () {
            syncProcurementLetterTypeWarning();
            updatePurchaseSummary();
        });
        $items.on('input change', 'input[name$="[unit_price]"], input[name$="[discount_percent]"]', updatePurchaseSummary);
        $form.on('input change', '[name="payment_method"], [name="paid_amount"], [name="cash_amount"], [name="bank_amount"], [name="credit_note_usage_amount"], [name="admin_fee"], [name="shipping_cost"]', updatePurchaseSummary);
        $form.on('change', '[name="credit_note_usage_mode"]', function () {
            if ($(this).val() === 'none') {
                setNumericValue($form.find('[name="credit_note_usage_amount"]'), 0);
            }
            loadSupplierCreditBalance();
            updatePurchaseSummary();
        });
        $procurementLetter.on('change', function () { procurementLetterTouched = true; });
        $procurementLetterType.on('change', syncProcurementLetterTypeWarning);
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
        $receiveForm.on('change', '[name="receipt_date"]', syncReceiveExpiryMinimum);

        $('#purchases-table').on('click', '[data-purchase-detail]', function () {
            loadPurchase($(this).data('purchase-detail'), showDetail);
        });
        $('#purchases-table').on('click', '[data-purchase-documents]', function () {
            openPurchaseDocuments($(this).data('purchase-documents'), $(this).data('purchase-source-number'));
        });
        $('#purchases-table').on('click', '[data-purchase-edit]', function () {
            const id = $(this).data('purchase-edit');
            loadPurchase(id, function (purchase) {
                resetForm();
                $form.attr('action', purchaseUrl(id));
                $method.val('PUT');
                fillForm(purchase);
                openModal('Edit Purchase Order');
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

        const quickPurchaseRequestId = quickParams.get('purchase_request_id') || '';
        if (quickParams.get('action') === 'create' && (quickSupplierId || quickPurchaseRequestId) && $('[data-purchase-create]').length) {
            resetForm();
            if (quickPurchaseRequestId) {
                $form.find('[name="source_mode"][value="purchase_request"]').prop('checked', true);
                $form.find('[name="purchase_request_id"]').val(quickPurchaseRequestId);
                applyPurchaseRequestSource(purchaseRequestById(quickPurchaseRequestId));
            }
            if (quickSupplierId) {
                $('#purchase-supplier-id').val(quickSupplierId).trigger('change');
            }
            openModal('Buat Purchase Order');
        }

        const quickPurchaseId = quickParams.get('purchase_id') || '';
        if (quickPurchaseId) {
            const callback = config.receivingReady && config.autoOpenReceiving
                ? openReceiveModal
                : showDetail;
            loadPurchase(quickPurchaseId, callback);
        }
    });
});
