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

    const config = window.PharmacistModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-pharmacist-modal]');
    const $detailModal = $('[data-pharmacist-detail-modal]');
    const $form = $('[data-pharmacist-form]');
    const $method = $('[data-pharmacist-method]');
    const $sipHistories = $('[data-pharmacist-sip-histories]');

    let table = null;
    let filterTimer = null;
    let sipIndex = 0;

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

    function escapeHtml(value) {
        return String(value || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function pharmacistUrl(id) {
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
            const $input = $form.find('[name="' + baseField + '"], [name="' + baseField + '[]"]');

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
        $('[data-pharmacist-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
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

    function formatSize(bytes) {
        const size = Number(bytes || 0);

        if (size >= 1024 * 1024) {
            return (size / 1024 / 1024).toFixed(1) + ' MB';
        }

        return (size / 1024).toFixed(1) + ' KB';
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
            '<button type="button" data-pharmacist-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-pharmacist-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-pharmacist-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function addSipHistoryRow(history) {
        const index = sipIndex++;
        const data = history || {};
        const isActive = data.is_active === undefined ? true : Boolean(data.is_active);
        const row = [
            '<div class="rounded border border-gray-200 p-3" data-pharmacist-sip-row>',
            '<div class="grid gap-3 md:grid-cols-[minmax(0,1.2fr)_150px_150px_110px_auto] md:items-end">',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Nomor SIP</label>',
            '<input type="text" name="sip_histories[' + index + '][sip_number]" value="' + escapeHtml(data.sip_number || '') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm uppercase outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Terbit</label>',
            '<input type="date" name="sip_histories[' + index + '][issued_at]" value="' + escapeHtml(data.issued_at || '') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Berakhir</label>',
            '<input type="date" name="sip_histories[' + index + '][expired_at]" value="' + escapeHtml(data.expired_at || '') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '<div>',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Status</label>',
            '<label class="flex h-[38px] items-center gap-2 text-sm text-gray-700">',
            '<input type="hidden" name="sip_histories[' + index + '][is_active]" value="0">',
            '<input type="checkbox" name="sip_histories[' + index + '][is_active]" value="1" class="size-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"' + (isActive ? ' checked' : '') + '>',
            'Aktif',
            '</label>',
            '</div>',
            '<button type="button" data-pharmacist-sip-remove class="rounded border border-red-200 px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">Hapus</button>',
            '</div>',
            '<div class="mt-3">',
            '<label class="mb-1 block text-xs font-medium text-gray-500">Catatan SIP</label>',
            '<input type="text" name="sip_histories[' + index + '][notes]" value="' + escapeHtml(data.notes || '') + '" class="w-full rounded border border-gray-300 px-3 py-2 text-sm outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100">',
            '</div>',
            '</div>',
        ].join('');

        $sipHistories.append(row);
    }

    function resetSipHistories() {
        sipIndex = 0;
        $sipHistories.empty();
        addSipHistoryRow();
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $('[data-pharmacist-user]').val('').trigger('change');
        $form.find('[name="status"]').val('active');
        resetSipHistories();
    }

    function fillForm(pharmacist) {
        $form.find('[name="user_id"]').val(pharmacist.user_id ? String(pharmacist.user_id) : '').trigger('change');
        $form.find('[name="code"]').val(pharmacist.code);
        $form.find('[name="name"]').val(pharmacist.name);
        $form.find('[name="sip_number"]').val(pharmacist.sip_number);
        $form.find('[name="str_number"]').val(pharmacist.str_number || '');
        $form.find('[name="phone"]').val(pharmacist.phone || '');
        $form.find('[name="email"]').val(pharmacist.email || '');
        $form.find('[name="address"]').val(pharmacist.address || '');
        $form.find('[name="status"]').val(pharmacist.status);
        $form.find('[name="notes"]').val(pharmacist.notes || '');
        $form.find('[name="documents[]"]').val('');

        sipIndex = 0;
        $sipHistories.empty();
        (pharmacist.sip_histories || []).forEach(addSipHistoryRow);

        if (!$sipHistories.children().length) {
            addSipHistoryRow();
        }
    }

    function initSelects() {
        $('[data-pharmacist-user]').select2({
            width: '100%',
            placeholder: 'Pilih akun login',
            allowClear: true,
        });
    }

    function initTable() {
        table = $('#pharmacists-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#pharmacist-status-filter').val();
                    params.sip_number = $('#pharmacist-sip-filter').val();
                },
            },
            order: [[0, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: 'sip_number', name: 'sip_number' },
                { data: 'str_number', name: 'str_number', defaultContent: '-' },
                { data: 'phone', name: 'phone', defaultContent: '-' },
                { data: 'user_name', name: 'user_name', orderable: false },
                { data: 'sip_history_count', name: 'sip_history_count', searchable: false },
                { data: 'document_count', name: 'document_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada data apoteker.',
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

    function loadPharmacist(id, callback) {
        $.ajax({
            url: pharmacistUrl(id),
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
            data: new FormData($form[0]),
            processData: false,
            contentType: false,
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
            title: 'Hapus apoteker?',
            text: 'Data apoteker akan dipindahkan ke arsip.',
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
                url: pharmacistUrl(id),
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

    function renderSipHistories(histories) {
        if (!histories || !histories.length) {
            return '<span class="text-sm text-gray-500">Belum ada histori SIP.</span>';
        }

        return histories.map(function (history) {
            const status = history.is_active ? 'Aktif' : 'Nonaktif';
            const period = [history.issued_at || '-', history.expired_at || '-'].join(' s/d ');
            const note = history.notes ? '<div class="mt-1 text-xs text-gray-500">' + escapeHtml(history.notes) + '</div>' : '';

            return '<div class="rounded border border-gray-200 px-3 py-2 text-sm text-gray-700"><span class="font-medium text-gray-900">' + escapeHtml(history.sip_number) + '</span><div>' + escapeHtml(period) + ' - ' + status + '</div>' + note + '</div>';
        }).join('');
    }

    function renderDocuments(documents) {
        if (!documents || !documents.length) {
            return '<span class="text-sm text-gray-500">Belum ada dokumen.</span>';
        }

        return documents.map(function (document) {
            return [
                '<div class="rounded border border-gray-200 px-3 py-2 text-sm text-gray-700">',
                '<a href="' + escapeHtml(document.download_url) + '" class="font-medium text-blue-700 hover:underline">',
                escapeHtml(document.original_name),
                '</a>',
                '<div class="mt-1 text-xs text-gray-500">',
                formatSize(document.size) + ' - ' + escapeHtml(document.uploaded_by || '-') + ' - ' + escapeHtml(document.created_at || '-'),
                '</div>',
                '</div>',
            ].join('');
        }).join('');
    }

    function showDetail(pharmacist) {
        $('[data-pharmacist-detail-code]').text(pharmacist.code);
        $('[data-pharmacist-detail-name]').text(pharmacist.name);
        $('[data-pharmacist-detail-status]').text(pharmacist.status_label);
        $('[data-pharmacist-detail-sip]').text(pharmacist.sip_number);
        $('[data-pharmacist-detail-str]').text(pharmacist.str_number || '-');
        $('[data-pharmacist-detail-phone]').text(pharmacist.phone || '-');
        $('[data-pharmacist-detail-email]').text(pharmacist.email || '-');
        $('[data-pharmacist-detail-user]').text(pharmacist.user ? pharmacist.user.name + ' - ' + pharmacist.user.email : '-');
        $('[data-pharmacist-detail-address]').text(pharmacist.address || '-');
        $('[data-pharmacist-detail-notes]').text(pharmacist.notes || '-');
        $('[data-pharmacist-detail-sip-histories]').html(renderSipHistories(pharmacist.sip_histories));
        $('[data-pharmacist-detail-documents]').html(renderDocuments(pharmacist.documents));

        $detailModal.removeClass('hidden').addClass('flex');
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 300);
    }

    $(function () {
        initSelects();
        resetSipHistories();
        initTable();

        $('#pharmacist-status-filter').on('change', function () {
            table.ajax.reload();
        });
        $('#pharmacist-sip-filter').on('input', reloadWithDelay);

        $('[data-pharmacist-create]').on('click', function () {
            resetForm();
            openModal('Tambah Apoteker');
        });

        $('[data-pharmacist-close]').on('click', closeModal);
        $('[data-pharmacist-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-pharmacist-sip-add]').on('click', function () {
            addSipHistoryRow();
        });

        $sipHistories.on('click', '[data-pharmacist-sip-remove]', function () {
            if ($sipHistories.find('[data-pharmacist-sip-row]').length <= 1) {
                notifyError('Minimal satu histori SIP wajib diisi.');
                return;
            }

            $(this).closest('[data-pharmacist-sip-row]').remove();
        });

        $form.on('submit', submitForm);

        $('#pharmacists-table').on('click', '[data-pharmacist-edit]', function () {
            const id = $(this).data('pharmacist-edit');

            loadPharmacist(id, function (pharmacist) {
                resetForm();
                $form.attr('action', pharmacistUrl(id));
                $method.val('PUT');
                fillForm(pharmacist);
                openModal('Edit Apoteker');
            });
        });

        $('#pharmacists-table').on('click', '[data-pharmacist-detail]', function () {
            loadPharmacist($(this).data('pharmacist-detail'), showDetail);
        });

        $('#pharmacists-table').on('click', '[data-pharmacist-delete]', function () {
            confirmDelete($(this).data('pharmacist-delete'));
        });
    });
});
