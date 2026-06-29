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

    const config = window.ShiftModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $shiftModal = $('[data-shift-modal]');
    const $sessionModal = $('[data-session-modal]');
    const $sessionDetailModal = $('[data-session-detail-modal]');
    const $sessionCloseModal = $('[data-session-close-modal]');
    const $shiftForm = $('[data-shift-form]');
    const $sessionForm = $('[data-session-form]');
    const $sessionCloseForm = $('[data-session-close-form]');
    const $shiftMethod = $('[data-shift-method]');

    let shiftTable = null;
    let sessionTable = null;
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

    function shiftUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function sessionUrl(id) {
        return config.sessionBaseUrl + '/' + id;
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
            $button.text($button.data('loading-text') || 'Menyimpan...');
            $button.prop('disabled', true);
            return;
        }

        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function formatDate(value) {
        if (!value) {
            return '-';
        }

        return new Date(value).toLocaleString('id-ID', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderSessionStatus(value) {
        const open = value === 'Aktif';
        const classes = open
            ? 'bg-blue-50 text-blue-700 border-blue-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function yesNo(value) {
        return value === true || value === 1 || value === '1' ? 'Ya' : 'Tidak';
    }

    function openShiftModal(title) {
        $('[data-shift-modal-title]').text(title);
        $shiftModal.removeClass('hidden').addClass('flex');
    }

    function closeShiftModal() {
        $shiftModal.addClass('hidden').removeClass('flex');
    }

    function resetShiftForm() {
        clearErrors($shiftForm);
        $shiftForm[0].reset();
        $shiftForm.attr('action', config.storeUrl);
        $shiftMethod.val('POST');
        $shiftForm.find('[name="status"]').val('active');
        $shiftForm.find('[name="is_cross_day"][type="checkbox"]').prop('checked', false);
    }

    function fillShiftForm(shift) {
        $shiftForm.find('[name="code"]').val(shift.code);
        $shiftForm.find('[name="name"]').val(shift.name);
        $shiftForm.find('[name="start_time"]').val(shift.start_time);
        $shiftForm.find('[name="end_time"]').val(shift.end_time);
        $shiftForm.find('[name="is_cross_day"][type="checkbox"]').prop('checked', !!shift.is_cross_day);
        $shiftForm.find('[name="status"]').val(shift.status);
        $shiftForm.find('[name="notes"]').val(shift.notes || '');
    }

    function renderShiftActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-shift-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-shift-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function renderSessionActions(row) {
        const buttons = [
            '<button type="button" data-session-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_close) {
            buttons.push('<button type="button" data-session-close-action="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Tutup</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initShiftTable() {
        shiftTable = $('#shifts-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#shift-status-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'duration_label', name: 'start_time', searchable: false },
                { data: 'is_cross_day', name: 'is_cross_day', searchable: false, render: yesNo },
                { data: 'sessions_count', name: 'sessions_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderShiftActions(row); } },
            ],
            language: dataTableLanguage('Belum ada data shift.'),
        });
    }

    function initSessionTable() {
        sessionTable = $('#shift-sessions-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.sessionDatatableUrl,
                data: function (params) {
                    params.branch_id = $('#session-branch-filter').val();
                    params.status = $('#session-status-filter').val();
                    params.shift_date = $('#session-date-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'shift_date_label', name: 'shift_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'shift_name', name: 'shift.name', orderable: false },
                { data: 'shift_time_label', name: 'shift.start_time', orderable: false, searchable: false },
                { data: 'user_name', name: 'user.name', orderable: false },
                { data: 'pharmacist_name', name: 'pharmacist.name', orderable: false },
                { data: 'pharmacist_sip_number', name: 'pharmacist.sip_number', orderable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderSessionStatus },
                { data: 'opened_at_label', name: 'opened_at', searchable: false },
                { data: 'closed_at_label', name: 'closed_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderSessionActions(row); } },
            ],
            language: dataTableLanguage('Belum ada histori shift.'),
        });
    }

    function dataTableLanguage(emptyTable) {
        return {
            emptyTable: emptyTable,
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

    function loadShift(id, callback) {
        $.ajax({
            url: shiftUrl(id),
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

    function submitShiftForm(event) {
        event.preventDefault();
        clearErrors($shiftForm);
        setLoading($shiftForm, true);

        $.ajax({
            url: $shiftForm.attr('action'),
            method: 'POST',
            data: $shiftForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeShiftModal();
                shiftTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($shiftForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($shiftForm, false);
            },
        });
    }

    function confirmDeleteShift(id) {
        window.Swal.fire({
            title: 'Hapus shift?',
            text: 'Shift akan dipindahkan ke arsip.',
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
                url: shiftUrl(id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    shiftTable.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function resetSessionForm() {
        clearErrors($sessionForm);
        $sessionForm[0].reset();
        $sessionForm.find('[name="shift_date"]').val(config.today);
    }

    function openSessionModal() {
        resetSessionForm();
        $sessionModal.removeClass('hidden').addClass('flex');
    }

    function closeSessionModal() {
        $sessionModal.addClass('hidden').removeClass('flex');
    }

    function submitSessionForm(event) {
        event.preventDefault();
        clearErrors($sessionForm);
        setLoading($sessionForm, true);

        $.ajax({
            url: config.sessionStoreUrl,
            method: 'POST',
            data: $sessionForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeSessionModal();
                sessionTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($sessionForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($sessionForm, false);
            },
        });
    }

    function loadSession(id, callback) {
        $.ajax({
            url: sessionUrl(id),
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

    function showSessionDetail(session) {
        $('[data-session-detail-date]').text(session.shift_date_label || '-');
        $('[data-session-detail-branch]').text([session.branch_code, session.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-session-detail-shift]').text([session.shift_code, session.shift_name].filter(Boolean).join(' - ') || '-');
        $('[data-session-detail-status]').text(session.status_label || '-');
        $('[data-session-detail-time]').text(session.shift_time_label || '-');
        $('[data-session-detail-user]').text(session.user_name || '-');
        $('[data-session-detail-pharmacist]').text(session.pharmacist_name || '-');
        $('[data-session-detail-sip]').text(session.pharmacist_sip_number || '-');
        $('[data-session-detail-opened]').text(session.opened_at || '-');
        $('[data-session-detail-closed]').text(session.closed_at || '-');
        $('[data-session-detail-opening-notes]').text(session.opening_notes || '-');
        $('[data-session-detail-closing-notes]').text(session.closing_notes || '-');

        $sessionDetailModal.removeClass('hidden').addClass('flex');
    }

    function openSessionCloseModal(row) {
        clearErrors($sessionCloseForm);
        $sessionCloseForm[0].reset();
        $sessionCloseForm.attr('action', sessionUrl(row.id) + '/close');
        $('[data-session-close-summary]').text(row.shift_date_label + ' | ' + row.branch_name + ' | ' + row.shift_name);
        $sessionCloseModal.removeClass('hidden').addClass('flex');
    }

    function closeSessionCloseModal() {
        $sessionCloseModal.addClass('hidden').removeClass('flex');
    }

    function submitSessionCloseForm(event) {
        event.preventDefault();
        clearErrors($sessionCloseForm);
        setLoading($sessionCloseForm, true);

        $.ajax({
            url: $sessionCloseForm.attr('action'),
            method: 'POST',
            data: $sessionCloseForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeSessionCloseModal();
                sessionTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($sessionCloseForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($sessionCloseForm, false);
            },
        });
    }

    function switchTab(tab) {
        $('[data-shift-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-shift-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-shift-panel]').addClass('hidden');
        $('[data-shift-panel="' + tab + '"]').removeClass('hidden');

        if (tab === 'sessions' && sessionTable) {
            sessionTable.columns.adjust();
        }

        if (tab === 'master' && shiftTable) {
            shiftTable.columns.adjust();
        }
    }

    function reloadSessionWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            sessionTable.ajax.reload();
        }, 300);
    }

    $(function () {
        initShiftTable();
        initSessionTable();

        $('[data-shift-tab]').on('click', function () {
            switchTab($(this).data('shift-tab'));
        });

        $('#shift-status-filter').on('change', function () {
            shiftTable.ajax.reload();
        });

        $('#session-branch-filter, #session-status-filter, #session-date-filter').on('change input', reloadSessionWithDelay);

        $('[data-shift-create]').on('click', function () {
            resetShiftForm();
            openShiftModal('Tambah Shift');
        });

        $('[data-shift-close]').on('click', closeShiftModal);
        $('[data-session-open]').on('click', openSessionModal);
        $('[data-session-close]').on('click', closeSessionModal);
        $('[data-session-detail-close]').on('click', function () {
            $sessionDetailModal.addClass('hidden').removeClass('flex');
        });
        $('[data-session-close-cancel]').on('click', closeSessionCloseModal);

        $shiftForm.on('submit', submitShiftForm);
        $sessionForm.on('submit', submitSessionForm);
        $sessionCloseForm.on('submit', submitSessionCloseForm);

        $('#shifts-table').on('click', '[data-shift-edit]', function () {
            const id = $(this).data('shift-edit');

            loadShift(id, function (shift) {
                resetShiftForm();
                $shiftForm.attr('action', shiftUrl(id));
                $shiftMethod.val('PUT');
                fillShiftForm(shift);
                openShiftModal('Edit Shift');
            });
        });

        $('#shifts-table').on('click', '[data-shift-delete]', function () {
            confirmDeleteShift($(this).data('shift-delete'));
        });

        $('#shift-sessions-table').on('click', '[data-session-detail]', function () {
            loadSession($(this).data('session-detail'), showSessionDetail);
        });

        $('#shift-sessions-table').on('click', '[data-session-close-action]', function () {
            const row = sessionTable.row($(this).closest('tr')).data();
            openSessionCloseModal(row);
        });
    });
});
