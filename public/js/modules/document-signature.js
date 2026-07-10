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

    const config = window.DocumentSignatureModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-signature-modal]');
    const $form = $('[data-signature-form]');
    const $method = $('[data-signature-method]');
    let table = null;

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

    function signatureUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function escapeHtml(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value || '').html();
    }

    function badge(value) {
        const classes = value === 'Aktif'
            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
            : 'bg-slate-50 text-slate-700 border-slate-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + escapeHtml(value || '-') + '</span>';
    }

    function signaturePreview(url) {
        if (!url) {
            return '<span class="text-slate-400">Belum upload</span>';
        }

        return '<img src="' + escapeHtml(url) + '" alt="Signature" class="h-10 max-w-[140px] object-contain">';
    }

    function renderActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-signature-edit="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-signature-delete="' + row.id + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Nonaktifkan</button>');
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

    function setPreview(url) {
        $('[data-signature-preview]').attr('src', url || '');
        $('[data-signature-preview-wrap]').toggleClass('hidden', !url);
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="is_active"]').prop('checked', true);
        setPreview('');
    }

    function fillForm(signature) {
        resetForm();
        Object.keys(signature || {}).forEach(function (key) {
            const $field = $form.find('[name="' + key + '"]');

            if (!$field.length) {
                return;
            }

            if ($field.attr('type') === 'checkbox') {
                $field.prop('checked', Boolean(signature[key]));
                return;
            }

            $field.val(signature[key] ?? '');
        });
        setPreview(signature.signature_url || '');
    }

    function loadSignature(id, callback) {
        $.ajax({
            url: signatureUrl(id),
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

    function initTable() {
        table = $('#document-signatures-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.active = $('#signature-active-filter').val();
                },
            },
            columns: [
                { data: 'name', name: 'name' },
                { data: 'role_label', name: 'role_label', defaultContent: '-' },
                { data: 'user_name', name: 'user.name', orderable: false },
                { data: 'signature_url', name: 'signature_path', orderable: false, searchable: false, render: signaturePreview },
                { data: 'valid_from_label', name: 'valid_from' },
                { data: 'valid_until_label', name: 'valid_until' },
                { data: 'active_label', name: 'is_active', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada signature.',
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

        $('#signature-active-filter').on('change', function () {
            table.ajax.reload();
        });

        $('[data-signature-create]').on('click', function () {
            resetForm();
            $('[data-signature-modal-title]').text('Tambah Signature');
            $modal.removeClass('hidden').addClass('flex');
        });

        $('[data-signature-close]').on('click', function () {
            $modal.addClass('hidden').removeClass('flex');
        });

        $form.find('[name="signature_file"]').on('change', function () {
            const file = this.files && this.files[0];
            setPreview(file ? URL.createObjectURL(file) : '');
        });

        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
            setLoading(true);

            $.ajax({
                url: $form.attr('action'),
                method: 'POST',
                data: new FormData($form[0]),
                processData: false,
                contentType: false,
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

        $('#document-signatures-table').on('click', '[data-signature-edit]', function () {
            const id = $(this).data('signature-edit');
            loadSignature(id, function (signature) {
                fillForm(signature);
                $form.attr('action', signatureUrl(id));
                $method.val('PUT');
                $('[data-signature-modal-title]').text('Edit Signature');
                $modal.removeClass('hidden').addClass('flex');
            });
        });

        $('#document-signatures-table').on('click', '[data-signature-delete]', function () {
            const id = $(this).data('signature-delete');
            window.Swal.fire({
                title: 'Nonaktifkan signature?',
                text: 'Signature tidak akan digunakan sebagai signature aktif.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Nonaktifkan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#dc2626',
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }

                $.ajax({
                    url: signatureUrl(id),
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
