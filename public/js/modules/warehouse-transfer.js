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

    const config = window.WarehouseTransferModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-transfer-modal]');
    const $form = $('[data-transfer-form]');
    const $items = $('[data-transfer-items]');
    const itemTemplate = $('[data-transfer-item-template]').html();
    let table = null;
    let itemIndex = 0;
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

    function transferUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function badge(value) {
        const classes = {
            Diminta: 'bg-blue-50 text-blue-700 border-blue-200',
            Disetujui: 'bg-green-50 text-green-700 border-green-200',
            Dikirim: 'bg-amber-50 text-amber-700 border-amber-200',
            Diterima: 'bg-gray-50 text-gray-700 border-gray-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const name = field.replace(/\.(\d+)\./g, '[$1][').replace(/\./g, '][') + (field.match(/\.(\d+)\./) ? ']' : '');
            const $input = $form.find('[name="' + name + '"]').first();
            ($error.length ? $error : $form.find('[data-error-for="' + field.split('.')[0] + '"]')).text(errors[field][0]).removeClass('hidden');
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
        const buttons = [
            '<button type="button" data-transfer-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];
        if (row.can_approve) {
            buttons.push('<button type="button" data-transfer-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Approve</button>');
            buttons.push('<button type="button" data-transfer-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Reject</button>');
        }
        if (row.can_ship) {
            buttons.push('<button type="button" data-transfer-ship="' + row.id + '" class="rounded border border-amber-200 px-2 py-1 text-xs font-medium text-amber-700 hover:bg-amber-50">Kirim</button>');
        }
        if (row.can_receive) {
            buttons.push('<button type="button" data-transfer-receive="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Terima</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#warehouse-transfers-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#transfer-status-filter').val();
                    params.warehouse_id = $('#transfer-warehouse-filter').val();
                },
            },
            columns: [
                { data: 'transfer_number', name: 'transfer_number' },
                { data: 'requested_label', name: 'requested_at' },
                { data: 'source_name', name: 'sourceWarehouse.name', orderable: false },
                { data: 'destination_name', name: 'destinationWarehouse.name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'requested_by_name', name: 'requester.name', orderable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada transfer gudang.',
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

    function addItem() {
        const $row = $(itemTemplate.replaceAll('__INDEX__', String(itemIndex)));
        $items.append($row);
        itemIndex += 1;
        filterStockOptions();
    }

    function filterStockOptions() {
        const sourceWarehouse = $('#transfer-source-warehouse').val();
        $items.find('select[name$="[source_stock_id]"] option').each(function () {
            const $option = $(this);
            if (!$option.val() || !sourceWarehouse) {
                $option.prop('hidden', false);
                return;
            }
            $option.prop('hidden', String($option.data('warehouse')) !== String(sourceWarehouse));
        });
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.find('[name="requested_at"]').val(config.now);
        $items.empty();
        itemIndex = 0;
        addItem();
    }

    function action(id, endpoint, confirmTitle, confirmText, data) {
        window.Swal.fire({
            title: confirmTitle,
            text: confirmText,
            icon: 'warning',
            input: endpoint === 'reject' ? 'textarea' : undefined,
            inputPlaceholder: 'Alasan penolakan',
            showCancelButton: true,
            confirmButtonText: 'Ya',
            cancelButtonText: 'Batal',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            const payload = data || {};
            if (endpoint === 'reject') {
                payload.rejection_notes = result.value || '';
            }
            $.ajax({
                url: transferUrl(id) + '/' + endpoint,
                method: 'POST',
                data: payload,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    table.ajax.reload(null, false);
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTable();

        $('#transfer-status-filter, #transfer-warehouse-filter').on('change input', reloadWithDelay);
        $('[data-transfer-create]').on('click', function () {
            resetForm();
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-transfer-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });
        $('[data-transfer-add-item]').on('click', addItem);
        $('#transfer-source-warehouse').on('change', filterStockOptions);
        $items.on('click', '[data-transfer-remove-item]', function () {
            if ($items.find('[data-transfer-item-row]').length > 1) {
                $(this).closest('[data-transfer-item-row]').remove();
            }
        });
        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
            setLoading(true);
            $.ajax({
                url: config.storeUrl,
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

        $('#warehouse-transfers-table').on('click', '[data-transfer-detail]', function () {
            $.ajax({
                url: transferUrl($(this).data('transfer-detail')),
                method: 'GET',
                headers: { Accept: 'application/json' },
                success: function (response) {
                    const transfer = response.data || {};
                    const items = (transfer.items || []).map(function (item) {
                        return (item.medicine_name || '-') + ' / batch ' + (item.batch_number || '-') +
                            ' / diminta ' + (item.requested_quantity || 0) +
                            ' / dikirim ' + (item.shipped_quantity || 0) +
                            ' / diterima ' + (item.received_quantity || 0) +
                            ' / in-transit ' + (item.in_transit_quantity || 0);
                    }).join('\n');
                    window.Swal.fire({
                        title: transfer.transfer_number || 'Detail Transfer',
                        text: [
                            (transfer.source_warehouse_name || '-') + ' -> ' + (transfer.destination_warehouse_name || '-'),
                            'Status: ' + (transfer.status_label || '-'),
                            'Diminta: ' + (transfer.requested_quantity || 0) +
                                ' | Dikirim: ' + (transfer.shipped_quantity || 0) +
                                ' | Diterima: ' + (transfer.received_quantity || 0) +
                                ' | In-transit: ' + (transfer.in_transit_quantity || 0),
                            items || 'Tidak ada item.',
                        ].join('\n'),
                    });
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
        $('#warehouse-transfers-table').on('click', '[data-transfer-approve]', function () {
            action($(this).data('transfer-approve'), 'approve', 'Setujui transfer gudang?', 'Dokumen akan siap dikirim. Saldo stok belum berubah pada tahap ini.');
        });
        $('#warehouse-transfers-table').on('click', '[data-transfer-reject]', function () {
            action($(this).data('transfer-reject'), 'reject', 'Tolak transfer gudang?', 'Transfer ditutup tanpa mengubah stok. Alasan penolakan wajib dicatat.');
        });
        $('#warehouse-transfers-table').on('click', '[data-transfer-ship]', function () {
            action($(this).data('transfer-ship'), 'ship', 'Kirim stok dari gudang asal?', 'Saldo gudang asal akan berkurang dan kuantitas dicatat sebagai stok in-transit.');
        });
        $('#warehouse-transfers-table').on('click', '[data-transfer-receive]', function () {
            action($(this).data('transfer-receive'), 'receive', 'Terima stok di gudang tujuan?', 'Stok in-transit akan masuk ke gudang tujuan dengan batch dan expired yang sama.');
        });
    });
});
