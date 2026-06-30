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

    const config = window.SaleModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-sale-modal]');
    const $detailModal = $('[data-sale-detail-modal]');
    const $form = $('[data-sale-form]');
    const $items = $('[data-sale-items]');
    const itemTemplate = $('[data-sale-item-template]').html();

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

    function saleUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function money(value) {
        return 'Rp ' + Math.round(Number(value || 0)).toLocaleString('id-ID');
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
            Lunas: 'bg-green-50 text-green-700 border-green-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-sale-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_void) {
            buttons.push('<button type="button" data-sale-void="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Void</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada data penjualan.',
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
        table = $('#sales-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.branch_id = $('#sale-branch-filter').val();
                    params.payment_method = $('#sale-payment-filter').val();
                    params.status = $('#sale-status-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'sale_number', name: 'sale_number' },
                { data: 'sale_date_label', name: 'sale_date' },
                { data: 'branch_name', name: 'branch.name', orderable: false },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'prescription_number', name: 'prescription.prescription_number', orderable: false },
                { data: 'cashier_name', name: 'cashier.name', orderable: false },
                { data: 'items_count', name: 'items_count', searchable: false },
                { data: 'payment_method_label', name: 'payment_method', orderable: false },
                { data: 'subtotal_label', name: 'subtotal', searchable: false },
                { data: 'discount_total_label', name: 'discount_total', searchable: false },
                { data: 'tax_total_label', name: 'tax_total', searchable: false },
                { data: 'grand_total_label', name: 'grand_total', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function addItem(item) {
        const html = itemTemplate.replaceAll('__INDEX__', String(itemIndex));
        const $row = $(html);

        if (item) {
            $row.find('[name="items[' + itemIndex + '][prescription_item_id]"]').val(item.prescription_item_id || '');
            $row.find('[name="items[' + itemIndex + '][medicine_id]"]').val(item.medicine_id);
            $row.find('[name="items[' + itemIndex + '][quantity]"]').val(item.quantity || '');
            $row.find('[name="items[' + itemIndex + '][unit_price]"]').val(item.unit_price || '');
            $row.find('[name="items[' + itemIndex + '][discount_percent]"]').val(item.discount_percent || 0);
            $row.find('[name="items[' + itemIndex + '][tax_percent]"]').val(item.tax_percent || 0);
            $row.find('[name="items[' + itemIndex + '][notes]"]').val(item.notes || '');
        }

        $items.append($row);
        itemIndex += 1;
        calculateSummary();
    }

    function loadPrescriptionDraft(id) {
        if (!id) {
            return;
        }

        $.ajax({
            url: config.prescriptionBaseUrl + '/' + id + '/sale-draft',
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                const draft = response.data || {};
                $('#sale-branch-id').val(draft.branch_id || '');
                $('#sale-patient-id').val(draft.patient_id || '');
                $items.empty();
                itemIndex = 0;
                (draft.items || []).forEach(addItem);
                if (!draft.items || !draft.items.length) {
                    addItem();
                }
                calculateSummary();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function calculateSummary() {
        let subtotal = 0;
        let discount = 0;
        let tax = 0;
        let total = 0;

        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            const quantity = Number($row.find('input[name$="[quantity]"]').val() || 0);
            const price = Number($row.find('input[name$="[unit_price]"]').val() || 0);
            const discountPercent = Number($row.find('input[name$="[discount_percent]"]').val() || 0);
            const taxPercent = Number($row.find('input[name$="[tax_percent]"]').val() || 0);
            const lineSubtotal = quantity * price;
            const lineDiscount = lineSubtotal * discountPercent / 100;
            const lineTax = Math.max(lineSubtotal - lineDiscount, 0) * taxPercent / 100;

            subtotal += lineSubtotal;
            discount += lineDiscount;
            tax += lineTax;
            total += Math.max(lineSubtotal - lineDiscount, 0) + lineTax;
        });

        const paid = Number($form.find('[name="paid_amount"]').val() || 0);
        $('[data-sale-summary-subtotal]').text(money(subtotal));
        $('[data-sale-summary-discount]').text(money(discount));
        $('[data-sale-summary-tax]').text(money(tax));
        $('[data-sale-summary-total]').text(money(total));
        $('[data-sale-summary-change]').text(money(Math.max(paid - total, 0)));
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $form.attr('action', config.storeUrl);
        $form.find('[name="sale_date"]').val(config.now);
        $form.find('[name="payment_method"]').val('cash');
        $items.empty();
        itemIndex = 0;
        addItem();
        calculateSummary();
    }

    function openModal() {
        $modal.removeClass('hidden').addClass('flex');
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
    }

    function loadSale(id, callback) {
        $.ajax({
            url: saleUrl(id),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) { callback(response.data); },
            error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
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

    function showDetail(sale) {
        $('[data-sale-detail-number]').text(sale.sale_number || '-');
        $('[data-sale-detail-date]').text(sale.sale_date_label || '-');
        $('[data-sale-detail-branch]').text([sale.branch_code, sale.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-sale-detail-status]').text(sale.status_label || '-');
        $('[data-sale-detail-patient]').text([sale.patient_number, sale.patient_name].filter(Boolean).join(' - ') || 'Umum');
        $('[data-sale-detail-prescription]').text(sale.prescription_number || '-');
        $('[data-sale-detail-cashier]').text(sale.cashier_name || '-');
        $('[data-sale-detail-payment]').text(sale.payment_method_label || '-');
        $('[data-sale-detail-subtotal]').text(sale.subtotal_label || '-');
        $('[data-sale-detail-discount]').text(sale.discount_total_label || '-');
        $('[data-sale-detail-tax]').text(sale.tax_total_label || '-');
        $('[data-sale-detail-total]').text(sale.grand_total_label || '-');
        $('[data-sale-detail-change]').text(sale.change_amount_label || '-');
        $('[data-sale-detail-notes]').text(sale.notes || '-');

        const rows = (sale.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + (item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.batch_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.expired_at_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.quantity || '-') + ' ' + (item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.discount_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (item.line_total_label || '-') + '</td>' +
                '</tr>';
        });
        $('[data-sale-detail-items]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="8">Tidak ada item.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function confirmVoid(id) {
        window.Swal.fire({
            title: 'Void penjualan?',
            text: 'Stok dari transaksi ini akan dikembalikan.',
            input: 'textarea',
            inputPlaceholder: 'Catatan void',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Void',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }
            $.ajax({
                url: saleUrl(id),
                method: 'DELETE',
                data: { void_notes: result.value || '' },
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

        $('#sale-branch-filter, #sale-payment-filter, #sale-status-filter').on('change input', reloadWithDelay);
        $('[data-sale-create]').on('click', function () {
            resetForm();
            openModal();
        });
        $('[data-sale-close]').on('click', closeModal);
        $('[data-sale-detail-close]').on('click', function () { $detailModal.addClass('hidden').removeClass('flex'); });
        $('[data-sale-add-item]').on('click', function () { addItem(); });
        $items.on('click', '[data-sale-remove-item]', function () {
            if ($items.find('[data-sale-item-row]').length > 1) {
                $(this).closest('[data-sale-item-row]').remove();
                calculateSummary();
            }
        });
        $items.on('input change', 'input, select', calculateSummary);
        $items.on('change', 'select[name$="[medicine_id]"]', function () {
            const $option = $(this).find('option:selected');
            const $row = $(this).closest('[data-sale-item-row]');
            $row.find('input[name$="[unit_price]"]').val($option.data('price') || 0);
            $row.find('input[name$="[tax_percent]"]').val($option.data('tax') || 0);
            calculateSummary();
        });
        $('#sale-paid-amount').on('input', calculateSummary);
        $('#sale-prescription-id').on('change', function () {
            const $option = $(this).find('option:selected');
            if ($option.data('patient')) {
                $('#sale-patient-id').val($option.data('patient'));
            }
            if ($option.data('branch')) {
                $('#sale-branch-id').val($option.data('branch'));
            }
            loadPrescriptionDraft($(this).val());
        });
        $('#sale-cash-session-id').on('change', function () {
            const branch = $(this).find('option:selected').data('branch');
            if (branch) {
                $('#sale-branch-id').val(branch);
            }
        });
        $form.on('submit', submitForm);

        $('#sales-table').on('click', '[data-sale-detail]', function () {
            loadSale($(this).data('sale-detail'), showDetail);
        });
        $('#sales-table').on('click', '[data-sale-void]', function () {
            confirmVoid($(this).data('sale-void'));
        });
    });
});
