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

    const config = window.PatientReceivableModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-receivable-modal]');
    const $paymentModal = $('[data-receivable-payment-modal]');
    const $form = $('[data-receivable-form]');
    const $paymentForm = $('[data-receivable-payment-form]');
    const $method = $('[data-receivable-method]');
    let table = null;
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

    function receivableUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function badge(value) {
        const classes = {
            Lunas: 'bg-green-50 text-green-700 border-green-200',
            Cicilan: 'bg-blue-50 text-blue-700 border-blue-200',
            'Jatuh Tempo': 'bg-red-50 text-red-700 border-red-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const $input = $targetForm.find('[name="' + field + '"]').first();
            $error.text(errors[field][0]).removeClass('hidden');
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

    function renderActions(row) {
        const buttons = [];
        if (row.can_edit) {
            buttons.push('<button type="button" data-receivable-pay="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Bayar</button>');
            buttons.push('<button type="button" data-receivable-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-receivable-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTables() {
        table = $('#patient-receivables-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#receivable-status-filter').val();
                    params.patient_id = $('#receivable-patient-filter').val();
                    params.branch_id = $('#receivable-branch-filter').val();
                },
            },
            columns: [
                { data: 'invoice_number', name: 'invoice_number' },
                { data: 'invoice_label', name: 'invoice_date' },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'sale_number', name: 'sale.sale_number', orderable: false },
                { data: 'term_days', name: 'term_days', searchable: false },
                { data: 'due_label', name: 'due_date' },
                { data: 'amount_label', name: 'amount', searchable: false },
                { data: 'paid_label', name: 'paid_amount', searchable: false },
                { data: 'remaining_label', name: 'remaining_amount', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada piutang pasien.',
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

        paymentTable = $('#patient-receivable-payments-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: { url: config.paymentDatatableUrl },
            columns: [
                { data: 'payment_label', name: 'payment_date' },
                { data: 'invoice_number', name: 'receivable.invoice_number', orderable: false },
                { data: 'patient_name', name: 'receivable.patient.name', orderable: false },
                { data: 'amount_label', name: 'amount', searchable: false },
                { data: 'payment_method', name: 'payment_method' },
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

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="invoice_date"]').val(config.today);
        $form.find('[name="term_days"]').val(14);
    }

    function fillForm(data) {
        Object.keys(data || {}).forEach(function (key) {
            const $field = $form.find('[name="' + key + '"]');
            if ($field.length) {
                setNumericValue($field, data[key] || '');
            }
        });
    }

    function loadReceivable(id, callback) {
        $.ajax({
            url: receivableUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function submit($targetForm, onSuccess) {
        clearErrors($targetForm);
        setLoading($targetForm, true);
        $.ajax({
            url: $targetForm.attr('action'),
            method: 'POST',
            data: $targetForm.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                onSuccess();
                table.ajax.reload(null, false);
                paymentTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($targetForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($targetForm, false); },
        });
    }

    function switchTab(tab) {
        $('[data-receivable-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-receivable-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-receivable-panel]').addClass('hidden');
        $('[data-receivable-panel="' + tab + '"]').removeClass('hidden');
        table.columns.adjust();
        paymentTable.columns.adjust();
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTables();

        $('[data-receivable-tab]').on('click', function () { switchTab($(this).data('receivable-tab')); });
        $('#receivable-status-filter, #receivable-patient-filter, #receivable-branch-filter').on('change input', reloadWithDelay);
        $('[data-receivable-create]').on('click', function () {
            resetForm();
            $('[data-receivable-modal-title]').text('Tambah Piutang Pasien');
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-receivable-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });
        $('[data-receivable-payment-close]').on('click', function () { $paymentModal.addClass('hidden').removeClass('flex'); });
        $form.on('submit', function (event) {
            event.preventDefault();
            submit($form, function () { $modal.addClass('hidden').removeClass('flex'); });
        });
        $paymentForm.on('submit', function (event) {
            event.preventDefault();
            submit($paymentForm, function () { $paymentModal.addClass('hidden').removeClass('flex'); });
        });

        $('#patient-receivables-table').on('click', '[data-receivable-edit]', function () {
            const id = $(this).data('receivable-edit');
            loadReceivable(id, function (receivable) {
                resetForm();
                $form.attr('action', receivableUrl(id));
                $method.val('PUT');
                fillForm(receivable);
                $('[data-receivable-modal-title]').text('Edit Piutang Pasien');
                $modal.removeClass('hidden').addClass('flex');
            });
        });
        $('#patient-receivables-table').on('click', '[data-receivable-pay]', function () {
            const id = $(this).data('receivable-pay');
            clearErrors($paymentForm);
            $paymentForm[0].reset();
            $paymentForm.attr('action', receivableUrl(id) + '/payments');
            $paymentForm.find('[name="payment_date"]').val(config.today);
            $paymentForm.find('[name="payment_method"]').val('cash');
            $paymentModal.removeClass('hidden').addClass('flex');
        });
        $('#patient-receivables-table').on('click', '[data-receivable-delete]', function () {
            const id = $(this).data('receivable-delete');
            window.Swal.fire({
                title: 'Hapus piutang pasien?',
                text: 'Data akan dipindahkan ke arsip.',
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
                    url: receivableUrl(id),
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    success: function (response) {
                        notifySuccess(response.message);
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
                });
            });
        });
    });
});
