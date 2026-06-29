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

    const config = window.PatientModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $patientModal = $('[data-patient-modal]');
    const $patientDetailModal = $('[data-patient-detail-modal]');
    const $visitModal = $('[data-visit-modal]');
    const $visitDetailModal = $('[data-visit-detail-modal]');
    const $patientForm = $('[data-patient-form]');
    const $visitForm = $('[data-visit-form]');
    const $patientMethod = $('[data-patient-method]');

    let patientTable = null;
    let visitTable = null;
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

    function patientUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function visitUrl(id) {
        return config.visitBaseUrl + '/' + id;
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

    function badge(value, activeLabel) {
        const classes = value === activeLabel
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-patient-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];
        if (row.can_edit) {
            buttons.push('<button type="button" data-patient-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-patient-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function renderVisitActions(row) {
        return '<button type="button" data-visit-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>';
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
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        };
    }

    function initPatientTable() {
        patientTable = $('#patients-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#patient-status-filter').val();
                    params.gender = $('#patient-gender-filter').val();
                    params.city = $('#patient-city-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'patient_number', name: 'patient_number' },
                { data: 'name', name: 'name' },
                { data: 'gender_label', name: 'gender', orderable: false, searchable: false },
                { data: 'birth_date_label', name: 'birth_date', searchable: false },
                { data: 'age_label', name: 'birth_date', orderable: false, searchable: false },
                { data: 'phone', name: 'phone', defaultContent: '-' },
                { data: 'email', name: 'email', defaultContent: '-' },
                { data: 'city', name: 'city', defaultContent: '-' },
                { data: 'visits_count', name: 'visits_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: function (value) { return badge(value, 'Aktif'); } },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage('Belum ada data pasien.'),
        });
    }

    function initVisitTable() {
        visitTable = $('#patient-visits-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.visitDatatableUrl,
                data: function (params) {
                    params.patient_id = $('#visit-patient-filter').val();
                    params.branch_id = $('#visit-branch-filter').val();
                    params.status = $('#visit-status-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'visit_date_label', name: 'visit_date' },
                { data: 'visit_number', name: 'visit_number' },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'patient_phone', name: 'patient.phone', orderable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'doctor_name', name: 'doctor.name', orderable: false },
                { data: 'complaint', name: 'complaint', defaultContent: '-' },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: function (value) { return badge(value, 'Selesai'); } },
                { data: 'created_by_name', name: 'creator.name', orderable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderVisitActions(row); } },
            ],
            language: dataTableLanguage('Belum ada riwayat kunjungan.'),
        });
    }

    function resetPatientForm() {
        clearErrors($patientForm);
        $patientForm[0].reset();
        $patientForm.attr('action', config.storeUrl);
        $patientMethod.val('POST');
        $patientForm.find('[name="status"]').val('active');
        $patientForm.find('[name="gender"]').val('male');
    }

    function fillPatientForm(patient) {
        Object.keys(patient).forEach(function (key) {
            const $field = $patientForm.find('[name="' + key + '"]');
            if ($field.length) {
                $field.val(patient[key] || '');
            }
        });
    }

    function openPatientModal(title) {
        $('[data-patient-modal-title]').text(title);
        $patientModal.removeClass('hidden').addClass('flex');
    }

    function closePatientModal() {
        $patientModal.addClass('hidden').removeClass('flex');
    }

    function loadPatient(id, callback) {
        $.ajax({
            url: patientUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function submitPatientForm(event) {
        event.preventDefault();
        clearErrors($patientForm);
        setLoading($patientForm, true);
        $.ajax({
            url: $patientForm.attr('action'),
            method: 'POST',
            data: $patientForm.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closePatientModal();
                patientTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($patientForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($patientForm, false); },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Hapus pasien?',
            text: 'Data pasien akan dipindahkan ke arsip.',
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
                url: patientUrl(id),
                method: 'DELETE',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    patientTable.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function showPatientDetail(patient) {
        $('[data-patient-detail-number]').text(patient.patient_number || '-');
        $('[data-patient-detail-name]').text(patient.name || '-');
        $('[data-patient-detail-gender]').text(patient.gender_label || '-');
        $('[data-patient-detail-status]').text(patient.status_label || '-');
        $('[data-patient-detail-birth]').text(patient.birth_date_label || '-');
        $('[data-patient-detail-age]').text(patient.age_label || '-');
        $('[data-patient-detail-identity]').text(patient.identity_number || '-');
        $('[data-patient-detail-visits]').text(patient.visits_count || 0);
        $('[data-patient-detail-phone]').text(patient.phone || '-');
        $('[data-patient-detail-email]').text(patient.email || '-');
        $('[data-patient-detail-city]').text(patient.city || '-');
        $('[data-patient-detail-province]').text(patient.province || '-');
        $('[data-patient-detail-address]').text(patient.address || '-');
        $('[data-patient-detail-emergency]').text([patient.emergency_contact_name, patient.emergency_contact_phone].filter(Boolean).join(' - ') || '-');
        $('[data-patient-detail-allergy]').text(patient.allergy_notes || '-');
        $('[data-patient-detail-notes]').text(patient.notes || '-');
        $patientDetailModal.removeClass('hidden').addClass('flex');
    }

    function resetVisitForm() {
        clearErrors($visitForm);
        $visitForm[0].reset();
        $visitForm.find('[name="visit_date"]').val(config.nowInput);
        $visitForm.find('[name="status"]').val('registered');
    }

    function openVisitModal() {
        resetVisitForm();
        $visitModal.removeClass('hidden').addClass('flex');
    }

    function closeVisitModal() {
        $visitModal.addClass('hidden').removeClass('flex');
    }

    function submitVisitForm(event) {
        event.preventDefault();
        clearErrors($visitForm);
        setLoading($visitForm, true);
        $.ajax({
            url: config.visitStoreUrl,
            method: 'POST',
            data: $visitForm.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeVisitModal();
                visitTable.ajax.reload(null, false);
                patientTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($visitForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($visitForm, false); },
        });
    }

    function loadVisit(id, callback) {
        $.ajax({
            url: visitUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function showVisitDetail(visit) {
        $('[data-visit-detail-number]').text(visit.visit_number || '-');
        $('[data-visit-detail-date]').text(visit.visit_date_label || '-');
        $('[data-visit-detail-patient]').text([visit.patient_number, visit.patient_name].filter(Boolean).join(' - ') || '-');
        $('[data-visit-detail-status]').text(visit.status_label || '-');
        $('[data-visit-detail-branch]').text([visit.branch_code, visit.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-visit-detail-doctor]').text(visit.doctor_name || '-');
        $('[data-visit-detail-creator]').text(visit.created_by_name || '-');
        $('[data-visit-detail-complaint]').text(visit.complaint || '-');
        $('[data-visit-detail-diagnosis]').text(visit.diagnosis || '-');
        $('[data-visit-detail-treatment]').text(visit.treatment_notes || '-');
        $('[data-visit-detail-notes]').text(visit.notes || '-');
        $visitDetailModal.removeClass('hidden').addClass('flex');
    }

    function switchTab(tab) {
        $('[data-patient-tab]').removeClass('border-blue-600 text-blue-700').addClass('border-transparent text-gray-600');
        $('[data-patient-tab="' + tab + '"]').addClass('border-blue-600 text-blue-700').removeClass('border-transparent text-gray-600');
        $('[data-patient-panel]').addClass('hidden');
        $('[data-patient-panel="' + tab + '"]').removeClass('hidden');
        if (tab === 'patients' && patientTable) {
            patientTable.columns.adjust();
        }
        if (tab === 'visits' && visitTable) {
            visitTable.columns.adjust();
        }
    }

    function reloadPatientsWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { patientTable.ajax.reload(); }, 300);
    }

    function reloadVisitsWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { visitTable.ajax.reload(); }, 300);
    }

    $(function () {
        initPatientTable();
        initVisitTable();

        $('[data-patient-tab]').on('click', function () { switchTab($(this).data('patient-tab')); });
        $('#patient-status-filter, #patient-gender-filter').on('change', function () { patientTable.ajax.reload(); });
        $('#patient-city-filter').on('input', reloadPatientsWithDelay);
        $('#visit-patient-filter, #visit-branch-filter, #visit-status-filter').on('change input', reloadVisitsWithDelay);

        $('[data-patient-create]').on('click', function () {
            resetPatientForm();
            openPatientModal('Tambah Pasien');
        });
        $('[data-patient-close]').on('click', closePatientModal);
        $('[data-patient-detail-close]').on('click', function () { $patientDetailModal.addClass('hidden').removeClass('flex'); });
        $('[data-visit-create]').on('click', openVisitModal);
        $('[data-visit-close]').on('click', closeVisitModal);
        $('[data-visit-detail-close]').on('click', function () { $visitDetailModal.addClass('hidden').removeClass('flex'); });

        $patientForm.on('submit', submitPatientForm);
        $visitForm.on('submit', submitVisitForm);

        $('#patients-table').on('click', '[data-patient-edit]', function () {
            const id = $(this).data('patient-edit');
            loadPatient(id, function (patient) {
                resetPatientForm();
                $patientForm.attr('action', patientUrl(id));
                $patientMethod.val('PUT');
                fillPatientForm(patient);
                openPatientModal('Edit Pasien');
            });
        });
        $('#patients-table').on('click', '[data-patient-detail]', function () { loadPatient($(this).data('patient-detail'), showPatientDetail); });
        $('#patients-table').on('click', '[data-patient-delete]', function () { confirmDelete($(this).data('patient-delete')); });
        $('#patient-visits-table').on('click', '[data-visit-detail]', function () { loadVisit($(this).data('visit-detail'), showVisitDetail); });
    });
});
