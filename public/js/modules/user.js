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

    const config = window.UserModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-user-modal]');
    const $detailModal = $('[data-user-detail-modal]');
    const $passwordModal = $('[data-user-password-modal]');
    const $form = $('[data-user-form]');
    const $passwordForm = $('[data-user-password-form]');
    const $method = $('[data-user-method]');

    let table = null;
    let loginHistoryTable = null;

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

    function userUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $targetForm.find('[data-error-for="' + baseField + '"]');
            const $input = $targetForm.find('[name="' + baseField + '"], [name="' + baseField + '[]"]');

            $error.text(errors[field][0]).removeClass('hidden');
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

    function openModal(title) {
        $('[data-user-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $('[data-user-roles]').val(null).trigger('change');
        $('[data-user-branches]').val(null).trigger('change');
        $('[data-user-primary-branch]').val('').trigger('change');
        $('[data-user-force-password]').prop('checked', true);
        $('[data-user-password-fields]').removeClass('hidden').find('input').prop('disabled', false);
    }

    function resetPasswordForm() {
        clearErrors($passwordForm);
        $passwordForm[0].reset();
        $passwordForm.find('[name="force_password_change"][type="checkbox"]').prop('checked', true);
    }

    function fillForm(user) {
        $form.find('[name="name"]').val(user.name);
        $form.find('[name="email"]').val(user.email);
        $form.find('[name="status"]').val(user.status);
        $('[data-user-force-password]').prop('checked', Boolean(user.force_password_change));
        $('[data-user-roles]').val((user.role_ids || []).map(String)).trigger('change');
        $('[data-user-branches]').val((user.branch_ids || []).map(String)).trigger('change');
        $('[data-user-primary-branch]').val(user.primary_branch_id ? String(user.primary_branch_id) : '').trigger('change');
        $('[data-user-password-fields]').addClass('hidden').find('input').prop('disabled', true);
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

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-user-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-user-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_reset_password) {
            buttons.push('<button type="button" data-user-reset-password="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Reset</button>');
        }

        if (row.can_set_status) {
            const action = row.status_value === 'active' ? 'deactivate' : 'activate';
            const label = row.status_value === 'active' ? 'Nonaktifkan' : 'Aktifkan';
            buttons.push('<button type="button" data-user-status="' + row.id + '" data-user-status-action="' + action + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">' + label + '</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-user-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initSelects() {
        $('[data-user-roles]').select2({
            width: '100%',
            placeholder: 'Pilih role',
        });

        $('[data-user-branches]').select2({
            width: '100%',
            placeholder: 'Pilih cabang',
        });

        $('[data-user-primary-branch]').select2({
            width: '100%',
            placeholder: 'Pilih cabang utama',
            allowClear: true,
        });

        $('[data-user-branches]').on('change', function () {
            const selectedBranches = ($(this).val() || []).map(String);
            const primaryBranch = String($('[data-user-primary-branch]').val() || '');

            if (primaryBranch && !selectedBranches.includes(primaryBranch)) {
                $('[data-user-primary-branch]').val('').trigger('change');
            }
        });
    }

    function initTable() {
        table = $('#users-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#user-status-filter').val();
                    params.role_id = $('#user-role-filter').val();
                    params.branch_id = $('#user-branch-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'name', name: 'name' },
                { data: 'email', name: 'email' },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'role_names', name: 'role_names', orderable: false },
                { data: 'branch_names', name: 'branch_names', orderable: false },
                { data: 'last_login_at', name: 'last_login_at', render: formatDate },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data user.',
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

    function loadUser(id, callback) {
        $.ajax({
            url: userUrl(id),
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
        clearErrors($form);
        setLoading($form, true);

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
                    showErrors($form, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($form, false);
            },
        });
    }

    function submitPasswordForm(event) {
        event.preventDefault();
        clearErrors($passwordForm);
        setLoading($passwordForm, true);

        $.ajax({
            url: $passwordForm.attr('action'),
            method: 'POST',
            data: $passwordForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                $passwordModal.addClass('hidden').removeClass('flex');
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($passwordForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($passwordForm, false);
            },
        });
    }

    function setStatus(id, action) {
        const label = action === 'activate' ? 'aktifkan' : 'nonaktifkan';

        window.Swal.fire({
            title: 'Ubah status user?',
            text: 'User akan di' + label + '.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: userUrl(id) + '/' + action,
                method: 'POST',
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

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Hapus user?',
            text: 'User akan dipindahkan ke arsip dan mapping role/cabang dilepas.',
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
                url: userUrl(id),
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

    function renderBadges(items, textResolver) {
        if (!items || !items.length) {
            return '<span class="text-sm text-gray-500">Belum ada data.</span>';
        }

        return items.map(function (item) {
            return '<span class="rounded border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700">' + textResolver(item) + '</span>';
        }).join('');
    }

    function loadLoginHistory(userId) {
        if (loginHistoryTable) {
            loginHistoryTable.destroy();
            $('#user-login-history-table tbody').empty();
        }

        loginHistoryTable = $('#user-login-history-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: userUrl(userId) + '/login-histories',
            order: [[0, 'desc']],
            columns: [
                { data: 'logged_in_at_label', name: 'logged_in_at' },
                { data: 'logged_out_at_label', name: 'logged_out_at' },
                { data: 'status', name: 'status' },
                { data: 'ip_address', name: 'ip_address', defaultContent: '-' },
                { data: 'user_agent', name: 'user_agent', defaultContent: '-' },
            ],
            language: {
                emptyTable: 'Belum ada login history.',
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

    function showDetail(user) {
        $('[data-user-detail-name]').text(user.name);
        $('[data-user-detail-email]').text(user.email);
        $('[data-user-detail-status]').text(user.status_label);
        $('[data-user-detail-roles]').html(renderBadges(user.roles, function (role) { return role.display_name; }));
        $('[data-user-detail-branches]').html(renderBadges(user.branches, function (branch) {
            return branch.name + (branch.is_primary ? ' Utama' : '');
        }));

        $detailModal.removeClass('hidden').addClass('flex');
        loadLoginHistory(user.id);
    }

    $(function () {
        initSelects();
        initTable();

        $('#user-status-filter, #user-role-filter, #user-branch-filter').on('change', function () {
            table.ajax.reload();
        });

        $('[data-user-create]').on('click', function () {
            resetForm();
            openModal('Tambah User');
        });

        $('[data-user-close]').on('click', closeModal);
        $('[data-user-password-close]').on('click', function () {
            $passwordModal.addClass('hidden').removeClass('flex');
        });
        $('[data-user-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $form.on('submit', submitForm);
        $passwordForm.on('submit', submitPasswordForm);

        $('#users-table').on('click', '[data-user-edit]', function () {
            const id = $(this).data('user-edit');

            loadUser(id, function (user) {
                resetForm();
                $form.attr('action', userUrl(id));
                $method.val('PUT');
                fillForm(user);
                openModal('Edit User');
            });
        });

        $('#users-table').on('click', '[data-user-detail]', function () {
            loadUser($(this).data('user-detail'), showDetail);
        });

        $('#users-table').on('click', '[data-user-reset-password]', function () {
            const id = $(this).data('user-reset-password');

            loadUser(id, function (user) {
                resetPasswordForm();
                $('[data-user-password-name]').text(user.name + ' - ' + user.email);
                $passwordForm.attr('action', userUrl(id) + '/reset-password');
                $passwordModal.removeClass('hidden').addClass('flex');
            });
        });

        $('#users-table').on('click', '[data-user-status]', function () {
            setStatus($(this).data('user-status'), $(this).data('user-status-action'));
        });

        $('#users-table').on('click', '[data-user-delete]', function () {
            confirmDelete($(this).data('user-delete'));
        });
    });
});
