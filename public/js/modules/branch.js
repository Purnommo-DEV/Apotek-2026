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

    const config = window.BranchModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-branch-modal]');
    const $detailModal = $('[data-branch-detail-modal]');
    const $form = $('[data-branch-form]');
    const $method = $('[data-branch-method]');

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

    function branchUrl(id) {
        return config.baseUrl + '/' + id;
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
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"], [name="' + baseField + '[]"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function openModal(title) {
        $('[data-branch-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function resetHours() {
        for (let day = 0; day <= 6; day++) {
            const $closed = $('[data-branch-closed="' + day + '"]');
            const $open = $('[data-branch-open="' + day + '"]');
            const $close = $('[data-branch-close-time="' + day + '"]');

            $closed.prop('checked', false);
            $open.val('08:00').prop('disabled', false).removeClass('bg-gray-100');
            $close.val('21:00').prop('disabled', false).removeClass('bg-gray-100');
        }
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $('[data-branch-users]').val(null).trigger('change');
        $('[data-branch-primary-user]').val('').trigger('change');
        resetHours();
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
            '<button type="button" data-branch-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-branch-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-branch-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initSelects() {
        $('[data-branch-users]').select2({
            width: '100%',
            placeholder: 'Pilih user cabang',
        });

        $('[data-branch-primary-user]').select2({
            width: '100%',
            placeholder: 'Pilih user utama',
            allowClear: true,
        });

        $('[data-branch-users]').on('change', function () {
            const selectedUsers = ($(this).val() || []).map(String);
            const primaryUser = String($('[data-branch-primary-user]').val() || '');

            if (primaryUser && !selectedUsers.includes(primaryUser)) {
                $('[data-branch-primary-user]').val('').trigger('change');
            }
        });
    }

    function initTable() {
        table = $('#branches-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#branch-status-filter').val();
                    params.city = $('#branch-city-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'phone', name: 'phone', defaultContent: '-' },
                { data: 'city', name: 'city', defaultContent: '-' },
                { data: 'full_address', name: 'address', orderable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'users_count', name: 'users_count', searchable: false },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data cabang.',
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

    function loadBranch(id, callback) {
        $.ajax({
            url: branchUrl(id),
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

    function setClosed(day, isClosed) {
        const $open = $('[data-branch-open="' + day + '"]');
        const $close = $('[data-branch-close-time="' + day + '"]');

        $('[data-branch-closed="' + day + '"]').prop('checked', isClosed);
        $open.prop('disabled', isClosed).toggleClass('bg-gray-100', isClosed);
        $close.prop('disabled', isClosed).toggleClass('bg-gray-100', isClosed);
    }

    function fillForm(branch) {
        $form.find('[name="code"]').val(branch.code);
        $form.find('[name="name"]').val(branch.name);
        $form.find('[name="phone"]').val(branch.phone || '');
        $form.find('[name="address"]').val(branch.address || '');
        $form.find('[name="city"]').val(branch.city || '');
        $form.find('[name="province"]').val(branch.province || '');
        $form.find('[name="postal_code"]').val(branch.postal_code || '');
        $form.find('[name="status"]').val(branch.status);
        $('[data-branch-users]').val((branch.user_ids || []).map(String)).trigger('change');
        $('[data-branch-primary-user]').val(branch.primary_user_id ? String(branch.primary_user_id) : '').trigger('change');

        resetHours();
        (branch.operating_hours || []).forEach(function (hour) {
            const day = hour.day_of_week;

            $('[data-branch-open="' + day + '"]').val(hour.open_time || '08:00');
            $('[data-branch-close-time="' + day + '"]').val(hour.close_time || '21:00');
            setClosed(day, Boolean(hour.is_closed));
        });
    }

    function showDetail(branch) {
        $('[data-branch-detail-code]').text(branch.code);
        $('[data-branch-detail-name]').text(branch.name);
        $('[data-branch-detail-status]').text(branch.status_label);
        $('[data-branch-detail-address]').text([
            branch.address,
            branch.city,
            branch.province,
            branch.postal_code,
        ].filter(Boolean).join(', ') || '-');

        const users = branch.users || [];
        const userHtml = users.length
            ? users.map(function (user) {
                const label = user.is_primary ? ' Utama' : '';
                return '<span class="rounded border border-blue-200 bg-blue-50 px-2 py-1 text-xs font-medium text-blue-700">' + user.name + label + '</span>';
            }).join('')
            : '<span class="text-sm text-gray-500">Belum ada user.</span>';

        const hours = branch.operating_hours || [];
        const hourHtml = hours.length
            ? hours.map(function (hour) {
                const text = hour.is_closed ? 'Tutup' : (hour.open_time + ' - ' + hour.close_time);
                return '<div class="rounded border border-gray-200 px-3 py-2 text-sm"><span class="font-medium text-gray-800">' + hour.day_label + '</span><span class="ml-2 text-gray-600">' + text + '</span></div>';
            }).join('')
            : '<span class="text-sm text-gray-500">Belum ada jam operasional.</span>';

        $('[data-branch-detail-users]').html(userHtml);
        $('[data-branch-detail-hours]').html(hourHtml);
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
            title: 'Hapus cabang?',
            text: 'Cabang akan dipindahkan ke arsip dan mapping user dilepas.',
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
                url: branchUrl(id),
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
        initSelects();
        initTable();

        $('#branch-status-filter').on('change', function () {
            table.ajax.reload();
        });
        $('#branch-city-filter').on('input', reloadWithDelay);

        $('[data-branch-create]').on('click', function () {
            resetForm();
            openModal('Tambah Cabang');
        });

        $('[data-branch-close]').on('click', closeModal);
        $('[data-branch-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-branch-closed]').on('change', function () {
            setClosed($(this).data('branch-closed'), $(this).is(':checked'));
        });

        $form.on('submit', submitForm);

        $('#branches-table').on('click', '[data-branch-edit]', function () {
            const id = $(this).data('branch-edit');

            loadBranch(id, function (branch) {
                resetForm();
                $form.attr('action', branchUrl(id));
                $method.val('PUT');
                fillForm(branch);
                openModal('Edit Cabang');
            });
        });

        $('#branches-table').on('click', '[data-branch-detail]', function () {
            loadBranch($(this).data('branch-detail'), showDetail);
        });

        $('#branches-table').on('click', '[data-branch-delete]', function () {
            confirmDelete($(this).data('branch-delete'));
        });
    });
});
