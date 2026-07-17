(function (factory) {
    function boot() {
        if (typeof window.jQuery === 'function') {
            factory(window.jQuery);
        }
    }

    if (typeof window.jQuery === 'function') {
        boot();
    } else {
        window.addEventListener('app:ready', boot, { once: true });
    }
})(function ($) {
    'use strict';

    const config = window.SupplierInvoiceModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-si-modal]');
    const $detailModal = $('[data-si-detail-modal]');
    const $form = $('[data-si-form]');
    const $items = $('[data-si-items]');
    let table = null;
    let context = null;
    let editingId = null;
    let reloadTimer = null;
    let duplicateLookupTimer = null;
    let duplicateInvoice = null;
    let latestServerErrors = {};

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function numericValue($input) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            return window.App.numeric.number($input);
        }

        if ($input.is('[data-numeric-input]')) {
            return Number(String($input.val() || '0').replace(/\./g, '').replace(',', '.')) || 0;
        }

        return Number($input.val() || 0) || 0;
    }

    function number(value, digits) {
        return Number(value || 0).toLocaleString('id-ID', {
            minimumFractionDigits: digits == null ? 2 : digits,
            maximumFractionDigits: digits == null ? 2 : digits,
        });
    }

    function currency(value) {
        return 'Rp ' + Number(value || 0).toLocaleString('id-ID', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        });
    }

    function badge(label, tone, tooltip) {
        const tones = {
            gray: 'bg-gray-100 text-gray-700',
            blue: 'bg-blue-50 text-blue-700',
            teal: 'bg-teal-50 text-teal-700',
            amber: 'bg-amber-50 text-amber-700',
            orange: 'bg-orange-50 text-orange-700',
            emerald: 'bg-emerald-50 text-emerald-700',
            rose: 'bg-rose-50 text-rose-700',
        };

        const title = tooltip ? ' title="' + escapeHtml(tooltip) + '"' : '';
        return '<span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ' + (tones[tone] || tones.gray) + '"' + title + '>' + escapeHtml(label || '-') + '</span>';
    }

    function urlWithParams(baseUrl, params) {
        const url = new URL(baseUrl, window.location.origin);
        Object.keys(params || {}).forEach(function (key) {
            if (params[key] !== null && params[key] !== undefined && params[key] !== '') {
                url.searchParams.set(key, params[key]);
            }
        });
        return url.toString();
    }

    function validationNotice(title, message, tone) {
        const styles = tone === 'rose'
            ? 'border-rose-200 bg-rose-50 text-rose-800'
            : (tone === 'emerald' ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-800');
        return '<div class="rounded-lg border px-3 py-2.5 ' + styles + '"><strong class="block text-xs">' + escapeHtml(title) + '</strong><p class="mt-1 text-xs leading-5">' + escapeHtml(message) + '</p></div>';
    }

    function renderSmartValidation(grandTotal, matchingRows) {
        const notices = [];
        const invoiceNumberError = latestServerErrors.invoice_number?.[0];
        const receiptError = latestServerErrors.goods_receipt_id?.[0];

        if (invoiceNumberError) notices.push(validationNotice('Nomor Invoice perlu diperiksa', invoiceNumberError, 'rose'));
        if (!invoiceNumberError && duplicateInvoice) notices.push(validationNotice('Nomor Invoice Supplier sudah pernah digunakan', 'Silakan periksa kembali nomor pada dokumen supplier sebelum menyimpan.', 'rose'));
        if (receiptError) notices.push(validationNotice('Goods Receiving perlu diperiksa', receiptError, 'rose'));
        if (!receiptError && context?.goods_receipt?.supplier_invoice_number && !editingId) notices.push(validationNotice('Goods Receiving sudah memiliki referensi invoice', 'Pastikan dokumen ini belum pernah diregistrasikan sebagai Invoice Supplier.', 'amber'));

        if (context?.purchase_order) {
            const purchaseTotal = Number(context.purchase_order.grand_total || 0);
            if (Math.abs(Number(grandTotal || 0) - purchaseTotal) > 0.01) {
                notices.push(validationNotice('Nilai Invoice berbeda dengan nilai Purchase Order', 'Nilai Invoice ' + currency(grandTotal) + ' sedangkan nilai Purchase Order ' + currency(purchaseTotal) + '. Informasi ini tidak memblokir proses.', 'amber'));
            }
        }

        const quantityMismatch = (matchingRows || []).some(function (item) {
            return Math.abs(item.invoice - item.receive) > 0.000001;
        });
        if (quantityMismatch) notices.push(validationNotice('Qty Invoice berbeda dengan Qty Goods Receiving', 'Informasi ini hanya sebagai referensi pemeriksaan dan tidak memblokir proses.', 'amber'));

        if (notices.length === 0 && context) {
            notices.push(validationNotice('Pemeriksaan awal sesuai', 'Nomor invoice belum terdeteksi ganda, nilai dokumen sesuai, dan Qty Invoice sama dengan Qty Goods Receiving.', 'emerald'));
        }

        $('[data-si-smart-validation]').html(notices.join('') || '<p class="text-sm text-gray-500">Isi nomor invoice dan pilih Goods Receiving untuk menjalankan pemeriksaan.</p>');
    }

    function checkDuplicateInvoiceNumber() {
        window.clearTimeout(duplicateLookupTimer);
        duplicateInvoice = null;
        const invoiceNumber = String($('#si-number').val() || '').trim();
        if (!invoiceNumber || !config.lookupUrl) {
            updateTotals();
            return;
        }

        duplicateLookupTimer = window.setTimeout(function () {
            $.getJSON(config.lookupUrl, { invoice_number: invoiceNumber })
                .done(function (response) {
                    duplicateInvoice = (response.data || []).find(function (invoice) {
                        return String(invoice.invoice_number || '').toLowerCase() === invoiceNumber.toLowerCase()
                            && Number(invoice.id) !== Number(editingId || 0);
                    }) || null;
                    updateTotals();
                });
        }, 300);
    }

    function notify(icon, title, text) {
        if (window.Swal) {
            window.Swal.fire({ icon: icon, title: title, text: text || undefined });
            return;
        }
        window.alert([title, text].filter(Boolean).join('\n'));
    }

    function filters() {
        return {
            supplier_id: $('#si-supplier-filter').val(),
            branch_id: $('#si-branch-filter').val(),
            status: $('#si-status-filter').val(),
            purchase_order_id: $('#si-po-filter').val(),
            invoice_date_from: $('#si-invoice-from').val(),
            invoice_date_to: $('#si-invoice-to').val(),
            due_date_to: $('#si-due-to').val(),
            outstanding: $('#si-outstanding-filter').val(),
        };
    }

    function initTable() {
        table = $('#supplier-invoices-table').DataTable({
            processing: true,
            serverSide: true,
            searchDelay: 350,
            ajax: {
                url: config.datatableUrl,
                data: function (payload) {
                    Object.assign(payload, filters());
                    payload.search.value = $('#si-search').val();
                },
            },
            order: [[4, 'desc']],
            pageLength: 25,
            columns: [
                { data: 'invoice_number', name: 'invoice_number', render: function (value, type, row) { return type === 'display' ? '<button type="button" data-si-detail="' + row.id + '" class="font-semibold text-teal-700 hover:text-teal-900">' + escapeHtml(value) + '</button>' : value; } },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'purchase_number', name: 'purchaseOrder.purchase_number', orderable: false },
                { data: 'goods_receipt_number', name: 'goodsReceipt.receipt_number', orderable: false },
                { data: 'invoice_date_label', name: 'invoice_date' },
                { data: 'due_date_label', name: 'due_date', render: function (value, type, row) { return type === 'display' ? '<div class="space-y-1"><div>' + escapeHtml(value) + '</div>' + badge(row.due_status?.label, row.due_status?.badge) + '</div>' : value; } },
                { data: 'grand_total_label', name: 'grand_total', className: 'text-right' },
                { data: 'outstanding_amount_label', name: 'outstanding_amount', className: 'text-right font-semibold' },
                { data: 'status_label', name: 'status', render: function (value, type, row) { return type === 'display' ? badge(value, row.status_badge) : value; } },
                { data: 'payment_status_label', name: 'payment_status', render: function (value, type) { return type === 'display' ? badge(value, value === 'Lunas' ? 'emerald' : (value === 'Sebagian Dibayar' ? 'orange' : 'gray')) : value; } },
                { data: null, orderable: false, searchable: false, render: function (row) {
                    const actions = ['<button type="button" data-si-detail="' + row.id + '" class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Detail</button>'];
                    if (row.can_edit) actions.push('<button type="button" data-si-edit="' + row.id + '" class="rounded-lg border border-teal-200 px-2.5 py-1.5 text-xs font-semibold text-teal-700 hover:bg-teal-50">Edit</button>');
                    if (row.can_register) actions.push('<button type="button" data-si-action="register" data-si-id="' + row.id + '" class="rounded-lg bg-blue-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">Registrasi</button>');
                    if (row.can_verify) actions.push('<button type="button" data-si-action="verify" data-si-id="' + row.id + '" class="rounded-lg bg-teal-700 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-teal-800">Verifikasi</button>');
                    return '<div class="flex flex-wrap gap-1.5">' + actions.join('') + '</div>';
                } },
            ],
            language: { emptyTable: 'Belum ada Invoice Supplier.', processing: 'Memuat Invoice Supplier...' },
        });
    }

    function scheduleReload() {
        window.clearTimeout(reloadTimer);
        reloadTimer = window.setTimeout(function () { table.ajax.reload(); }, 250);
    }

    function openModal(title) {
        $('[data-si-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
        if ($detailModal.hasClass('hidden')) document.body.classList.remove('overflow-hidden');
    }

    function openDetail() {
        $detailModal.removeClass('hidden').addClass('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeDetail() {
        $detailModal.addClass('hidden').removeClass('flex');
        if ($modal.hasClass('hidden')) document.body.classList.remove('overflow-hidden');
    }

    function resetForm() {
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $('[data-si-method]').val('POST');
        $('[data-error-for]').addClass('hidden').text('');
        $('[data-si-supplier], [data-si-purchase]').val('Pilih Goods Receiving');
        $('[data-si-receipt-summary]').text('Tanggal dan status receive akan tampil di sini.');
        $('[data-si-items-empty]').removeClass('hidden');
        $('[data-si-items-wrapper]').addClass('hidden');
        $('[data-si-smart], [data-si-procurement]').html('<p class="text-sm text-gray-500">Pilih Goods Receiving.</p>');
        $('[data-si-matching]').html('Data matching akan tampil setelah Goods Receiving dipilih.');
        $('[data-si-smart-validation]').html('<p class="text-sm text-gray-500">Isi nomor invoice dan pilih Goods Receiving untuk menjalankan pemeriksaan.</p>');
        $('[data-si-existing-attachments]').addClass('hidden').empty();
        $items.empty();
        context = null;
        editingId = null;
        duplicateInvoice = null;
        latestServerErrors = {};
        $('#si-invoice-date').val(config.today);
        $('#si-other-cost').val('0');
        updateTotals();
    }

    function datePlusDays(date, days) {
        if (!date) return '';
        const value = new Date(date + 'T00:00:00');
        value.setDate(value.getDate() + Number(days || 0));
        return value.toISOString().slice(0, 10);
    }

    function loadContext(receiptId, currentInvoiceId, callback) {
        if (!receiptId) return;
        const url = config.contextUrl.replace('__ID__', receiptId);
        $.ajax({
            url: url,
            method: 'GET',
            data: currentInvoiceId ? { current_invoice_id: currentInvoiceId } : {},
            headers: { Accept: 'application/json' },
        }).done(function (response) {
            context = response.data;
            renderContext(context);
            if (typeof callback === 'function') callback(context);
        }).fail(handleAjaxError);
    }

    function renderContext(data) {
        $('[data-si-supplier]').val((data.supplier.code || '') + ' - ' + (data.supplier.name || '-'));
        $('[data-si-purchase]').val(data.purchase_order.number || '-');
        $('[data-si-receipt-summary]').html('<strong class="text-gray-900">' + escapeHtml(data.goods_receipt.number) + '</strong> | ' + escapeHtml(data.goods_receipt.date_label) + ' | ' + badge(data.goods_receipt.status_label, 'emerald') + ' | Qty ' + escapeHtml(data.goods_receipt.total_received_quantity_label));

        if (!$('#si-number').val() && data.goods_receipt.supplier_invoice_number) $('#si-number').val(data.goods_receipt.supplier_invoice_number);
        if (!$('#si-invoice-date').val()) $('#si-invoice-date').val(data.goods_receipt.date || config.today);
        if (!$('#si-due-date').val()) $('#si-due-date').val(datePlusDays($('#si-invoice-date').val(), data.supplier.payment_term_days));

        renderItems(data.items || []);
        renderSmartInformation(data.smart_information || {}, $('[data-si-smart]'));
        renderProcurement(data.procurement_summary || {}, $('[data-si-procurement]'), null);
        updateTotals();
        checkDuplicateInvoiceNumber();
    }

    function renderItems(rows) {
        $items.html(rows.map(function (item, index) {
            const invoiceQty = Number(item.invoice_quantity || 0);
            const discountPerUnit = invoiceQty > 0 ? Number(item.discount_amount || 0) / invoiceQty : 0;
            const taxPerUnit = invoiceQty > 0 ? Number(item.tax_amount || 0) / invoiceQty : 0;
            return '<tr data-si-item-row data-po="' + Number(item.ordered_quantity || 0) + '" data-receive="' + Number(item.received_quantity || 0) + '" data-price="' + Number(item.unit_price || 0) + '" data-discount-unit="' + discountPerUnit + '" data-tax-unit="' + taxPerUnit + '" class="border-b border-gray-100 align-top">' +
                '<td class="px-3 py-3"><input type="hidden" name="items[' + index + '][goods_receipt_item_id]" value="' + item.goods_receipt_item_id + '"><strong class="text-gray-900">' + escapeHtml(item.product_name_snapshot) + '</strong><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.sku_snapshot || '-') + ' | ' + escapeHtml(item.unit_snapshot || '-') + '</p></td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(item.ordered_quantity_label) + '</td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(item.received_quantity_label) + '</td>' +
                '<td class="px-3 py-2 text-right"><input data-si-invoice-qty name="items[' + index + '][invoice_quantity]" type="number" min="0" step="0.01" value="' + invoiceQty + '" class="w-28 rounded-lg border border-gray-300 px-2 py-1.5 text-right text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-100"><p data-error-for="items.' + index + '.invoice_quantity" class="mt-1 hidden text-xs text-rose-600"></p></td>' +
                '<td class="px-3 py-3 text-right">' + escapeHtml(item.unit_price_label) + '</td>' +
                '<td data-si-line-discount class="px-3 py-3 text-right">' + escapeHtml(item.discount_amount_label) + '</td>' +
                '<td data-si-line-tax class="px-3 py-3 text-right">' + escapeHtml(item.tax_amount_label) + '</td>' +
                '<td data-si-line-total class="px-3 py-3 text-right font-semibold">' + escapeHtml(item.line_total_label) + '</td>' +
                '<td data-si-line-match class="px-3 py-3"></td>' +
            '</tr>';
        }).join(''));
        $('[data-si-items-empty]').toggleClass('hidden', rows.length > 0);
        $('[data-si-items-wrapper]').toggleClass('hidden', rows.length === 0);
    }

    function matchingFor($row) {
        const po = Number($row.data('po') || 0);
        const receive = Number($row.data('receive') || 0);
        const invoice = numericValue($row.find('[data-si-invoice-qty]'));
        const warnings = [];
        if (Math.abs(po - receive) > 0.000001) warnings.push('Qty Receive berbeda dengan Qty PO.');
        if (Math.abs(invoice - receive) > 0.000001) warnings.push('Qty Invoice berbeda dengan Qty Receive.');
        if (Math.abs(invoice - po) > 0.000001) warnings.push('Qty Invoice berbeda dengan Qty PO.');
        return { po: po, receive: receive, invoice: invoice, warnings: warnings, matched: warnings.length === 0 };
    }

    function updateTotals() {
        let subtotal = 0;
        let discount = 0;
        let tax = 0;
        let mismatchCount = 0;
        const matchingRows = [];

        $('[data-si-item-row]').each(function () {
            const $row = $(this);
            const qty = numericValue($row.find('[data-si-invoice-qty]'));
            const lineSubtotal = qty * Number($row.data('price') || 0);
            const lineDiscount = qty * Number($row.data('discount-unit') || 0);
            const lineTax = qty * Number($row.data('tax-unit') || 0);
            const lineTotal = lineSubtotal - lineDiscount + lineTax;
            const matching = matchingFor($row);
            subtotal += lineSubtotal;
            discount += lineDiscount;
            tax += lineTax;
            if (!matching.matched) mismatchCount++;
            $row.find('[data-si-line-discount]').text(currency(lineDiscount));
            $row.find('[data-si-line-tax]').text(currency(lineTax));
            $row.find('[data-si-line-total]').text(currency(lineTotal));
            $row.find('[data-si-line-match]').html(matching.matched ? badge('Sesuai', 'emerald') : badge('Perlu Ditinjau', 'amber') + '<p class="mt-1 text-xs leading-5 text-amber-700">' + matching.warnings.map(escapeHtml).join('<br>') + '</p>');
            matchingRows.push(matching);
        });

        const other = numericValue($('#si-other-cost'));
        const grand = subtotal - discount + tax + other;
        $('[data-si-subtotal]').text(currency(subtotal));
        $('[data-si-discount]').text(currency(discount));
        $('[data-si-tax]').text(currency(tax));
        $('[data-si-other]').text(currency(other));
        $('[data-si-grand], [data-si-outstanding]').text(currency(grand));
        renderSmartValidation(grand, matchingRows);

        if (matchingRows.length === 0) return;
        const totalPo = matchingRows.reduce(function (sum, item) { return sum + item.po; }, 0);
        const totalReceive = matchingRows.reduce(function (sum, item) { return sum + item.receive; }, 0);
        const totalInvoice = matchingRows.reduce(function (sum, item) { return sum + item.invoice; }, 0);
        $('[data-si-matching]').html('<div class="grid gap-3 sm:grid-cols-3"><div><span class="text-xs text-gray-500">Qty Purchase Order</span><strong class="mt-1 block text-gray-950">' + number(totalPo) + '</strong></div><div><span class="text-xs text-gray-500">Qty Goods Receiving</span><strong class="mt-1 block text-gray-950">' + number(totalReceive) + '</strong></div><div><span class="text-xs text-gray-500">Qty Invoice</span><strong class="mt-1 block text-gray-950">' + number(totalInvoice) + '</strong></div></div><div class="mt-4 border-t border-gray-200 pt-3">' + (mismatchCount === 0 ? badge('Sesuai', 'emerald') + '<p class="mt-2 text-xs text-gray-600">PO, Goods Receiving, dan Invoice memiliki Qty yang sama.</p>' : badge(mismatchCount + ' item perlu ditinjau', 'amber') + '<p class="mt-2 text-xs text-amber-700">Peringatan hanya informasi dan tidak memblokir proses.</p>') + '</div>');
    }

    function infoCell(label, value, tone) {
        return '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3"><span class="text-xs text-gray-500">' + escapeHtml(label) + '</span><strong class="mt-1 block text-sm ' + (tone || 'text-gray-900') + '">' + escapeHtml(value == null || value === '' ? '-' : value) + '</strong></div>';
    }

    function renderSmartInformation(data, $target) {
        const warnings = [];
        if (data.has_outstanding_invoices) warnings.push('<div class="sm:col-span-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-800">Masih memiliki tagihan yang belum lunas.</div>');
        if (data.has_active_credit_note) warnings.push('<div class="sm:col-span-2 rounded-lg border border-sky-200 bg-sky-50 p-3 text-xs font-semibold text-sky-800">Memiliki Credit Note yang dapat digunakan pada proses pembayaran berikutnya.</div>');
        $target.html([
            infoCell('Lead Time', number(data.lead_time_days, 0) + ' hari'),
            infoCell('Pembelian Terakhir', (data.last_purchase_number || '-') + ' | ' + (data.last_purchase_date_label || '-')),
            infoCell('Outstanding Invoice Lain', data.outstanding_invoice_amount_label || currency(0), data.has_outstanding_invoices ? 'text-amber-700' : 'text-gray-900'),
            infoCell('Credit Note Aktif', data.active_credit_note_balance_label || currency(0), data.has_active_credit_note ? 'text-sky-700' : 'text-gray-900'),
            infoCell('PO Aktif', number(data.active_purchase_order_count, 0)),
        ].concat(warnings).join(''));
    }

    function renderProcurement(data, $target, invoice) {
        if (!data.purchase_order) {
            $target.html('<p class="text-sm text-gray-500">Data procurement belum tersedia.</p>');
            return;
        }
        $target.html([
            infoCell('Purchase Request', 'Telusuri dari ' + data.purchase_order.number),
            infoCell('Purchase Order', data.purchase_order.number + ' | ' + data.purchase_order.value_label),
            infoCell('Goods Receiving', data.goods_receiving.number + ' | Qty ' + data.goods_receiving.quantity_label),
            infoCell('Invoice', (data.supplier_invoice.number || 'Belum Disimpan') + ' | ' + data.supplier_invoice.value_label),
            infoCell('Supplier Return', number(data.supplier_return.count, 0) + ' dokumen | ' + data.supplier_return.amount_label),
            infoCell('Credit Note', number(data.credit_note.count, 0) + ' dokumen | ' + data.credit_note.balance_label),
            infoCell('Outstanding', data.outstanding.amount_label, 'text-rose-700'),
            infoCell('Status Pembayaran', invoice?.payment_status_label || data.payment_status || 'Belum Ada Invoice'),
            infoCell('Status Invoice', invoice?.status_label || data.supplier_invoice.status_label || 'Belum Disimpan'),
        ].join(''));
    }

    function clearErrors() {
        latestServerErrors = {};
        $('[data-error-for]').addClass('hidden').text('');
    }

    function showErrors(errors) {
        clearErrors();
        latestServerErrors = errors || {};
        Object.keys(errors || {}).forEach(function (key) {
            let $error = $('[data-error-for="' + key + '"]');
            if (!$error.length && key.indexOf('attachments.') === 0) $error = $('[data-error-for="attachments"]');
            if (!$error.length && key.indexOf('items.') === 0) $error = $('[data-error-for="items"]');
            $error.removeClass('hidden').text((errors[key] || [])[0] || 'Data tidak valid.');
        });
        updateTotals();
    }

    function handleAjaxError(xhr) {
        if (xhr.status === 422) {
            showErrors(xhr.responseJSON?.errors || {});
            notify('warning', 'Periksa kembali data', xhr.responseJSON?.message || 'Ada data yang belum valid.');
            return;
        }
        notify('error', 'Proses gagal', xhr.responseJSON?.message || 'Terjadi kesalahan saat memproses Invoice Supplier.');
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        const $button = $('[data-si-submit]');
        $button.prop('disabled', true).addClass('opacity-60');
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: new FormData($form[0]),
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        }).done(function (response) {
            closeModal();
            table.ajax.reload(null, false);
            notify('success', 'Berhasil', response.message);
            renderDetail(response.data);
        }).fail(handleAjaxError).always(function () {
            $button.prop('disabled', false).removeClass('opacity-60');
        });
    }

    function resourceUrl(id, suffix) {
        return config.baseUrl + '/' + id + (suffix ? '/' + suffix : '');
    }

    function loadInvoice(id, callback) {
        $.ajax({ url: resourceUrl(id), method: 'GET', headers: { Accept: 'application/json' } })
            .done(function (response) { callback(response.data); })
            .fail(handleAjaxError);
    }

    function editInvoice(data) {
        resetForm();
        editingId = data.id;
        $form.attr('action', resourceUrl(data.id));
        $('[data-si-method]').val('PUT');
        $('#si-number').val(data.invoice_number);
        $('#si-invoice-date').val(data.invoice_date);
        $('#si-due-date').val(data.due_date);
        $('#si-other-cost').val(data.other_cost);
        $('#si-notes').val(data.notes || '');
        $('#si-receipt').append($('<option>', { value: data.goods_receipt_id, text: data.goods_receipt_number })).val(data.goods_receipt_id);
        loadContext(data.goods_receipt_id, data.id, function () {
            (data.items || []).forEach(function (item) {
                $items.find('[name$="[goods_receipt_item_id]"][value="' + item.goods_receipt_item_id + '"]').closest('[data-si-item-row]').find('[data-si-invoice-qty]').val(item.invoice_quantity);
            });
            updateTotals();
        });
        renderExistingAttachments(data.attachments || []);
        openModal('Edit ' + data.invoice_number);
    }

    function renderExistingAttachments(attachments) {
        const $target = $('[data-si-existing-attachments]');
        if (!attachments.length) {
            $target.addClass('hidden').empty();
            return;
        }
        $target.removeClass('hidden').html('<p class="text-xs font-semibold text-gray-700">Lampiran tersimpan</p>' + attachments.map(function (item) {
            return '<label class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 p-3 text-sm"><a href="' + escapeHtml(item.preview_url) + '" target="_blank" class="font-medium text-teal-700 hover:text-teal-900">' + escapeHtml(item.name) + ' (' + escapeHtml(item.size_label) + ')</a><span class="flex items-center gap-2 text-xs text-rose-700"><input type="checkbox" name="remove_attachment_ids[]" value="' + item.id + '"> Hapus</span></label>';
        }).join(''));
    }

    function summaryCard(label, value, tone, helper) {
        const colors = { teal: 'border-teal-100 bg-teal-50 text-teal-900', rose: 'border-rose-100 bg-rose-50 text-rose-900', amber: 'border-amber-100 bg-amber-50 text-amber-900', sky: 'border-sky-100 bg-sky-50 text-sky-900', gray: 'border-gray-200 bg-gray-50 text-gray-900' };
        return '<article class="rounded-lg border p-3 ' + (colors[tone] || colors.gray) + '"><p class="text-xs opacity-75">' + escapeHtml(label) + '</p><strong class="mt-1 block text-sm">' + escapeHtml(value || '-') + '</strong>' + (helper ? '<p class="mt-1 text-[11px] opacity-70">' + escapeHtml(helper) + '</p>' : '') + '</article>';
    }

    function keyValue(label, value, emphasis) {
        return '<div class="flex items-start justify-between gap-3 border-b border-gray-100 pb-2 text-xs"><span class="text-gray-500">' + escapeHtml(label) + '</span><strong class="text-right ' + (emphasis || 'text-gray-900') + '">' + escapeHtml(value || '-') + '</strong></div>';
    }

    function renderInvoiceHealth(data, procurement, smart) {
        const health = [];
        const dueStatus = data.due_status;
        const creditNoteCount = number(procurement.credit_note?.count, 0);
        const hasCreditNote = Number(procurement.credit_note?.count || 0) > 0
            || Number(data.credit_note_amount || 0) > 0
            || Boolean(smart.has_active_credit_note);
        const outstandingRatio = Number(data.grand_total || 0) > 0
            ? Number(data.outstanding_amount || 0) / Number(data.grand_total)
            : 0;

        if (dueStatus === 'overdue') {
            health.push(badge('Overdue', 'rose', 'Tanggal jatuh tempo telah lewat dan invoice masih memiliki outstanding.'));
        } else if (dueStatus === 'due_soon') {
            health.push(badge('Segera Jatuh Tempo', 'amber', 'Jatuh tempo invoice berada dalam tujuh hari ke depan.'));
        } else {
            health.push(badge('Normal', 'emerald', 'Invoice tidak sedang terlambat atau mendekati jatuh tempo.'));
        }

        if (hasCreditNote) health.push(badge('Memiliki Credit Note', 'blue', creditNoteCount + ' Credit Note terkait atau saldo Credit Note aktif tersedia.'));
        if (Number(data.outstanding_amount || 0) > 0 && outstandingRatio >= 0.75) {
            health.push(badge('Outstanding Tinggi', 'orange', 'Outstanding masih sedikitnya 75% dari nilai invoice.'));
        }

        $('[data-si-detail-health]').html(health.join(''));
    }

    function renderOperationalBadges(data, procurement, smart) {
        const operational = [];

        if (Number(smart.active_purchase_order_count || 0) > 0) operational.push(badge('Memiliki PO Aktif', 'blue', 'Supplier masih memiliki Purchase Order aktif.'));
        if (Number(data.outstanding_amount || 0) > 0) operational.push(badge('Invoice Belum Lunas', 'rose', 'Masih ada nilai invoice yang belum diselesaikan.'));
        if (data.status === 'awaiting_payment') operational.push(badge('Menunggu Pembayaran', 'amber', 'Invoice telah berada pada tahap persiapan pembayaran.'));
        if (Number(procurement.supplier_return?.count || 0) > 0) operational.push(badge('Memiliki Supplier Return', 'orange', 'Purchase Order terkait memiliki Supplier Return.'));
        if (Number(procurement.credit_note?.count || 0) > 0 || Number(data.credit_note_amount || 0) > 0) operational.push(badge('Memiliki Credit Note', 'teal', 'Invoice atau Purchase Order terkait memiliki Credit Note.'));

        $('[data-si-detail-operational]').html(operational.join('') || badge('Tidak Ada Kondisi Khusus', 'gray'));
    }

    function progressStep(label, state, helper, url) {
        const styles = state === 'done'
            ? 'border-teal-600 bg-teal-600 text-white'
            : (state === 'active' ? 'border-blue-600 bg-blue-600 text-white' : 'border-gray-300 bg-white text-gray-400');
        const labelClass = state === 'pending' ? 'text-gray-500' : 'text-gray-900';
        const content = '<span class="flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold ' + styles + '">' + (state === 'done' ? '&#10003;' : '&#9675;') + '</span><span class="min-w-0"><strong class="block text-xs ' + labelClass + '">' + escapeHtml(label) + '</strong><span class="mt-1 block text-[11px] leading-4 text-gray-500">' + escapeHtml(helper || '-') + '</span></span>';

        if (url) return '<li><a href="' + escapeHtml(url) + '" class="flex h-full gap-2 rounded-lg border border-gray-200 p-3 transition hover:border-teal-300 hover:bg-teal-50">' + content + '</a></li>';
        return '<li class="flex gap-2 rounded-lg border border-gray-200 p-3">' + content + '</li>';
    }

    function renderProcurementProgress(data, procurement) {
        if (!procurement.purchase_order) {
            $('[data-si-detail-progress]').html('<p class="text-sm text-gray-500">Progress procurement belum tersedia.</p>');
            return;
        }

        const purchaseUrl = config.purchasesUrl ? urlWithParams(config.purchasesUrl, { purchase_id: data.purchase_order_id }) : '';
        const paymentDone = Number(data.outstanding_amount || 0) <= 0 && Number(data.grand_total || 0) > 0;
        const paymentActive = !paymentDone && (data.status === 'awaiting_payment' || Number(data.paid_amount || 0) > 0);
        const returnCount = Number(procurement.supplier_return?.count || 0);
        const creditCount = Number(procurement.credit_note?.count || 0);
        const steps = [
            progressStep('Purchase Request', 'done', 'Telusuri dari ' + procurement.purchase_order.number, purchaseUrl),
            progressStep('Purchase Order', 'done', procurement.purchase_order.status_label || procurement.purchase_order.number, purchaseUrl),
            progressStep('Goods Receiving', 'done', procurement.goods_receiving?.number || '-', purchaseUrl),
            progressStep('Supplier Invoice', 'done', data.status_label, ''),
            progressStep('Supplier Payment', paymentDone ? 'done' : (paymentActive ? 'active' : 'pending'), data.payment_status_label, ''),
            progressStep('Supplier Return', returnCount > 0 ? 'done' : 'pending', returnCount > 0 ? returnCount + ' dokumen' : 'Opsional, belum ada', config.returnsUrl ? urlWithParams(config.returnsUrl, { search: procurement.purchase_order.number, type: 'purchase' }) : ''),
            progressStep('Credit Note', creditCount > 0 ? 'done' : 'pending', creditCount > 0 ? creditCount + ' dokumen' : 'Opsional, belum ada', config.creditNotesUrl ? urlWithParams(config.creditNotesUrl, { search: procurement.purchase_order.number, supplier_id: data.supplier_id }) : ''),
        ];

        $('[data-si-detail-progress]').html('<ol class="grid gap-3 sm:grid-cols-2 xl:grid-cols-7">' + steps.join('') + '</ol>');
    }

    function relatedDocument(label, value, helper, url) {
        const content = '<span class="text-xs text-gray-500">' + escapeHtml(label) + '</span><strong class="mt-1 block break-words text-sm text-gray-900">' + escapeHtml(value || '-') + '</strong><span class="mt-1 block text-[11px] leading-4 text-gray-500">' + escapeHtml(helper) + '</span>';
        if (!url) return '<article class="rounded-lg border border-gray-200 p-3">' + content + '</article>';
        return '<a href="' + escapeHtml(url) + '" class="rounded-lg border border-gray-200 p-3 transition hover:border-teal-300 hover:bg-teal-50">' + content + '<span class="mt-2 block text-xs font-semibold text-teal-700">Buka dokumen &#8594;</span></a>';
    }

    function renderRelatedDocuments(data, procurement) {
        if (!procurement.purchase_order) {
            $('[data-si-detail-related]').html('<p class="text-sm text-gray-500">Dokumen terkait belum tersedia.</p>');
            return;
        }

        const purchaseUrl = config.purchasesUrl ? urlWithParams(config.purchasesUrl, { purchase_id: data.purchase_order_id }) : '';
        const returnUrl = config.returnsUrl ? urlWithParams(config.returnsUrl, { search: procurement.purchase_order.number, type: 'purchase' }) : '';
        const creditNoteUrl = config.creditNotesUrl ? urlWithParams(config.creditNotesUrl, { search: procurement.purchase_order.number, supplier_id: data.supplier_id }) : '';
        const documents = [
            relatedDocument('Purchase Request', 'Telusuri dari PO', 'Relasi PR tersedia pada detail Purchase Order.', purchaseUrl),
            relatedDocument('Purchase Order', procurement.purchase_order.number, procurement.purchase_order.status_label || 'Dokumen pemesanan', purchaseUrl),
            relatedDocument('Goods Receiving', procurement.goods_receiving?.number, procurement.goods_receiving?.date_label || 'Dokumen penerimaan', purchaseUrl),
            relatedDocument('Supplier Return', number(procurement.supplier_return?.count, 0) + ' dokumen', procurement.supplier_return?.amount_label || currency(0), returnUrl),
            relatedDocument('Credit Note', number(procurement.credit_note?.count, 0) + ' dokumen', procurement.credit_note?.balance_label || currency(0), creditNoteUrl),
        ];

        $('[data-si-detail-related]').html(documents.join(''));
    }

    function renderSupplierPaymentSummary(data) {
        $('[data-si-payment-summary]').html([
            summaryCard('Total Pembayaran', data.total_payment_label || currency(0), 'teal', 'Settlement yang sudah dicatat.'),
            summaryCard('Outstanding', data.outstanding_amount_label || currency(0), 'rose', data.payment_status_label || 'Belum Dibayar'),
            summaryCard('Status Pembayaran', data.payment_status_label || 'Belum Dibayar', data.payment_status === 'paid' ? 'teal' : (data.payment_status === 'partial' ? 'amber' : 'gray'), 'Status readonly dari Invoice Supplier.'),
            summaryCard('Progress', data.progress?.label || '0%', 'sky', (data.progress?.covered_label || currency(0)) + ' dari ' + (data.progress?.total_label || currency(0))),
        ].join(''));

        const rows = (data.history || []).map(function (item) {
            return '<tr class="border-b border-emerald-100"><td class="px-3 py-2"><a href="' + escapeHtml(item.detail_url) + '" class="font-semibold text-emerald-700">' + escapeHtml(item.payment_number) + '</a></td><td class="px-3 py-2">' + escapeHtml(item.payment_date_label) + '</td><td class="px-3 py-2 text-right font-semibold">' + escapeHtml(item.amount_label) + '</td><td class="px-3 py-2">' + escapeHtml(item.method_label) + '</td><td class="px-3 py-2">' + escapeHtml(item.reference_number || '-') + '</td><td class="px-3 py-2">' + escapeHtml(item.user_name) + '</td><td class="px-3 py-2">' + badge(item.status_label, item.status_badge) + '</td></tr>';
        }).join('');
        $('[data-si-payment-history]').html('<table class="w-full min-w-[900px] text-sm"><thead><tr class="border-b border-emerald-200 text-xs uppercase text-gray-500"><th class="px-3 py-2 text-left">Nomor</th><th class="px-3 py-2 text-left">Tanggal</th><th class="px-3 py-2 text-right">Nominal</th><th class="px-3 py-2 text-left">Metode</th><th class="px-3 py-2 text-left">Referensi</th><th class="px-3 py-2 text-left">User</th><th class="px-3 py-2 text-left">Status</th></tr></thead><tbody>' + (rows || '<tr><td colspan="7" class="px-3 py-5 text-center text-gray-500">Belum ada riwayat pembayaran.</td></tr>') + '</tbody></table>');

        const actions = ['<a href="' + escapeHtml(data.history_url) + '" class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-xs font-semibold text-gray-700">Lihat Riwayat</a>'];
        if (data.can_create) actions.unshift('<a href="' + escapeHtml(data.create_url) + '" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white">Catat Pembayaran</a>');
        else if (data.open_payment) actions.unshift('<a href="' + escapeHtml(data.open_payment.detail_url) + '" class="rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700">Buka ' + escapeHtml(data.open_payment.number) + '</a>');
        else if (data.payment_status === 'paid') actions.unshift('<span class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">Invoice Lunas</span>');
        if (data.latest_print_url) actions.push('<a href="' + escapeHtml(data.latest_print_url) + '" target="_blank" class="rounded-lg border border-blue-200 bg-white px-3 py-2 text-xs font-semibold text-blue-700">Cetak Bukti Terakhir</a>');
        $('[data-si-payment-actions]').html(actions.join(''));
    }

    function loadSupplierPaymentSummary(invoiceId) {
        if (!config.canViewSupplierPayments || !config.supplierPaymentSummaryUrl) {
            $('[data-si-payment-summary]').html('<p class="text-sm text-gray-500 sm:col-span-2 xl:col-span-4">Akses Pembayaran Supplier tidak tersedia untuk user ini.</p>');
            $('[data-si-payment-history], [data-si-payment-actions]').empty();
            return;
        }
        $('[data-si-payment-summary]').html('<p class="text-sm text-gray-500 sm:col-span-2 xl:col-span-4">Memuat riwayat pembayaran...</p>');
        $.getJSON(String(config.supplierPaymentSummaryUrl).replace('__ID__', invoiceId))
            .done(function (response) { renderSupplierPaymentSummary(response.data || {}); })
            .fail(function () { $('[data-si-payment-summary]').html('<p class="text-sm text-rose-600 sm:col-span-2 xl:col-span-4">Riwayat pembayaran belum dapat dimuat.</p>'); });
    }

    function renderDetail(data) {
        const smart = data.smart_information || {};
        const procurement = data.procurement_summary || {};
        $('[data-si-detail-title]').text(data.invoice_number + ' - ' + data.status_label);
        $('[data-si-detail-summary]').html([
            summaryCard('Nilai Invoice', data.grand_total_label, 'teal', 'Total tagihan pada Invoice Supplier.'),
            summaryCard('Total Credit Note', data.credit_note_amount_label || currency(0), 'sky', 'Nilai Credit Note yang sudah dialokasikan.'),
            summaryCard('Total Pembayaran', data.paid_amount_label || currency(0), 'gray', Number(data.paid_amount || 0) > 0 ? 'Pembayaran yang sudah tercatat.' : 'Belum ada pembayaran tercatat.'),
            summaryCard('Outstanding', data.outstanding_amount_label, 'rose', 'Sisa tagihan yang belum diselesaikan.'),
            summaryCard('Tanggal Jatuh Tempo', data.due_date_label, data.due_status_badge === 'rose' ? 'rose' : (data.due_status_badge === 'amber' ? 'amber' : 'teal'), data.due_status_label),
            summaryCard('Status Invoice', data.status_label, 'sky', data.payment_status_label),
        ].join(''));

        renderInvoiceHealth(data, procurement, smart);
        renderOperationalBadges(data, procurement, smart);
        renderProcurementProgress(data, procurement);
        renderRelatedDocuments(data, procurement);
        loadSupplierPaymentSummary(data.id);

        const rows = (data.items || []).map(function (item) {
            const warnings = (item.matching_warnings || []).map(function (warning) { return '<div class="mt-1 text-xs text-amber-700">' + escapeHtml(warning) + '</div>'; }).join('');
            return '<tr class="border-b border-gray-100"><td class="px-3 py-2"><strong class="text-gray-900">' + escapeHtml(item.product_name) + '</strong><p class="text-xs text-gray-500">' + escapeHtml(item.sku || '-') + ' | ' + escapeHtml(item.unit || '-') + '</p></td><td class="px-3 py-2 text-right">' + escapeHtml(item.ordered_quantity_label) + '</td><td class="px-3 py-2 text-right">' + escapeHtml(item.received_quantity_label) + '</td><td class="px-3 py-2 text-right font-semibold">' + escapeHtml(item.invoice_quantity_label) + '</td><td class="px-3 py-2 text-right">' + escapeHtml(item.unit_price_label) + '</td><td class="px-3 py-2 text-right">' + escapeHtml(item.discount_amount_label) + '</td><td class="px-3 py-2 text-right">' + escapeHtml(item.tax_amount_label) + '</td><td class="px-3 py-2 text-right font-semibold">' + escapeHtml(item.line_total_label) + '</td><td class="px-3 py-2">' + badge(item.matching_status_label, item.matching_status === 'matched' ? 'emerald' : 'amber') + warnings + '</td></tr>';
        }).join('');
        $('[data-si-detail-items]').html('<table class="w-full min-w-[1150px] text-sm"><thead><tr class="border-b border-gray-200 text-xs uppercase text-gray-500"><th class="px-3 py-2 text-left">Produk</th><th class="px-3 py-2 text-right">Qty PO</th><th class="px-3 py-2 text-right">Qty Receive</th><th class="px-3 py-2 text-right">Qty Invoice</th><th class="px-3 py-2 text-right">Harga</th><th class="px-3 py-2 text-right">Diskon</th><th class="px-3 py-2 text-right">Pajak</th><th class="px-3 py-2 text-right">Subtotal</th><th class="px-3 py-2 text-left">Matching</th></tr></thead><tbody>' + rows + '</tbody></table>');
        $('[data-si-detail-match-badge]').html(badge(data.matching_status_label, data.matching_status === 'matched' ? 'emerald' : 'amber'));

        $('[data-si-detail-smart]').html([
            keyValue('Lead Time', number(smart.lead_time_days, 0) + ' hari'),
            keyValue('Pembelian Terakhir', (smart.last_purchase_number || '-') + ' | ' + (smart.last_purchase_date_label || '-')),
            keyValue('Outstanding Invoice Lain', smart.outstanding_invoice_amount_label, smart.has_outstanding_invoices ? 'text-amber-700' : ''),
            keyValue('Credit Note Aktif', smart.active_credit_note_balance_label, smart.has_active_credit_note ? 'text-sky-700' : ''),
            keyValue('PO Aktif', number(smart.active_purchase_order_count, 0)),
            smart.has_outstanding_invoices ? '<p class="rounded-lg bg-amber-50 p-2 text-xs font-semibold text-amber-800">Masih memiliki tagihan yang belum lunas.</p>' : '',
            smart.has_active_credit_note ? '<p class="rounded-lg bg-sky-50 p-2 text-xs font-semibold text-sky-800">Memiliki Credit Note yang dapat digunakan.</p>' : '',
        ].join(''));

        renderProcurement(procurement, $('[data-si-detail-procurement]'), data);

        $('[data-si-detail-outstanding]').html('<div class="rounded-lg bg-rose-50 p-4"><p class="text-xs text-rose-700">Outstanding</p><strong class="mt-1 block text-xl text-rose-900">' + escapeHtml(data.outstanding_amount_label) + '</strong></div><div class="mt-3 flex items-center justify-between gap-3"><span class="text-xs text-gray-500">Jatuh Tempo</span>' + badge(data.due_status_label, data.due_status_badge) + '</div><div class="mt-2 flex items-center justify-between gap-3"><span class="text-xs text-gray-500">Credit Note Digunakan</span><strong class="text-xs text-gray-900">' + escapeHtml(data.credit_note_amount_label) + '</strong></div><p class="mt-3 text-xs leading-5 text-gray-500">Riwayat settlement ditampilkan pada panel Pembayaran Supplier.</p>');

        $('[data-si-detail-timeline]').html((data.timeline || []).map(function (item, index, all) {
            const tone = item.current ? 'border-blue-600 bg-blue-600 text-white' : (item.reached ? 'border-teal-600 bg-teal-600 text-white' : 'border-gray-300 bg-white text-gray-400');
            const connector = item.reached ? 'bg-teal-200' : 'bg-gray-200';
            return '<div class="relative flex gap-3 ' + (index === all.length - 1 ? '' : 'pb-5') + '">' + (index === all.length - 1 ? '' : '<span class="absolute left-[15px] top-8 h-[calc(100%-1rem)] w-0.5 ' + connector + '"></span>') + '<span class="relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full border-2 text-sm font-bold ' + tone + '">' + (item.reached ? '&#10003;' : '&#9675;') + '</span><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><strong class="text-sm text-gray-900">' + escapeHtml(item.label) + '</strong>' + (item.current ? badge('Tahap Saat Ini', 'blue') : (item.future_payment_stage ? badge('Tahap Pembayaran', 'gray') : '')) + '</div><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.changed_at || 'Belum berlangsung') + (item.user_name ? ' | ' + escapeHtml(item.user_name) : '') + '</p>' + (item.notes ? '<p class="mt-1 text-xs text-gray-600">' + escapeHtml(item.notes) + '</p>' : '') + '</div></div>';
        }).join(''));

        $('[data-si-detail-attachments]').html((data.attachments || []).map(function (item) {
            return '<a href="' + escapeHtml(item.preview_url) + '" target="_blank" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium text-teal-700 hover:bg-teal-50">' + escapeHtml(item.name) + ' (' + escapeHtml(item.size_label) + ')</a><a href="' + escapeHtml(item.download_url) + '" class="rounded-lg border border-gray-200 px-3 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-50">Unduh</a>';
        }).join('') || '<p class="text-sm text-gray-500">Tidak ada lampiran.</p>');
        $('[data-si-detail-documents]').html((data.documents || []).map(function (item) {
            return '<div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 p-3"><div><strong class="text-sm text-gray-900">' + escapeHtml(item.document_number) + ' v' + item.version + '</strong><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.status_label) + ' | ' + escapeHtml(item.generated_at) + '</p></div>' + (item.download_url ? '<a href="' + escapeHtml(item.download_url) + '" class="text-xs font-semibold text-teal-700">Unduh</a>' : '') + '</div>';
        }).join('') || '<p class="text-sm text-gray-500">Dokumen akan terdaftar saat preview, print, atau export PDF.</p>');
        $('[data-si-detail-audit]').html((data.audit_logs || []).map(function (item) {
            return '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3"><div class="flex items-center justify-between gap-2"><strong class="text-xs text-gray-900">' + escapeHtml(item.event || item.action) + '</strong><span class="text-xs text-gray-500">' + escapeHtml(item.created_at) + '</span></div><p class="mt-1 text-xs text-gray-600">' + escapeHtml(item.description || '-') + '</p><p class="mt-1 text-xs font-medium text-gray-500">' + escapeHtml(item.user_name || 'System') + '</p></div>';
        }).join('') || '<p class="text-sm text-gray-500">Belum ada Audit Trail.</p>');

        const actions = ['<a href="' + escapeHtml(data.preview_url) + '" target="_blank" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">Pratinjau</a>'];
        if (config.canExport) {
            actions.push('<a href="' + escapeHtml(data.print_url) + '" target="_blank" class="rounded-lg border border-sky-200 px-3 py-2 text-sm font-semibold text-sky-700 hover:bg-sky-50">Cetak</a>');
            actions.push('<a href="' + escapeHtml(data.excel_url) + '" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-50">Excel</a>');
            actions.push('<a href="' + escapeHtml(data.pdf_url) + '" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">PDF</a>');
        }
        if (data.can_edit) actions.push('<button type="button" data-si-detail-edit="' + data.id + '" class="rounded-lg border border-teal-200 px-3 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50">Edit Draf</button>');
        if (data.can_register) actions.push('<button type="button" data-si-detail-action="register" data-si-id="' + data.id + '" class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white">Registrasikan</button>');
        if (data.can_verify) actions.push('<button type="button" data-si-detail-action="verify" data-si-id="' + data.id + '" class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold text-white">Verifikasi</button>');
        if (data.can_await_payment) actions.push('<button type="button" data-si-detail-action="awaiting-payment" data-si-id="' + data.id + '" class="rounded-lg bg-amber-600 px-3 py-2 text-sm font-semibold text-white">Siapkan Pembayaran</button>');
        if (data.can_cancel) actions.push('<button type="button" data-si-detail-action="cancel" data-si-id="' + data.id + '" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50">Batalkan</button>');
        $('[data-si-detail-actions]').html(actions.join(''));
        openDetail();
    }

    function actionCopy(action) {
        return {
            register: { title: 'Registrasikan Invoice Supplier?', text: 'Dokumen menjadi referensi invoice resmi.', html: '<div class="space-y-2 text-left text-sm"><p>Dokumen akan menjadi referensi invoice resmi dan metadata invoice disinkronkan ke Goods Receiving.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Diregistrasi.</li><li>Belum membuat pembayaran atau posting keuangan.</li><li>Audit Trail mencatat registrasi.</li></ul></div>', confirm: 'Registrasikan' },
            verify: { title: 'Verifikasi Invoice Supplier?', text: 'Invoice akan diverifikasi satu kali sesuai lifecycle.', html: '<div class="space-y-2 text-left text-sm"><p>Invoice akan diverifikasi berdasarkan dokumen dan hasil three-way matching saat ini.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Diverifikasi.</li><li>Tombol Verifikasi tidak tampil lagi setelah proses berhasil.</li><li>Peringatan matching tetap informatif dan tercatat.</li><li>Belum membuat pembayaran atau posting keuangan.</li></ul></div>', confirm: 'Verifikasi' },
            'awaiting-payment': { title: 'Siapkan Invoice untuk Pembayaran?', text: 'Invoice menjadi eligible untuk proses pembayaran.', html: '<div class="space-y-2 text-left text-sm"><p>Invoice terverifikasi akan disiapkan sebagai dasar Pembayaran Supplier.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Menunggu Pembayaran.</li><li>Belum membuat transaksi pembayaran.</li><li>Belum mengubah kas, bank, atau Financial Recording.</li></ul></div>', confirm: 'Siapkan Pembayaran' },
            cancel: { title: 'Batalkan Invoice Supplier?', text: 'Invoice dibatalkan sebelum settlement.', html: '<div class="space-y-2 text-left text-sm"><p>Invoice akan dibatalkan dan tidak dapat dilanjutkan ke pembayaran.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Dibatalkan.</li><li>Settlement yang sudah terjadi tidak dapat dibatalkan dari aksi ini.</li><li>Alasan disimpan pada Audit Trail.</li></ul></div>', confirm: 'Batalkan' },
        }[action];
    }

    function runAction(action, id) {
        const copy = actionCopy(action);
        if (!copy) return;
        const request = window.Swal ? window.Swal.fire({
            icon: action === 'cancel' ? 'warning' : 'question',
            title: copy.title,
            html: copy.html,
            input: action === 'cancel' ? 'textarea' : undefined,
            inputLabel: action === 'cancel' ? 'Alasan pembatalan' : 'Catatan (opsional)',
            inputPlaceholder: action === 'cancel' ? 'Jelaskan alasan pembatalan' : 'Catatan proses',
            showCancelButton: true,
            confirmButtonText: copy.confirm,
            cancelButtonText: 'Kembali',
            inputValidator: action === 'cancel' ? function (value) { return value ? undefined : 'Alasan pembatalan wajib diisi.'; } : undefined,
        }) : Promise.resolve({ isConfirmed: window.confirm(copy.title + '\n' + copy.text), value: action === 'cancel' ? window.prompt('Alasan pembatalan') : '' });

        request.then(function (result) {
            if (!result.isConfirmed) return;
            const payload = action === 'cancel' ? { reason: result.value } : { notes: result.value || null };
            $.ajax({
                url: resourceUrl(id, action),
                method: 'POST',
                data: payload,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            }).done(function (response) {
                table.ajax.reload(null, false);
                notify('success', 'Berhasil', response.message);
                renderDetail(response.data);
            }).fail(handleAjaxError);
        });
    }

    $(function () {
        initTable();
        $('#si-search, #si-supplier-filter, #si-branch-filter, #si-status-filter, #si-po-filter, #si-invoice-from, #si-invoice-to, #si-due-to, #si-outstanding-filter').on('input change', scheduleReload);
        $('[data-si-create]').on('click', function () { resetForm(); openModal('Registrasi Invoice Supplier'); });
        $('[data-si-close]').on('click', closeModal);
        $('[data-si-detail-close]').on('click', closeDetail);
        $('#si-receipt').on('change', function () { loadContext($(this).val(), editingId); });
        $('#si-number').on('input blur', function () {
            delete latestServerErrors.invoice_number;
            checkDuplicateInvoiceNumber();
        });
        $('#si-invoice-date').on('change', function () { if (context) $('#si-due-date').val(datePlusDays($(this).val(), context.supplier.payment_term_days)); });
        $('#si-other-cost').on('input', updateTotals);
        $items.on('input', '[data-si-invoice-qty]', updateTotals);
        $form.on('submit', submitForm);

        $('#supplier-invoices-table').on('click', '[data-si-detail]', function () { loadInvoice($(this).data('si-detail'), renderDetail); });
        $('#supplier-invoices-table').on('click', '[data-si-edit]', function () { loadInvoice($(this).data('si-edit'), editInvoice); });
        $('#supplier-invoices-table').on('click', '[data-si-action]', function () { runAction($(this).data('si-action'), $(this).data('si-id')); });
        $detailModal.on('click', '[data-si-detail-edit]', function () { loadInvoice($(this).data('si-detail-edit'), editInvoice); });
        $detailModal.on('click', '[data-si-detail-action]', function () { runAction($(this).data('si-detail-action'), $(this).data('si-id')); });

        const quickId = new URLSearchParams(window.location.search).get('supplier_invoice_id');
        if (quickId) loadInvoice(quickId, renderDetail);
    });
});
