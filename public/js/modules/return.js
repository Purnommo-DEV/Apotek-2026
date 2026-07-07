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

    const config = window.ReturnModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-return-modal]');
    const $form = $('[data-return-form]');
    const $items = $('[data-return-items]');
    const template = $('[data-return-item-template]').html();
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
            window.toastr.error(message || 'Terjadi kesalahan.');
            return;
        }
        alert(message || 'Terjadi kesalahan.');
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $fallback = $form.find('[data-error-for="' + field.split('.')[0] + '"]');
            ($error.length ? $error : $fallback).text(errors[field][0]).removeClass('hidden');
        });
    }

    function badge(value) {
        const classes = {
            Menunggu: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Disetujui: 'bg-green-50 text-green-700 border-green-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function initTable() {
        table = $('#returns-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.type = $('#return-type-filter').val();
                    params.status = $('#return-status-filter').val();
                    params.branch_id = $('#return-branch-filter').val();
                },
            },
            columns: [
                { data: 'return_number', name: 'return_number' },
                { data: 'return_date_label', name: 'return_date' },
                { data: 'type_label', name: 'type' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'reference_number', name: 'reference_number', orderable: false },
                { data: 'party_name', name: 'party_name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'status_label', name: 'status', render: badge },
                { data: 'approved_at_label', name: 'approved_at' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return actions(row); } },
            ],
            language: {
                emptyTable: 'Belum ada retur.',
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

    function actions(row) {
        const buttons = ['<button type="button" data-return-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>'];
        if (row.can_approve) {
            buttons.push('<button type="button" data-return-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Approve</button>');
            buttons.push('<button type="button" data-return-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Reject</button>');
        }
        if (row.can_delete) {
            buttons.push('<button type="button" data-return-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }
        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function addItem() {
        $items.append($(template.replaceAll('__INDEX__', String(itemIndex))));
        itemIndex += 1;
        toggleType();
        filterReturnItemOptions();
    }

    function toggleType() {
        const type = $('[data-return-type]').val();
        $('[data-sale-reference]').toggleClass('hidden', type !== 'sale');
        $('[data-exchange-reference]').toggleClass('hidden', type !== 'sale');
        $('[data-purchase-reference]').toggleClass('hidden', type !== 'purchase');
        $('[name="exchange_sale_id"]').prop('disabled', type !== 'sale');
        $('[data-sale-item-select]').prop('disabled', type !== 'sale');
        $('[data-purchase-item-select]').prop('disabled', type !== 'purchase');
        filterReturnItemOptions();
    }

    function selectedReferenceId() {
        return $('[data-return-type]').val() === 'sale'
            ? String($('[name="sale_id"]').val() || '')
            : String($('[name="purchase_order_id"]').val() || '');
    }

    function activeItemSelect($row) {
        return $('[data-return-type]').val() === 'sale'
            ? $row.find('[data-sale-item-select]')
            : $row.find('[data-purchase-item-select]');
    }

    function updateItemInfo($row) {
        const $select = activeItemSelect($row);
        const $option = $select.find('option:selected');
        const $info = $row.find('[data-return-item-info]');
        const $quantity = $row.find('[name$="[quantity]"]');

        if (!$option.val()) {
            $info.addClass('hidden');
            $quantity.removeAttr('max');
            return;
        }

        const max = Number($option.data('max') || 0);
        $quantity.attr('max', max);
        if (!$quantity.val() || Number($quantity.val()) > max) {
            $quantity.val(max || '');
        }

        $row.find('[data-info-invoice]').text($option.data('invoice') || '-');
        $row.find('[data-info-date]').text($option.data('date') || '-');
        $row.find('[data-info-product]').text($option.data('product') || '-');
        $row.find('[data-info-price]').text($option.data('price') || '-');
        $row.find('[data-info-quantity]').text([$option.data('quantity'), $option.data('unit')].filter(Boolean).join(' ') || '-');
        $row.find('[data-info-returned]').text([$option.data('returned'), $option.data('unit')].filter(Boolean).join(' ') || '-');
        $row.find('[data-info-max]').text([$option.data('max-label'), $option.data('unit')].filter(Boolean).join(' ') || '-');
        $row.find('[data-info-batch]').text([$option.data('batch') || '-', $option.data('expired') || '-'].join(' / '));
        $info.removeClass('hidden');
    }

    function filterReturnItemOptions() {
        const type = $('[data-return-type]').val();
        const referenceId = selectedReferenceId();

        $items.find('[data-return-item-row]').each(function () {
            const $row = $(this);

            $row.find('[data-sale-item-select], [data-purchase-item-select]').each(function () {
                const $select = $(this);
                const isActive = (type === 'sale' && $select.is('[data-sale-item-select]')) || (type === 'purchase' && $select.is('[data-purchase-item-select]'));

                $select.find('option').each(function () {
                    const $option = $(this);
                    const matchesReference = !referenceId || String($option.data('reference') || '') === referenceId || !$option.val();
                    const enabled = isActive && matchesReference;

                    $option.prop('disabled', !enabled).toggleClass('hidden', !enabled);
                });

                if ($select.find('option:selected').prop('disabled')) {
                    $select.val('');
                }
            });

            updateItemInfo($row);
        });
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        $form.find('[name="return_date"]').val(config.today);
        $items.empty();
        itemIndex = 0;
        addItem();
        toggleType();
    }

    function simplePost(url, data) {
        $.ajax({
            url: url,
            method: 'POST',
            data: data || {},
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                table.ajax.reload(null, false);
            },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function approveReject(id, action) {
        window.Swal.fire({
            title: action === 'approve' ? 'Approve retur?' : 'Reject retur?',
            input: 'textarea',
            inputLabel: 'Catatan',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: action === 'approve' ? 'Approve' : 'Reject',
            cancelButtonText: 'Tutup',
            confirmButtonColor: action === 'approve' ? '#16a34a' : '#dc2626',
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/' + action, { approval_notes: result.value || '' });
            }
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 250);
    }

    $(function () {
        initTable();
        $('#return-type-filter, #return-status-filter, #return-branch-filter').on('change input', reloadWithDelay);
        $('[data-return-create]').on('click', function () {
            resetForm();
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-return-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });
        $('[data-return-type]').on('change', toggleType);
        $('[name="sale_id"], [name="purchase_order_id"]').on('change', filterReturnItemOptions);
        $('[data-return-add-item]').on('click', addItem);
        $items.on('click', '[data-return-remove-item]', function () {
            if ($items.find('[data-return-item-row]').length > 1) {
                $(this).closest('[data-return-item-row]').remove();
            }
        });
        $items.on('change', '[data-sale-item-select], [data-purchase-item-select]', function () {
            updateItemInfo($(this).closest('[data-return-item-row]'));
        });
        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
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
                        notifyError(response.message || 'Periksa kembali data.');
                        return;
                    }
                    notifyError(response.message);
                },
            });
        });
        $('#returns-table').on('click', '[data-return-approve]', function () { approveReject($(this).data('return-approve'), 'approve'); });
        $('#returns-table').on('click', '[data-return-reject]', function () { approveReject($(this).data('return-reject'), 'reject'); });
        $('#returns-table').on('click', '[data-return-delete]', function () {
            const id = $(this).data('return-delete');
            window.Swal.fire({ title: 'Batalkan retur?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Tutup', confirmButtonColor: '#dc2626' }).then(function (result) {
                if (result.isConfirmed) {
                    $.ajax({ url: config.baseUrl + '/' + id, method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken }, success: function (response) { notifySuccess(response.message); table.ajax.reload(null, false); }, error: function (xhr) { notifyError((xhr.responseJSON || {}).message); } });
                }
            });
        });
        $('#returns-table').on('click', '[data-return-detail]', function () {
            $.getJSON(config.baseUrl + '/' + $(this).data('return-detail'), function (response) {
                window.Swal.fire({ title: response.data.return_number, html: '<div class="text-left text-sm">Status: ' + response.data.status_label + '<br>Total: ' + response.data.subtotal_label + '<br>Item: ' + response.data.items.length + '</div>' });
            });
        });
    });
});
