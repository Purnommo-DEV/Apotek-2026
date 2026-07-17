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

    const config = window.PrescriptionModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-prescription-modal]');
    const $detailModal = $('[data-prescription-detail-modal]');
    const $verifyModal = $('[data-prescription-verify-modal]');
    const $form = $('[data-prescription-form]');
    const $verifyForm = $('[data-prescription-verify-form]');
    const $method = $('[data-prescription-method]');
    const $items = $('[data-prescription-items]');
    const itemTemplate = $('[data-prescription-item-template]').html();

    let table = null;
    let filterTimer = null;
    let itemIndex = 0;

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

    function number(value, digits) {
        return window.App?.formatNumber ? window.App.formatNumber(value, digits) : String(value || 0);
    }

    function prescriptionUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const name = field.replace(/\.(\d+)\./g, '[$1][').replace(/\./g, '][') + (field.match(/\.(\d+)\./) ? ']' : '');
            const $input = $targetForm.find('[name="' + name + '"]').first();
            const $fallback = $targetForm.find('[data-error-for="' + field.split('.')[0] + '"]');

            ($error.length ? $error : $fallback).text(errors[field][0]).removeClass('hidden');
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
            'Menunggu Verifikasi': 'bg-blue-50 text-blue-700 border-blue-200',
            Terverifikasi: 'bg-green-50 text-green-700 border-green-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-prescription-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-prescription-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_verify) {
            buttons.push('<button type="button" data-prescription-verify="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Verifikasi</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-prescription-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data resep.',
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
        table = $('#prescriptions-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#prescription-branch-filter').val();
                    params.patient_id = $('#prescription-patient-filter').val();
                    params.status = $('#prescription-status-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'prescription_number', name: 'prescription_number' },
                { data: 'prescription_date_label', name: 'prescription_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'patient_number', name: 'patient.patient_number', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'examination_number', name: 'examination.examination_number', orderable: false },
                { data: 'doctor_name', name: 'doctor.name', orderable: false },
                { data: 'pharmacist_name', name: 'pharmacist.name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'verified_at_label', name: 'verified_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function addItem(item) {
        const html = itemTemplate.replaceAll('__INDEX__', String(itemIndex));
        const $row = $(html);

        if (item) {
            $row.find('[name="items[' + itemIndex + '][medicine_id]"]').val(item.medicine_id);
            $row.find('[name="items[' + itemIndex + '][quantity]"]').val(item.quantity || '');
            $row.find('[name="items[' + itemIndex + '][dose]"]').val(item.dose || '');
            $row.find('[name="items[' + itemIndex + '][usage_rule]"]').val(item.usage_rule || '');
            $row.find('[name="items[' + itemIndex + '][duration]"]').val(item.duration || '');
            $row.find('[name="items[' + itemIndex + '][notes]"]').val(item.notes || '');
        }

        $items.append($row);
        updateItemStockInfo($row);
        itemIndex += 1;
    }

    function updateItemStockInfo($row) {
        const $select = $row.find('[name$="[medicine_id]"]');
        const $option = $select.find('option:selected');
        const $quantity = $row.find('[name$="[quantity]"]');
        const $info = $row.find('[data-prescription-stock-info]');
        const productName = ($option.text() || '').split(' - Stok ')[0] || 'Produk';
        const stock = Number($option.data('stock') || 0);
        const requested = Number($quantity.val() || 0);
        const policy = String(config.stockMinusPolicy || 'deny');
        const allowFraction = String($option.data('allow-fraction') || '1') === '1';

        if (!$option.val()) {
            $info.addClass('hidden');
            $quantity.removeAttr('max');
            return;
        }

        $quantity
            .attr('min', allowFraction ? '0.01' : '1')
            .attr('step', allowFraction ? '0.01' : '1');

        if (policy === 'deny') {
            $quantity.attr('max', stock);
        } else {
            $quantity.removeAttr('max');
        }

        $row.find('[data-prescription-stock]').text(($option.data('stock-label') || number(stock, 2)) + ' ' + ($option.data('unit') || ''));
        $row.find('[data-prescription-batch]').text($option.data('batch') || '-');
        $row.find('[data-prescription-expired]').text($option.data('expired') || '-');
        $row.find('[data-prescription-unit]').text($option.data('unit') || '-');
        $row.find('[data-prescription-max]').text(number(stock, 2) + ' ' + ($option.data('unit') || ''));

        const shortage = Math.max(Number((requested - stock).toFixed(2)), 0);
        const $policy = $row.find('[data-prescription-stock-policy]');
        if (shortage <= 0) {
            $policy
                .removeClass('text-amber-700 text-red-700')
                .addClass('text-emerald-700')
                .text(productName + ': stok mencukupi. Stok tersedia ' + number(stock, 2) + ', qty diminta ' + number(requested, 2) + ', selisih 0. Policy ' + policy + '.');
        } else if (policy === 'deny') {
            $policy
                .removeClass('text-emerald-700 text-amber-700')
                .addClass('text-red-700')
                .text(productName + ': qty melebihi stok. Stok tersedia ' + number(stock, 2) + ', qty diminta ' + number(requested, 2) + ', selisih ' + number(shortage, 2) + '. Policy Deny akan menolak penyimpanan resep.');
        } else {
            const action = policy === 'approval'
                ? 'Policy Approval akan membuat request approval saat transaksi penjualan resep diproses.'
                : 'Policy Allow mengizinkan stok minus sesuai konfigurasi.';
            $policy
                .removeClass('text-emerald-700 text-red-700')
                .addClass('text-amber-700')
                .text(productName + ': qty melebihi stok. Stok tersedia ' + number(stock, 2) + ', qty diminta ' + number(requested, 2) + ', selisih ' + number(shortage, 2) + '. ' + action);
        }

        $info.removeClass('hidden');
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="prescription_date"]').val(config.today);
        $form.find('[name="status"]').val('pending_verification');
        $items.empty();
        itemIndex = 0;
        addItem();
    }

    function openModal(title) {
        $('[data-prescription-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function loadPrescription(id, callback) {
        $.ajax({
            url: prescriptionUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function fillForm(prescription) {
        $form.find('[name="prescription_number"]').val(prescription.prescription_number);
        $form.find('[name="prescription_date"]').val(prescription.prescription_date);
        $form.find('[name="status"]').val(prescription.status);
        $form.find('[name="branch_id"]').val(prescription.branch_id);
        $form.find('[name="patient_id"]').val(prescription.patient_id);
        $form.find('[name="medical_examination_id"]').val(prescription.medical_examination_id || '');
        $form.find('[name="patient_visit_id"]').val(prescription.patient_visit_id || '');
        $form.find('[name="doctor_id"]').val(prescription.doctor_id || '');
        $form.find('[name="pharmacist_id"]').val(prescription.pharmacist_id || '');
        $form.find('[name="notes"]').val(prescription.notes || '');
        $items.empty();
        itemIndex = 0;
        (prescription.items || []).forEach(addItem);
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

    function showDetail(prescription) {
        $('[data-prescription-detail-number]').text(prescription.prescription_number || '-');
        $('[data-prescription-detail-date]').text(prescription.prescription_date_label || '-');
        $('[data-prescription-detail-branch]').text([prescription.branch_code, prescription.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-prescription-detail-status]').text(prescription.status_label || '-');
        $('[data-prescription-detail-patient]').text([prescription.patient_number, prescription.patient_name].filter(Boolean).join(' - ') || '-');
        $('[data-prescription-detail-examination]').text(prescription.examination_number || '-');
        $('[data-prescription-detail-visit]').text(prescription.visit_number || '-');
        $('[data-prescription-detail-doctor]').text([prescription.doctor_code, prescription.doctor_name].filter(Boolean).join(' - ') || '-');
        $('[data-prescription-detail-pharmacist]').text([prescription.pharmacist_code, prescription.pharmacist_name].filter(Boolean).join(' - ') || '-');
        $('[data-prescription-detail-creator]').text(prescription.created_by_name || '-');
        $('[data-prescription-detail-verifier]').text(prescription.verified_by_name || '-');
        $('[data-prescription-detail-verified]').text(prescription.verified_at || '-');
        $('[data-prescription-detail-notes]').text(prescription.notes || '-');
        $('[data-prescription-detail-verification-notes]').text(prescription.verification_notes || '-');

        const rows = (prescription.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + (item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.quantity || '-') + ' ' + (item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + (item.dose || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.usage_rule || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.duration || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.notes || '-') + '</td>' +
                '</tr>';
        });
        $('[data-prescription-detail-items]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="6">Tidak ada item.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function openVerifyModal(row) {
        clearErrors($verifyForm);
        $verifyForm[0].reset();
        $verifyForm.attr('action', prescriptionUrl(row.id) + '/verify');
        $('[data-prescription-verify-summary]').text(row.prescription_number + ' | ' + row.patient_name + ' | ' + row.items_count + ' item');
        $verifyModal.removeClass('hidden').addClass('flex');
    }

    function closeVerifyModal() {
        $verifyModal.addClass('hidden').removeClass('flex');
    }

    function submitVerifyForm(event) {
        event.preventDefault();
        clearErrors($verifyForm);
        setLoading($verifyForm, true);
        $.ajax({
            url: $verifyForm.attr('action'),
            method: 'POST',
            data: $verifyForm.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeVerifyModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($verifyForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($verifyForm, false); },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Batalkan resep?',
            text: 'Resep akan dibatalkan dan dipindahkan ke arsip.',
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
                url: prescriptionUrl(id),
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

        $('#prescription-branch-filter, #prescription-patient-filter, #prescription-status-filter').on('change input', reloadWithDelay);
        $('[data-prescription-create]').on('click', function () {
            resetForm();
            openModal('Buat Resep');
        });
        $('[data-prescription-close]').on('click', closeModal);
        $('[data-prescription-detail-close]').on('click', function () { $detailModal.addClass('hidden').removeClass('flex'); });
        $('[data-prescription-verify-close]').on('click', closeVerifyModal);
        $('[data-prescription-add-item]').on('click', function () { addItem(); });
        $items.on('click', '[data-prescription-remove-item]', function () {
            if ($items.find('[data-prescription-item-row]').length > 1) {
                $(this).closest('[data-prescription-item-row]').remove();
            }
        });
        $items.on('change input', '[name$="[medicine_id]"], [name$="[quantity]"]', function () {
            updateItemStockInfo($(this).closest('[data-prescription-item-row]'));
        });
        $('#prescription-visit-id').on('change', function () {
            const $option = $(this).find('option:selected');
            if ($option.data('patient')) {
                $('#prescription-patient-id').val($option.data('patient'));
            }
            if ($option.data('branch')) {
                $('#prescription-branch-id').val($option.data('branch'));
            }
        });
        $('#prescription-examination-id').on('change', function () {
            const $option = $(this).find('option:selected');
            if ($option.data('patient')) {
                $('#prescription-patient-id').val($option.data('patient'));
            }
            if ($option.data('branch')) {
                $('#prescription-branch-id').val($option.data('branch'));
            }
            if ($option.data('visit')) {
                $('#prescription-visit-id').val($option.data('visit'));
            }
            if ($option.data('doctor')) {
                $('#prescription-doctor-id').val($option.data('doctor'));
            }
            if ($option.data('plan') && !$('#prescription-notes').val()) {
                $('#prescription-notes').val($option.data('plan'));
            }
        });
        $form.on('submit', submitForm);
        $verifyForm.on('submit', submitVerifyForm);

        $('#prescriptions-table').on('click', '[data-prescription-detail]', function () {
            loadPrescription($(this).data('prescription-detail'), showDetail);
        });
        $('#prescriptions-table').on('click', '[data-prescription-edit]', function () {
            const id = $(this).data('prescription-edit');
            loadPrescription(id, function (prescription) {
                resetForm();
                $form.attr('action', prescriptionUrl(id));
                $method.val('PUT');
                fillForm(prescription);
                openModal('Edit Resep');
            });
        });
        $('#prescriptions-table').on('click', '[data-prescription-verify]', function () {
            openVerifyModal(table.row($(this).closest('tr')).data());
        });
        $('#prescriptions-table').on('click', '[data-prescription-delete]', function () {
            confirmDelete($(this).data('prescription-delete'));
        });
    });
});
