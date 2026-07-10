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

    const config = window.ProcurementLetterModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-procurement-letter-modal]');
    const $form = $('[data-procurement-letter-form]');
    const $method = $('[data-procurement-letter-method]');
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

    function procurementLetterUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function escapeHtml(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value || '').html();
    }

    function badge(value, type) {
        const classes = {
            active: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            inactive: 'bg-slate-50 text-slate-700 border-slate-200',
            default: 'bg-sky-50 text-sky-700 border-sky-200',
        }[type] || 'bg-slate-50 text-slate-600 border-slate-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + escapeHtml(value || '-') + '</span>';
    }

    function renderStatus(value) {
        return value === 'Aktif' ? badge(value, 'active') : badge(value, 'inactive');
    }

    function renderActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-procurement-letter-edit="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-procurement-letter-delete="' + row.id + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500 focus:border-rose-500 focus:ring-rose-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + field + '"]').length
                ? $form.find('[data-error-for="' + field + '"]')
                : $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + field + '"], [name="' + baseField + '[]"], [name="' + baseField + '"]').first();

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
        $form.find('[name="is_active"]').prop('checked', true);
        $form.find('[name="number_format"]').val('{prefix}-{date}-{number}');
        $form.find('[name="number_reset_period"]').val('daily');
        $form.find('[name="number_length"]').val(6);
        $form.find('[name="product_types[]"], [name="default_product_types[]"]').prop('checked', false);
    }

    function fillForm(data) {
        resetForm();

        Object.keys(data || {}).forEach(function (key) {
            if (key === 'product_types' || key === 'default_product_types') {
                const values = data[key] || [];
                $form.find('[name="' + key + '[]"]').each(function () {
                    $(this).prop('checked', values.includes($(this).val()));
                });
                return;
            }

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

    function loadProcurementLetter(id, callback) {
        $.ajax({
            url: procurementLetterUrl(id),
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
        table = $('#procurement-letters-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.active = $('#procurement-letter-active-filter').val();
                    params.category = $('#procurement-letter-category-filter').val();
                },
            },
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'letter_category', name: 'letter_category' },
                { data: 'numbering_label', name: 'number_prefix', orderable: false },
                { data: 'product_types_label', name: 'product_types_label', orderable: false, searchable: false },
                { data: 'default_types_label', name: 'default_types_label', orderable: false, searchable: false, render: function (value) { return badge(value, 'default'); } },
                { data: 'active_label', name: 'is_active', orderable: false, searchable: false, render: renderStatus },
                { data: 'purchases_count', name: 'purchases_count', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada Procurement Letter.',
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

        $('#procurement-letter-active-filter').on('change', reloadWithDelay);
        $('#procurement-letter-category-filter').on('input', reloadWithDelay);

        $('[data-procurement-letter-create]').on('click', function () {
            resetForm();
            $('[data-procurement-letter-modal-title]').text('Tambah Procurement Letter');
            $modal.removeClass('hidden').addClass('flex');
        });

        $('[data-procurement-letter-close]').on('click', function () {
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

        $('#procurement-letters-table').on('click', '[data-procurement-letter-edit]', function () {
            const id = $(this).data('procurement-letter-edit');

            loadProcurementLetter(id, function (letter) {
                fillForm(letter);
                $form.attr('action', procurementLetterUrl(id));
                $method.val('PUT');
                $('[data-procurement-letter-modal-title]').text('Edit Procurement Letter');
                $modal.removeClass('hidden').addClass('flex');
            });
        });

        $('#procurement-letters-table').on('click', '[data-procurement-letter-delete]', function () {
            const id = $(this).data('procurement-letter-delete');

            window.Swal.fire({
                title: 'Hapus Procurement Letter?',
                text: 'Procurement Letter akan dipindahkan ke arsip jika belum digunakan.',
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
                    url: procurementLetterUrl(id),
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

