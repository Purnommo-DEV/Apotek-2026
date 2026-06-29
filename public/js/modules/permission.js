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

    const config = window.PermissionModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-permission-modal]');
    const $detailModal = $('[data-permission-detail-modal]');
    const $form = $('[data-permission-form]');
    const $method = $('[data-permission-method]');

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

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]');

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
        $('[data-permission-modal-title]').text(title);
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
        $form.find('[name="module"], [name="action"]').prop('readonly', false).removeClass('bg-gray-100');
    }

    function permissionUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function fillForm(permission) {
        $form.find('[name="module"]').val(permission.module);
        $form.find('[name="action"]').val(permission.action);
        $form.find('[name="display_name"]').val(permission.display_name);
        $form.find('[name="description"]').val(permission.description || '');

        if (permission.is_system) {
            $form.find('[name="module"], [name="action"]').prop('readonly', true).addClass('bg-gray-100');
        }
    }

    function renderBadge(value) {
        const isSystem = value === 'System';
        const classes = isSystem
            ? 'bg-blue-50 text-blue-700 border-blue-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-permission-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-permission-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-permission-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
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

    function initTable() {
        table = $('#permissions-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.module = $('#permission-module-filter').val();
                    params.type = $('#permission-type-filter').val();
                },
            },
            order: [[2, 'asc'], [3, 'asc']],
            columns: [
                { data: 'display_name', name: 'display_name' },
                { data: 'name', name: 'name' },
                { data: 'module', name: 'module' },
                { data: 'action', name: 'action' },
                { data: 'is_system_label', name: 'is_system', orderable: false, searchable: false, render: renderBadge },
                { data: 'roles_count', name: 'roles_count', searchable: false },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data permission.',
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

    function loadPermission(id, callback) {
        $.ajax({
            url: permissionUrl(id),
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

    function showDetail(permission) {
        $('[data-permission-detail-name]').text(permission.display_name);
        $('[data-permission-detail-code]').text(permission.name);
        $('[data-permission-detail-module]').text(permission.module);
        $('[data-permission-detail-action]').text(permission.action);
        $('[data-permission-detail-description]').text(permission.description || '-');
        $detailModal.removeClass('hidden').addClass('flex');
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
            title: 'Hapus permission?',
            text: 'Permission custom akan dipindahkan ke arsip.',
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
                url: permissionUrl(id),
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

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initTable();

        $('#permission-module-filter').on('input', reloadWithDelay);
        $('#permission-type-filter').on('change', function () {
            table.ajax.reload();
        });

        $('[data-permission-create]').on('click', function () {
            resetForm();
            openModal('Tambah Permission');
        });

        $('[data-permission-close]').on('click', closeModal);
        $('[data-permission-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $form.on('submit', submitForm);

        $('#permissions-table').on('click', '[data-permission-edit]', function () {
            const id = $(this).data('permission-edit');

            loadPermission(id, function (permission) {
                resetForm();
                $form.attr('action', permissionUrl(id));
                $method.val('PUT');
                fillForm(permission);
                openModal('Edit Permission');
            });
        });

        $('#permissions-table').on('click', '[data-permission-detail]', function () {
            loadPermission($(this).data('permission-detail'), showDetail);
        });

        $('#permissions-table').on('click', '[data-permission-delete]', function () {
            confirmDelete($(this).data('permission-delete'));
        });
    });
});
