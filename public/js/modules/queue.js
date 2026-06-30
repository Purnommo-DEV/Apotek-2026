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

    const config = window.QueueModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-queue-modal]');
    const $form = $('[data-queue-form]');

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

    function queueUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function filters() {
        return {
            queue_date: $('#queue-date-filter').val(),
            branch_id: $('#queue-branch-filter').val(),
            doctor_id: $('#queue-doctor-filter').val(),
            shift_session_id: $('#queue-shift-filter').val(),
            status: $('#queue-status-filter').val(),
        };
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

    function badge(value) {
        const classes = {
            Menunggu: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Dipanggil: 'bg-blue-50 text-blue-700 border-blue-200',
            Dilayani: 'bg-indigo-50 text-indigo-700 border-indigo-200',
            Selesai: 'bg-green-50 text-green-700 border-green-200',
            Dilewati: 'bg-orange-50 text-orange-700 border-orange-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [];

        if (row.can_call) {
            buttons.push('<button type="button" data-queue-action="call" data-queue-id="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Call</button>');
        }
        if (row.can_recall) {
            buttons.push('<button type="button" data-queue-action="recall" data-queue-id="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Recall</button>');
        }
        if (row.can_serve) {
            buttons.push('<button type="button" data-queue-action="serve" data-queue-id="' + row.id + '" class="rounded border border-indigo-200 px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Mulai</button>');
        }
        if (row.can_skip) {
            buttons.push('<button type="button" data-queue-action="skip" data-queue-id="' + row.id + '" class="rounded border border-orange-200 px-2 py-1 text-xs font-medium text-orange-700 hover:bg-orange-50">Skip</button>');
        }
        if (row.can_finish) {
            buttons.push('<button type="button" data-queue-action="finish" data-queue-id="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Finish</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-queue-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data antrian.',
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

    function initTable() {
        table = $('#queues-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    Object.assign(params, filters());
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'queue_number', name: 'queue_number' },
                { data: 'queue_date_label', name: 'queue_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'doctor_name', name: 'doctor.name', orderable: false },
                { data: 'shift_name', name: 'shiftSession.shift.name', orderable: false },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'patient_phone', name: 'patient.phone', orderable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'called_at_label', name: 'called_at', searchable: false },
                { data: 'finished_at_label', name: 'finished_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function loadSummary() {
        $.ajax({
            url: config.summaryUrl,
            method: 'GET',
            data: filters(),
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data || {};
                $('[data-queue-summary-active]').text(data.active_number || '-');
                $('[data-queue-summary-active-patient]').text(data.active_patient || '-');
                $('[data-queue-summary-waiting]').text(data.waiting_total || 0);
                $('[data-queue-summary-finished]').text(data.finished_total || 0);
                $('[data-queue-summary-alert]').text((data.skipped_total || 0) + (data.cancelled_total || 0));
            },
        });
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.find('[name="queue_date"]').val($('#queue-date-filter').val() || config.today);
        $form.find('[name="branch_id"]').val($('#queue-branch-filter').val());
        $form.find('[name="doctor_id"]').val($('#queue-doctor-filter').val());
        $form.find('[name="shift_session_id"]').val($('#queue-shift-filter').val());
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function reloadAll() {
        table.ajax.reload(null, false);
        loadSummary();
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: config.storeUrl,
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                reloadAll();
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

    function postAction(id, action) {
        $.ajax({
            url: queueUrl(id) + '/' + action,
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                reloadAll();
            },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Batalkan antrian?',
            text: 'Antrian akan dibatalkan dan dipindahkan ke arsip.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Batalkan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: queueUrl(id),
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    reloadAll();
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(reloadAll, 300);
    }

    $(function () {
        initTable();
        loadSummary();

        $('#queue-date-filter, #queue-branch-filter, #queue-doctor-filter, #queue-shift-filter, #queue-status-filter').on('change input', reloadWithDelay);
        $('[data-queue-create]').on('click', function () {
            resetForm();
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-queue-close]').on('click', closeModal);
        $form.on('submit', submitForm);
        $('#queue-shift-session-id').on('change', function () {
            const branchId = $(this).find('option:selected').data('branch');
            if (branchId) {
                $('#queue-branch-id').val(branchId);
            }
        });
        $('#queues-table').on('click', '[data-queue-action]', function () {
            postAction($(this).data('queue-id'), $(this).data('queue-action'));
        });
        $('#queues-table').on('click', '[data-queue-delete]', function () {
            confirmDelete($(this).data('queue-delete'));
        });
    });
});
