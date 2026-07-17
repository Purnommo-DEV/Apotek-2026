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

    const config = window.SupplierDebtModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $debtModal = $('[data-debt-modal]');
    const $paymentModal = $('[data-payment-modal]');
    const $debtForm = $('[data-debt-form]');
    const $paymentForm = $('[data-payment-form]');
    const $debtMethod = $('[data-debt-method]');
    let debtTable = null;
    let paymentTable = null;
    let filterTimer = null;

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

    function debtUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function numericValue($input) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            return window.App.numeric.number($input);
        }

        return Number(String($input.val() || '0').replace(/\./g, '').replace(',', '.')) || 0;
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function badge(value) {
        const classes = {
            Lunas: 'bg-green-50 text-green-700 border-green-200',
            'Dibayar Sebagian': 'bg-blue-50 text-blue-700 border-blue-200',
            'Jatuh Tempo': 'bg-red-50 text-red-700 border-red-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();
            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($form, isLoading) {
        const $button = $form.find('[type="submit"]');
        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function renderActions(row) {
        const buttons = [];
        if (config.canUniversalExport && config.universalExportBaseUrl) {
            buttons.push('<a href="' + universalExportUrl('supplier-debts', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
            buttons.push('<a href="' + universalExportUrl('supplier-debts', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');
        }
        if (row.can_edit) {
            buttons.push('<button type="button" data-debt-pay="' + row.id + '" data-supplier-id="' + row.supplier_id + '" data-remaining="' + row.remaining_amount + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Bayar</button>');
            buttons.push('<button type="button" data-debt-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-debt-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTables() {
        debtTable = $('#supplier-debts-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#debt-status-filter').val();
                    params.supplier_id = $('#debt-supplier-filter').val();
                    params.branch_id = $('#debt-branch-filter').val();
                },
            },
            columns: [
                { data: 'invoice_number', name: 'invoice_number' },
                { data: 'invoice_label', name: 'invoice_date' },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'purchase_number', name: 'purchaseOrder.purchase_number', orderable: false },
                { data: 'term_days', name: 'term_days', searchable: false },
                { data: 'due_label', name: 'due_date' },
                { data: 'amount_label', name: 'amount', searchable: false },
                { data: 'paid_label', name: 'paid_amount', searchable: false },
                { data: 'remaining_label', name: 'remaining_amount', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada hutang supplier.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });

        paymentTable = $('#supplier-debt-payments-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: { url: config.paymentDatatableUrl },
            columns: [
                { data: 'payment_label', name: 'payment_date' },
                { data: 'invoice_number', name: 'debt.invoice_number', orderable: false },
                { data: 'supplier_name', name: 'debt.supplier.name', orderable: false },
                { data: 'amount_label', name: 'amount', searchable: false },
                { data: 'payment_method_label', name: 'payment_method' },
                { data: 'credit_note_usage_label', name: 'credit_note_usage', orderable: false, searchable: false },
                { data: 'reference_number', name: 'reference_number', defaultContent: '-' },
                { data: 'paid_by_name', name: 'payer.name', orderable: false },
                { data: 'notes', name: 'notes', defaultContent: '-' },
            ],
            language: {
                emptyTable: 'Belum ada pembayaran.',
                info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                lengthMenu: 'Tampilkan _MENU_ data',
                loadingRecords: 'Memuat...',
                processing: 'Memproses...',
                search: 'Cari:',
                zeroRecords: 'Data tidak ditemukan',
                paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });
    }

    function resetDebtForm() {
        clearErrors($debtForm);
        $debtForm[0].reset();
        $debtForm.attr('action', config.storeUrl);
        $debtMethod.val('POST');
        $debtForm.find('[name="invoice_date"]').val(config.today);
        $debtForm.find('[name="term_days"]').val(30);
    }

    function fillForm(data) {
        Object.keys(data || {}).forEach(function (key) {
            const $field = $debtForm.find('[name="' + key + '"]');
            if ($field.length) {
                setNumericValue($field, data[key] || '');
            }
        });
    }

    function renderCreditBalance(data) {
        const notes = data.credit_notes || [];
        const balance = Number(data.balance || 0);

        $paymentForm.data('credit-balance', balance);
        $('[data-payment-credit-balance]').text(money(balance));

        if (!notes.length) {
            $('[data-payment-credit-note-list]').html('<p>Belum ada credit note aktif untuk supplier ini.</p>');
            return;
        }

        $('[data-payment-credit-note-list]').html(notes.map(function (note) {
            return '<p class="flex items-center justify-between gap-2 rounded border border-emerald-100 bg-white px-2 py-1">' +
                '<span>' + (note.credit_note_number || '-') + '</span>' +
                '<span class="font-semibold">' + money(note.balance || 0) + '</span>' +
                '</p>';
        }).join(''));
    }

    function loadCreditBalance(supplierId) {
        renderCreditBalance({ balance: 0, credit_notes: [] });
        if (!supplierId || !config.supplierCreditBalanceUrl) {
            return;
        }

        $.ajax({
            url: config.supplierCreditBalanceUrl + '/' + supplierId + '/balance',
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                renderCreditBalance(response.data || {});
                syncCreditUsage();
            },
            error: function () {
                renderCreditBalance({ balance: 0, credit_notes: [] });
            },
        });
    }

    function syncCreditUsage() {
        const mode = $paymentForm.find('[name="credit_note_usage_mode"]').val();
        const balance = Number($paymentForm.data('credit-balance') || 0);
        const remaining = Number($paymentForm.data('remaining') || 0);
        const $amount = $paymentForm.find('[name="amount"]');
        const $creditAmount = $paymentForm.find('[name="credit_note_usage_amount"]');

        if (mode === 'none') {
            setNumericValue($creditAmount, 0);
            if ($paymentForm.find('[name="payment_method"]').val() === 'credit_note') {
                $paymentForm.find('[name="payment_method"]').val('transfer');
            }
            return;
        }

        const value = mode === 'all'
            ? Math.min(balance, remaining)
            : numericValue($creditAmount);

        setNumericValue($amount, value);
        setNumericValue($creditAmount, value);
        $paymentForm.find('[name="payment_method"]').val('credit_note');
    }

    function loadDebt(id, callback) {
        $.ajax({
            url: debtUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function submit($form, onSuccess) {
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                onSuccess();
                debtTable.ajax.reload(null, false);
                paymentTable.ajax.reload(null, false);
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

    function switchTab(tab) {
        $('[data-debt-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-debt-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-debt-panel]').addClass('hidden');
        $('[data-debt-panel="' + tab + '"]').removeClass('hidden');
        debtTable.columns.adjust();
        paymentTable.columns.adjust();
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { debtTable.ajax.reload(); }, 300);
    }

    $(function () {
        const params = new URLSearchParams(window.location.search);
        if (params.get('supplier_id')) {
            $('#debt-supplier-filter').val(params.get('supplier_id'));
        }

        initTables();

        $('[data-debt-tab]').on('click', function () { switchTab($(this).data('debt-tab')); });
        $('#debt-status-filter, #debt-supplier-filter, #debt-branch-filter').on('change input', reloadWithDelay);
        $('[data-debt-create]').on('click', function () {
            resetDebtForm();
            $('[data-debt-modal-title]').text('Tambah Hutang Supplier');
            $debtModal.removeClass('hidden').addClass('flex');
        });
        $('[data-debt-close]').on('click', function () { $debtModal.addClass('hidden').removeClass('flex'); });
        $('[data-payment-close]').on('click', function () { $paymentModal.addClass('hidden').removeClass('flex'); });
        $debtForm.on('submit', function (event) {
            event.preventDefault();
            submit($debtForm, function () { $debtModal.addClass('hidden').removeClass('flex'); });
        });
        $paymentForm.on('submit', function (event) {
            event.preventDefault();
            submit($paymentForm, function () { $paymentModal.addClass('hidden').removeClass('flex'); });
        });

        $('#supplier-debts-table').on('click', '[data-debt-edit]', function () {
            const id = $(this).data('debt-edit');
            loadDebt(id, function (debt) {
                resetDebtForm();
                $debtForm.attr('action', debtUrl(id));
                $debtMethod.val('PUT');
                fillForm(debt);
                $('[data-debt-modal-title]').text('Edit Hutang Supplier');
                $debtModal.removeClass('hidden').addClass('flex');
            });
        });
        $('#supplier-debts-table').on('click', '[data-debt-pay]', function () {
            const id = $(this).data('debt-pay');
            const supplierId = $(this).data('supplier-id');
            const remaining = Number($(this).data('remaining') || 0);
            clearErrors($paymentForm);
            $paymentForm[0].reset();
            $paymentForm.data('supplier-id', supplierId);
            $paymentForm.data('remaining', remaining);
            $paymentForm.data('credit-balance', 0);
            $paymentForm.attr('action', debtUrl(id) + '/payments');
            $paymentForm.find('[name="payment_date"]').val(config.today);
            $paymentForm.find('[name="payment_method"]').val('transfer');
            $paymentForm.find('[name="credit_note_usage_mode"]').val('none');
            $paymentForm.find('[name="credit_note_usage_amount"]').val(0);
            loadCreditBalance(supplierId);
            $paymentModal.removeClass('hidden').addClass('flex');
        });
        $paymentForm.find('[name="credit_note_usage_mode"]').on('change', syncCreditUsage);
        $paymentForm.find('[name="credit_note_usage_amount"]').on('input change', function () {
            if ($paymentForm.find('[name="credit_note_usage_mode"]').val() === 'partial') {
                syncCreditUsage();
            }
        });
        $paymentForm.find('[name="payment_method"]').on('change', function () {
            if ($(this).val() === 'credit_note') {
                $paymentForm.find('[name="credit_note_usage_mode"]').val('partial');
                syncCreditUsage();
            }
        });
        $('#supplier-debts-table').on('click', '[data-debt-delete]', function () {
            const id = $(this).data('debt-delete');
            window.Swal.fire({
                title: 'Hapus hutang supplier?',
                html: '<div class="space-y-2 text-left text-sm"><p>Record hutang akan dipindahkan ke arsip melalui service existing.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Hutang tidak lagi tampil sebagai record aktif.</li><li>Posting payable untuk hutang manual dibalik oleh Financial Recording existing.</li><li>Purchase Order dan Invoice Supplier sumber tidak diubah.</li></ul><p>Pastikan record yang dipilih sudah benar sebelum melanjutkan.</p></div>',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }
                $.ajax({
                    url: debtUrl(id),
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    success: function (response) {
                        notifySuccess(response.message);
                        debtTable.ajax.reload(null, false);
                    },
                    error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
                });
            });
        });
    });
});
