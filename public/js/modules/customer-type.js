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

    const config = window.CustomerTypeModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-customer-type-modal]');
    const $form = $('[data-customer-type-form]');
    const $method = $('[data-customer-type-method]');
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

    function customerTypeUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function escapeHtml(value) {
        return String(value ?? '-')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function badge(value, type) {
        const classes = {
            active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            inactive: 'bg-slate-50 text-slate-700 border-slate-200',
            default: 'bg-sky-50 text-sky-700 border-sky-200',
            muted: 'bg-slate-50 text-slate-500 border-slate-200',
        };

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes[type] + '">' + escapeHtml(value) + '</span>';
    }

    function renderDefault(value) {
        return value === 'Default' ? badge(value, 'default') : badge('-', 'muted');
    }

    function renderStatus(value) {
        return value === 'Aktif' ? badge(value, 'active') : badge(value, 'inactive');
    }

    function renderActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-customer-type-edit="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-customer-type-delete="' + row.id + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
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

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[type="submit"]')
            .data('original-text', 'Simpan')
            .text('Simpan')
            .prop('disabled', false);
        $form.find('[name="default_discount_percent"]').val(0);
        $form.find('[name="is_default"]').prop('checked', false);
        $form.find('[name="is_active"]').prop('checked', true);
    }

    function fillForm(data) {
        Object.keys(data || {}).forEach(function (key) {
            const $field = $form.find('[name="' + key + '"]');

            if (!$field.length) {
                return;
            }

            if ($field.attr('type') === 'checkbox') {
                $field.prop('checked', Boolean(data[key]));
                return;
            }

            $field.val(data[key] ?? '');
        });
    }

    function loadCustomerType(id, callback) {
        $.ajax({
            url: customerTypeUrl(id),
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

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    function initTable() {
        table = $('#customer-types-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.active = $('#customer-type-active-filter').val();
                },
            },
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'discount_label', name: 'default_discount_percent', searchable: false },
                { data: 'default_label', name: 'is_default', orderable: false, searchable: false, render: renderDefault },
                { data: 'active_label', name: 'is_active', orderable: false, searchable: false, render: renderStatus },
                { data: 'product_prices_count', name: 'product_prices_count', searchable: false },
                {
                    data: 'notes',
                    name: 'notes',
                    orderable: false,
                    render: function (value) {
                        return '<span class="text-slate-600">' + escapeHtml(value || '-') + '</span>';
                    },
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    render: function (_data, _type, row) {
                        return renderActions(row);
                    },
                },
            ],
            language: {
                emptyTable: 'Belum ada customer type.',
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

    $(function () {
        initTable();

        $('#customer-type-active-filter').on('change', reloadWithDelay);

        $('[data-customer-type-create]').on('click', function () {
            resetForm();
            $('[data-customer-type-modal-title]').text('Tambah Customer Type');
            $modal.removeClass('hidden').addClass('flex');
        });

        $('[data-customer-type-close]').on('click', function () {
            $modal.addClass('hidden').removeClass('flex');
        });

        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
            setLoading(true);

            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: $form.serialize(),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    $modal.addClass('hidden').removeClass('flex');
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
        });

        $('#customer-types-table').on('click', '[data-customer-type-edit]', function () {
            const id = $(this).data('customer-type-edit');

            loadCustomerType(id, function (customerType) {
                resetForm();
                $form.attr('action', customerTypeUrl(id));
                $method.val('PUT');
                fillForm(customerType);
                $('[data-customer-type-modal-title]').text('Edit Customer Type');
                $modal.removeClass('hidden').addClass('flex');
            });
        });

        $('#customer-types-table').on('click', '[data-customer-type-delete]', function () {
            const id = $(this).data('customer-type-delete');

            window.Swal.fire({
                title: 'Hapus customer type?',
                text: 'Customer type akan dipindahkan ke arsip.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Hapus',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }

                $.ajax({
                    url: customerTypeUrl(id),
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    success: function (response) {
                        notifySuccess(response.message);
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) {
                        notifyError((xhr.responseJSON || {}).message);
                    },
                });
            });
        });
    });
});
