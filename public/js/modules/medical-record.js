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

    const config = window.MedicalRecordModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-medical-record-modal]');
    const $form = $('[data-medical-record-form]');
    const $method = $('[data-medical-record-method]');
    let attachmentsTable = null;
    let auditsTable = null;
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

    function attachmentUrl(id) {
        return config.attachmentsBaseUrl + '/' + id;
    }

    function selectedPatientId() {
        return $('#medical-record-patient-filter').val();
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();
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
            Aktif: 'bg-green-50 text-green-700 border-green-200',
            Arsip: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function dataTableLanguage(emptyText) {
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

    function renderAttachmentActions(row) {
        const buttons = [
            '<a href="' + attachmentUrl(row.id) + '/download" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Download</a>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-medical-record-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
            buttons.push('<button type="button" data-medical-record-archive="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Arsip</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTables() {
        attachmentsTable = $('#medical-record-attachments-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.attachmentsDatatableUrl,
                data: function (params) {
                    params.patient_id = selectedPatientId();
                    params.category = $('#medical-record-category-filter').val();
                },
            },
            order: [[9, 'desc']],
            columns: [
                { data: 'title', name: 'title' },
                { data: 'category_label', name: 'category', orderable: false },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'reference_label', name: 'reference_label', orderable: false, searchable: false },
                { data: 'file_name', name: 'file_name' },
                { data: 'file_size_label', name: 'file_size', searchable: false },
                { data: 'status_label', name: 'is_active', orderable: false, render: badge },
                { data: 'created_at_label', name: 'created_at' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderAttachmentActions(row); } },
            ],
            language: dataTableLanguage('Belum ada lampiran rekam medis.'),
        });

        auditsTable = $('#medical-record-audits-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.auditsDatatableUrl,
                data: function (params) {
                    params.patient_id = selectedPatientId();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'created_at_label', name: 'created_at' },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'action', name: 'action' },
                { data: 'actor_name', name: 'actor.name', orderable: false },
                { data: 'notes', name: 'notes', defaultContent: '-' },
            ],
            language: dataTableLanguage('Belum ada audit rekam medis.'),
        });
    }

    function renderTimeline(rows) {
        if (!rows.length) {
            $('[data-medical-record-timeline]').html('<div class="rounded border border-dashed border-gray-300 p-6 text-center text-sm text-gray-500">Belum ada timeline untuk filter ini.</div>');
            return;
        }

        const html = rows.map(function (row) {
            return '<div class="rounded border border-gray-200 p-4">' +
                '<div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">' +
                    '<div>' +
                        '<p class="text-xs font-semibold uppercase text-blue-700">' + row.type_label + ' | ' + row.occurred_at_label + '</p>' +
                        '<p class="mt-1 text-sm font-semibold text-gray-900">' + row.reference_number + ' - ' + row.title + '</p>' +
                        '<p class="mt-1 text-sm text-gray-600">Cabang: ' + row.branch_name + ' | Dokter: ' + row.doctor_name + '</p>' +
                    '</div>' +
                    '<span class="inline-flex rounded border border-gray-200 px-2 py-1 text-xs font-medium text-gray-700">' + row.status_label + '</span>' +
                '</div>' +
                '<div class="mt-3 grid gap-3 md:grid-cols-2">' +
                    '<div><p class="text-xs font-medium text-gray-500">Diagnosa / Kategori</p><p class="mt-1 text-sm text-gray-800">' + row.diagnosis + '</p></div>' +
                    '<div><p class="text-xs font-medium text-gray-500">Tindakan / Catatan</p><p class="mt-1 text-sm text-gray-800">' + row.treatment + '</p></div>' +
                '</div>' +
            '</div>';
        });

        $('[data-medical-record-timeline]').html(html.join(''));
    }

    function loadTimeline() {
        const patientId = selectedPatientId();
        if (!patientId) {
            renderTimeline([]);
            return;
        }

        $.ajax({
            url: config.timelineUrl,
            method: 'GET',
            data: {
                patient_id: patientId,
                type: $('#medical-record-type-filter').val(),
                from: $('#medical-record-from-filter').val(),
                to: $('#medical-record-to-filter').val(),
            },
            headers: { Accept: 'application/json' },
            success: function (response) {
                renderTimeline(response.data || []);
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function loadSummary() {
        const patientId = selectedPatientId();
        if (!patientId) {
            $('[data-summary-patient]').text('Pilih pasien');
            $('[data-summary-meta], [data-summary-allergy], [data-summary-latest-number], [data-summary-latest-date], [data-summary-latest-doctor], [data-summary-latest-diagnosis]').text('-');
            $('[data-summary-visits], [data-summary-examinations], [data-summary-prescriptions], [data-summary-attachments]').text('0');
            return;
        }

        $.ajax({
            url: config.summaryBaseUrl + '/' + patientId + '/summary',
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data;
                $('[data-summary-patient]').text(data.patient.patient_number + ' - ' + data.patient.name);
                $('[data-summary-meta]').text(data.patient.gender_label + ' | ' + data.patient.birth_date_label + ' | ' + data.patient.age_label + ' | ' + (data.patient.phone || '-'));
                $('[data-summary-allergy]').text('Alergi: ' + data.patient.allergy_notes);
                $('[data-summary-visits]').text(data.counts.visits);
                $('[data-summary-examinations]').text(data.counts.examinations);
                $('[data-summary-prescriptions]').text(data.counts.prescriptions);
                $('[data-summary-attachments]').text(data.counts.attachments);
                $('[data-summary-latest-number]').text(data.latest.examination_number);
                $('[data-summary-latest-date]').text(data.latest.examination_date);
                $('[data-summary-latest-doctor]').text(data.latest.doctor_name);
                $('[data-summary-latest-diagnosis]').text(data.latest.diagnosis);
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function reloadAll() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            loadSummary();
            loadTimeline();
            attachmentsTable.ajax.reload();
            auditsTable.ajax.reload();
        }, 250);
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.attachmentsStoreUrl);
        $method.val('POST');
        $('[data-current-file]').text('');
        $('[data-medical-record-modal-title]').text('Upload Lampiran');
        if (selectedPatientId()) {
            $('#medical-record-patient-id').val(selectedPatientId());
        }
    }

    function openModal() {
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function fillForm(attachment) {
        $('#medical-record-patient-id').val(attachment.patient_id);
        $('#medical-record-branch-id').val(attachment.branch_id || '');
        $('#medical-record-examination-id').val(attachment.medical_examination_id || '');
        $('#medical-record-visit-id').val(attachment.patient_visit_id || '');
        $('#medical-record-prescription-id').val(attachment.prescription_id || '');
        $('#medical-record-title').val(attachment.title);
        $('#medical-record-category').val(attachment.category);
        $('#medical-record-notes').val(attachment.notes || '');
        $('[data-current-file]').text('File saat ini: ' + attachment.file_name);
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        setLoading($form, true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: window.App?.numeric ? window.App.numeric.formData($form[0]) : new FormData($form[0]),
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                reloadAll();
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors(response.errors);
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

    function openEdit(id) {
        $.ajax({
            url: attachmentUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                resetForm();
                $('[data-medical-record-modal-title]').text('Edit Lampiran');
                $form.attr('action', attachmentUrl(id));
                $method.val('PUT');
                fillForm(response.data);
                openModal();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function archiveAttachment(id) {
        window.Swal.fire({
            title: 'Arsipkan lampiran?',
            input: 'textarea',
            inputLabel: 'Alasan',
            inputPlaceholder: 'Opsional',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Arsipkan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: attachmentUrl(id) + '/archive',
                method: 'POST',
                data: { reason: result.value || '' },
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    reloadAll();
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function syncPatientFromReference(selector) {
        const patientId = $(selector).find('option:selected').data('patient');
        if (patientId) {
            $('#medical-record-patient-id').val(patientId);
        }
    }

    function switchTab(name) {
        $('[data-record-panel]').addClass('hidden');
        $('[data-record-panel="' + name + '"]').removeClass('hidden');
        $('[data-record-tab]').removeClass('bg-blue-600 text-white').addClass('text-gray-700 hover:bg-gray-100');
        $('[data-record-tab="' + name + '"]').addClass('bg-blue-600 text-white').removeClass('text-gray-700 hover:bg-gray-100');
    }

    $(function () {
        initTables();

        $('#medical-record-patient-filter, #medical-record-type-filter, #medical-record-category-filter, #medical-record-from-filter, #medical-record-to-filter').on('change input', reloadAll);
        $('[data-medical-record-create]').on('click', function () {
            resetForm();
            openModal();
        });
        $('[data-medical-record-close]').on('click', closeModal);
        $('[data-record-tab]').on('click', function () {
            switchTab($(this).data('record-tab'));
        });
        $('#medical-record-examination-id').on('change', function () { syncPatientFromReference(this); });
        $('#medical-record-visit-id').on('change', function () { syncPatientFromReference(this); });
        $('#medical-record-prescription-id').on('change', function () { syncPatientFromReference(this); });
        $form.on('submit', submitForm);
        $('#medical-record-attachments-table').on('click', '[data-medical-record-edit]', function () {
            openEdit($(this).data('medical-record-edit'));
        });
        $('#medical-record-attachments-table').on('click', '[data-medical-record-archive]', function () {
            archiveAttachment($(this).data('medical-record-archive'));
        });
    });
});
