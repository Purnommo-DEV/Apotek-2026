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

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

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

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function formatCurrency(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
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
            Draft: 'bg-slate-50 text-slate-700 border-slate-200',
            'Waiting Approval': 'bg-blue-50 text-blue-700 border-blue-200',
            Submitted: 'bg-blue-50 text-blue-700 border-blue-200',
            Menunggu: 'bg-yellow-50 text-yellow-700 border-yellow-200',
            Disetujui: 'bg-green-50 text-green-700 border-green-200',
            'Waiting Pickup': 'bg-amber-50 text-amber-700 border-amber-200',
            Shipping: 'bg-sky-50 text-sky-700 border-sky-200',
            'Dikirim ke Supplier': 'bg-sky-50 text-sky-700 border-sky-200',
            'Received by Supplier': 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'Waiting Credit Note': 'bg-blue-50 text-blue-700 border-blue-200',
            Selesai: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            Ditolak: 'bg-red-50 text-red-700 border-red-200',
            Dibatalkan: 'bg-gray-50 text-gray-700 border-gray-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + escapeHtml(value) + '</span>';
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
        if (config.canUniversalExport && config.universalExportBaseUrl) {
            buttons.push('<a href="' + universalExportUrl('supplier-returns', row.id, 'excel') + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
            buttons.push('<a href="' + universalExportUrl('supplier-returns', row.id, 'pdf') + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');
        }
        if (row.can_submit) {
            buttons.push('<button type="button" data-return-submit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Submit</button>');
        }
        if (row.can_approve) {
            buttons.push('<button type="button" data-return-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Approve</button>');
        }
        if (row.can_reject) {
            buttons.push('<button type="button" data-return-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Reject</button>');
        }
        if (row.can_send) {
            buttons.push('<button type="button" data-return-send="' + row.id + '" class="rounded border border-sky-200 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50">Kirim</button>');
        }
        if (row.can_receive) {
            buttons.push('<button type="button" data-return-receive="' + row.id + '" class="rounded border border-indigo-200 px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Supplier Receive</button>');
        }
        if (row.can_credit_note) {
            buttons.push('<button type="button" data-return-credit-note="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Credit Note</button>');
        }
        if (row.can_complete) {
            buttons.push('<button type="button" data-return-complete="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Complete</button>');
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

    function updateSectionState(type) {
        const isSupplierReturn = type === 'purchase';
        const $supplierSection = $('[data-return-section="supplier"]');
        const $customerSection = $('[data-return-section="customer"]');

        $('[data-return-supplier-fields]')
            .prop('disabled', !isSupplierReturn)
            .attr('aria-disabled', !isSupplierReturn ? 'true' : 'false')
            .find('input, select, textarea')
            .prop('disabled', !isSupplierReturn);
        $('[data-return-customer-fields]')
            .prop('disabled', isSupplierReturn)
            .attr('aria-disabled', isSupplierReturn ? 'true' : 'false')
            .find('input, select, textarea')
            .prop('disabled', isSupplierReturn);
        $supplierSection.toggleClass('opacity-60 grayscale', !isSupplierReturn);
        $customerSection.toggleClass('opacity-60 grayscale', isSupplierReturn);

        $('[name="sale_id"]').prop('disabled', isSupplierReturn);
        $('[name="exchange_sale_id"]').prop('disabled', isSupplierReturn);
        $('[name="purchase_order_id"]').prop('disabled', !isSupplierReturn);
        $('[name="goods_receipt_id"]').prop('disabled', !isSupplierReturn);
        $('[data-return-section-state="supplier"]')
            .text(isSupplierReturn ? 'Aktif' : 'Nonaktif')
            .toggleClass('border-blue-200 text-blue-700', isSupplierReturn)
            .toggleClass('border-slate-200 text-slate-500', !isSupplierReturn);
        $('[data-return-section-state="customer"]')
            .text(isSupplierReturn ? 'Placeholder' : 'Aktif')
            .toggleClass('border-emerald-200 text-emerald-700', !isSupplierReturn)
            .toggleClass('border-slate-200 text-slate-500', isSupplierReturn);
        $('[data-return-type-helper]').text(isSupplierReturn
            ? 'Supplier Return aktif. Field Customer otomatis dinonaktifkan.'
            : 'Customer Return aktif sebagai placeholder domain berikutnya. Field Supplier otomatis dinonaktifkan.');
    }

    function updateReferenceSummary() {
        const $receipt = $('[name="goods_receipt_id"] option:selected');
        const $purchase = $('[name="purchase_order_id"] option:selected');
        const $sale = $('[name="sale_id"] option:selected');
        const supplierName = $receipt.val()
            ? ($receipt.data('supplier') || '-')
            : ($purchase.data('supplier') || '-');
        const invoice = $receipt.val() ? ($receipt.data('invoice') || '-') : '-';

        $('[data-return-supplier-name]').val(supplierName || '-');
        $('[data-return-supplier-invoice]').val(invoice || '-');
        $('[data-return-customer-name]').val($sale.data('customer') || '-');
    }

    function toggleType() {
        const type = $('[data-return-type]').val();
        updateSectionState(type);
        $('[data-sale-item-select]').prop('disabled', type !== 'sale');
        $('[data-purchase-item-select]').prop('disabled', type !== 'purchase');
        $('[name$="[reason_code]"]').prop('disabled', type !== 'purchase');
        filterReturnItemOptions();
        updateSupplierIndicator();
        updateReferenceSummary();
    }

    function selectedReferenceId() {
        return $('[data-return-type]').val() === 'sale'
            ? String($('[name="sale_id"]').val() || '')
            : String($('[name="purchase_order_id"]').val() || '');
    }

    function selectedGoodsReceiptId() {
        return String($('[name="goods_receipt_id"]').val() || '');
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

        $row.find('[data-info-invoice]').text($option.data('receipt') || $option.data('invoice') || '-');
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
        const goodsReceiptId = selectedGoodsReceiptId();

        $('[name="goods_receipt_id"] option').each(function () {
            const $option = $(this);
            const enabled = type === 'purchase' && (!referenceId || String($option.data('purchase') || '') === referenceId || !$option.val());

            $option.prop('disabled', !enabled).toggleClass('hidden', !enabled);
        });

        if ($('[name="goods_receipt_id"] option:selected').prop('disabled')) {
            $('[name="goods_receipt_id"]').val('');
        }

        $items.find('[data-return-item-row]').each(function () {
            const $row = $(this);

            $row.find('[data-sale-item-select], [data-purchase-item-select]').each(function () {
                const $select = $(this);
                const isActive = (type === 'sale' && $select.is('[data-sale-item-select]')) || (type === 'purchase' && $select.is('[data-purchase-item-select]'));

                $select.find('option').each(function () {
                    const $option = $(this);
                    const matchesReference = !referenceId || String($option.data('reference') || '') === referenceId || !$option.val();
                    const matchesReceipt = type !== 'purchase' || !goodsReceiptId || String($option.data('goods-receipt') || '') === goodsReceiptId || !$option.val();
                    const enabled = isActive && matchesReference && matchesReceipt;

                    $option.prop('disabled', !enabled).toggleClass('hidden', !enabled);
                });

                if ($select.find('option:selected').prop('disabled')) {
                    $select.val('');
                }
            });

            updateItemInfo($row);
        });

        updateSupplierIndicator();
    }

    function updateSupplierIndicator() {
        const type = $('[data-return-type]').val();
        const $indicator = $('[data-supplier-return-indicator]');

        if (type !== 'purchase') {
            $indicator
                .removeClass('border-amber-200 bg-amber-50 text-amber-900 border-emerald-200 bg-emerald-50 text-emerald-900')
                .addClass('border-blue-100 bg-white/80 text-blue-900')
                .text('Supplier return tidak aktif untuk tipe customer return.');
            return;
        }

        const $receipt = $('[name="goods_receipt_id"] option:selected');
        const $purchase = $('[name="purchase_order_id"] option:selected');
        const hasSource = Boolean($receipt.val() || $purchase.val());
        const supportsExpiredReturn = Number(($receipt.val() ? $receipt : $purchase).data('supplier-ed-return') || 0) === 1;

        if (!hasSource) {
            $indicator
                .removeClass('border-amber-200 bg-amber-50 text-amber-900 border-emerald-200 bg-emerald-50 text-emerald-900')
                .addClass('border-blue-100 bg-white/80 text-blue-900')
                .text('Pilih pembelian atau goods receipt untuk melihat policy retur supplier.');
            return;
        }

        $indicator
            .removeClass('border-blue-100 bg-white/80 text-blue-900')
            .toggleClass('border-amber-200 bg-amber-50 text-amber-900', !supportsExpiredReturn)
            .toggleClass('border-emerald-200 bg-emerald-50 text-emerald-900', supportsExpiredReturn)
            .text(supportsExpiredReturn
                ? 'Supplier mendukung retur expired date.'
                : 'Supplier belum ditandai mendukung retur expired date. Lanjutkan hanya untuk alasan retur yang sesuai kebijakan supplier.');

        updateReferenceSummary();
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
                loadDashboard();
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

    function processAction(id, action) {
        const labels = {
            submit: 'Submit retur?',
            send: 'Kirim retur ke supplier?',
            complete: 'Selesaikan retur?',
        };
        const needsNotes = action === 'complete';

        window.Swal.fire({
            title: labels[action] || 'Proses retur?',
            input: needsNotes ? 'textarea' : undefined,
            inputLabel: needsNotes ? 'Catatan penyelesaian' : undefined,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Proses',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#2563eb',
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/' + action, { approval_notes: result.value || '' });
            }
        });
    }

    function shipmentAction(id) {
        window.Swal.fire({
            title: 'Kirim retur ke supplier?',
            html:
                '<div class="space-y-3 text-left">' +
                '<select id="return-pickup-method" class="w-full rounded border border-gray-300 px-3 py-2 text-sm"><option value="self_delivery">Self Delivery</option><option value="pickup_sales">Pickup Sales</option><option value="courier">Courier</option></select>' +
                '<input id="return-courier-name" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Courier name / pickup PIC">' +
                '<input id="return-tracking-number" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Tracking number">' +
                '<input id="return-pickup-date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm">' +
                '<input id="return-shipping-date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm">' +
                '</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Kirim',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#0284c7',
            preConfirm: function () {
                return {
                    pickup_method: $('#return-pickup-method').val(),
                    courier_name: $('#return-courier-name').val(),
                    tracking_number: $('#return-tracking-number').val(),
                    pickup_date: $('#return-pickup-date').val(),
                    shipping_date: $('#return-shipping-date').val(),
                };
            },
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/send', result.value || {});
            }
        });
    }

    function receiveAction(id) {
        window.Swal.fire({
            title: 'Supplier menerima retur?',
            input: 'date',
            inputLabel: 'Delivered date',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Tandai diterima',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#4f46e5',
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/receive', { delivered_date: result.value || '' });
            }
        });
    }

    function creditNoteAction(id) {
        window.Swal.fire({
            title: 'Credit note reference',
            html:
                '<div class="space-y-3 text-left">' +
                '<input id="return-credit-note-number" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Credit note number">' +
                '<input id="return-credit-note-date" type="date" class="w-full rounded border border-gray-300 px-3 py-2 text-sm">' +
                '<input id="return-credit-note-reference" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Reference / external module id">' +
                '<input id="return-credit-note-amount" type="number" min="0" step="0.01" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Amount">' +
                '</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Simpan',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#2563eb',
            preConfirm: function () {
                return {
                    credit_note_number: $('#return-credit-note-number').val(),
                    credit_note_date: $('#return-credit-note-date').val(),
                    credit_note_reference: $('#return-credit-note-reference').val(),
                    credit_note_amount: $('#return-credit-note-amount').val(),
                };
            },
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/credit-note', result.value || {});
            }
        });
    }

    function renderDetail(data) {
        const rows = (data.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-2 py-2">' + escapeHtml(item.medicine_name || '-') + '<div class="text-[11px] text-gray-500">' + escapeHtml(item.goods_receipt_number || item.batch_number || '-') + '</div></td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.quantity_label || item.quantity || '0.00') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.reason_code_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.line_total_label || '-') + '</td>' +
            '</tr>';
        }).join('');
        const attachments = (data.attachments || []).map(function (attachment) {
            return '<li><a class="text-blue-700 hover:underline" href="' + escapeHtml(attachment.url || '#') + '" target="_blank">' + escapeHtml(attachment.original_name || attachment.path || 'Lampiran') + '</a></li>';
        }).join('');
        const warnings = (data.policy_warnings || []).map(function (warning) {
            return '<li>' + escapeHtml(warning.message || '-') + '</li>';
        }).join('');
        const timeline = (data.timeline || []).map(function (item) {
            return '<div class="rounded border border-gray-200 p-2"><div class="font-semibold text-gray-900">' + escapeHtml(item.label || '-') + '</div><div class="text-xs text-gray-500">' + escapeHtml(item.at || '-') + ' oleh ' + escapeHtml(item.user || '-') + '</div></div>';
        }).join('');

        return '<div class="space-y-3 text-left text-sm">' +
            '<div class="grid gap-2 md:grid-cols-2">' +
                '<div><span class="text-gray-500">Status</span><br><strong>' + escapeHtml(data.status_label || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Referensi</span><br><strong>' + escapeHtml(data.reference_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Goods Receipt</span><br><strong>' + escapeHtml(data.goods_receipt_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Pihak</span><br><strong>' + escapeHtml(data.party_name || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Return Note</span><br><strong>' + escapeHtml(data.return_note_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Supplier Invoice</span><br><strong>' + escapeHtml(data.supplier_invoice_number || '-') + '</strong></div>' +
            '</div>' +
            '<div class="rounded border border-gray-200">' +
                '<table class="w-full text-xs"><thead><tr class="border-b border-gray-100 text-gray-500"><th class="px-2 py-2 text-left">Produk</th><th class="px-2 py-2 text-left">Qty</th><th class="px-2 py-2 text-left">Alasan</th><th class="px-2 py-2 text-left">Total</th></tr></thead><tbody>' +
                    (rows || '<tr><td colspan="4" class="px-2 py-3 text-gray-500">Tidak ada item.</td></tr>') +
                '</tbody></table>' +
            '</div>' +
            '<div><span class="text-gray-500">Workflow</span><br>' +
                'Submitted: ' + escapeHtml(data.submitted_at || '-') + ' | Approved: ' + escapeHtml(data.approved_at || '-') + ' | Sent: ' + escapeHtml(data.sent_at || '-') + ' | Supplier Receive: ' + escapeHtml(data.supplier_received_at || '-') + ' | Credit Note: ' + escapeHtml(data.credit_note_created_at || '-') + ' | Completed: ' + escapeHtml(data.completed_at || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Shipment</span><br>' +
                escapeHtml(data.pickup_method_label || '-') + ' | Courier: ' + escapeHtml(data.courier_name || '-') + ' | Tracking: ' + escapeHtml(data.tracking_number || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Credit Settlement</span><br>' +
                'CN: ' + escapeHtml(data.credit_note_number || '-') + ' | Outstanding: ' + escapeHtml(data.outstanding_credit_amount_label || '-') + ' | Status: ' + escapeHtml(data.credit_settlement_status || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Timeline</span><div class="mt-1 grid gap-2 md:grid-cols-2">' + (timeline || '<div class="text-gray-500">-</div>') + '</div></div>' +
            '<div><span class="text-gray-500">Policy Warning</span><ul class="mt-1 list-disc pl-5 text-amber-700">' + (warnings || '<li>-</li>') + '</ul></div>' +
            '<div><span class="text-gray-500">Catatan</span><br>' + escapeHtml(data.notes || '-') + '</div>' +
            '<div><span class="text-gray-500">Catatan Dokumen</span><br>' + escapeHtml(data.document_notes || '-') + '</div>' +
            '<div><span class="text-gray-500">Lampiran</span><ul class="mt-1 list-disc pl-5">' + (attachments || '<li>-</li>') + '</ul></div>' +
        '</div>';
    }

    function loadDashboard() {
        if (!config.dashboardUrl) {
            return;
        }

        $.getJSON(config.dashboardUrl, { branch_id: $('#return-branch-filter').val() || '' }, function (response) {
            const data = response.data || {};
            const cards = data.cards || {};
            Object.keys(cards).forEach(function (key) {
                const value = key === 'monthly_return_value' ? formatCurrency(cards[key]) : cards[key];
                $('[data-return-card="' + key + '"]').text(value);
            });

            const ranking = (data.supplier_ranking || []).map(function (row) {
                return '<div class="flex items-center justify-between rounded border border-gray-100 px-3 py-2">' +
                    '<span class="font-medium text-gray-800">' + escapeHtml(row.name || '-') + '</span>' +
                    '<span class="text-xs text-gray-500">' + escapeHtml(row.total_returns || 0) + ' retur | ' + formatCurrency(row.total_value || 0) + '</span>' +
                '</div>';
            }).join('');
            $('[data-return-supplier-ranking]').html(ranking || '<p class="text-gray-500">Belum ada data.</p>');

            const reasons = (data.top_reasons || []).map(function (row) {
                return '<div class="flex items-center justify-between rounded border border-gray-100 px-3 py-2">' +
                    '<span class="font-medium text-gray-800">' + escapeHtml(row.reason_label || row.reason_code || '-') + '</span>' +
                    '<span class="text-xs text-gray-500">' + escapeHtml(row.total || 0) + ' item</span>' +
                '</div>';
            }).join('');
            $('[data-return-top-reasons]').html(reasons || '<p class="text-gray-500">Belum ada data.</p>');
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
            loadDashboard();
        }, 250);
    }

    $(function () {
        initTable();
        loadDashboard();
        $('#return-type-filter, #return-status-filter, #return-branch-filter').on('change input', reloadWithDelay);
        $('[data-return-create]').on('click', function () {
            resetForm();
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-return-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });
        $('[data-return-type]').on('change', toggleType);
        $('[name="sale_id"], [name="purchase_order_id"], [name="goods_receipt_id"]').on('change', filterReturnItemOptions);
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
            const formData = new FormData($form[0]);
            $.ajax({
                url: config.storeUrl,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    $modal.addClass('hidden').removeClass('flex');
                    table.ajax.reload(null, false);
                    loadDashboard();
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
        $('#returns-table').on('click', '[data-return-submit]', function () { processAction($(this).data('return-submit'), 'submit'); });
        $('#returns-table').on('click', '[data-return-approve]', function () { approveReject($(this).data('return-approve'), 'approve'); });
        $('#returns-table').on('click', '[data-return-reject]', function () { approveReject($(this).data('return-reject'), 'reject'); });
        $('#returns-table').on('click', '[data-return-send]', function () { shipmentAction($(this).data('return-send')); });
        $('#returns-table').on('click', '[data-return-receive]', function () { receiveAction($(this).data('return-receive')); });
        $('#returns-table').on('click', '[data-return-credit-note]', function () { creditNoteAction($(this).data('return-credit-note')); });
        $('#returns-table').on('click', '[data-return-complete]', function () { processAction($(this).data('return-complete'), 'complete'); });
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
                window.Swal.fire({ title: response.data.return_number, width: 760, html: renderDetail(response.data) });
            });
        });
    });
});
