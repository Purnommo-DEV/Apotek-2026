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

    const config = window.AttendanceModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $checkInModal = $('[data-attendance-check-in-modal]');
    const $requestModal = $('[data-attendance-request-modal]');
    const $checkInForm = $('[data-attendance-check-in-form]');
    const $requestForm = $('[data-attendance-request-form]');

    let recordsTable = null;
    let requestsTable = null;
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

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            $error.text(errors[field][0]).removeClass('hidden');
            $form.find('[name="' + field + '"]').addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($form, loading) {
        const $button = $form.find('[type="submit"]');
        if (loading) {
            $button.data('original-text', $button.text().trim()).text($button.data('loading-text') || 'Menyimpan...').prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Simpan').prop('disabled', false);
    }

    function badge(value) {
        const classes = {
            'Absen Masuk': 'bg-blue-50 text-blue-700 border-blue-200',
            Istirahat: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            'Absen Pulang': 'bg-green-50 text-green-700 border-green-200',
            Menunggu: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Disetujui: 'bg-green-50 text-green-700 border-green-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function language(emptyText) {
        return {
            emptyTable: emptyText,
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

    function recordActions(row) {
        const buttons = [];
        if (row.can_start_break) {
            buttons.push('<button type="button" data-record-break-start="' + row.id + '" class="rounded border border-yellow-200 px-2 py-1 text-xs font-medium text-yellow-700 hover:bg-yellow-50">Mulai Istirahat</button>');
        }
        if (row.can_end_break) {
            buttons.push('<button type="button" data-record-break-end="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Selesai Istirahat</button>');
        }
        if (row.can_check_out) {
            buttons.push('<button type="button" data-record-check-out="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Absen Pulang</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + (buttons.join('') || '-') + '</div>';
    }

    function requestActions(row) {
        if (!row.can_approve) {
            return '-';
        }

        return '<div class="flex flex-wrap gap-2">' +
            '<button type="button" data-request-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Approve</button>' +
            '<button type="button" data-request-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Reject</button>' +
            '</div>';
    }

    function initTables() {
        recordsTable = $('#attendance-records-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.recordsDatatableUrl,
                data: function (params) {
                    params.branch_id = $('#attendance-branch-filter').val();
                    params.user_id = $('#attendance-user-filter').val();
                    params.status = $('#attendance-status-filter').val();
                    params.date = $('#attendance-date-filter').val();
                },
            },
            columns: [
                { data: 'attendance_date_label', name: 'attendance_date' },
                { data: 'user_name', name: 'user.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'shift_name', name: 'shift.name', orderable: false },
                { data: 'check_in_label', name: 'check_in_at' },
                { data: 'break_label', name: 'break_minutes' },
                { data: 'check_out_label', name: 'check_out_at' },
                { data: 'overtime_label', name: 'overtime_minutes' },
                { data: 'status_label', name: 'status', render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return recordActions(row); } },
            ],
            language: language('Belum ada record absensi.'),
        });

        requestsTable = $('#attendance-requests-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.requestsDatatableUrl,
                data: function (params) {
                    params.branch_id = $('#attendance-branch-filter').val();
                    params.user_id = $('#attendance-user-filter').val();
                    params.status = $('#attendance-request-status-filter').val();
                },
            },
            columns: [
                { data: 'user_name', name: 'user.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'type_label', name: 'type', render: badge },
                { data: 'period_label', name: 'start_date' },
                { data: 'time_label', name: 'start_time', searchable: false },
                { data: 'total_minutes', name: 'total_minutes', defaultContent: '-' },
                { data: 'reason', name: 'reason' },
                { data: 'status_label', name: 'status', render: badge },
                { data: 'approver_name', name: 'approver.name', orderable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return requestActions(row); } },
            ],
            language: language('Belum ada pengajuan absensi.'),
        });
    }

    function reloadTables() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            recordsTable.ajax.reload(null, false);
            requestsTable.ajax.reload(null, false);
        }, 250);
    }

    function submitForm($form, url, successModal) {
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: url,
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                successModal.addClass('hidden').removeClass('flex');
                reloadTables();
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
            complete: function () {
                setLoading($form, false);
            },
        });
    }

    function simplePost(url, data) {
        $.ajax({
            url: url,
            method: 'POST',
            data: data || {},
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                reloadTables();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function approveReject(id, action) {
        window.Swal.fire({
            title: action === 'approve' ? 'Approve pengajuan?' : 'Reject pengajuan?',
            input: 'textarea',
            inputLabel: 'Catatan',
            inputPlaceholder: 'Opsional',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: action === 'approve' ? 'Approve' : 'Reject',
            cancelButtonText: 'Tutup',
            confirmButtonColor: action === 'approve' ? '#16a34a' : '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            simplePost(config.requestsBaseUrl + '/' + id + '/' + action, { approval_notes: result.value || '' });
        });
    }

    function switchTab(tab) {
        $('[data-attendance-panel]').addClass('hidden');
        $('[data-attendance-panel="' + tab + '"]').removeClass('hidden');
        $('[data-attendance-tab]').removeClass('bg-blue-600 text-white').addClass('text-gray-700 hover:bg-gray-100');
        $('[data-attendance-tab="' + tab + '"]').addClass('bg-blue-600 text-white').removeClass('text-gray-700 hover:bg-gray-100');
    }

    $(function () {
        initTables();

        $('#attendance-branch-filter, #attendance-user-filter, #attendance-status-filter, #attendance-date-filter, #attendance-request-status-filter').on('change input', reloadTables);
        $('[data-attendance-tab]').on('click', function () { switchTab($(this).data('attendance-tab')); });
        $('[data-attendance-check-in-open]').on('click', function () {
            clearErrors($checkInForm);
            $checkInForm[0].reset();
            $checkInForm.find('[name="attendance_date"]').val(config.today);
            $checkInForm.find('[name="check_in_at"]').val(config.now);
            $checkInModal.removeClass('hidden').addClass('flex');
        });
        $('[data-attendance-request-open]').on('click', function () {
            clearErrors($requestForm);
            $requestForm[0].reset();
            $requestForm.find('[name="start_date"], [name="end_date"]').val(config.today);
            $requestModal.removeClass('hidden').addClass('flex');
        });
        $('[data-attendance-close]').on('click', function () { $checkInModal.addClass('hidden').removeClass('flex'); });
        $('[data-attendance-request-close]').on('click', function () { $requestModal.addClass('hidden').removeClass('flex'); });
        $checkInForm.on('submit', function (event) {
            event.preventDefault();
            submitForm($checkInForm, config.checkInUrl, $checkInModal);
        });
        $requestForm.on('submit', function (event) {
            event.preventDefault();
            submitForm($requestForm, config.requestStoreUrl, $requestModal);
        });
        $('#attendance-records-table').on('click', '[data-record-break-start]', function () {
            simplePost(config.recordsBaseUrl + '/' + $(this).data('record-break-start') + '/break/start');
        });
        $('#attendance-records-table').on('click', '[data-record-break-end]', function () {
            simplePost(config.recordsBaseUrl + '/' + $(this).data('record-break-end') + '/break/end');
        });
        $('#attendance-records-table').on('click', '[data-record-check-out]', function () {
            simplePost(config.recordsBaseUrl + '/' + $(this).data('record-check-out') + '/check-out', { check_out_at: config.now });
        });
        $('#attendance-requests-table').on('click', '[data-request-approve]', function () {
            approveReject($(this).data('request-approve'), 'approve');
        });
        $('#attendance-requests-table').on('click', '[data-request-reject]', function () {
            approveReject($(this).data('request-reject'), 'reject');
        });
    });
});
