(function (factory) {
    function boot() {
        if (typeof window.jQuery === 'function') factory(window.jQuery);
    }
    if (typeof window.jQuery === 'function') boot();
    else window.addEventListener('app:ready', boot, { once: true });
})(function ($) {
    'use strict';

    const config = window.SupplierPaymentModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-sp-modal]');
    const $detailModal = $('[data-sp-detail-modal]');
    const $form = $('[data-sp-form]');
    let table = null;
    let editingId = null;
    let invoiceContext = null;
    let reloadTimer = null;

    function escapeHtml(value) {
        return $('<div>').text(value == null ? '' : String(value)).html();
    }

    function money(value) {
        return 'Rp ' + Number(value || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function numericValue($input) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            return window.App.numeric.number($input);
        }

        return Number($input.val() || 0);
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function badge(label, tone, title) {
        const tones = {
            gray: 'border-gray-200 bg-gray-50 text-gray-700',
            blue: 'border-blue-200 bg-blue-50 text-blue-700',
            amber: 'border-amber-200 bg-amber-50 text-amber-700',
            orange: 'border-orange-200 bg-orange-50 text-orange-700',
            emerald: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            rose: 'border-rose-200 bg-rose-50 text-rose-700',
            violet: 'border-violet-200 bg-violet-50 text-violet-700',
        };
        return '<span class="inline-flex rounded-full border px-2.5 py-1 text-xs font-semibold ' + (tones[tone] || tones.gray) + '"' + (title ? ' title="' + escapeHtml(title) + '"' : '') + '>' + escapeHtml(label || '-') + '</span>';
    }

    function infoCell(label, value, helper) {
        return '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3"><p class="text-xs font-semibold uppercase text-gray-500">' + escapeHtml(label) + '</p><p class="mt-1 text-sm font-semibold text-gray-950">' + escapeHtml(value || '-') + '</p>' + (helper ? '<p class="mt-1 text-xs text-gray-500">' + escapeHtml(helper) + '</p>' : '') + '</div>';
    }

    function resourceUrl(id, suffix) {
        return String(config.baseUrl || '').replace(/\/$/, '') + '/' + id + (suffix ? '/' + suffix : '');
    }

    function templateUrl(template, id) {
        return String(template || '').replace('__ID__', id);
    }

    function notify(icon, title, message) {
        if (window.Swal) {
            window.Swal.fire({ icon: icon, title: title, text: message || undefined });
            return;
        }
        window.alert([title, message].filter(Boolean).join('\n'));
    }

    function filters() {
        return {
            supplier_id: $('#sp-supplier-filter').val(),
            supplier_invoice_id: $('#sp-invoice-filter').val(),
            branch_id: $('#sp-branch-filter').val(),
            status: $('#sp-status-filter').val(),
            payment_method: $('#sp-method-filter').val(),
            date_from: $('#sp-date-from').val(),
            date_to: $('#sp-date-to').val(),
            purchase_order_id: new URLSearchParams(window.location.search).get('purchase_order_id') || '',
        };
    }

    function actionButtons(row) {
        const actions = ['<button type="button" data-sp-detail="' + row.id + '" class="rounded-lg border border-gray-200 px-2.5 py-1.5 text-xs font-semibold text-gray-700 hover:bg-gray-50">Detail</button>'];
        if (row.can_edit) actions.push('<button type="button" data-sp-edit="' + row.id + '" class="rounded-lg border border-emerald-200 px-2.5 py-1.5 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Edit</button>');
        if (row.can_verify) actions.push('<button type="button" data-sp-action="verify" data-sp-id="' + row.id + '" class="rounded-lg bg-blue-600 px-2.5 py-1.5 text-xs font-semibold text-white">Verifikasi</button>');
        if (row.can_settle) actions.push('<button type="button" data-sp-action="settle" data-sp-id="' + row.id + '" class="rounded-lg bg-emerald-700 px-2.5 py-1.5 text-xs font-semibold text-white">Settlement</button>');
        if (row.can_cancel) actions.push('<button type="button" data-sp-action="cancel" data-sp-id="' + row.id + '" class="rounded-lg border border-rose-200 px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">Batalkan</button>');
        return '<div class="flex flex-wrap gap-2">' + actions.join('') + '</div>';
    }

    function initTable() {
        table = $('#supplier-payments-table').DataTable({
            processing: true,
            serverSide: true,
            searchDelay: 350,
            ajax: {
                url: config.datatableUrl,
                data: function (payload) {
                    Object.assign(payload, filters());
                    payload.search.value = $('#sp-search').val();
                },
            },
            order: [[3, 'desc']],
            pageLength: 25,
            columns: [
                { data: 'payment_number', name: 'payment_number', render: function (value, type, row) { return type === 'display' ? '<button type="button" data-sp-detail="' + row.id + '" class="font-semibold text-emerald-700 hover:text-emerald-900">' + escapeHtml(value) + '</button>' : value; } },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'invoice_number', name: 'supplierInvoice.invoice_number', orderable: false },
                { data: 'payment_date_label', name: 'payment_date' },
                { data: 'amount_label', name: 'amount', className: 'text-right' },
                { data: 'outstanding_before_label', name: 'outstanding_before', className: 'text-right' },
                { data: 'outstanding_after_label', name: 'outstanding_after', className: 'text-right' },
                { data: 'payment_method_label', name: 'payment_method', render: function (value, type) { return type === 'display' ? badge(value, 'blue') : value; } },
                { data: 'status_label', name: 'status', render: function (value, type, row) { return type === 'display' ? badge(value, row.status_badge) : value; } },
                { data: null, orderable: false, searchable: false, render: function (_value, _type, row) { return actionButtons(row); } },
            ],
            language: {
                emptyTable: 'Belum ada Pembayaran Supplier.', info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data', infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data', loadingRecords: 'Memuat...', processing: 'Memproses...', search: 'Cari:', zeroRecords: 'Data tidak ditemukan',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });
    }

    function scheduleReload() {
        window.clearTimeout(reloadTimer);
        reloadTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const root = field.split('.')[0];
            $form.find('[data-error-for="' + root + '"]').first().text(errors[field][0]).removeClass('hidden');
            $form.find('[name="' + root + '"], [name="' + root + '[]"]').first().addClass('border-rose-500');
        });
    }

    function openModal(title) {
        $('[data-sp-modal-title]').text(title || 'Catat Pembayaran Supplier');
        $modal.removeClass('hidden').addClass('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function openDetail() {
        $detailModal.removeClass('hidden').addClass('flex');
        document.body.classList.add('overflow-hidden');
    }

    function closeDetail() {
        $detailModal.addClass('hidden').removeClass('flex');
        document.body.classList.remove('overflow-hidden');
    }

    function resetForm(invoiceId) {
        editingId = null;
        invoiceContext = null;
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $('[data-sp-method]').val('POST');
        $('#sp-date').val(config.today);
        $('[data-sp-invoice-context]').html('<p class="text-sm text-gray-500 sm:col-span-2 xl:col-span-4">Pilih Invoice Supplier untuk melihat ringkasannya.</p>');
        $('[data-sp-summary]').html('<p class="text-sm text-emerald-800 sm:col-span-2">Ringkasan akan tampil setelah invoice dipilih.</p>');
        $('[data-sp-summary-status]').empty();
        $('[data-sp-projection]').text('Pilih invoice dan isi nominal untuk melihat proyeksi settlement.').attr('class', 'mt-4 rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500');
        $('[data-sp-progress-label]').text('0%');
        $('[data-sp-progress-bar]').css('width', '0%');
        $('[data-sp-existing-attachments]').empty();
        if (invoiceId) {
            $('#sp-invoice').val(String(invoiceId));
            loadInvoiceContext(invoiceId);
        }
    }

    function renderInvoiceContext(data) {
        invoiceContext = data;
        const due = data.due_information || {};
        const aging = data.aging || {};
        $('[data-sp-invoice-context]').html([
            infoCell('Supplier', (data.supplier_code || '') + ' - ' + (data.supplier_name || '-')),
            infoCell('Invoice Supplier', data.invoice_number, data.invoice_date_label),
            infoCell('Purchase Order', data.purchase_number),
            infoCell('Goods Receiving', data.goods_receipt_number),
            infoCell('Jatuh Tempo', data.due_date_label, due.message),
            infoCell('Grand Total', data.grand_total_label),
            infoCell('Credit Note', data.credit_note_amount_label),
            infoCell('Outstanding Saat Ini', data.outstanding_amount_label, data.payment_status_label),
        ].join(''));
        $('[data-sp-summary]').html([
            infoCell('Total Invoice', data.grand_total_label),
            infoCell('Sudah Dibayar', data.paid_amount_label),
            infoCell('Credit Note', data.credit_note_amount_label),
            infoCell('Outstanding', data.outstanding_amount_label),
            infoCell('Jatuh Tempo', due.label, due.message),
            infoCell('Aging', aging.label, aging.days ? aging.days + ' hari' : null),
        ].join(''));
        $('[data-sp-summary-status]').html(badge(due.label, due.badge, due.message));
        $('[data-sp-progress-label]').text(data.progress?.label || '0%');
        $('[data-sp-progress-bar]').css('width', Math.min(Number(data.progress?.percentage || 0), 100) + '%');
        if (!editingId) setNumericValue($('#sp-amount'), data.outstanding_amount || '');
        updateProjection();
    }

    function loadInvoiceContext(id, callback) {
        invoiceContext = null;
        if (!id) return;
        const url = templateUrl(config.contextUrl, id) + (editingId ? '?current_payment_id=' + editingId : '');
        $.getJSON(url).done(function (response) {
            renderInvoiceContext(response.data || {});
            if (callback) callback(response.data || {});
        }).fail(function (xhr) {
            notify('error', 'Invoice tidak dapat dimuat', (xhr.responseJSON || {}).message || 'Periksa kembali akses dan status invoice.');
        });
    }

    function updateProjection() {
        if (!invoiceContext) return;
        const amount = numericValue($('#sp-amount'));
        const outstanding = Number(invoiceContext.outstanding_amount || 0);
        const after = Math.max(outstanding - amount, 0);
        const invalid = amount <= 0 || amount > outstanding;
        const label = invalid ? 'Nominal perlu diperiksa' : (after <= 0 ? 'Pelunasan Invoice' : 'Pembayaran Sebagian');
        const tone = invalid ? 'border-rose-200 bg-rose-50 text-rose-800' : (after <= 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-orange-200 bg-orange-50 text-orange-800');
        $('[data-sp-projection]').attr('class', 'mt-4 rounded-lg border p-4 text-sm ' + tone).html('<div class="flex items-center justify-between gap-3"><strong>' + escapeHtml(label) + '</strong><span>' + money(amount) + '</span></div><div class="mt-2 flex items-center justify-between gap-3 text-xs"><span>Outstanding sesudah pembayaran</span><strong>' + money(after) + '</strong></div>' + (amount > outstanding ? '<p class="mt-2 text-xs">Nominal tidak boleh melebihi outstanding.</p>' : ''));
        const total = Number(invoiceContext.grand_total || 0);
        const projected = total > 0 ? Math.min(((total - after) / total) * 100, 100) : 0;
        $('[data-sp-progress-label]').text(projected.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%');
        $('[data-sp-progress-bar]').css('width', projected + '%');
    }

    function ensureInvoiceOption(data) {
        if ($('#sp-invoice option[value="' + data.supplier_invoice_id + '"]').length) return;
        $('#sp-invoice').append('<option value="' + data.supplier_invoice_id + '" data-supplier-id="' + data.supplier_id + '">' + escapeHtml(data.invoice_number + ' | ' + data.supplier_name + ' | ' + data.outstanding_before_label) + '</option>');
    }

    function loadPayment(id, callback) {
        $.getJSON(resourceUrl(id)).done(function (response) { callback(response.data || {}); }).fail(function (xhr) { notify('error', 'Data tidak dapat dimuat', (xhr.responseJSON || {}).message); });
    }

    function editPayment(data) {
        resetForm();
        editingId = data.id;
        ensureInvoiceOption(data);
        $form.attr('action', resourceUrl(data.id));
        $('[data-sp-method]').val('PUT');
        $('#sp-number').val(data.payment_number);
        $('#sp-date').val(data.payment_date);
        $('#sp-invoice').val(String(data.supplier_invoice_id));
        $('#sp-method').val(data.payment_method);
        $('#sp-reference').val(data.reference_number || '');
        $('#sp-notes').val(data.notes || '');
        setNumericValue($('#sp-amount'), data.amount);
        renderExistingAttachments(data);
        loadInvoiceContext(data.supplier_invoice_id, function () { setNumericValue($('#sp-amount'), data.amount); updateProjection(); });
        openModal('Edit Draf Pembayaran Supplier');
    }

    function renderExistingAttachments(data) {
        $('[data-sp-existing-attachments]').html((data.attachments || []).map(function (item) {
            return '<span class="inline-flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs"><a href="' + escapeHtml(item.preview_url) + '" target="_blank" class="font-semibold text-emerald-700">' + escapeHtml(item.name) + '</a>' + (item.can_delete ? '<button type="button" data-sp-attachment-delete="' + item.id + '" data-sp-id="' + data.id + '" class="font-semibold text-rose-600">Hapus</button>' : '') + '</span>';
        }).join(''));
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        const $button = $('[data-sp-submit]');
        $button.prop('disabled', true).text('Menyimpan...');
        const formData = new FormData($form[0]);
        formData.set('amount', numericValue($('#sp-amount')));
        $.ajax({
            url: $form.attr('action'), method: 'POST', data: formData, processData: false, contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
        }).done(function (response) {
            notify('success', 'Berhasil', response.message);
            closeModal();
            table.ajax.reload(null, false);
            renderDetail(response.data);
        }).fail(function (xhr) {
            const response = xhr.responseJSON || {};
            if (xhr.status === 422) showErrors(response.errors || {});
            notify('error', 'Pembayaran belum tersimpan', response.message || 'Periksa kembali data yang diisi.');
        }).always(function () { $button.prop('disabled', false).text('Simpan Draf'); });
    }

    function detailSummary(data) {
        const due = data.due_information || {};
        const aging = data.aging || {};
        return [
            infoCell('Supplier', data.supplier_name), infoCell('Invoice Supplier', data.invoice_number), infoCell('Purchase Order', data.purchase_number),
            infoCell('Tanggal', data.payment_date_label), infoCell('Metode', data.payment_method_label, data.reference_number || 'Tanpa referensi'),
            infoCell('Nominal', data.amount_label), infoCell('Outstanding Sebelum', data.outstanding_before_label), infoCell('Outstanding Sesudah', data.outstanding_after_label),
            infoCell('Jatuh Tempo', due.label, due.message), infoCell('Aging', aging.label, aging.days ? aging.days + ' hari' : null),
        ].join('');
    }

    function renderDetail(data) {
        $('[data-sp-detail-title]').text(data.payment_number + ' | ' + data.status_label);
        $('[data-sp-detail-summary]').html(detailSummary(data));
        $('[data-sp-detail-badges]').html(badge(data.status_label, data.status_badge) + badge(data.payment_method_label, 'blue') + (data.smart_badges || []).map(function (item) { return badge(item.label, item.badge); }).join(''));
        $('[data-sp-detail-progress-label]').text(data.progress?.label || '0%');
        $('[data-sp-detail-progress-bar]').css('width', Math.min(Number(data.progress?.percentage || 0), 100) + '%');
        $('[data-sp-detail-timeline]').html((data.timeline || []).map(function (item, index, all) {
            return '<div class="relative flex gap-3 ' + (index === all.length - 1 ? '' : 'pb-5') + '">' + (index === all.length - 1 ? '' : '<span class="absolute left-[15px] top-8 h-[calc(100%-1rem)] w-0.5 bg-emerald-200"></span>') + '<span class="relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full border-2 border-emerald-300 bg-white text-sm font-bold text-emerald-700">&#10003;</span><div><div class="flex flex-wrap items-center gap-2"><strong class="text-sm text-gray-900">' + escapeHtml(item.label) + '</strong>' + (item.current ? badge('Status Saat Ini', item.badge) : '') + '</div><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.changed_at) + ' | ' + escapeHtml(item.user_name) + '</p>' + (item.notes ? '<p class="mt-1 text-xs text-gray-600">' + escapeHtml(item.notes) + '</p>' : '') + '</div></div>';
        }).join('') || '<p class="text-sm text-gray-500">Belum ada timeline.</p>');
        $('[data-sp-detail-attachments]').html((data.attachments || []).map(function (item) {
            return '<div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 bg-gray-50 p-3"><div><a href="' + escapeHtml(item.preview_url) + '" target="_blank" class="text-sm font-semibold text-emerald-700">' + escapeHtml(item.name) + '</a><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.size_label) + ' | ' + escapeHtml(item.uploaded_by || 'System') + '</p></div><div class="flex gap-2"><a href="' + escapeHtml(item.download_url) + '" class="text-xs font-semibold text-blue-700">Unduh</a>' + (item.can_delete ? '<button type="button" data-sp-attachment-delete="' + item.id + '" data-sp-id="' + data.id + '" class="text-xs font-semibold text-rose-700">Hapus</button>' : '') + '</div></div>';
        }).join('') || '<p class="text-sm text-gray-500">Belum ada bukti pembayaran.</p>');
        $('[data-sp-detail-related]').html((data.related_documents || []).map(function (item, index) {
            return '<a href="' + escapeHtml(item.url) + '" class="rounded-lg border ' + (index === (data.related_documents || []).length - 1 ? 'border-emerald-200 bg-emerald-50' : 'border-gray-200 bg-gray-50') + ' p-3 hover:border-emerald-300"><p class="text-xs font-semibold uppercase text-gray-500">' + escapeHtml(item.type) + '</p><p class="mt-1 truncate text-sm font-semibold text-gray-950">' + escapeHtml(item.number) + '</p></a>';
        }).join(''));
        $('[data-sp-detail-documents]').html((data.documents || []).map(function (item) {
            return '<div class="flex items-center justify-between gap-3 rounded-lg border border-gray-200 p-3"><div><strong class="text-sm text-gray-900">' + escapeHtml(item.document_number) + ' v' + item.version + '</strong><p class="mt-1 text-xs text-gray-500">' + escapeHtml(item.status_label) + ' | ' + escapeHtml(item.generated_at) + '</p></div>' + (item.download_url ? '<a href="' + escapeHtml(item.download_url) + '" class="text-xs font-semibold text-emerald-700">Unduh</a>' : '') + '</div>';
        }).join('') || '<p class="text-sm text-gray-500">Dokumen akan terdaftar saat preview, print, atau export PDF.</p>');
        $('[data-sp-detail-audit]').html((data.audit_logs || []).map(function (item) {
            return '<div class="rounded-lg border border-gray-200 bg-gray-50 p-3"><div class="flex items-center justify-between gap-2"><strong class="text-xs text-gray-900">' + escapeHtml(item.event || item.action) + '</strong><span class="text-xs text-gray-500">' + escapeHtml(item.created_at) + '</span></div><p class="mt-1 text-xs text-gray-600">' + escapeHtml(item.description || '-') + '</p><p class="mt-1 text-xs font-medium text-gray-500">' + escapeHtml(item.user_name) + '</p></div>';
        }).join('') || '<p class="text-sm text-gray-500">Belum ada Audit Trail.</p>');

        const actions = ['<a href="' + escapeHtml(data.preview_url) + '" target="_blank" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold text-gray-700">Pratinjau</a>'];
        if (config.canExport) {
            actions.push('<a href="' + escapeHtml(data.print_url) + '" target="_blank" class="rounded-lg border border-blue-200 px-3 py-2 text-sm font-semibold text-blue-700">Cetak Bukti</a>');
            actions.push('<a href="' + escapeHtml(data.excel_url) + '" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700">Excel</a>');
            actions.push('<a href="' + escapeHtml(data.pdf_url) + '" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700">PDF</a>');
        }
        if (data.can_edit) actions.push('<button type="button" data-sp-detail-edit="' + data.id + '" class="rounded-lg border border-emerald-200 px-3 py-2 text-sm font-semibold text-emerald-700">Edit Draf</button>');
        if (data.can_verify) actions.push('<button type="button" data-sp-action="verify" data-sp-id="' + data.id + '" class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white">Verifikasi</button>');
        if (data.can_settle) actions.push('<button type="button" data-sp-action="settle" data-sp-id="' + data.id + '" class="rounded-lg bg-emerald-700 px-3 py-2 text-sm font-semibold text-white">Catat Settlement</button>');
        if (data.can_cancel) actions.push('<button type="button" data-sp-action="cancel" data-sp-id="' + data.id + '" class="rounded-lg border border-rose-200 px-3 py-2 text-sm font-semibold text-rose-700">Batalkan</button>');
        $('[data-sp-detail-actions]').html(actions.join(''));
        openDetail();
    }

    function runAction(action, id) {
        const copy = {
            verify: { title: 'Verifikasi Pembayaran Supplier?', text: 'Data dikunci untuk persiapan settlement.', html: '<div class="space-y-2 text-left text-sm"><p>Nominal, metode, referensi, dan bukti pembayaran akan dikunci untuk persiapan settlement.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Diverifikasi.</li><li>Invoice, hutang, kas, dan bank belum berubah.</li><li>Audit Trail mencatat verifikasi.</li></ul></div>', confirm: 'Verifikasi' },
            settle: { title: 'Catat Settlement Pembayaran?', text: 'Pembayaran diterapkan ke invoice dan hutang supplier.', html: '<div class="space-y-2 text-left text-sm"><p>Pembayaran terverifikasi akan diterapkan ke Invoice Supplier melalui Supplier Debt existing.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Outstanding Invoice Supplier dan Hutang Supplier berkurang.</li><li>Financial Recording existing mencatat pembayaran.</li><li>Status menjadi Sebagian Dibayar atau Lunas.</li><li>Settlement tidak dapat dibatalkan dari modul operasional ini.</li></ul><p>Pastikan bukti dan nominal pembayaran sudah benar.</p></div>', confirm: 'Catat Settlement' },
            cancel: { title: 'Batalkan Pembayaran Supplier?', text: 'Pembatalan hanya berlaku sebelum settlement.', html: '<div class="space-y-2 text-left text-sm"><p>Draf atau pembayaran terverifikasi akan dibatalkan sebelum settlement.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Invoice dan Hutang Supplier tidak berubah.</li><li>Kas, bank, dan Financial Recording tidak berubah.</li><li>Alasan pembatalan disimpan pada Audit Trail.</li></ul></div>', confirm: 'Batalkan' },
        }[action];
        if (!copy) return;
        const request = window.Swal ? window.Swal.fire({
            icon: action === 'cancel' ? 'warning' : 'question', title: copy.title, html: copy.html,
            input: action === 'cancel' ? 'textarea' : undefined, inputLabel: action === 'cancel' ? 'Alasan pembatalan' : 'Catatan (opsional)',
            showCancelButton: true, confirmButtonText: copy.confirm, cancelButtonText: 'Kembali',
            inputValidator: action === 'cancel' ? function (value) { return value ? undefined : 'Alasan pembatalan wajib diisi.'; } : undefined,
        }) : Promise.resolve({ isConfirmed: window.confirm(copy.title + '\n' + copy.text), value: action === 'cancel' ? window.prompt('Alasan pembatalan') : '' });
        request.then(function (result) {
            if (!result.isConfirmed) return;
            $.ajax({ url: resourceUrl(id, action), method: 'POST', data: action === 'cancel' ? { reason: result.value } : { notes: result.value || null }, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken } })
                .done(function (response) { table.ajax.reload(null, false); notify('success', 'Berhasil', response.message); renderDetail(response.data); })
                .fail(function (xhr) { notify('error', 'Proses belum berhasil', (xhr.responseJSON || {}).message || 'Periksa kembali status dokumen.'); });
        });
    }

    function deleteAttachment(paymentId, attachmentId) {
        $.ajax({ url: resourceUrl(paymentId, 'attachments/' + attachmentId), method: 'POST', data: { _method: 'DELETE' }, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken } })
            .done(function (response) { notify('success', 'Berhasil', response.message); renderExistingAttachments(response.data); renderDetail(response.data); })
            .fail(function (xhr) { notify('error', 'Lampiran belum dihapus', (xhr.responseJSON || {}).message); });
    }

    $(function () {
        const params = new URLSearchParams(window.location.search);
        if (params.get('supplier_id')) $('#sp-supplier-filter').val(params.get('supplier_id'));
        if (params.get('supplier_invoice_id')) $('#sp-invoice-filter').val(params.get('supplier_invoice_id'));
        initTable();
        $('#sp-search, #sp-supplier-filter, #sp-invoice-filter, #sp-status-filter, #sp-method-filter, #sp-branch-filter, #sp-date-from, #sp-date-to').on('input change', scheduleReload);
        $('[data-sp-create]').on('click', function () { resetForm(); openModal(); });
        $('[data-sp-close]').on('click', closeModal);
        $('[data-sp-detail-close]').on('click', closeDetail);
        $('#sp-invoice').on('change', function () { loadInvoiceContext($(this).val()); });
        $('#sp-amount').on('input', updateProjection);
        $form.on('submit', submitForm);
        $('#supplier-payments-table').on('click', '[data-sp-detail]', function () { loadPayment($(this).data('sp-detail'), renderDetail); });
        $('#supplier-payments-table').on('click', '[data-sp-edit]', function () { loadPayment($(this).data('sp-edit'), editPayment); });
        $(document).on('click', '[data-sp-action]', function () { runAction($(this).data('sp-action'), $(this).data('sp-id')); });
        $detailModal.on('click', '[data-sp-detail-edit]', function () { loadPayment($(this).data('sp-detail-edit'), editPayment); });
        $(document).on('click', '[data-sp-attachment-delete]', function () { deleteAttachment($(this).data('sp-id'), $(this).data('sp-attachment-delete')); });

        const quickPaymentId = params.get('supplier_payment_id');
        const quickInvoiceId = params.get('invoice_id');
        if (quickPaymentId) loadPayment(quickPaymentId, renderDetail);
        else if (quickInvoiceId && params.get('action') === 'create' && config.canCreate) {
            resetForm(quickInvoiceId);
            openModal();
        }
    });
});
