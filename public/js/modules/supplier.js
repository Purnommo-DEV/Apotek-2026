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

    const config = window.SupplierModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-supplier-modal]');
    const $detailModal = $('[data-supplier-detail-modal]');
    const $form = $('[data-supplier-form]');
    const $method = $('[data-supplier-method]');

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

    function supplierUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading(isLoading) {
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

    function openModal(title) {
        $('[data-supplier-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="status"]').val('active');
        $form.find('[name="payment_term_days"]').val('0');
        $form.find('[name="is_pkp"][type="checkbox"]').prop('checked', Boolean(config.defaultSupplierIsPkp));
        $form.find('[name="supports_expired_return"][type="checkbox"]').prop('checked', false);
        $form.find('[name="return_expired_allowed"][type="checkbox"]').prop('checked', false);
        $form.find('[name="minimal_remaining_ed_days"]').val('0');
        $form.find('[name="return_window_days"]').val('0');
        $form.find('[name="maximum_return_days"]').val('0');
        $form.find('[name="required_return_documents"]').val('');
        $form.find('[name="special_return_note"]').val('');
        $form.find('[name="default_tax_mode"]').val('');
    }

    function fillForm(supplier) {
        $form.find('[name="code"]').val(supplier.code);
        $form.find('[name="name"]').val(supplier.name);
        $form.find('[name="pic_name"]').val(supplier.pic_name || '');
        $form.find('[name="phone"]').val(supplier.phone || '');
        $form.find('[name="email"]').val(supplier.email || '');
        $form.find('[name="address"]').val(supplier.address || '');
        $form.find('[name="city"]').val(supplier.city || '');
        $form.find('[name="province"]').val(supplier.province || '');
        $form.find('[name="postal_code"]').val(supplier.postal_code || '');
        $form.find('[name="tax_number"]').val(supplier.tax_number || '');
        $form.find('[name="is_pkp"][type="checkbox"]').prop('checked', Boolean(supplier.is_pkp));
        $form.find('[name="supports_expired_return"][type="checkbox"]').prop('checked', Boolean(supplier.supports_expired_return));
        $form.find('[name="return_expired_allowed"][type="checkbox"]').prop('checked', Boolean(supplier.return_expired_allowed));
        $form.find('[name="minimal_remaining_ed_days"]').val(supplier.minimal_remaining_ed_days || 0);
        $form.find('[name="return_window_days"]').val(supplier.return_window_days || 0);
        $form.find('[name="maximum_return_days"]').val(supplier.maximum_return_days || 0);
        $form.find('[name="required_return_documents"]').val((supplier.required_return_documents || []).join('\n'));
        $form.find('[name="special_return_note"]').val(supplier.special_return_note || '');
        $form.find('[name="default_tax_mode"]').val(supplier.default_tax_mode || '');
        $form.find('[name="payment_term_days"]').val(supplier.payment_term_days || 0);
        $form.find('[name="status"]').val(supplier.status);
        $form.find('[name="notes"]').val(supplier.notes || '');
    }

    function formatDate(value) {
        return window.App?.formatDateTime ? window.App.formatDateTime(value) : '-';
    }

    function paymentTerm(value) {
        const days = Number(value || 0);

        return days === 0 ? 'COD' : days + ' hari';
    }

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<a href="' + supplierUrl(row.id) + '/360" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Supplier 360</a>',
            '<button type="button" data-supplier-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-supplier-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-supplier-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#suppliers-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#supplier-status-filter').val();
                    params.city = $('#supplier-city-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'pic_name', name: 'pic_name', defaultContent: '-' },
                { data: 'phone', name: 'phone', defaultContent: '-' },
                { data: 'email', name: 'email', defaultContent: '-' },
                { data: 'city', name: 'city', defaultContent: '-' },
                { data: 'payment_term_label', name: 'payment_term_days', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data supplier.',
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
            },
        });
    }

    function loadSupplier(id, callback) {
        $.ajax({
            url: supplierUrl(id),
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

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        setLoading(true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                closeModal();
                table.ajax.reload(null, false);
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
                setLoading(false);
            },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Hapus supplier?',
            text: 'Supplier akan dipindahkan ke arsip.',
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
                url: supplierUrl(id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function showDetail(supplier) {
        $('[data-supplier-360-link]').attr('href', supplierUrl(supplier.id) + '/360');
        $('[data-supplier-detail-code]').text(supplier.code);
        $('[data-supplier-detail-name]').text(supplier.name);
        $('[data-supplier-detail-status]').text(supplier.status_label);
        $('[data-supplier-detail-pic]').text(supplier.pic_name || '-');
        $('[data-supplier-detail-phone]').text(supplier.phone || '-');
        $('[data-supplier-detail-email]').text(supplier.email || '-');
        $('[data-supplier-detail-payment-term]').text(paymentTerm(supplier.payment_term_days));
        $('[data-supplier-detail-city]').text(supplier.city || '-');
        $('[data-supplier-detail-province]').text(supplier.province || '-');
        $('[data-supplier-detail-postal-code]').text(supplier.postal_code || '-');
        $('[data-supplier-detail-tax-number]').text(supplier.tax_number || '-');
        $('[data-supplier-detail-pkp]').text(supplier.is_pkp_label || '-');
        $('[data-supplier-detail-tax-mode]').text(supplier.default_tax_mode_label || '-');
        $('[data-supplier-detail-expired-return]').text(supplier.supports_expired_return_label || '-');
        $('[data-supplier-detail-minimal-ed]').text((supplier.minimal_remaining_ed_days || 0) + ' hari');
        $('[data-supplier-detail-return-window]').text((supplier.return_window_days || 0) + ' hari');
        $('[data-supplier-detail-max-return-days]').text((supplier.maximum_return_days || 0) + ' hari');
        $('[data-supplier-detail-required-documents]').text(supplier.required_return_documents_label || '-');
        $('[data-supplier-detail-special-return-note]').text(supplier.special_return_note || '-');
        $('[data-supplier-detail-address]').text(supplier.address || '-');
        $('[data-supplier-detail-notes]').text(supplier.notes || '-');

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

        $('#supplier-status-filter').on('change', function () {
            table.ajax.reload();
        });
        $('#supplier-city-filter').on('input', reloadWithDelay);

        $('[data-supplier-create]').on('click', function () {
            resetForm();
            openModal('Tambah Supplier');
        });

        $('[data-supplier-close]').on('click', closeModal);
        $('[data-supplier-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $form.on('submit', submitForm);

        $('#suppliers-table').on('click', '[data-supplier-edit]', function () {
            const id = $(this).data('supplier-edit');

            loadSupplier(id, function (supplier) {
                resetForm();
                $form.attr('action', supplierUrl(id));
                $method.val('PUT');
                fillForm(supplier);
                openModal('Edit Supplier');
            });
        });

        $('#suppliers-table').on('click', '[data-supplier-detail]', function () {
            loadSupplier($(this).data('supplier-detail'), showDetail);
        });

        $('#suppliers-table').on('click', '[data-supplier-delete]', function () {
            confirmDelete($(this).data('supplier-delete'));
        });
    });
});
