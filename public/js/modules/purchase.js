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

    const config = window.PurchaseModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-purchase-modal]');
    const $detailModal = $('[data-purchase-detail-modal]');
    const $receiveModal = $('[data-purchase-receive-modal]');
    const $form = $('[data-purchase-form]');
    const $receiveForm = $('[data-purchase-receive-form]');
    const $method = $('[data-purchase-method]');
    const $items = $('[data-purchase-items]');
    const itemTemplate = $('[data-purchase-item-template]').html();

    let table = null;
    let filterTimer = null;
    let itemIndex = 0;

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

    function purchaseUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const name = field.replace(/\.(\d+)\./g, '[$1][').replace(/\./g, '][') + (field.match(/\.(\d+)\./) ? ']' : '');
            const $input = $targetForm.find('[name="' + name + '"]').first();
            const $fallback = $targetForm.find('[data-error-for="' + field.split('.')[0] + '"]');

            ($error.length ? $error : $fallback).text(errors[field][0]).removeClass('hidden');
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

    function badge(value) {
        const classes = {
            Draft: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Diterima: 'bg-green-50 text-green-700 border-green-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-purchase-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-purchase-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_receive) {
            buttons.push('<button type="button" data-purchase-receive="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Receive</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-purchase-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Batal</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data pembelian.',
            info: 'Menampilkan _START_ - _END_ dari _TOTAL_ data',
            infoEmpty: 'Tidak ada data',
            lengthMenu: 'Tampilkan _MENU_ data',
            loadingRecords: 'Memuat...',
            processing: 'Memproses...',
            search: 'Cari:',
            zeroRecords: 'Data tidak ditemukan',
            paginate: { first: 'Pertama', last: 'Terakhir', next: 'Berikutnya', previous: 'Sebelumnya' },
        };
    }

    function initTable() {
        table = $('#purchases-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#purchase-branch-filter').val();
                    params.supplier_id = $('#purchase-supplier-filter').val();
                    params.status = $('#purchase-status-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'purchase_number', name: 'purchase_number' },
                { data: 'purchase_date_label', name: 'purchase_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'supplier_name', name: 'supplier.name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'discount_total_label', name: 'discount_total', searchable: false },
                { data: 'tax_total_label', name: 'tax_total', searchable: false },
                { data: 'grand_total_label', name: 'grand_total', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'received_at_label', name: 'received_at', searchable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function addItem(item) {
        const html = itemTemplate.replaceAll('__INDEX__', String(itemIndex));
        const $row = $(html);

        if (item) {
            $row.find('[name="items[' + itemIndex + '][medicine_id]"]').val(item.medicine_id);
            $row.find('[name="items[' + itemIndex + '][batch_number]"]').val(item.batch_number || '');
            $row.find('[name="items[' + itemIndex + '][expired_at]"]').val(item.expired_at || '');
            $row.find('[name="items[' + itemIndex + '][quantity]"]').val(item.quantity || '');
            $row.find('[name="items[' + itemIndex + '][unit_price]"]').val(item.unit_price || '');
            $row.find('[name="items[' + itemIndex + '][discount_percent]"]').val(item.discount_percent || 0);
            $row.find('[name="items[' + itemIndex + '][tax_percent]"]').val(item.tax_percent || 0);
            $row.find('[name="items[' + itemIndex + '][notes]"]').val(item.notes || '');
        }

        $items.append($row);
        itemIndex += 1;
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $method.val('POST');
        $form.find('[name="purchase_date"]').val(config.today);
        $items.empty();
        itemIndex = 0;
        addItem();
    }

    function openModal(title) {
        $('[data-purchase-modal-title]').text(title);
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function loadPurchase(id, callback) {
        $.ajax({
            url: purchaseUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
        });
    }

    function fillForm(purchase) {
        $form.find('[name="purchase_number"]').val(purchase.purchase_number);
        $form.find('[name="purchase_date"]').val(purchase.purchase_date);
        $form.find('[name="branch_id"]').val(purchase.branch_id);
        $form.find('[name="supplier_id"]').val(purchase.supplier_id);
        $form.find('[name="notes"]').val(purchase.notes || '');
        $items.empty();
        itemIndex = 0;
        (purchase.items || []).forEach(addItem);
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors($form);
        setLoading($form, true);
        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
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
            complete: function () { setLoading($form, false); },
        });
    }

    function showDetail(purchase) {
        $('[data-purchase-detail-number]').text(purchase.purchase_number || '-');
        $('[data-purchase-detail-date]').text(purchase.purchase_date_label || '-');
        $('[data-purchase-detail-branch]').text([purchase.branch_code, purchase.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-detail-status]').text(purchase.status_label || '-');
        $('[data-purchase-detail-supplier]').text([purchase.supplier_code, purchase.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-purchase-detail-subtotal]').text(purchase.subtotal_label || '-');
        $('[data-purchase-detail-discount]').text(purchase.discount_total_label || '-');
        $('[data-purchase-detail-tax]').text(purchase.tax_total_label || '-');
        $('[data-purchase-detail-total]').text(purchase.grand_total_label || '-');
        $('[data-purchase-detail-creator]').text(purchase.created_by_name || '-');
        $('[data-purchase-detail-receiver]').text(purchase.received_by_name || '-');
        $('[data-purchase-detail-received]').text(purchase.received_at || '-');
        $('[data-purchase-detail-notes]').text(purchase.notes || '-');

        const rows = (purchase.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + (item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.batch_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.expired_at_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.quantity || '-') + ' ' + (item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + (item.received_quantity || '0.00') + '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.discount_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (item.line_total_label || '-') + '</td>' +
                '</tr>';
        });
        $('[data-purchase-detail-items]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="9">Tidak ada item.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function openReceiveModal(row) {
        clearErrors($receiveForm);
        $receiveForm[0].reset();
        $receiveForm.attr('action', purchaseUrl(row.id) + '/receive');
        $('[data-purchase-receive-summary]').text(row.purchase_number + ' | ' + row.supplier_name + ' | ' + row.grand_total_label);
        $receiveModal.removeClass('hidden').addClass('flex');
    }

    function closeReceiveModal() {
        $receiveModal.addClass('hidden').removeClass('flex');
    }

    function submitReceiveForm(event) {
        event.preventDefault();
        clearErrors($receiveForm);
        setLoading($receiveForm, true);
        $.ajax({
            url: $receiveForm.attr('action'),
            method: 'POST',
            data: $receiveForm.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                closeReceiveModal();
                table.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};
                if (xhr.status === 422) {
                    showErrors($receiveForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }
                notifyError(response.message);
            },
            complete: function () { setLoading($receiveForm, false); },
        });
    }

    function confirmDelete(id) {
        window.Swal.fire({
            title: 'Batalkan pembelian?',
            text: 'Draft pembelian akan dibatalkan dan dipindahkan ke arsip.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Batalkan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: purchaseUrl(id),
                method: 'DELETE',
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

        $('#purchase-branch-filter, #purchase-supplier-filter, #purchase-status-filter').on('change input', reloadWithDelay);
        $('[data-purchase-create]').on('click', function () {
            resetForm();
            openModal('Buat Draft Pembelian');
        });
        $('[data-purchase-close]').on('click', closeModal);
        $('[data-purchase-detail-close]').on('click', function () { $detailModal.addClass('hidden').removeClass('flex'); });
        $('[data-purchase-receive-close]').on('click', closeReceiveModal);
        $('[data-purchase-add-item]').on('click', function () { addItem(); });
        $items.on('click', '[data-purchase-remove-item]', function () {
            if ($items.find('[data-purchase-item-row]').length > 1) {
                $(this).closest('[data-purchase-item-row]').remove();
            }
        });
        $items.on('change', 'select[name$="[medicine_id]"]', function () {
            const $option = $(this).find('option:selected');
            const $row = $(this).closest('[data-purchase-item-row]');
            $row.find('input[name$="[unit_price]"]').val($option.data('price') || 0);
            $row.find('input[name$="[tax_percent]"]').val($option.data('tax') || 0);
        });
        $form.on('submit', submitForm);
        $receiveForm.on('submit', submitReceiveForm);

        $('#purchases-table').on('click', '[data-purchase-detail]', function () {
            loadPurchase($(this).data('purchase-detail'), showDetail);
        });
        $('#purchases-table').on('click', '[data-purchase-edit]', function () {
            const id = $(this).data('purchase-edit');
            loadPurchase(id, function (purchase) {
                resetForm();
                $form.attr('action', purchaseUrl(id));
                $method.val('PUT');
                fillForm(purchase);
                openModal('Edit Draft Pembelian');
            });
        });
        $('#purchases-table').on('click', '[data-purchase-receive]', function () {
            openReceiveModal(table.row($(this).closest('tr')).data());
        });
        $('#purchases-table').on('click', '[data-purchase-delete]', function () {
            confirmDelete($(this).data('purchase-delete'));
        });
    });
});
