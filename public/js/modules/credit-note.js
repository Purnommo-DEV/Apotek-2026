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

    const config = window.CreditNoteModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-credit-note-modal]');
    const $form = $('[data-credit-note-form]');
    let table = null;
    let ledgerTable = null;
    let filterTimer = null;

    function notifySuccess(message) {
        if (window.toastr) {
            window.toastr.success(message);
            return;
        }

        alert(message);
    }

    function notifyError(message) {
        if (window.toastr) {
            window.toastr.error(message || 'Terjadi kesalahan.');
            return;
        }

        alert(message || 'Terjadi kesalahan.');
    }

    function money(value) {
        if (window.App?.currency) {
            return window.App.currency(value || 0);
        }

        return 'Rp' + Number(value || 0).toLocaleString('id-ID');
    }

    function escapeHtml(value) {
        return window.App?.escapeHtml
            ? window.App.escapeHtml(value)
            : String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const base = field.split('.')[0];
            $form.find('[data-error-for="' + base + '"]').text(errors[field][0]).removeClass('hidden');
            $form.find('[name="' + base + '"]').addClass('border-rose-500');
        });
    }

    function setLoading(isLoading) {
        const $button = $form.find('[type="submit"]');
        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Memproses...');
            $button.prop('disabled', true);
            return;
        }

        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function filters() {
        return {
            supplier_id: $('#credit-note-supplier-filter').val(),
            branch_id: $('#credit-note-branch-filter').val(),
            status: $('#credit-note-status-filter').val(),
            expired: $('#credit-note-expired-filter').val(),
        };
    }

    function queryString() {
        return $.param(filters());
    }

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function badge(value) {
        value = value || '-';
        const styles = {
            Aktif: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            'Terpakai Sebagian': 'border-blue-200 bg-blue-50 text-blue-700',
            Terpakai: 'border-slate-200 bg-slate-50 text-slate-700',
            Kedaluwarsa: 'border-rose-200 bg-rose-50 text-rose-700',
            Expired: 'border-rose-200 bg-rose-50 text-rose-700',
            Dibatalkan: 'border-rose-200 bg-rose-50 text-rose-700',
        };

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + (styles[value] || 'border-slate-200 bg-slate-50 text-slate-700') + '">' + escapeHtml(value || '-') + '</span>';
    }

    function actions(_value, _type, row) {
        if (!row || !row.id) {
            return '-';
        }

        const buttons = ['<button type="button" data-credit-note-show="' + row.id + '" class="rounded border border-slate-200 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Detail</button>'];
        if (config.canUniversalExport && config.universalExportBaseUrl) {
            buttons.push('<a href="' + universalExportUrl('credit-notes', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
            buttons.push('<a href="' + universalExportUrl('credit-notes', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');
        }
        if (row.can_cancel) {
            buttons.push('<button type="button" data-credit-note-cancel="' + row.id + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Cancel</button>');
        }

        return '<div class="flex flex-wrap gap-1">' + buttons.join('') + '</div>';
    }

    function renderSummary(summary) {
        const data = summary || {};
        $('[data-credit-note-summary="initial_amount_label"]').text(data.initial_amount_label || money(0));
        $('[data-credit-note-summary="outstanding_balance_label"]').text(data.outstanding_balance_label || money(0));
        $('[data-credit-note-summary="total_notes"]').text(data.total_notes || 0);
    }

    function initTables() {
        table = $('#credit-notes-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    return Object.assign(params, filters());
                },
            },
            order: [[5, 'desc']],
            columns: [
                { data: 'credit_note_number', name: 'credit_note_number' },
                { data: 'supplier_name', name: 'supplier.name' },
                { data: 'return_number', name: 'returnOrder.return_number' },
                { data: 'purchase_number', name: 'purchaseOrder.purchase_number' },
                { data: 'invoice_reference', name: 'invoice_reference', defaultContent: '-' },
                { data: 'issued_date_label', name: 'issued_date' },
                { data: 'expired_at_label', name: 'expired_at' },
                { data: 'initial_amount_label', name: 'initial_amount', searchable: false },
                { data: 'balance_label', name: 'balance', searchable: false },
                { data: 'status_label', name: 'status', render: function (data) { return badge(data); } },
                { data: null, orderable: false, searchable: false, render: function (data, type, row) { return actions(data, type, row); } },
            ],
            language: { emptyTable: 'Belum ada credit note supplier.', processing: 'Memproses...', search: 'Cari:' },
        });

        table.on('xhr.dt', function (_event, _settings, json) {
            renderSummary(json?.summary || {});
        });

        ledgerTable = $('#credit-note-ledgers-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.ledgerUrl,
                data: function (params) {
                    params.supplier_id = $('#credit-note-supplier-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'entry_date_label', name: 'entry_date' },
                { data: 'credit_note_number', name: 'creditNote.credit_note_number' },
                { data: 'supplier_name', name: 'supplier.name' },
                { data: 'entry_type_label', name: 'entry_type' },
                { data: 'credit_amount_label', name: 'credit_amount', searchable: false },
                { data: 'debit_amount_label', name: 'debit_amount', searchable: false },
                { data: 'balance_after_label', name: 'balance_after', searchable: false },
                { data: 'reference_number', name: 'reference_number', defaultContent: '-' },
                { data: 'purchase_number', name: 'purchaseOrder.purchase_number' },
                { data: 'return_number', name: 'returnOrder.return_number' },
                { data: 'created_by_name', name: 'creator.name' },
                { data: 'notes', name: 'notes', defaultContent: '-' },
            ],
            language: { emptyTable: 'Belum ada ledger credit note.', processing: 'Memproses...', search: 'Cari:' },
        });
    }

    function loadDashboard() {
        $.get(config.dashboardUrl, { branch_id: $('#credit-note-branch-filter').val() })
            .done(function (response) {
                const data = response.data || {};
                const cards = data.cards || {};
                const monetaryCards = new Set(['total_credit_balance', 'monthly_credit', 'credit_usage_this_month']);
                Object.keys(cards).forEach(function (key) {
                    const value = monetaryCards.has(key)
                        ? money(cards[key])
                        : Number(cards[key] || 0).toLocaleString('id-ID') + ' Dokumen';
                    $('[data-credit-note-card="' + key + '"]').text(value);
                });

                const suppliers = (data.top_suppliers || []).map(function (row) {
                    return '<div class="flex items-center justify-between rounded border border-slate-100 px-3 py-2"><span>' + escapeHtml(row.name) + '</span><strong>' + money(row.balance) + '</strong></div>';
                }).join('');
                $('[data-credit-note-top-suppliers]').html(suppliers || '<p class="text-slate-500">Belum ada data.</p>');

                const reminders = (data.reminders || []).map(function (row) {
                    return '<div class="flex items-center justify-between rounded border border-amber-100 bg-amber-50 px-3 py-2 text-amber-900"><span>Dalam ' + escapeHtml(row.days) + ' hari</span><strong>' + escapeHtml(row.count) + '</strong></div>';
                }).join('');
                $('[data-credit-note-reminders]').html(reminders || '<p class="text-slate-500">Belum ada data.</p>');
            });
    }

    function reloadAll() {
        if (table) table.ajax.reload(null, false);
        if (ledgerTable) ledgerTable.ajax.reload(null, false);
        loadDashboard();
        $('[data-credit-note-export-excel]').attr('href', config.exportExcelUrl + '?' + queryString());
        $('[data-credit-note-export-pdf]').attr('href', config.exportPdfUrl + '?' + queryString());
    }

    function selectedReturnPayload() {
        const raw = $form.find('[name="return_order_id"] option:selected').attr('data-return-payload');
        if (!raw) {
            return null;
        }

        try {
            return JSON.parse(raw);
        } catch (_error) {
            return null;
        }
    }

    function setSummaryField(field, value) {
        $('[data-credit-note-summary-field="' + field + '"]').text(value || '-');
        $('[data-credit-note-supplier-info="' + field + '"]').text(value || '-');
    }

    function numericValue($input) {
        if (window.App?.numeric) {
            return window.App.numeric.number($input);
        }

        return Number($input.val() || 0);
    }

    function renderAmountWarning() {
        const selected = selectedReturnPayload();
        const $amount = $form.find('[name="credit_note_amount"]');
        const amount = numericValue($amount);
        const returnValue = Number(selected?.return_value || 0);
        const invalid = Boolean(selected) && amount > returnValue;
        $('[data-credit-note-amount-warning]').toggleClass('hidden', !invalid);
        $amount.attr('aria-invalid', invalid ? 'true' : 'false');
        $form.find('[type="submit"]').prop('disabled', invalid);
        if (selected) {
            $('[data-credit-note-summary-field="outstanding_credit_label"]').text(money(amount));
        }

        return invalid;
    }

    function renderReturnSummary(data) {
        const $summary = $('[data-credit-note-return-summary]');
        if (!data) {
            $form.find('[name="credit_note_amount"]').removeAttr('max');
            $summary.addClass('hidden');
            setSummaryField('supplier', '-');
            setSummaryField('purchase_number', '-');
            setSummaryField('goods_receipt_number', '-');
            $('[data-credit-note-summary-field="return_date"]').text('-');
            $('[data-credit-note-summary-field="invoice_reference"]').text('-');
            $('[data-credit-note-summary-field="total_quantity"]').text('0');
            $('[data-credit-note-summary-field="tax_total"]').text(money(0));
            $('[data-credit-note-summary-field="return_number"]').text('-');
            $('[data-credit-note-summary-field="return_value_label"]').text(money(0));
            $('[data-credit-note-summary-field="outstanding_credit_label"]').text(money(0));
            $('[data-credit-note-summary-field="status"]').text('-');
            $('[data-credit-note-summary-items]').html('<tr><td colspan="5" class="px-2 py-3 text-center text-slate-500">Pilih Supplier Return untuk melihat detail.</td></tr>');
            $('[data-credit-note-number-preview]').text(config.creditNoteNumberPreview || '-');
            renderAmountWarning();
            return;
        }

        $summary.removeClass('hidden');
        setSummaryField('supplier', data.supplier_name);
        setSummaryField('purchase_number', data.purchase_number);
        setSummaryField('goods_receipt_number', data.goods_receipt_number);
        $('[data-credit-note-summary-field="return_date"]').text(data.return_date_label || data.return_date || '-');
        $('[data-credit-note-summary-field="invoice_reference"]').text(data.invoice_reference || '-');
        $('[data-credit-note-summary-field="total_quantity"]').text(data.total_quantity_label || data.total_quantity || '0');
        $('[data-credit-note-summary-field="tax_total"]').text(data.tax_total_label || money(data.tax_total));
        $('[data-credit-note-summary-field="return_number"]').text(data.return_number || '-');
        $('[data-credit-note-summary-field="return_value_label"]').text(data.return_value_label || money(data.return_value));
        $('[data-credit-note-summary-field="outstanding_credit_label"]').text(data.outstanding_credit_label || money(data.outstanding_credit));
        $('[data-credit-note-summary-field="status"]').text(data.status_label || '-');

        const items = Array.isArray(data.items) ? data.items : [];
        const rows = items.map(function (item) {
            return '<tr class="border-b border-slate-100 last:border-0">' +
                '<td class="px-2 py-2 font-medium text-slate-800">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-2 py-2 text-slate-600">' + escapeHtml(item.quantity_label || item.quantity || '-') + '</td>' +
                '<td class="px-2 py-2 text-slate-600">' + escapeHtml(item.reason || '-') + '</td>' +
                '<td class="px-2 py-2 text-right text-slate-600">' + escapeHtml(item.tax_amount_label || money(item.tax_amount)) + '</td>' +
                '<td class="px-2 py-2 text-right text-slate-800">' + escapeHtml(item.line_total_label || money(item.line_total)) + '</td>' +
                '</tr>';
        }).join('');
        $('[data-credit-note-summary-items]').html(rows || '<tr><td colspan="5" class="px-2 py-3 text-center text-slate-500">Tidak ada detail item retur.</td></tr>');

        if (window.App?.numeric) {
            window.App.numeric.set($form.find('[name="credit_note_amount"]'), data.suggested_credit_note_amount || data.return_value || '');
        } else {
            $form.find('[name="credit_note_amount"]').val(data.suggested_credit_note_amount || data.return_value || '');
        }
        $form.find('[name="credit_note_amount"]').attr('max', Number(data.return_value || 0).toFixed(2));
        $form.find('[name="credit_note_number"]').val(data.credit_note_number || '');
        $form.find('[name="invoice_reference"]').val(data.invoice_reference || '');
        $form.find('[name="notes"]').val(data.notes || '');
        $('[data-credit-note-number-preview]').text(data.credit_note_number || config.creditNoteNumberPreview || '-');
        if (data.credit_note_date) {
            $form.find('[name="issued_date"], [name="effective_date"]').val(data.credit_note_date);
        }
        renderAmountWarning();
    }

    function openModal(returnOrderId) {
        clearErrors();
        $form[0].reset();
        if (window.App?.numeric) {
            window.App.numeric.init($form[0]);
            window.App.numeric.set($form.find('[name="credit_note_amount"]'), '');
        }
        $form.find('[name="issued_date"], [name="effective_date"]').val(new Date().toISOString().slice(0, 10));
        renderReturnSummary(null);

        if (returnOrderId) {
            const value = String(returnOrderId);
            const $option = $form.find('[name="return_order_id"] option').filter(function () {
                return String($(this).val()) === value;
            }).first();

            if (!$option.length) {
                notifyError('Supplier Return tidak tersedia untuk registrasi atau sudah memiliki Credit Note.');
                return;
            }

            $form.find('[name="return_order_id"]').val(value);
        }

        $modal.removeClass('hidden').addClass('flex');
        if (returnOrderId) {
            window.setTimeout(function () {
                renderReturnSummary(selectedReturnPayload());
            }, 0);
        }
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function persistCreditNote() {
        setLoading(true);

        $.ajax({
            url: config.storeUrl,
            method: 'POST',
            data: $form.serialize(),
            headers: { 'X-CSRF-TOKEN': csrfToken },
        })
            .done(function (response) {
                notifySuccess(response.message || 'Credit note berhasil disimpan.');
                closeModal();
                reloadAll();
            })
            .fail(function (xhr) {
                if (xhr.status === 422) {
                    showErrors(xhr.responseJSON?.errors || {});
                    return;
                }
                notifyError(xhr.responseJSON?.message);
            })
            .always(function () {
                setLoading(false);
                renderAmountWarning();
            });
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        if (renderAmountWarning()) {
            showErrors({ credit_note_amount: ['Nilai Credit Note tidak boleh melebihi nilai Supplier Return.'] });
            return;
        }

        const selected = selectedReturnPayload();
        if (!selected) {
            showErrors({ return_order_id: ['Pilih Supplier Return yang akan diregistrasikan.'] });
            return;
        }

        const amount = numericValue($form.find('[name="credit_note_amount"]'));
        const confirmation = window.Swal
            ? window.Swal.fire({
                title: 'Registrasikan Credit Note Supplier?',
                html: '<div class="space-y-2 text-left text-sm"><p>Credit Note untuk <strong>' + escapeHtml(selected.return_number || '-') + '</strong> akan diregistrasikan sebesar <strong>' + escapeHtml(money(amount)) + '</strong>.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status Supplier Return berubah menjadi Credit Note Terdaftar.</li><li>Ledger Credit Note dan Financial Recording hak kredit dibuat satu kali.</li><li>Stok, kas/bank, dan Supplier Payment tidak berubah pada tahap ini.</li><li>Registrasi ulang untuk Supplier Return yang sama akan ditolak.</li></ul><p>Pastikan nomor, tanggal, nilai, pajak, dan referensi sudah sesuai dokumen supplier.</p></div>',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Registrasikan',
                cancelButtonText: 'Periksa Lagi',
                confirmButtonColor: '#059669',
            })
            : Promise.resolve({ isConfirmed: window.confirm('Registrasikan Credit Note Supplier ini?') });

        confirmation.then(function (result) {
            if (result.isConfirmed) {
                persistCreditNote();
            }
        });
    }

    function renderCreditNoteDetail(data) {
        const ledgers = (data.ledgers || []).map(function (ledger) {
            return '<tr><td class="px-2 py-1">' + escapeHtml(ledger.entry_date) + '</td><td class="px-2 py-1">' + escapeHtml(ledger.entry_type_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.credit_amount_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.debit_amount_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.balance_after_label) + '</td></tr>';
        }).join('');
        const invoice = data.supplier_invoice_official;
        const invoiceReference = invoice
            ? '<div class="rounded-lg border border-teal-200 bg-teal-50 p-3"><p class="text-xs text-teal-700">Invoice Reference</p><div class="mt-1 flex flex-wrap items-center justify-between gap-2"><a href="' + escapeHtml(invoice.detail_url) + '" class="font-semibold text-teal-900 hover:underline">' + escapeHtml(invoice.invoice_number) + '</a><span class="text-xs font-semibold text-teal-800">' + escapeHtml(invoice.status_label) + '</span></div><p class="mt-2 text-xs text-teal-800">Outstanding: <strong>' + escapeHtml(invoice.outstanding_amount_label) + '</strong></p></div>'
            : '<p><strong>Invoice Reference:</strong> ' + escapeHtml(data.supplier_invoice_number || data.invoice_reference || '-') + '</p>';

        if (window.Swal) {
            window.Swal.fire({
                title: data.credit_note_number,
                html: '<div class="space-y-3 text-left text-sm">' +
                    '<p><strong>Supplier:</strong> ' + escapeHtml(data.supplier_name || '-') + '</p>' +
                    invoiceReference +
                    '<p><strong>Saldo:</strong> ' + money(data.balance || 0) + ' | <strong>Status:</strong> ' + escapeHtml(data.status_label || '-') + '</p>' +
                    '<div class="overflow-x-auto"><table class="w-full text-xs"><thead><tr><th class="px-2 py-1 text-left">Tanggal</th><th class="px-2 py-1 text-left">Tipe</th><th class="px-2 py-1 text-right">Credit</th><th class="px-2 py-1 text-right">Debit</th><th class="px-2 py-1 text-right">Saldo</th></tr></thead><tbody>' + (ledgers || '<tr><td colspan="5" class="px-2 py-2 text-center text-slate-500">Belum ada ledger</td></tr>') + '</tbody></table></div>' +
                    '</div>',
                width: 720,
            });
        }
    }

    function showDetail(id) {
        $.get(config.baseUrl + '/' + id)
            .done(function (response) {
                const data = response.data || {};
                if (!config.canViewSupplierInvoices || !config.supplierInvoiceLookupUrl || !data.supplier_invoice_number) {
                    renderCreditNoteDetail(data);
                    return;
                }
                $.getJSON(config.supplierInvoiceLookupUrl, { invoice_number: data.supplier_invoice_number })
                    .done(function (invoiceResponse) { data.supplier_invoice_official = (invoiceResponse.data || [])[0] || null; })
                    .always(function () { renderCreditNoteDetail(data); });
            });
    }

    function cancelCreditNote(id) {
        if (!window.Swal) {
            return;
        }

        window.Swal.fire({
            title: 'Batalkan credit note?',
            html: '<div class="space-y-2 text-left text-sm"><p>Credit Note supplier akan ditutup dan tidak dapat digunakan untuk settlement berikutnya.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Sisa saldo ditutup pada ledger Credit Note.</li><li>Financial Recording sumber dibalik oleh service existing.</li><li>Histori Credit Note tetap tersedia dan alasan pembatalan dicatat.</li></ul><p>Pastikan Credit Note yang dipilih memang tidak akan digunakan lagi.</p></div>',
            input: 'text',
            inputLabel: 'Alasan pembatalan',
            inputPlaceholder: 'Alasan pembatalan',
            showCancelButton: true,
            confirmButtonText: 'Batalkan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#e11d48',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: config.baseUrl + '/' + id + '/cancel',
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken },
                data: { cancel_reason: result.value || '' },
            }).done(function (response) {
                notifySuccess(response.message || 'Credit note dibatalkan.');
                reloadAll();
            }).fail(function (xhr) {
                notifyError(xhr.responseJSON?.message);
            });
        });
    }

    function expireCredits() {
        $.ajax({
            url: config.expireUrl,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken },
        }).done(function (response) {
            notifySuccess((response.message || 'Proses expired selesai.') + ' Total: ' + (response.expired_count || 0));
            reloadAll();
        }).fail(function (xhr) {
            notifyError(xhr.responseJSON?.message);
        });
    }

    function bindEvents() {
        $('[data-credit-note-open]').on('click', function () { openModal(); });
        $('[data-credit-note-close]').on('click', closeModal);
        $('[data-credit-note-expire]').on('click', expireCredits);
        $form.on('submit', submitForm);
        $form.on('change', '[name="return_order_id"]', function () {
            renderReturnSummary(selectedReturnPayload());
        });
        $form.on('input change', '[name="credit_note_amount"]', renderAmountWarning);
        $('#credit-notes-table').on('click', '[data-credit-note-show]', function () { showDetail($(this).data('credit-note-show')); });
        $('#credit-notes-table').on('click', '[data-credit-note-cancel]', function () { cancelCreditNote($(this).data('credit-note-cancel')); });
        $('#credit-note-supplier-filter, #credit-note-branch-filter, #credit-note-status-filter, #credit-note-expired-filter').on('change', function () {
            clearTimeout(filterTimer);
            filterTimer = setTimeout(reloadAll, 200);
        });
    }

    $(function () {
        if (!config.datatableUrl || !$('#credit-notes-table').length) {
            return;
        }

        const params = new URLSearchParams(window.location.search);
        if (params.get('supplier_id')) {
            $('#credit-note-supplier-filter').val(params.get('supplier_id'));
        }

        initTables();
        bindEvents();
        loadDashboard();
        if (config.autoOpenRegistration && config.focusedReturnOrderId) {
            window.setTimeout(function () {
                openModal(config.focusedReturnOrderId);
            }, 0);
        }
        if (params.get('search')) {
            table.search(params.get('search')).draw();
            ledgerTable.search(params.get('search')).draw();
        }
    });
});
