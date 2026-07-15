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

    const config = window.FinancialRecordModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $expenseModal = $('[data-financial-expense-modal]');
    const $expenseForm = $('[data-financial-expense-form]');

    let table = null;
    let filterTimer = null;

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

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]').first();

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
        });
    }

    function setLoading($form, isLoading) {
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

    function setNumericValue($input, value) {
        if (window.App?.numeric) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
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

    function renderReference(value, _type, row) {
        const label = value || '-';

        if (!row.reference_url || label === '-') {
            return escapeHtml(label);
        }

        return '<a href="' + escapeHtml(row.reference_url) + '" target="_blank" rel="noopener" class="font-semibold text-emerald-700 hover:text-emerald-800 hover:underline">' + escapeHtml(label) + '</a>';
    }

    function renderBadge(value, type) {
        const styles = {
            direction: {
                Pemasukan: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                Pengeluaran: 'border-rose-200 bg-rose-50 text-rose-700',
                Hutang: 'border-amber-200 bg-amber-50 text-amber-700',
                Piutang: 'border-sky-200 bg-sky-50 text-sky-700',
                'Pembalik Transaksi': 'border-slate-200 bg-slate-50 text-slate-700',
            },
            status: {
                Tercatat: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                Dibatalkan: 'border-rose-200 bg-rose-50 text-rose-700',
            },
            payment: {
                Lunas: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                Sebagian: 'border-blue-200 bg-blue-50 text-blue-700',
                'Belum Bayar': 'border-amber-200 bg-amber-50 text-amber-700',
                Dibatalkan: 'border-rose-200 bg-rose-50 text-rose-700',
            },
            account: {
                Kas: 'border-emerald-200 bg-emerald-50 text-emerald-700',
                Bank: 'border-blue-200 bg-blue-50 text-blue-700',
                Piutang: 'border-sky-200 bg-sky-50 text-sky-700',
                Hutang: 'border-amber-200 bg-amber-50 text-amber-700',
                Campuran: 'border-violet-200 bg-violet-50 text-violet-700',
                'Tidak Ada': 'border-slate-200 bg-slate-50 text-slate-700',
            },
        }[type] || {};
        const classes = styles[value] || 'border-slate-200 bg-slate-50 text-slate-700';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + (value || '-') + '</span>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada pencatatan keuangan.',
            info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
            infoEmpty: 'Tidak ada data',
            lengthMenu: 'Tampilkan _MENU_ data',
            loadingRecords: 'Memuat...',
            processing: 'Memproses...',
            search: 'Cari:',
            zeroRecords: 'Data tidak ditemukan',
            paginate: {
                first: 'Pertama',
                last: 'Terakhir',
                next: 'Berikutnya',
                previous: 'Sebelumnya',
            },
        };
    }

    function initTable() {
        table = $('#financial-records-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.date_from = $('#financial-date-from-filter').val();
                    params.date_to = $('#financial-date-to-filter').val();
                    params.branch_id = $('#financial-branch-filter').val();
                    params.transaction_type = $('#financial-type-filter').val();
                    params.direction = $('#financial-direction-filter').val();
                    params.account_type = $('#financial-account-filter').val();
                    params.payment_status = $('#financial-payment-status-filter').val();
                },
            },
            order: [[1, 'desc']],
            columns: [
                { data: 'record_number', name: 'record_number' },
                { data: 'transaction_date_label', name: 'transaction_date' },
                { data: 'transaction_type_label', name: 'transaction_type', orderable: false },
                { data: 'reference_number', name: 'reference_number', defaultContent: '-', render: renderReference },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'party_name', name: 'party_name', defaultContent: '-' },
                { data: 'expense_category_label', name: 'expense_category', orderable: false, searchable: false },
                { data: 'direction_label', name: 'direction', orderable: false, searchable: false, render: function (value) { return renderBadge(value, 'direction'); } },
                { data: 'account_type_label', name: 'account_type', orderable: false, searchable: false, render: function (value) { return renderBadge(value, 'account'); } },
                { data: 'payment_method_label', name: 'payment_method', orderable: false, searchable: false },
                { data: 'payment_status_label', name: 'payment_status', orderable: false, searchable: false, render: function (value) { return renderBadge(value, 'payment'); } },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'discount_total_label', name: 'discount_total', searchable: false },
                { data: 'tax_base_total_label', name: 'tax_base_total', searchable: false },
                { data: 'grand_total_label', name: 'grand_total', searchable: false },
                { data: 'tax_total_label', name: 'tax_total', searchable: false },
                { data: 'paid_amount_label', name: 'paid_amount', searchable: false },
                { data: 'outstanding_amount_label', name: 'outstanding_amount', searchable: false },
                { data: 'cash_amount_label', name: 'cash_amount', searchable: false },
                { data: 'bank_amount_label', name: 'bank_amount', searchable: false },
                { data: 'receivable_amount_label', name: 'receivable_amount', searchable: false },
                { data: 'payable_amount_label', name: 'payable_amount', searchable: false },
                { data: 'inventory_amount_label', name: 'inventory_amount', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: function (value) { return renderBadge(value, 'status'); } },
                { data: 'creator_name', name: 'creator.name', orderable: false },
                { data: 'audit_note', name: 'audit_note', defaultContent: '-' },
            ],
            language: dataTableLanguage(),
        });
    }

    function openExpenseModal() {
        clearErrors($expenseForm);
        $expenseForm[0].reset();
        $('[data-financial-expense-idempotency-key]').val(newCommandKey());
        $expenseForm.find('[name="transaction_date"]').val(config.today);
        $expenseForm.find('[name="payment_method"]').val('cash');
        setNumericValue($expenseForm.find('[name="amount"]'), 0);
        if (window.App?.numeric) {
            window.App.numeric.init($expenseForm[0]);
        }
        $expenseModal.removeClass('hidden').addClass('flex');
    }

    function closeExpenseModal() {
        $expenseModal.addClass('hidden').removeClass('flex');
    }

    function submitExpenseForm(event) {
        event.preventDefault();
        clearErrors($expenseForm);
        setLoading($expenseForm, true);

        $.ajax({
            url: config.expenseStoreUrl,
            method: 'POST',
            data: window.App?.numeric ? window.App.numeric.formData($expenseForm[0]) : new FormData($expenseForm[0]),
            processData: false,
            contentType: false,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeExpenseModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($expenseForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($expenseForm, false);
            },
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initTable();

        $('#financial-date-from-filter, #financial-date-to-filter, #financial-branch-filter, #financial-type-filter, #financial-direction-filter, #financial-account-filter, #financial-payment-status-filter')
            .on('change input', reloadWithDelay);

        $('[data-financial-expense-open]').on('click', openExpenseModal);
        $('[data-financial-expense-close]').on('click', closeExpenseModal);
        $expenseForm.on('submit', submitExpenseForm);
    });
});
