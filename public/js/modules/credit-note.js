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
        const styles = {
            Aktif: 'border-emerald-200 bg-emerald-50 text-emerald-700',
            'Terpakai Sebagian': 'border-blue-200 bg-blue-50 text-blue-700',
            Terpakai: 'border-slate-200 bg-slate-50 text-slate-700',
            Expired: 'border-rose-200 bg-rose-50 text-rose-700',
            Dibatalkan: 'border-rose-200 bg-rose-50 text-rose-700',
        };

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + (styles[value] || 'border-slate-200 bg-slate-50 text-slate-700') + '">' + escapeHtml(value || '-') + '</span>';
    }

    function actions(_value, _type, row) {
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
                data: filters,
                dataSrc: function (json) {
                    renderSummary(json?.summary || {});
                    return json.data || [];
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
                { data: 'status_label', name: 'status', render: badge },
                { data: null, orderable: false, searchable: false, render: actions },
            ],
            language: { emptyTable: 'Belum ada credit note supplier.', processing: 'Memproses...', search: 'Cari:' },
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
                Object.keys(cards).forEach(function (key) {
                    const value = key.includes('balance') || key.includes('credit') || key.includes('usage')
                        ? money(cards[key])
                        : cards[key];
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

    function openModal() {
        clearErrors();
        $form[0].reset();
        $form.find('[name="issued_date"], [name="effective_date"]').val(new Date().toISOString().slice(0, 10));
        $modal.removeClass('hidden').addClass('flex');
        if (window.App?.numeric) {
            window.App.numeric.init($form[0]);
        }
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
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
            });
    }

    function showDetail(id) {
        $.get(config.baseUrl + '/' + id)
            .done(function (response) {
                const data = response.data || {};
                const ledgers = (data.ledgers || []).map(function (ledger) {
                    return '<tr><td class="px-2 py-1">' + escapeHtml(ledger.entry_date) + '</td><td class="px-2 py-1">' + escapeHtml(ledger.entry_type_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.credit_amount_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.debit_amount_label) + '</td><td class="px-2 py-1 text-right">' + escapeHtml(ledger.balance_after_label) + '</td></tr>';
                }).join('');

                if (window.Swal) {
                    window.Swal.fire({
                        title: data.credit_note_number,
                        html: '<div class="space-y-3 text-left text-sm">' +
                            '<p><strong>Supplier:</strong> ' + escapeHtml(data.supplier_name || '-') + '</p>' +
                            '<p><strong>Saldo:</strong> ' + money(data.balance || 0) + ' | <strong>Status:</strong> ' + escapeHtml(data.status_label || '-') + '</p>' +
                            '<div class="overflow-x-auto"><table class="w-full text-xs"><thead><tr><th class="px-2 py-1 text-left">Tanggal</th><th class="px-2 py-1 text-left">Tipe</th><th class="px-2 py-1 text-right">Credit</th><th class="px-2 py-1 text-right">Debit</th><th class="px-2 py-1 text-right">Saldo</th></tr></thead><tbody>' + (ledgers || '<tr><td colspan="5" class="px-2 py-2 text-center text-slate-500">Belum ada ledger</td></tr>') + '</tbody></table></div>' +
                            '</div>',
                        width: 720,
                    });
                }
            });
    }

    function cancelCreditNote(id) {
        if (!window.Swal) {
            return;
        }

        window.Swal.fire({
            title: 'Batalkan credit note?',
            input: 'text',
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
        $('[data-credit-note-open]').on('click', openModal);
        $('[data-credit-note-close]').on('click', closeModal);
        $('[data-credit-note-expire]').on('click', expireCredits);
        $form.on('submit', submitForm);
        $form.on('change', '[name="return_order_id"]', function () {
            const $option = $(this).find(':selected');
            $form.find('[name="credit_note_number"]').val($option.data('number') || '');
            $form.find('[name="credit_note_amount"]').val($option.data('amount') || '');
        });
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

        initTables();
        bindEvents();
        loadDashboard();
    });
});
