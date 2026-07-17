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

    const config = window.ExaminationModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-examination-modal]');
    const $form = $('[data-examination-form]');
    const $method = $('[data-examination-method]');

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

    function examinationUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const $input = $targetForm.find('[name="' + field + '"]').first();
            if ($error.length) {
                $error.text(errors[field][0]).removeClass('hidden');
            }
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
            Draf: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Draft: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Selesai: 'bg-green-50 text-green-700 border-green-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-examination-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];
        if (row.can_edit) {
            buttons.push('<button type="button" data-examination-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_complete) {
            buttons.push('<button type="button" data-examination-complete="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Selesai</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-examination-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#examinations-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.date = $('#examination-date-filter').val();
                    params.branch_id = $('#examination-branch-filter').val();
                    params.doctor_id = $('#examination-doctor-filter').val();
                    params.patient_id = $('#examination-patient-filter').val();
                    params.status = $('#examination-status-filter').val();
                },
            },
            order: [[1, 'desc']],
            columns: [
                { data: 'examination_number', name: 'examination_number' },
                { data: 'examination_date_label', name: 'examination_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'doctor_name', name: 'doctor.name', orderable: false },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'queue_number', name: 'queue.queue_number', orderable: false },
                { data: 'assessment_diagnosis', name: 'assessment_diagnosis' },
                { data: 'icd_code', name: 'icd_code' },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'completed_at_label', name: 'completed_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data pemeriksaan.',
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
        $form.find('[name="status"]').val('draft');
        $form.find('[name="examination_date"]').val(config.now);
        $form.find('[name="branch_id"]').val($('#examination-branch-filter').val());
        $form.find('[name="doctor_id"]').val($('#examination-doctor-filter').val());
        $form.find('[name="patient_id"]').val($('#examination-patient-filter').val());
    }

    function openModal(title) {
        $('[data-examination-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function loadExamination(id, callback) {
        $.ajax({
            url: examinationUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function fillForm(examination) {
        Object.keys(examination).forEach(function (key) {
            $form.find('[name="' + key + '"]').val(examination[key] || '');
        });
        $form.find('[name="status"]').val('draft');
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                table.ajax.reload(null, false);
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

    function postComplete(id) {
        $.ajax({
            url: examinationUrl(id) + '/complete',
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                table.ajax.reload(null, false);
            },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Batalkan pemeriksaan?',
            text: 'Draf pemeriksaan akan dibatalkan dan dipindahkan ke arsip.',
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
                url: examinationUrl(id),
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTable();
        $('#examination-date-filter, #examination-branch-filter, #examination-doctor-filter, #examination-patient-filter, #examination-status-filter').on('change input', reloadWithDelay);
        $('[data-examination-create]').on('click', function () {
            resetForm();
            openModal('Buat Pemeriksaan');
        });
        $('[data-examination-close]').on('click', closeModal);
        $form.on('submit', submitForm);
        $form.find('[name="patient_queue_id"]').on('change', function () {
            const $option = $(this).find('option:selected');
            if ($option.data('branch')) { $form.find('[name="branch_id"]').val($option.data('branch')); }
            if ($option.data('patient')) { $form.find('[name="patient_id"]').val($option.data('patient')); }
            if ($option.data('doctor')) { $form.find('[name="doctor_id"]').val($option.data('doctor')); }
            if ($option.data('visit')) { $form.find('[name="patient_visit_id"]').val($option.data('visit')); }
        });
        $('#examinations-table').on('click', '[data-examination-edit]', function () {
            const id = $(this).data('examination-edit');
            loadExamination(id, function (examination) {
                resetForm();
                $form.attr('action', examinationUrl(id));
                $method.val('PUT');
                fillForm(examination);
                openModal('Edit Pemeriksaan');
            });
        });
        $('#examinations-table').on('click', '[data-examination-detail]', function () {
            loadExamination($(this).data('examination-detail'), function (examination) {
                window.Swal.fire({
                    title: examination.examination_number,
                    html: '<div class="text-left text-sm">' +
                        '<p><strong>Pasien:</strong> ' + (examination.patient_name || '-') + '</p>' +
                        '<p><strong>Dokter:</strong> ' + (examination.doctor_name || '-') + '</p>' +
                        '<p><strong>Keluhan:</strong> ' + (examination.subjective_complaint || '-') + '</p>' +
                        '<p><strong>Diagnosa:</strong> ' + (examination.assessment_diagnosis || '-') + '</p>' +
                        '<p><strong>Plan:</strong> ' + (examination.plan_treatment || '-') + '</p>' +
                    '</div>',
                    width: 720,
                });
            });
        });
        $('#examinations-table').on('click', '[data-examination-complete]', function () {
            postComplete($(this).data('examination-complete'));
        });
        $('#examinations-table').on('click', '[data-examination-delete]', function () {
            confirmDelete($(this).data('examination-delete'));
        });
    });
});
