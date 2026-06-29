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

    const config = window.RoleModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-role-modal]');
    const $detailModal = $('[data-role-detail-modal]');
    const $form = $('[data-role-form]');
    const $method = $('[data-role-method]');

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

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const fieldName = field.replace(/\.\d+$/, '');
            const $error = $form.find('[data-error-for="' + fieldName + '"]');
            const $input = $form.find('[name="' + fieldName + '"], [name="' + fieldName + '[]"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function openModal(title) {
        $('[data-role-modal-title]').text(title);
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
        $form.find('[name="name"]').prop('readonly', false).removeClass('bg-gray-100');
    }

    function fillForm(role) {
        $form.find('[name="name"]').val(role.name);
        $form.find('[name="display_name"]').val(role.display_name);
        $form.find('[name="description"]').val(role.description || '');
        $form.find('[name="permission_ids[]"]').prop('checked', false);

        (role.permission_ids || []).forEach(function (permissionId) {
            $form.find('[name="permission_ids[]"][value="' + permissionId + '"]').prop('checked', true);
        });

        if (role.is_system) {
            $form.find('[name="name"]').prop('readonly', true).addClass('bg-gray-100');
        }
    }

    function roleUrl(id) {
        return config.baseUrl + '/' + id;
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
            '<button type="button" data-role-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-role-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-role-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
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
        table = $('#roles-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.type = $('#role-type-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'display_name', name: 'display_name' },
                { data: 'name', name: 'name' },
                { data: 'is_system_label', name: 'is_system', orderable: false, searchable: false, render: renderBadge },
                { data: 'permissions_count', name: 'permissions_count', searchable: false },
                { data: 'users_count', name: 'users_count', searchable: false },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data role.',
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

    function loadRole(id, callback) {
        $.ajax({
            url: roleUrl(id),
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

    function showDetail(role) {
        $('[data-role-detail-name]').text(role.display_name);
        $('[data-role-detail-code]').text(role.name);
        $('[data-role-detail-description]').text(role.description || '-');

        const permissions = role.permissions || [];
        const html = permissions.length
            ? permissions.map(function (permission) {
                return '<span class="rounded border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700">' + permission.name + '</span>';
            }).join('')
            : '<span class="text-sm text-gray-500">Tidak ada permission.</span>';

        $('[data-role-detail-permissions]').html(html);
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
            title: 'Hapus role?',
            text: 'Role custom akan dipindahkan ke arsip.',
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
                url: roleUrl(id),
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

    $(function () {
        initTable();

        $('#role-type-filter').on('change', function () {
            table.ajax.reload();
        });

        $('[data-role-create]').on('click', function () {
            resetForm();
            openModal('Tambah Role');
        });

        $('[data-role-close]').on('click', closeModal);
        $('[data-role-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-role-toggle-permissions]').on('click', function () {
            const $checkboxes = $form.find('[name="permission_ids[]"]');
            const shouldCheck = $checkboxes.filter(':checked').length !== $checkboxes.length;

            $checkboxes.prop('checked', shouldCheck);
            $(this).text(shouldCheck ? 'Kosongkan' : 'Pilih Semua');
        });

        $form.on('submit', submitForm);

        $('#roles-table').on('click', '[data-role-edit]', function () {
            const id = $(this).data('role-edit');

            loadRole(id, function (role) {
                resetForm();
                $form.attr('action', roleUrl(id));
                $method.val('PUT');
                fillForm(role);
                openModal('Edit Role');
            });
        });

        $('#roles-table').on('click', '[data-role-detail]', function () {
            loadRole($(this).data('role-detail'), showDetail);
        });

        $('#roles-table').on('click', '[data-role-delete]', function () {
            confirmDelete($(this).data('role-delete'));
        });
    });
});
