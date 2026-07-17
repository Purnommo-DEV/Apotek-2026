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

    const config = window.CashModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $openModal = $('[data-cash-open-modal]');
    const $closeModal = $('[data-cash-close-modal]');
    const $approvalModal = $('[data-cash-approval-modal]');
    const $detailModal = $('[data-cash-detail-modal]');
    const $openForm = $('[data-cash-open-form]');
    const $closeForm = $('[data-cash-close-form]');
    const $approvalForm = $('[data-cash-approval-form]');

    let table = null;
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

    function cashUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]').first();

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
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

        $button.text($button.data('original-text') || 'Proses');
        $button.prop('disabled', false);
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function numericValue($input) {
        return window.App?.numeric ? window.App.numeric.number($input) : Number($input.val() || 0);
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function renderStatus(value) {
        const classes = {
            Aktif: 'bg-blue-50 text-blue-700 border-blue-200',
            'Menunggu Persetujuan': 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Disetujui: 'bg-green-50 text-green-700 border-green-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderVariance(_data, _type, row) {
        const variance = Number(row.variance || 0);
        const classes = variance < 0
            ? 'text-red-700'
            : variance > 0
                ? 'text-green-700'
                : 'text-gray-700';

        return '<span class="font-semibold ' + classes + '">' + row.variance_label + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-cash-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_close) {
            buttons.push('<button type="button" data-cash-close-action="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Tutup</button>');
        }

        if (row.can_approve) {
            buttons.push('<button type="button" data-cash-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Approve</button>');
            buttons.push('<button type="button" data-cash-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Reject</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data kas.',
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
        table = $('#cash-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#cash-branch-filter').val();
                    params.status = $('#cash-status-filter').val();
                    params.cash_date = $('#cash-date-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'cash_date_label', name: 'cash_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'shift_name', name: 'shiftSession.shift.name', orderable: false },
                { data: 'shift_time_label', name: 'shiftSession.shift.start_time', orderable: false, searchable: false },
                { data: 'shift_user_name', name: 'shiftSession.user.name', orderable: false },
                { data: 'opening_cash_label', name: 'opening_cash', searchable: false },
                { data: 'expected_cash_label', name: 'expected_cash', searchable: false },
                { data: 'actual_cash_label', name: 'actual_cash', searchable: false },
                { data: 'variance_label', name: 'variance', searchable: false, render: renderVariance },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'opened_at_label', name: 'opened_at', searchable: false },
                { data: 'closed_at_label', name: 'closed_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function openOpeningModal() {
        clearErrors($openForm);
        $openForm[0].reset();
        setNumericValue($openForm.find('[name="opening_cash"]'), 0);
        $openModal.removeClass('hidden').addClass('flex');
    }

    function closeOpeningModal() {
        $openModal.addClass('hidden').removeClass('flex');
    }

    function submitOpenForm(event) {
        event.preventDefault();
        clearErrors($openForm);
        setLoading($openForm, true);

        const selectedShiftSession = $openForm.find('[name="shift_session_id"]').val();

        $.ajax({
            url: config.storeUrl,
            method: 'POST',
            data: $openForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                if (selectedShiftSession) {
                    $openForm.find('[name="shift_session_id"] option[value="' + selectedShiftSession + '"]').remove();
                }
                closeOpeningModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($openForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($openForm, false);
            },
        });
    }

    function updateVariancePreview() {
        const expected = numericValue($closeForm.find('[name="expected_cash"]'));
        const actual = numericValue($closeForm.find('[name="actual_cash"]'));
        const variance = actual - expected;
        const $preview = $('[data-cash-variance-preview]');

        $preview.text(money(variance));
        $preview.removeClass('text-red-700 text-green-700 text-gray-900');
        $preview.addClass(variance < 0 ? 'text-red-700' : variance > 0 ? 'text-green-700' : 'text-gray-900');
    }

    function openCloseModal(row) {
        clearErrors($closeForm);
        $closeForm[0].reset();
        $closeForm.attr('action', cashUrl(row.id) + '/close');
        setNumericValue($closeForm.find('[name="expected_cash"]'), row.opening_cash || 0);
        setNumericValue($closeForm.find('[name="actual_cash"]'), row.opening_cash || 0);
        $('[data-cash-close-summary]').text(row.cash_date_label + ' | ' + row.branch_name + ' | ' + row.shift_name + ' | Opening ' + row.opening_cash_label);
        updateVariancePreview();
        $closeModal.removeClass('hidden').addClass('flex');
    }

    function closeCloseModal() {
        $closeModal.addClass('hidden').removeClass('flex');
    }

    function submitCloseForm(event) {
        event.preventDefault();
        clearErrors($closeForm);
        setLoading($closeForm, true);

        $.ajax({
            url: $closeForm.attr('action'),
            method: 'POST',
            data: $closeForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeCloseModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($closeForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($closeForm, false);
            },
        });
    }

    function openApprovalModal(row, action) {
        clearErrors($approvalForm);
        $approvalForm[0].reset();
        $approvalForm.attr('action', cashUrl(row.id) + '/' + action);
        $('[data-cash-approval-title]').text(action === 'approve' ? 'Approve Kas' : 'Reject Kas');
        $('[data-cash-approval-summary]').text(row.cash_date_label + ' | ' + row.branch_name + ' | Selisih ' + row.variance_label);
        $approvalModal.removeClass('hidden').addClass('flex');
    }

    function closeApprovalModal() {
        $approvalModal.addClass('hidden').removeClass('flex');
    }

    function submitApprovalForm(event) {
        event.preventDefault();
        clearErrors($approvalForm);
        setLoading($approvalForm, true);

        $.ajax({
            url: $approvalForm.attr('action'),
            method: 'POST',
            data: $approvalForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeApprovalModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($approvalForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($approvalForm, false);
            },
        });
    }

    function loadCash(id, callback) {
        $.ajax({
            url: cashUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                callback(response.data);
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function showDetail(cash) {
        $('[data-cash-detail-date]').text(cash.cash_date_label || '-');
        $('[data-cash-detail-branch]').text([cash.branch_code, cash.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-cash-detail-shift]').text([cash.shift_code, cash.shift_name].filter(Boolean).join(' - ') || '-');
        $('[data-cash-detail-status]').text(cash.status_label || '-');
        $('[data-cash-detail-opening]').text(cash.opening_cash_label || '-');
        $('[data-cash-detail-expected]').text(cash.expected_cash_label || '-');
        $('[data-cash-detail-actual]').text(cash.actual_cash_label || '-');
        $('[data-cash-detail-variance]').text(cash.variance_label || '-');
        $('[data-cash-detail-opener]').text(cash.opened_by_name || '-');
        $('[data-cash-detail-closer]').text(cash.closed_by_name || '-');
        $('[data-cash-detail-approver]').text(cash.approved_by_name || '-');
        $('[data-cash-detail-shift-user]').text(cash.shift_user_name || '-');
        $('[data-cash-detail-opened]').text(cash.opened_at || '-');
        $('[data-cash-detail-closed]').text(cash.closed_at || '-');
        $('[data-cash-detail-approved]').text(cash.approved_at || '-');
        $('[data-cash-detail-rejected]').text(cash.rejected_at || '-');
        $('[data-cash-detail-opening-notes]').text(cash.opening_notes || '-');
        $('[data-cash-detail-closing-notes]').text(cash.closing_notes || '-');
        $('[data-cash-detail-approval-notes]').text(cash.approval_notes || '-');

        const summary = cash.sales_summary || {};
        $('[data-cash-sales-total-qty]').text(summary.total_qty || '0');
        $('[data-cash-sales-total]').text(summary.total_sales_label || '-');
        $('[data-cash-sales-discount]').text(summary.discount_total_label || '-');
        $('[data-cash-sales-tax]').text(summary.tax_total_label || '-');
        $('[data-cash-sales-grand-total]').text(summary.grand_total_label || '-');

        const productRows = (summary.products || []).map(function (item) {
            return '<tr class="border-b border-emerald-50">' +
                '<td class="px-3 py-2">' + (item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.quantity || '0') + ' ' + (item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (item.subtotal_label || '-') + '</td>' +
                '</tr>';
        });
        $('[data-cash-sales-products]').html(productRows.join('') || '<tr><td colspan="4" class="px-3 py-3 text-gray-500">Belum ada penjualan pada sesi kas ini.</td></tr>');

        const paymentRows = (summary.payment_methods || []).map(function (payment) {
            return '<div class="flex items-center justify-between gap-3 rounded border border-emerald-50 bg-emerald-50/50 px-3 py-2">' +
                '<span class="text-gray-600">' + (payment.method || '-') + '</span>' +
                '<strong class="text-gray-900">' + (payment.amount_label || '-') + '</strong>' +
                '</div>';
        });
        $('[data-cash-sales-payments]').html(paymentRows.join('') || '<p class="text-gray-500">Belum ada pembayaran.</p>');

        $detailModal.removeClass('hidden').addClass('flex');
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initTable();

        $('#cash-branch-filter, #cash-status-filter, #cash-date-filter').on('change input', reloadWithDelay);
        $('[data-cash-open]').on('click', openOpeningModal);
        $('[data-cash-open-close]').on('click', closeOpeningModal);
        $('[data-cash-close-cancel]').on('click', closeCloseModal);
        $('[data-cash-approval-cancel]').on('click', closeApprovalModal);
        $('[data-cash-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $openForm.on('submit', submitOpenForm);
        $closeForm.on('submit', submitCloseForm);
        $approvalForm.on('submit', submitApprovalForm);
        $closeForm.on('input', '[name="expected_cash"], [name="actual_cash"]', updateVariancePreview);

        $('#cash-table').on('click', '[data-cash-detail]', function () {
            loadCash($(this).data('cash-detail'), showDetail);
        });

        $('#cash-table').on('click', '[data-cash-close-action]', function () {
            openCloseModal(table.row($(this).closest('tr')).data());
        });

        $('#cash-table').on('click', '[data-cash-approve]', function () {
            openApprovalModal(table.row($(this).closest('tr')).data(), 'approve');
        });

        $('#cash-table').on('click', '[data-cash-reject]', function () {
            openApprovalModal(table.row($(this).closest('tr')).data(), 'reject');
        });
    });
});
