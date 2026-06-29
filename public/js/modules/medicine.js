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

    const config = window.MedicineModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $medicineModal = $('[data-medicine-modal]');
    const $medicineDetailModal = $('[data-medicine-detail-modal]');
    const $medicineForm = $('[data-medicine-form]');
    const $medicineMethod = $('[data-medicine-method]');
    const $supportModal = $('[data-support-modal]');
    const $supportForm = $('[data-support-form]');
    const $supportMethod = $('[data-support-method]');

    let medicineTable = null;
    let supportTable = null;
    let currentSupportType = $('[data-support-type]').val() || 'categories';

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

    function medicineUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function supportUrl(type, id) {
        return config.supportBaseUrl + '/' + type + (id ? '/' + id : '');
    }

    function supportLabel(type) {
        return ((config.supportDefinitions || {})[type] || {}).label || 'Master Pendukung';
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

    function formatCurrency(value) {
        return 'Rp ' + new Intl.NumberFormat('id-ID', {
            maximumFractionDigits: 0,
        }).format(Number(value || 0));
    }

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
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

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function medicineActions(row) {
        const buttons = [
            '<button type="button" data-medicine-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-medicine-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-medicine-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function supportActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-support-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-support-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return buttons.length ? '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>' : '-';
    }

    function supportInfo(row) {
        if (currentSupportType === 'groups') {
            return row.requires_prescription ? 'Wajib resep' : 'Tidak wajib resep';
        }

        if (currentSupportType === 'units') {
            return row.symbol || '-';
        }

        if (currentSupportType === 'manufacturers') {
            return [row.phone, row.email].filter(Boolean).join(' / ') || '-';
        }

        return row.description || '-';
    }

    function initMedicineTable() {
        medicineTable = $('#medicines-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#medicine-status-filter').val();
                    params.category_id = $('#medicine-category-filter').val();
                    params.group_id = $('#medicine-group-filter').val();
                },
            },
            order: [[1, 'asc']],
            columns: [
                { data: 'barcode', name: 'barcode', defaultContent: '-' },
                { data: 'name', name: 'name' },
                { data: 'generic_name', name: 'generic_name', defaultContent: '-' },
                { data: 'category_name', name: 'category.name', orderable: false },
                { data: 'group_name', name: 'group.name', orderable: false },
                { data: 'dosage_form_name', name: 'dosageForm.name', orderable: false },
                { data: 'unit_name', name: 'unit.name', orderable: false },
                { data: 'manufacturer_name', name: 'manufacturer.name', orderable: false },
                { data: 'purchase_price_label', name: 'purchase_price', searchable: false },
                { data: 'selling_price_label', name: 'selling_price', searchable: false },
                { data: 'minimum_stock', name: 'minimum_stock', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return medicineActions(row); } },
            ],
            language: datatableLanguage('Belum ada data obat.'),
        });
    }

    function initSupportTable() {
        if (supportTable) {
            supportTable.destroy();
            $('#medicine-supports-table tbody').empty();
        }

        supportTable = $('#medicine-supports-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: supportUrl(currentSupportType) + '/datatable',
                data: function (params) {
                    params.status = $('#medicine-support-status-filter').val();
                },
            },
            order: [[1, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return supportInfo(row); } },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return supportActions(row); } },
            ],
            language: datatableLanguage('Belum ada data master pendukung.'),
        });
    }

    function datatableLanguage(emptyText) {
        return {
            emptyTable: emptyText,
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

    function resetMedicineForm() {
        clearErrors($medicineForm);
        $medicineForm[0].reset();
        $medicineForm.attr('action', config.storeUrl);
        $medicineMethod.val('POST');
        $medicineForm.find('[name="status"]').val('active');
        $medicineForm.find('[name="purchase_price"], [name="selling_price"], [name="margin_percent"], [name="tax_percent"], [name="minimum_stock"]').val('0');
    }

    function fillMedicineForm(medicine) {
        Object.keys(medicine).forEach(function (key) {
            $medicineForm.find('[name="' + key + '"]').val(medicine[key] || '');
        });
    }

    function loadMedicine(id, callback) {
        $.ajax({
            url: medicineUrl(id),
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

    function submitMedicine(event) {
        event.preventDefault();
        clearErrors($medicineForm);
        setLoading($medicineForm, true);

        $.ajax({
            url: $medicineForm.attr('action'),
            method: 'POST',
            data: $medicineForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                $medicineModal.addClass('hidden').removeClass('flex');
                medicineTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($medicineForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($medicineForm, false);
            },
        });
    }

    function confirmMedicineDelete(id) {
        window.Swal.fire({
            title: 'Hapus obat?',
            text: 'Obat akan dipindahkan ke arsip.',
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
                url: medicineUrl(id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    medicineTable.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function showMedicineDetail(medicine) {
        $('[data-medicine-detail-barcode]').text(medicine.barcode || '-');
        $('[data-medicine-detail-name]').text(medicine.name);
        $('[data-medicine-detail-generic-name]').text(medicine.generic_name || '-');
        $('[data-medicine-detail-category]').text(medicine.category || '-');
        $('[data-medicine-detail-group]').text((medicine.group || '-') + (medicine.group_requires_prescription ? ' (Wajib resep)' : ''));
        $('[data-medicine-detail-dosage-form]').text(medicine.dosage_form || '-');
        $('[data-medicine-detail-unit]').text(medicine.unit || '-');
        $('[data-medicine-detail-manufacturer]').text(medicine.manufacturer || '-');
        $('[data-medicine-detail-purchase-price]').text(formatCurrency(medicine.purchase_price));
        $('[data-medicine-detail-selling-price]').text(formatCurrency(medicine.selling_price));
        $('[data-medicine-detail-margin]').text(Number(medicine.margin_percent || 0) + '%');
        $('[data-medicine-detail-tax]').text(Number(medicine.tax_percent || 0) + '%');
        $('[data-medicine-detail-rack]').text(medicine.rack || '-');
        $('[data-medicine-detail-minimum-stock]').text(medicine.minimum_stock || 0);
        $('[data-medicine-detail-status]').text(medicine.status_label);
        $('[data-medicine-detail-notes]').text(medicine.notes || '-');
        $medicineDetailModal.removeClass('hidden').addClass('flex');
    }

    function resetSupportForm() {
        clearErrors($supportForm);
        $supportForm[0].reset();
        $supportForm.attr('action', supportUrl(currentSupportType));
        $supportMethod.val('POST');
        $supportForm.find('[name="status"]').val('active');
        setSupportFields();
    }

    function setSupportFields() {
        $('[data-support-extra]').addClass('hidden');
        $('[data-support-extra-input]').prop('disabled', true);
        $('[data-support-extra="' + currentSupportType + '"]').removeClass('hidden');
        $('[data-support-extra-input="' + currentSupportType + '"]').prop('disabled', false);
    }

    function fillSupportForm(row) {
        $supportForm.find('[name="code"]').val(row.code);
        $supportForm.find('[name="name"]').val(row.name);
        $supportForm.find('[name="description"]').val(row.description || '');
        $supportForm.find('[name="status"]').val(row.status);
        $supportForm.find('[name="requires_prescription"][type="checkbox"]').prop('checked', Boolean(row.requires_prescription));
        $supportForm.find('[name="symbol"]').val(row.symbol || '');
        $supportForm.find('[name="phone"]').val(row.phone || '');
        $supportForm.find('[name="email"]').val(row.email || '');
        $supportForm.find('[name="address"]').val(row.address || '');
    }

    function loadSupport(id, callback) {
        $.ajax({
            url: supportUrl(currentSupportType, id),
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

    function submitSupport(event) {
        event.preventDefault();
        clearErrors($supportForm);
        setLoading($supportForm, true);

        $.ajax({
            url: $supportForm.attr('action'),
            method: 'POST',
            data: $supportForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                $supportModal.addClass('hidden').removeClass('flex');
                supportTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($supportForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($supportForm, false);
            },
        });
    }

    function confirmSupportDelete(id) {
        window.Swal.fire({
            title: 'Hapus master pendukung?',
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
                url: supportUrl(currentSupportType, id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    supportTable.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function recalculateMargin() {
        const purchase = Number($medicineForm.find('[name="purchase_price"]').val() || 0);
        const selling = Number($medicineForm.find('[name="selling_price"]').val() || 0);

        if (purchase <= 0 || selling <= 0) {
            return;
        }

        const margin = ((selling - purchase) / purchase) * 100;
        $medicineForm.find('[name="margin_percent"]').val(Math.max(0, margin).toFixed(2));
    }

    $(function () {
        initMedicineTable();
        initSupportTable();
        setSupportFields();

        $('[data-medicine-tab]').on('click', function () {
            const tab = $(this).data('medicine-tab');

            $('[data-medicine-tab]').removeClass('bg-blue-50 text-blue-700').addClass('text-gray-700 hover:bg-gray-50');
            $(this).addClass('bg-blue-50 text-blue-700').removeClass('text-gray-700 hover:bg-gray-50');
            $('[data-medicine-panel]').addClass('hidden');
            $('[data-medicine-panel="' + tab + '"]').removeClass('hidden');
        });

        $('#medicine-status-filter, #medicine-category-filter, #medicine-group-filter').on('change', function () {
            medicineTable.ajax.reload();
        });

        $('#medicine-support-status-filter').on('change', function () {
            supportTable.ajax.reload();
        });

        $('[data-support-type]').on('change', function () {
            currentSupportType = $(this).val();
            setSupportFields();
            initSupportTable();
        });

        $('[data-medicine-create]').on('click', function () {
            resetMedicineForm();
            $('[data-medicine-modal-title]').text('Tambah Obat');
            $medicineModal.removeClass('hidden').addClass('flex');
        });

        $('[data-medicine-close]').on('click', function () {
            $medicineModal.addClass('hidden').removeClass('flex');
        });

        $('[data-medicine-detail-close]').on('click', function () {
            $medicineDetailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-support-create]').on('click', function () {
            resetSupportForm();
            $('[data-support-modal-title]').text('Tambah ' + supportLabel(currentSupportType));
            $supportModal.removeClass('hidden').addClass('flex');
        });

        $('[data-support-close]').on('click', function () {
            $supportModal.addClass('hidden').removeClass('flex');
        });

        $medicineForm.on('submit', submitMedicine);
        $supportForm.on('submit', submitSupport);
        $medicineForm.find('[name="purchase_price"], [name="selling_price"]').on('input', recalculateMargin);

        $('#medicines-table').on('click', '[data-medicine-edit]', function () {
            const id = $(this).data('medicine-edit');

            loadMedicine(id, function (medicine) {
                resetMedicineForm();
                $medicineForm.attr('action', medicineUrl(id));
                $medicineMethod.val('PUT');
                fillMedicineForm(medicine);
                $('[data-medicine-modal-title]').text('Edit Obat');
                $medicineModal.removeClass('hidden').addClass('flex');
            });
        });

        $('#medicines-table').on('click', '[data-medicine-detail]', function () {
            loadMedicine($(this).data('medicine-detail'), showMedicineDetail);
        });

        $('#medicines-table').on('click', '[data-medicine-delete]', function () {
            confirmMedicineDelete($(this).data('medicine-delete'));
        });

        $('#medicine-supports-table').on('click', '[data-support-edit]', function () {
            const id = $(this).data('support-edit');

            loadSupport(id, function (row) {
                resetSupportForm();
                $supportForm.attr('action', supportUrl(currentSupportType, id));
                $supportMethod.val('PUT');
                fillSupportForm(row);
                $('[data-support-modal-title]').text('Edit ' + supportLabel(currentSupportType));
                $supportModal.removeClass('hidden').addClass('flex');
            });
        });

        $('#medicine-supports-table').on('click', '[data-support-delete]', function () {
            confirmSupportDelete($(this).data('support-delete'));
        });
    });
});
