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

    const config = window.PromotionModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-promotion-modal]');
    const $form = $('[data-promotion-form]');
    const $method = $('[data-promotion-method]');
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

    function promotionUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric && $input.is('[data-numeric-input]')) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value);
    }

    function badge(value) {
        const classes = value === 'Aktif'
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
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

    function renderActions(row) {
        const buttons = [];
        if (row.can_edit) {
            buttons.push('<button type="button" data-promotion-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-promotion-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#promotions-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.type = $('#promotion-type-filter').val();
                    params.branch_id = $('#promotion-branch-filter').val();
                    params.active = $('#promotion-active-filter').val();
                },
            },
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'type_label', name: 'type', orderable: false, searchable: false },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'category_name', name: 'category.name', orderable: false },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'discount_label', name: 'discount_amount', searchable: false },
                { data: 'period_label', name: 'starts_at' },
                { data: 'usage_label', name: 'usage_count', searchable: false },
                { data: 'active_label', name: 'is_active', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada promo.',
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
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="type"]').val('percent');
        $form.find('[name="discount_percent"], [name="discount_amount"], [name="minimum_purchase"], [name="buy_quantity"], [name="get_quantity"]').each(function () {
            setNumericValue($(this), 0);
        });
        $form.find('[name="starts_at"]').val(config.now);
        $form.find('[name="ends_at"]').val(config.nextMonth);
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
            setNumericValue($field, data[key] || '');
        });
    }

    function loadPromotion(id, callback) {
        $.ajax({
            url: promotionUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTable();

        $('#promotion-type-filter, #promotion-branch-filter, #promotion-active-filter').on('change input', reloadWithDelay);
        $('[data-promotion-create]').on('click', function () {
            resetForm();
            $('[data-promotion-modal-title]').text('Tambah Promo');
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-promotion-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });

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
                complete: function () { setLoading(false); },
            });
        });

        $('#promotions-table').on('click', '[data-promotion-edit]', function () {
            const id = $(this).data('promotion-edit');
            loadPromotion(id, function (promotion) {
                resetForm();
                $form.attr('action', promotionUrl(id));
                $method.val('PUT');
                fillForm(promotion);
                $('[data-promotion-modal-title]').text('Edit Promo');
                $modal.removeClass('hidden').addClass('flex');
            });
        });
        $('#promotions-table').on('click', '[data-promotion-delete]', function () {
            const id = $(this).data('promotion-delete');
            window.Swal.fire({
                title: 'Hapus promo?',
                text: 'Promo akan dipindahkan ke arsip.',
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
                    url: promotionUrl(id),
                    method: 'DELETE',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    success: function (response) {
                        notifySuccess(response.message);
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
                });
            });
        });
    });
});
