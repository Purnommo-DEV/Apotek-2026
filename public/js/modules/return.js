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
    let sourceLoadSequence = 0;
    const sourceItemCache = new Map();

    function newCommandKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }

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

    function printUrl(template, id) {
        return String(template || '').replace('__ID__', encodeURIComponent(id));
    }

    function formatCurrency(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function settlementMeta(difference) {
        if (difference > 0) {
            return {
                type: 'Lebih Mahal',
                status: 'Pembayaran Tambahan Akan Dicatat',
                badge: 'border-amber-200 text-amber-700',
            };
        }

        if (difference < 0) {
            return {
                type: 'Lebih Murah',
                status: 'Selisih Refund Akan Dicatat',
                badge: 'border-sky-200 text-sky-700',
            };
        }

        return {
            type: 'Seimbang',
            status: 'Seimbang',
            badge: 'border-emerald-200 text-emerald-700',
        };
    }

    function dateOnly(value) {
        if (!value) {
            return null;
        }

        const parts = String(value).split('-').map(Number);
        if (parts.length !== 3 || parts.some(Number.isNaN)) {
            return null;
        }

        return new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
    }

    function diffDays(from, to) {
        if (!from || !to) {
            return null;
        }

        return Math.floor((to.getTime() - from.getTime()) / 86400000);
    }

    function customerChecklistComplete() {
        const policy = config.customerReturnPolicy || {};
        const required = policy.required_checklist || {};

        return ['invoice', 'receipt', 'packaging', 'seal', 'box', 'accessories'].every(function (key) {
            if (required[key] === false) {
                return true;
            }

            return $('[data-customer-checklist="' + key + '"]').is(':checked');
        });
    }

    function returnableQtyForSelectedSale(saleId) {
        if (!saleId) {
            return 0;
        }

        const seen = {};
        let total = 0;

        $('[data-sale-item-select] option').each(function () {
            const $option = $(this);
            const id = String($option.val() || '');

            if (!id || seen[id] || String($option.data('reference') || '') !== String(saleId)) {
                return;
            }

            seen[id] = true;
            total += Number($option.data('max') || 0);
        });

        return total;
    }

    function sourceItemsKey(type, referenceId, goodsReceiptId) {
        return [type, referenceId, goodsReceiptId || 'all'].join(':');
    }

    function sourceItemPlaceholder(type, loading) {
        if (loading) {
            return 'Memuat item yang dapat diretur...';
        }

        return type === 'sale'
            ? 'Pilih transaksi penjualan terlebih dahulu'
            : 'Pilih pembelian atau penerimaan barang terlebih dahulu';
    }

    function sourceItemOption(item, type) {
        const option = document.createElement('option');
        option.value = String(item.id || '');
        option.textContent = [
            type === 'sale' ? item.reference_number : item.goods_receipt_number,
            item.medicine_name,
            'Maks ' + (item.max_return_quantity_label || '0') + ' ' + (item.unit_symbol || ''),
        ].filter(Boolean).join(' - ');

        const data = {
            reference: item.reference_id,
            goodsReceipt: item.goods_receipt_id,
            receipt: item.goods_receipt_number,
            invoice: item.reference_number,
            date: item.reference_date_label || item.receipt_date_label,
            product: item.medicine_name,
            quantity: item.quantity_label,
            returned: item.returned_quantity_label,
            max: item.max_return_quantity,
            maxLabel: item.max_return_quantity_label,
            unit: item.unit_symbol,
            unitPrice: item.unit_price,
            price: item.unit_price_label,
            lineTotal: item.line_total,
            batch: item.batch_number || '-',
            expired: item.expired_at_label || '-',
        };
        Object.keys(data).forEach(function (key) {
            if (data[key] !== null && typeof data[key] !== 'undefined') {
                option.dataset[key] = String(data[key]);
            }
        });

        return option;
    }

    function populateSourceItemSelects(type, items, loading) {
        $items.find('[data-return-item-row]').each(function () {
            const $row = $(this);
            const $active = type === 'sale'
                ? $row.find('[data-sale-item-select]')
                : $row.find('[data-purchase-item-select]');
            const previousValue = String($active.val() || '');
            const select = $active.get(0);

            if (!select) {
                return;
            }

            select.replaceChildren(new Option(sourceItemPlaceholder(type, loading), ''));
            if (!loading) {
                (items || []).forEach(function (item) {
                    select.appendChild(sourceItemOption(item, type));
                });
            }
            $active.attr('aria-busy', loading ? 'true' : 'false');
            if (!loading && previousValue) {
                select.value = previousValue;
            }
        });
    }

    function loadReturnItemOptions() {
        const type = $('[data-return-type]').val();
        const referenceId = selectedReferenceId();
        const goodsReceiptId = selectedGoodsReceiptId();
        const deferred = $.Deferred();

        if (!referenceId || (type !== 'sale' && type !== 'purchase')) {
            sourceLoadSequence += 1;
            populateSourceItemSelects(type || 'sale', [], false);
            filterReturnItemOptions();
            return deferred.resolve([]).promise();
        }

        const key = sourceItemsKey(type, referenceId, goodsReceiptId);
        if (sourceItemCache.has(key)) {
            const cached = sourceItemCache.get(key);
            populateSourceItemSelects(type, cached, false);
            filterReturnItemOptions();
            return deferred.resolve(cached).promise();
        }

        const sequence = ++sourceLoadSequence;
        populateSourceItemSelects(type, [], true);

        return $.ajax({
            url: config.sourceItemsUrl,
            method: 'GET',
            data: {
                type: type,
                reference_id: referenceId,
                goods_receipt_id: goodsReceiptId || null,
            },
            headers: { Accept: 'application/json' },
        }).then(function (response) {
            const items = response?.data?.items || [];
            sourceItemCache.set(key, items);
            if (sequence === sourceLoadSequence && key === sourceItemsKey($('[data-return-type]').val(), selectedReferenceId(), selectedGoodsReceiptId())) {
                populateSourceItemSelects(type, items, false);
                filterReturnItemOptions();
            }
            return items;
        }, function (xhr) {
            if (sequence === sourceLoadSequence) {
                populateSourceItemSelects(type, [], false);
                filterReturnItemOptions();
                notifyError(xhr.responseJSON?.message || 'Item transaksi belum dapat dimuat. Periksa koneksi lalu coba lagi.');
            }
            return $.Deferred().reject(xhr).promise();
        });
    }

    function selectedReturnTotal() {
        if ($('[data-return-type]').val() !== 'sale') {
            return 0;
        }

        let total = 0;
        $items.find('[data-return-item-row]').each(function () {
            const $row = $(this);
            const $option = $row.find('[data-sale-item-select] option:selected');
            const quantity = Number($row.find('[name$="[quantity]"]').val() || 0);
            const unitPrice = Number($option.data('unit-price') || 0);

            if ($option.val() && quantity > 0 && unitPrice >= 0) {
                total += quantity * unitPrice;
            }
        });

        return Math.round(total * 100) / 100;
    }

    function filterExchangeSaleOptions() {
        const type = $('[data-return-type]').val();
        const $sourceSale = $('[name="sale_id"] option:selected');
        const sourceSaleId = String($sourceSale.val() || '');
        const sourceBranch = String($sourceSale.data('branch') || '');
        const sourcePatient = String($sourceSale.data('patient') || '');

        $('[name="exchange_sale_id"] option').each(function () {
            const $option = $(this);
            const exchangeId = String($option.val() || '');
            const exchangeBranch = String($option.data('branch') || '');
            const exchangePatient = String($option.data('patient') || '');
            const paid = Number($option.data('paid') || 0) === 1;
            const enabled = !exchangeId || (
                type === 'sale'
                && sourceSaleId
                && exchangeId !== sourceSaleId
                && paid
                && (!sourceBranch || exchangeBranch === sourceBranch)
                && (!sourcePatient || exchangePatient === sourcePatient)
            );

            $option.prop('disabled', !enabled).toggleClass('hidden', !enabled);
        });

        if ($('[name="exchange_sale_id"] option:selected').prop('disabled')) {
            $('[name="exchange_sale_id"]').val('');
        }
    }

    function updateExchangeSummary() {
        const type = $('[data-return-type]').val();
        const $badge = $('[data-exchange-summary-status]');

        filterExchangeSaleOptions();

        if (type !== 'sale') {
            $('[data-exchange-return-total]').text(formatCurrency(0));
            $('[data-exchange-total]').text(formatCurrency(0));
            $('[data-exchange-difference]').text(formatCurrency(0));
            $('[data-exchange-difference-type]').text('-');
            $('[data-exchange-settlement-status]').text('-');
            $('[data-exchange-sale-number]').text('-');
            $badge
                .removeClass('border-slate-200 text-slate-600 border-amber-200 text-amber-700 border-sky-200 text-sky-700 border-emerald-200 text-emerald-700')
                .addClass('border-slate-200 text-slate-600')
                .text('Tidak Aktif');
            return;
        }

        const returnTotal = selectedReturnTotal();
        const $exchange = $('[name="exchange_sale_id"] option:selected');
        const exchangeTotal = Number($exchange.data('grand-total') || 0);
        const hasExchange = Boolean($exchange.val());
        const difference = Math.round((exchangeTotal - returnTotal) * 100) / 100;
        const meta = settlementMeta(difference);

        $('[data-exchange-return-total]').text(formatCurrency(returnTotal));
        $('[data-exchange-total]').text(hasExchange ? ($exchange.data('grand-total-label') || formatCurrency(exchangeTotal)) : formatCurrency(0));
        $('[data-exchange-difference]').text(hasExchange ? formatCurrency(difference) : formatCurrency(0));
        $('[data-exchange-difference-type]').text(hasExchange ? meta.type : '-');
        $('[data-exchange-settlement-status]').text(hasExchange ? meta.status : '-');
        $('[data-exchange-sale-number]').text(hasExchange ? ($exchange.text() || '-') : '-');
        $badge
            .removeClass('border-slate-200 text-slate-600 border-amber-200 text-amber-700 border-sky-200 text-sky-700 border-emerald-200 text-emerald-700')
            .addClass(hasExchange ? meta.badge : 'border-slate-200 text-slate-600')
            .text(hasExchange ? meta.status : 'Belum Lengkap');
    }

    function updateCustomerEligibility() {
        const type = $('[data-return-type]').val();
        const $status = $('[data-eligibility-status]');
        const $sale = $('[name="sale_id"] option:selected');
        const saleId = String($sale.val() || '');
        const saleDate = dateOnly($sale.data('sale-date'));
        const returnDate = dateOnly($form.find('[name="return_date"]').val());
        const elapsedDays = diffDays(saleDate, returnDate);
        const policy = config.customerReturnPolicy || {};
        const windowDays = Math.max(Number(policy.window_days || 1), 1);
        const paid = Number($sale.data('paid') || 0) === 1;
        const hasInvoice = type === 'sale' && Boolean(saleId);
        const withinWindow = elapsedDays !== null && elapsedDays >= 0 && elapsedDays < windowDays;
        const sameDay = elapsedDays === 0;
        const checklistComplete = type === 'sale' ? customerChecklistComplete() : false;
        const eligible = hasInvoice && paid && withinWindow && checklistComplete;
        const returnableQty = returnableQtyForSelectedSale(saleId);

        $('[data-eligibility-invoice-status]').text(hasInvoice ? ($sale.data('status-label') || '-') : '-');
        $('[data-eligibility-paid-status]').text(hasInvoice ? (paid ? 'Lunas' : 'Belum Lunas / Dibatalkan') : '-');
        $('[data-eligibility-same-day-status]').text(hasInvoice && elapsedDays !== null
            ? (sameDay ? 'Hari yang sama' : (withinWindow ? 'Dalam window ' + windowDays + ' hari' : 'Melewati batas'))
            : '-');
        $('[data-eligibility-checklist-status]').text(type === 'sale' ? (checklistComplete ? 'Lengkap' : 'Belum lengkap') : '-');
        $('[data-eligibility-returnable-qty]').text(type === 'sale' ? returnableQty.toFixed(2) : '-');
        $('[data-eligibility-customer]').text(hasInvoice ? ($sale.data('customer') || '-') : '-');
        $('[data-eligibility-sale-date]').text(hasInvoice ? ($sale.data('sale-date-label') || '-') : '-');

        $status
            .removeClass('border-slate-200 text-slate-600 border-emerald-200 text-emerald-700 border-red-200 text-red-700')
            .addClass(eligible ? 'border-emerald-200 text-emerald-700' : (type === 'sale' ? 'border-red-200 text-red-700' : 'border-slate-200 text-slate-600'))
            .text(type !== 'sale' ? 'Tidak Aktif' : (eligible ? 'Memenuhi Syarat' : 'Belum Memenuhi Syarat'));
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
            Draf: 'bg-slate-50 text-slate-700 border-slate-200',
            Draft: 'bg-slate-50 text-slate-700 border-slate-200',
            'Menunggu Persetujuan': 'bg-blue-50 text-blue-700 border-blue-200',
            Diajukan: 'bg-blue-50 text-blue-700 border-blue-200',
            'Menunggu Persetujuan Apoteker': 'bg-violet-50 text-violet-700 border-violet-200',
            'Menunggu Persetujuan Pemilik': 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200',
            'Menunggu Penjemputan': 'bg-amber-50 text-amber-700 border-amber-200',
            'Sedang Dikirim': 'bg-sky-50 text-sky-700 border-sky-200',
            'Diterima Supplier': 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'Menunggu Nota Kredit': 'bg-blue-50 text-blue-700 border-blue-200',
            'Waiting Approval': 'bg-blue-50 text-blue-700 border-blue-200',
            Submitted: 'bg-blue-50 text-blue-700 border-blue-200',
            'Waiting Pharmacist Approval': 'bg-violet-50 text-violet-700 border-violet-200',
            'Waiting Owner Approval': 'bg-fuchsia-50 text-fuchsia-700 border-fuchsia-200',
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

    function governanceBadge(_value, _type, row) {
        const status = row.governance_status || 'valid';
        const label = row.governance_label || 'Siklus Valid';
        const count = Number(row.governance_warning_count || 0);
        const classes = {
            valid: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            warning: 'bg-amber-50 text-amber-700 border-amber-200',
            locked: 'bg-slate-50 text-slate-700 border-slate-200',
        }[status] || 'bg-slate-50 text-slate-700 border-slate-200';
        const suffix = count > 0 ? ' (' + count + ')' : '';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + escapeHtml(label + suffix) + '</span>';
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
                { data: 'governance_label', name: 'governance_label', orderable: false, searchable: false, render: governanceBadge },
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
        if (row.type === 'sale' && row.can_generate_customer_document && config.customerReturnNotePrintUrl) {
            buttons.push('<a href="' + printUrl(config.customerReturnNotePrintUrl, row.id) + '" target="_blank" rel="noopener" class="rounded border border-indigo-200 px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Nota Retur</a>');
        }
        if (row.type === 'sale' && row.can_generate_customer_document && row.exchange_sale_number && config.exchangeSettlementPrintUrl) {
            buttons.push('<a href="' + printUrl(config.exchangeSettlementPrintUrl, row.id) + '" target="_blank" rel="noopener" class="rounded border border-cyan-200 px-2 py-1 text-xs font-medium text-cyan-700 hover:bg-cyan-50">Penyelesaian</a>');
        }
        if (row.can_submit) {
            buttons.push('<button type="button" data-return-submit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Ajukan</button>');
        }
        if (row.can_approve) {
            buttons.push('<button type="button" data-return-approve="' + row.id + '" class="rounded border border-green-200 px-2 py-1 text-xs font-medium text-green-700 hover:bg-green-50">Setujui</button>');
        }
        if (row.can_reject) {
            buttons.push('<button type="button" data-return-reject="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Tolak</button>');
        }
        if (row.can_send) {
            buttons.push('<button type="button" data-return-send="' + row.id + '" class="rounded border border-sky-200 px-2 py-1 text-xs font-medium text-sky-700 hover:bg-sky-50">Kirim</button>');
        }
        if (row.can_receive) {
            buttons.push('<button type="button" data-return-receive="' + row.id + '" class="rounded border border-indigo-200 px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-50">Diterima Supplier</button>');
        }
        if (row.can_credit_note) {
            buttons.push('<button type="button" data-return-credit-note="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Nota Kredit</button>');
        }
        if (row.can_complete) {
            buttons.push('<button type="button" data-return-complete="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Selesaikan</button>');
        }
        if (row.can_start_inspection) {
            buttons.push('<button type="button" data-return-inspection-start="' + row.id + '" class="rounded border border-violet-200 px-2 py-1 text-xs font-medium text-violet-700 hover:bg-violet-50">Mulai Pemeriksaan</button>');
        }
        if (row.can_complete_inspection) {
            buttons.push('<button type="button" data-return-inspection-complete="' + row.id + '" class="rounded border border-teal-200 px-2 py-1 text-xs font-medium text-teal-700 hover:bg-teal-50">Selesaikan Pemeriksaan</button>');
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
            .text(isSupplierReturn ? 'Nonaktif' : 'Aktif')
            .toggleClass('border-emerald-200 text-emerald-700', !isSupplierReturn)
            .toggleClass('border-slate-200 text-slate-500', isSupplierReturn);
        $('[data-return-type-helper]').text(isSupplierReturn
            ? 'Retur supplier aktif. Bagian retur pelanggan otomatis dinonaktifkan.'
            : 'Retur pelanggan aktif. Syarat, batas hari, checklist, dan jumlah yang dapat diretur akan divalidasi.');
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
        $('[name$="[reason_code]"]').prop('disabled', false);
        $('[data-return-reason-label]').text(type === 'sale' ? 'Alasan Retur Pelanggan' : 'Alasan Retur Supplier');
        filterReturnItemOptions();
        loadReturnItemOptions();
        updateSupplierIndicator();
        updateReferenceSummary();
        updateCustomerEligibility();
        updateExchangeSummary();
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
        updateCustomerEligibility();
        updateExchangeSummary();
    }

    function updateSupplierIndicator() {
        const type = $('[data-return-type]').val();
        const $indicator = $('[data-supplier-return-indicator]');

        if (type !== 'purchase') {
            $indicator
                .removeClass('border-amber-200 bg-amber-50 text-amber-900 border-emerald-200 bg-emerald-50 text-emerald-900')
                .addClass('border-blue-100 bg-white/80 text-blue-900')
                .text('Retur supplier tidak aktif untuk tipe retur pelanggan.');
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
                .text('Pilih pembelian atau penerimaan barang untuk melihat kebijakan retur supplier.');
            return;
        }

        $indicator
            .removeClass('border-blue-100 bg-white/80 text-blue-900')
            .toggleClass('border-amber-200 bg-amber-50 text-amber-900', !supportsExpiredReturn)
            .toggleClass('border-emerald-200 bg-emerald-50 text-emerald-900', supportsExpiredReturn)
            .text(supportsExpiredReturn
                ? 'Supplier mendukung retur barang kedaluwarsa atau mendekati kedaluwarsa.'
                : 'Supplier belum ditandai mendukung retur barang kedaluwarsa. Lanjutkan hanya untuk alasan yang sesuai kebijakan supplier.');

        updateReferenceSummary();
        updateExchangeSummary();
    }

    function resetForm() {
        clearErrors();
        $form[0].reset();
        if (config.fixedType) {
            $('[data-return-type]').val(config.fixedType);
        }
        $('[data-return-idempotency-key]').val(newCommandKey());
        $form.find('[name="return_date"]').val(config.today);
        $items.empty();
        itemIndex = 0;
        addItem();
        toggleType();
    }

    function openSupplierReturnPrefill(prefill) {
        resetForm();
        $('[data-return-type]').val('purchase');
        toggleType();
        $('[name="purchase_order_id"]').val(prefill.purchase_order_id || '');
        filterReturnItemOptions();
        $('[name="goods_receipt_id"]').val(prefill.goods_receipt_id || '');
        filterReturnItemOptions();
        $('[name="notes"]').val(prefill.notes || '');
        $items.empty();
        itemIndex = 0;
        $modal.removeClass('hidden').addClass('flex');

        loadReturnItemOptions().done(function () {
            (prefill.items?.length ? prefill.items : [{}]).forEach(function (item) {
                addItem();
                const $row = $items.find('[data-return-item-row]').last();
                $row.find('[data-purchase-item-select]').val(item.goods_receipt_item_id || '').trigger('change');
                $row.find('[name$="[quantity]"]').val(item.quantity || '');
                $row.find('[name$="[reason_code]"]').val(prefill.reason_code || '');
                $row.find('[name$="[reason]"]').val(prefill.reason || '');
                $row.find('[name$="[notes]"]').val(item.medicine_name ? 'Kelebihan pengiriman ' + item.medicine_name : 'Kelebihan pengiriman');
                updateItemInfo($row);
            });

            updateSupplierIndicator();
            updateReferenceSummary();
        });
    }

    function supplierReturnPrefillFromQuery() {
        const params = new URLSearchParams(window.location.search);

        if (params.get('prefill') !== 'supplier_return') {
            return null;
        }

        let items = [];
        try {
            items = JSON.parse(params.get('items') || '[]');
        } catch (error) {
            items = [];
        }

        return {
            purchase_order_id: params.get('purchase_order_id') || '',
            goods_receipt_id: params.get('goods_receipt_id') || '',
            reason_code: params.get('reason_code') || '',
            reason: params.get('reason') || 'Over Delivery',
            notes: params.get('notes') || '',
            items: Array.isArray(items) ? items : [],
        };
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
        const isApprove = action === 'approve';
        window.Swal.fire({
            title: isApprove ? 'Setujui Retur?' : 'Tolak Retur?',
            html: '<div class="space-y-2 text-left text-sm"><p>' + (isApprove ? 'Retur akan dilanjutkan ke tahap operasional berikutnya sesuai jenis dan siklusnya.' : 'Retur akan dihentikan dan tidak dapat dilanjutkan ke proses operasional berikutnya.') + '</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status dan riwayat persetujuan diperbarui.</li><li>Stok dan penyelesaian hanya berubah pada tahap yang memang mencatatnya.</li><li>Keputusan serta catatan disimpan pada jejak audit.</li></ul></div>',
            input: 'textarea',
            inputLabel: 'Catatan keputusan',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: isApprove ? 'Setujui' : 'Tolak',
            cancelButtonText: 'Tutup',
            confirmButtonColor: action === 'approve' ? '#16a34a' : '#dc2626',
        }).then(function (result) {
            if (result.isConfirmed) {
                simplePost(config.baseUrl + '/' + id + '/' + action, { approval_notes: result.value || '' });
            }
        });
    }

    function processAction(id, action) {
        const actions = {
            submit: { title: 'Ajukan Retur?', description: 'Retur akan diajukan ke tahap persetujuan atau operasional berikutnya.', impacts: ['Status tahapan proses diperbarui.', 'Stok dan penyelesaian belum berubah pada tahap pengajuan.', 'Jejak Audit mencatat pengajuan.'], confirm: 'Ajukan' },
            send: { title: 'Kirim Retur ke Supplier?', description: 'Retur supplier akan masuk ke tahap pengiriman.', impacts: ['Status pengiriman diperbarui.', 'Referensi stok dan batch asal tetap dipertahankan.', 'Nota kredit belum dianggap diterima.'], confirm: 'Kirim' },
            complete: { title: 'Selesaikan Retur?', description: 'Retur akan diselesaikan sesuai hasil tahapan proses dan data yang sudah dicatat.', impacts: ['Status berubah menjadi Selesai.', 'Pencatatan persediaan atau penyelesaian hanya mengikuti keputusan layanan yang ada.', 'Jejak Audit mencatat penyelesaian.'], confirm: 'Selesaikan' },
        };
        const copy = actions[action] || { title: 'Proses Retur?', description: 'Aksi tahapan retur akan diproses.', impacts: ['Jejak Audit akan dicatat.'], confirm: 'Proses' };
        const needsNotes = action === 'complete';

        window.Swal.fire({
            title: copy.title,
            html: '<div class="space-y-2 text-left text-sm"><p>' + escapeHtml(copy.description) + '</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5">' + copy.impacts.map(function (impact) { return '<li>' + escapeHtml(impact) + '</li>'; }).join('') + '</ul></div>',
            input: needsNotes ? 'textarea' : undefined,
            inputLabel: needsNotes ? 'Catatan penyelesaian' : undefined,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: copy.confirm,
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
                '<p class="text-sm">Data pengiriman akan dicatat dan status retur supplier diperbarui. Nota kredit belum dianggap diterima pada tahap ini.</p>' +
                '<ul class="list-disc space-y-1 pl-5 text-sm"><li>Batch asal dan nilai retur tetap.</li><li>Nomor pelacakan disimpan untuk audit operasional.</li><li>Stok tidak dikembalikan oleh aksi pengiriman ini.</li></ul>' +
                '<select id="return-pickup-method" class="w-full rounded border border-gray-300 px-3 py-2 text-sm"><option value="self_delivery">Diantar Sendiri</option><option value="pickup_sales">Dijemput Sales</option><option value="courier">Kurir</option></select>' +
                '<input id="return-courier-name" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Nama kurir atau PIC penjemputan">' +
                '<input id="return-tracking-number" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" placeholder="Nomor pelacakan">' +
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
            html: '<div class="space-y-2 text-left text-sm"><p>Konfirmasi bahwa barang retur sudah diterima supplier.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status siklus retur diperbarui.</li><li>Retur siap menunggu nota kredit supplier.</li><li>Hutang dan pembayaran belum berubah sampai nota kredit dicatat.</li></ul></div>',
            input: 'date',
            inputLabel: 'Tanggal diterima supplier',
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
        if (!config.creditNoteIndexUrl) {
            notifyError('Workspace nota kredit tidak tersedia.');
            return;
        }

        window.location.href = config.creditNoteIndexUrl
            + '?return_order_id=' + encodeURIComponent(id)
            + '&open=register';
    }

    function inspectionWarehouseOptions(branchId, selected) {
        return (config.warehouses || []).filter(function (warehouse) {
            return !branchId || String(warehouse.branch_id || '') === String(branchId);
        }).map(function (warehouse) {
            const value = String(warehouse.id);
            return '<option value="' + escapeHtml(value) + '"' + (String(selected || '') === value ? ' selected' : '') + '>' +
                escapeHtml([warehouse.code, warehouse.name].filter(Boolean).join(' - ')) +
            '</option>';
        }).join('');
    }

    function submitInspectionForm(url, formData) {
        $.ajax({
            url: url,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response) {
                notifySuccess(response.message);
                table.ajax.reload(null, false);
                loadDashboard();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
    }

    function startInspectionAction(id) {
        window.Swal.fire({
            title: 'Mulai pemeriksaan?',
            html:
                '<div class="space-y-3 text-left">' +
                '<textarea id="return-inspection-notes" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" rows="4" placeholder="Catatan pemeriksaan wajib"></textarea>' +
                '<input id="return-inspection-attachments" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov,.webm" class="w-full rounded border border-gray-300 px-3 py-2 text-sm">' +
                '</div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Mulai',
            cancelButtonText: 'Tutup',
            confirmButtonColor: '#7c3aed',
            preConfirm: function () {
                const notes = $('#return-inspection-notes').val();
                if (!notes) {
                    window.Swal.showValidationMessage('Catatan pemeriksaan wajib diisi.');
                    return false;
                }
                return true;
            },
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const formData = new FormData();
            formData.append('inspection_notes', $('#return-inspection-notes').val() || '');
            Array.from($('#return-inspection-attachments')[0].files || []).forEach(function (file) {
                formData.append('inspection_attachments[]', file);
            });
            submitInspectionForm(config.baseUrl + '/' + id + '/inspection/start', formData);
        });
    }

    function completeInspectionAction(id) {
        $.getJSON(config.baseUrl + '/' + id, function (response) {
            const data = response.data || {};
            const rows = (data.items || []).map(function (item, index) {
                return '<tr class="border-b border-gray-100" data-inspection-row data-item-id="' + escapeHtml(item.id || '') + '">' +
                    '<td class="px-2 py-2 align-top">' +
                        '<div class="font-semibold text-gray-900">' + escapeHtml(item.medicine_name || '-') + '</div>' +
                        '<div class="text-[11px] text-gray-500">' + escapeHtml(item.batch_number || '-') + ' / ' + escapeHtml(item.expired_at_label || '-') + '</div>' +
                        '<div class="text-[11px] text-gray-500">Qty: ' + escapeHtml(item.quantity_label || item.quantity || '0') + '</div>' +
                    '</td>' +
                    '<td class="px-2 py-2 align-top">' +
                        '<select id="inspection-result-' + index + '" class="w-full rounded border border-gray-300 px-2 py-1 text-xs" data-inspection-result>' +
                            '<option value="LAYAK_JUAL">Layak Jual</option>' +
                            '<option value="KARANTINA">Karantina</option>' +
                            '<option value="MUSNAH">Musnah</option>' +
                        '</select>' +
                    '</td>' +
                    '<td class="px-2 py-2 align-top">' +
                        '<select id="inspection-warehouse-' + index + '" class="w-full rounded border border-gray-300 px-2 py-1 text-xs" data-inspection-warehouse>' +
                            '<option value="">Gudang karantina</option>' +
                            inspectionWarehouseOptions(data.branch_id, item.disposition_warehouse_id) +
                        '</select>' +
                    '</td>' +
                    '<td class="px-2 py-2 align-top">' +
                        '<textarea id="inspection-note-' + index + '" class="w-full rounded border border-gray-300 px-2 py-1 text-xs" rows="2" data-inspection-note placeholder="Catatan item"></textarea>' +
                    '</td>' +
                '</tr>';
            }).join('');

            window.Swal.fire({
                title: 'Selesaikan pemeriksaan',
                width: 980,
                html:
                    '<div class="space-y-3 text-left">' +
                    '<textarea id="return-inspection-complete-notes" class="w-full rounded border border-gray-300 px-3 py-2 text-sm" rows="3" placeholder="Catatan pemeriksaan wajib"></textarea>' +
                    '<div class="overflow-x-auto rounded border border-gray-200">' +
                    '<table class="w-full min-w-[780px] text-left text-xs"><thead><tr class="border-b border-gray-100 text-gray-500"><th class="px-2 py-2">Item</th><th class="px-2 py-2">Hasil</th><th class="px-2 py-2">Karantina</th><th class="px-2 py-2">Catatan</th></tr></thead><tbody>' +
                    (rows || '<tr><td colspan="4" class="px-2 py-3 text-gray-500">Tidak ada item.</td></tr>') +
                    '</tbody></table></div>' +
                    '<input id="return-inspection-complete-attachments" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.mp4,.mov,.webm" class="w-full rounded border border-gray-300 px-3 py-2 text-sm">' +
                    '</div>',
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Selesaikan',
                cancelButtonText: 'Tutup',
                confirmButtonColor: '#0f766e',
                preConfirm: function () {
                    if (!$('#return-inspection-complete-notes').val()) {
                        window.Swal.showValidationMessage('Catatan pemeriksaan wajib diisi.');
                        return false;
                    }

                    let valid = true;
                    $('[data-inspection-row]').each(function () {
                        const result = $(this).find('[data-inspection-result]').val();
                        const note = $(this).find('[data-inspection-note]').val();
                        const warehouse = $(this).find('[data-inspection-warehouse]').val();
                        if (!note || (result === 'KARANTINA' && !warehouse)) {
                            valid = false;
                        }
                    });

                    if (!valid) {
                        window.Swal.showValidationMessage('Setiap item wajib memiliki catatan. Warehouse wajib untuk KARANTINA.');
                        return false;
                    }

                    return true;
                },
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }

                const formData = new FormData();
                formData.append('inspection_notes', $('#return-inspection-complete-notes').val() || '');
                $('[data-inspection-row]').each(function (index) {
                    formData.append('items[' + index + '][id]', $(this).data('item-id'));
                    formData.append('items[' + index + '][inspection_result]', $(this).find('[data-inspection-result]').val() || '');
                    formData.append('items[' + index + '][inspection_note]', $(this).find('[data-inspection-note]').val() || '');
                    formData.append('items[' + index + '][disposition_warehouse_id]', $(this).find('[data-inspection-warehouse]').val() || '');
                });
                Array.from($('#return-inspection-complete-attachments')[0].files || []).forEach(function (file) {
                    formData.append('inspection_attachments[]', file);
                });
                submitInspectionForm(config.baseUrl + '/' + id + '/inspection/complete', formData);
            });
        });
    }

    function renderCustomerEligibility(data) {
        if (data.type !== 'sale') {
            return '';
        }

        const eligibility = data.customer_return_eligibility || {};
        const checklist = data.customer_return_checklist || {};
        const checklistRows = ['invoice', 'receipt', 'packaging', 'seal', 'box', 'accessories'].map(function (key) {
            const labels = {
                invoice: 'Faktur',
                receipt: 'Struk',
                packaging: 'Kemasan',
                seal: 'Segel',
                box: 'Kotak',
                accessories: 'Seluruh Komponen',
            };

            return '<div>' + escapeHtml(labels[key]) + ': <strong>' + (checklist[key] ? 'Lengkap' : 'Belum') + '</strong></div>';
        }).join('');

        return '<div class="rounded border border-emerald-200 bg-emerald-50 p-3">' +
            '<div class="mb-2 font-semibold text-emerald-950">Kelayakan Retur Pelanggan</div>' +
            '<div class="grid gap-2 text-xs md:grid-cols-3">' +
                '<div>Faktur: <strong>' + escapeHtml(eligibility.invoice_status || '-') + '</strong></div>' +
                '<div>Pembayaran: <strong>' + (eligibility.paid_status ? 'Lunas' : '-') + '</strong></div>' +
                '<div>Hari yang Sama: <strong>' + (eligibility.same_day_status ? 'Ya' : 'Sesuai kebijakan') + '</strong></div>' +
                '<div>Batas Waktu: <strong>' + escapeHtml(eligibility.window_days || '-') + ' hari</strong></div>' +
                '<div>Qty Dapat Diretur: <strong>' + escapeHtml(eligibility.returnable_quantity || '-') + '</strong></div>' +
                '<div>Diperiksa: <strong>' + escapeHtml(data.eligibility_checked_at || '-') + '</strong></div>' +
                checklistRows +
            '</div>' +
        '</div>';
    }

    function renderApprovalTimeline(data) {
        if (data.type !== 'sale') {
            return '';
        }

        const history = (data.approval_history || []).map(function (item) {
            const meta = item.meta || {};
            return '<div class="rounded border border-violet-100 bg-white p-2">' +
                '<div class="font-semibold text-violet-950">' + escapeHtml(item.event_label || item.event || '-') + '</div>' +
                '<div class="text-xs text-violet-700">' + escapeHtml(item.at || '-') + ' oleh ' + escapeHtml(item.user_name || '-') + '</div>' +
                '<div class="mt-1 text-[11px] text-gray-500">' + escapeHtml(meta.current_approver || meta.stage || meta.status || '-') + '</div>' +
            '</div>';
        }).join('');

        return '<div class="rounded border border-violet-200 bg-violet-50 p-3">' +
            '<div class="mb-2 flex items-center justify-between gap-2">' +
                '<div class="font-semibold text-violet-950">Timeline Persetujuan</div>' +
                '<span class="rounded border border-violet-200 bg-white px-2 py-1 text-xs font-semibold text-violet-700">' + escapeHtml(data.current_approval_status || '-') + '</span>' +
            '</div>' +
            '<div class="grid gap-2 text-xs md:grid-cols-4">' +
                '<div>Diajukan Oleh<br><strong>' + escapeHtml(data.submitted_by_name || '-') + '</strong></div>' +
                '<div>Waktu Pengajuan<br><strong>' + escapeHtml(data.submitted_at || '-') + '</strong></div>' +
                '<div>Pemberi Persetujuan Saat Ini<br><strong>' + escapeHtml(data.current_approver || '-') + '</strong></div>' +
                '<div>Progres<br><strong>' + escapeHtml(data.approval_progress || '-') + '</strong></div>' +
                '<div>Apoteker<br><strong>' + escapeHtml(data.pharmacist_approved_by_name || '-') + '</strong><br><span class="text-gray-500">' + escapeHtml(data.pharmacist_approved_at || '-') + '</span></div>' +
                '<div>Pemilik<br><strong>' + escapeHtml(data.owner_approved_by_name || '-') + '</strong><br><span class="text-gray-500">' + escapeHtml(data.owner_approved_at || '-') + '</span></div>' +
                '<div>Persetujuan Akhir<br><strong>' + escapeHtml(data.approved_by_name || '-') + '</strong><br><span class="text-gray-500">' + escapeHtml(data.approved_at || '-') + '</span></div>' +
                '<div>Hanya Baca<br><strong>' + (data.approval_locked ? 'Ya' : 'Belum') + '</strong></div>' +
            '</div>' +
            '<div class="mt-3 grid gap-2 md:grid-cols-2">' + (history || '<div class="text-gray-500">Belum ada riwayat persetujuan.</div>') + '</div>' +
        '</div>';
    }

    function renderInspectionCard(data) {
        if (data.type !== 'sale') {
            return '';
        }

        const summary = data.disposition_summary || {};
        const attachments = (data.inspection_attachments || []).map(function (attachment) {
            return '<li><a class="text-violet-700 hover:underline" href="' + escapeHtml(attachment.url || '#') + '" target="_blank">' + escapeHtml(attachment.original_name || attachment.path || 'Lampiran') + '</a></li>';
        }).join('');
        const rows = (data.items || []).map(function (item) {
            return '<tr class="border-b border-violet-100">' +
                '<td class="px-2 py-2">' + escapeHtml(item.medicine_name || '-') + '<div class="text-[11px] text-violet-700">' + escapeHtml(item.batch_number || '-') + ' / ' + escapeHtml(item.expired_at_label || '-') + '</div></td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.quantity_label || item.quantity || '0.00') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.inspection_result_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.disposition_label || '-') + '<div class="text-[11px] text-gray-500">' + escapeHtml(item.disposition_warehouse_name || '-') + '</div></td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.inspection_note || '-') + '</td>' +
            '</tr>';
        }).join('');

        return '<div class="rounded border border-violet-200 bg-violet-50 p-3">' +
            '<div class="mb-2 flex items-center justify-between gap-2">' +
                '<div class="font-semibold text-violet-950">Pemeriksaan</div>' +
                '<span class="rounded border border-violet-200 bg-white px-2 py-1 text-xs font-semibold text-violet-700">' + escapeHtml(data.inspection_status_label || '-') + '</span>' +
            '</div>' +
            '<div class="grid gap-2 text-xs md:grid-cols-4">' +
                '<div>Pemeriksa<br><strong>' + escapeHtml(data.inspected_by_name || '-') + '</strong></div>' +
                '<div>Dimulai<br><strong>' + escapeHtml(data.inspection_started_at || '-') + '</strong></div>' +
                '<div>Selesai<br><strong>' + escapeHtml(data.inspection_completed_at || '-') + '</strong></div>' +
                '<div>Pencatatan Persediaan<br><strong>' + escapeHtml(data.inventory_posted_at || '-') + '</strong></div>' +
                '<div>Layak Jual<br><strong>' + escapeHtml(summary.layak_jual || '0.00') + '</strong></div>' +
                '<div>Karantina<br><strong>' + escapeHtml(summary.karantina || '0.00') + '</strong></div>' +
                '<div>Musnah<br><strong>' + escapeHtml(summary.musnah || '0.00') + '</strong></div>' +
                '<div>Dokumen<br><strong>' + escapeHtml((data.inspection_snapshot || {}).document_registry_id || '-') + '</strong></div>' +
            '</div>' +
            '<div class="mt-2 text-xs text-violet-900">Catatan: <strong>' + escapeHtml(data.inspection_notes || '-') + '</strong></div>' +
            '<div class="mt-3 overflow-hidden rounded border border-violet-100 bg-white">' +
                '<table class="w-full text-xs"><thead><tr class="border-b border-violet-100 text-violet-800"><th class="px-2 py-2 text-left">Produk</th><th class="px-2 py-2 text-left">Qty</th><th class="px-2 py-2 text-left">Hasil</th><th class="px-2 py-2 text-left">Disposisi</th><th class="px-2 py-2 text-left">Catatan</th></tr></thead><tbody>' +
                    (rows || '<tr><td colspan="5" class="px-2 py-3 text-gray-500">Item pemeriksaan belum tersedia.</td></tr>') +
                '</tbody></table>' +
            '</div>' +
            '<div class="mt-2"><span class="text-xs font-semibold text-violet-900">Lampiran</span><ul class="mt-1 list-disc pl-5 text-xs">' + (attachments || '<li>-</li>') + '</ul></div>' +
        '</div>';
    }

    function renderExchangeSettlement(data) {
        if (data.type !== 'sale') {
            return '';
        }

        const exchangeItems = (data.exchange_items || []).map(function (item) {
            return '<tr class="border-b border-emerald-100">' +
                '<td class="px-2 py-2">' + escapeHtml(item.medicine_name || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.quantity || '0') + ' ' + escapeHtml(item.unit || 'Unit') + '</td>' +
                '<td class="px-2 py-2">' + formatCurrency(item.line_total || 0) + '</td>' +
            '</tr>';
        }).join('');

        return '<div class="rounded border border-emerald-200 bg-emerald-50 p-3">' +
            '<div class="mb-2 font-semibold text-emerald-950">Penyelesaian Penukaran</div>' +
            '<div class="grid gap-2 text-xs md:grid-cols-3">' +
                '<div>Total Retur: <strong>' + escapeHtml(data.return_amount_label || '-') + '</strong></div>' +
                '<div>Total Pengganti: <strong>' + escapeHtml(data.exchange_amount_label || '-') + '</strong></div>' +
                '<div>Selisih: <strong>' + escapeHtml(data.difference_amount_label || '-') + '</strong></div>' +
                '<div>Jenis Selisih: <strong>' + escapeHtml(data.difference_type_label || '-') + '</strong></div>' +
                '<div>Status Penyelesaian: <strong>' + escapeHtml(data.settlement_status_label || '-') + '</strong></div>' +
                '<div>Tanggal Perhitungan: <strong>' + escapeHtml(data.settlement_calculated_at || '-') + '</strong></div>' +
                '<div class="md:col-span-3">Penjualan Pengganti: <strong>' + escapeHtml(data.exchange_sale_number || '-') + '</strong></div>' +
            '</div>' +
            '<div class="mt-3 overflow-hidden rounded border border-emerald-100 bg-white">' +
                '<table class="w-full text-xs"><thead><tr class="border-b border-emerald-100 text-emerald-800"><th class="px-2 py-2 text-left">Barang Pengganti</th><th class="px-2 py-2 text-left">Qty</th><th class="px-2 py-2 text-left">Total</th></tr></thead><tbody>' +
                    (exchangeItems || '<tr><td colspan="3" class="px-2 py-3 text-gray-500">Tidak ada item exchange.</td></tr>') +
                '</tbody></table>' +
            '</div>' +
        '</div>';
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
        const governanceWarnings = (data.governance_warnings || []).map(function (warning) {
            return '<li>' + escapeHtml(warning.message || '-') + '</li>';
        }).join('');
        const governanceClass = {
            valid: 'border-emerald-200 bg-emerald-50 text-emerald-800',
            warning: 'border-amber-200 bg-amber-50 text-amber-800',
            locked: 'border-slate-200 bg-slate-50 text-slate-700',
        }[data.governance_status || 'valid'] || 'border-slate-200 bg-slate-50 text-slate-700';
        const timeline = (data.timeline || []).map(function (item) {
            const timelineClass = item.warning ? 'border-amber-200 bg-amber-50' : 'border-gray-200';
            return '<div class="rounded border ' + timelineClass + ' p-2"><div class="font-semibold text-gray-900">' + escapeHtml(item.label || '-') + '</div><div class="text-xs text-gray-500">' + escapeHtml(item.at || '-') + ' oleh ' + escapeHtml(item.user || '-') + '</div>' + (item.message ? '<div class="mt-1 text-xs text-amber-700">' + escapeHtml(item.message) + '</div>' : '') + '</div>';
        }).join('');

        return '<div class="space-y-3 text-left text-sm">' +
            renderCustomerEligibility(data) +
            renderApprovalTimeline(data) +
            renderInspectionCard(data) +
            renderExchangeSettlement(data) +
            (data.type === 'sale' && data.can_generate_customer_document && config.customerReturnNotePrintUrl ? '<div class="flex flex-wrap gap-2">' +
                '<a href="' + printUrl(config.customerReturnNotePrintUrl, data.id) + '" target="_blank" rel="noopener" class="rounded border border-indigo-200 px-3 py-2 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">Nota Retur Pelanggan</a>' +
                (data.exchange_sale_number && config.exchangeSettlementPrintUrl ? '<a href="' + printUrl(config.exchangeSettlementPrintUrl, data.id) + '" target="_blank" rel="noopener" class="rounded border border-cyan-200 px-3 py-2 text-xs font-semibold text-cyan-700 hover:bg-cyan-50">Nota Penyelesaian Penukaran</a>' : '') +
            '</div>' : '') +
            '<div class="grid gap-2 md:grid-cols-2">' +
                '<div><span class="text-gray-500">Status</span><br><strong>' + escapeHtml(data.status_label || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Tata Kelola</span><br><span class="mt-1 inline-flex rounded border px-2 py-1 text-xs font-semibold ' + governanceClass + '">' + escapeHtml(data.governance_label || '-') + '</span></div>' +
                '<div><span class="text-gray-500">Referensi</span><br><strong>' + escapeHtml(data.reference_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Penerimaan Barang</span><br><strong>' + escapeHtml(data.goods_receipt_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Pihak</span><br><strong>' + escapeHtml(data.party_name || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Nota Retur</span><br><strong>' + escapeHtml(data.return_note_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Nota Retur Pelanggan</span><br><strong>' + escapeHtml(data.customer_return_note_number || '-') + '</strong></div>' +
                '<div><span class="text-gray-500">Nota Penyelesaian Penukaran</span><br><strong>' + escapeHtml(data.exchange_settlement_note_number || '-') + '</strong></div>' +
                renderSupplierInvoiceReference(data) +
            '</div>' +
            '<div class="rounded border border-gray-200">' +
                '<table class="w-full text-xs"><thead><tr class="border-b border-gray-100 text-gray-500"><th class="px-2 py-2 text-left">Produk</th><th class="px-2 py-2 text-left">Qty</th><th class="px-2 py-2 text-left">Alasan</th><th class="px-2 py-2 text-left">Total</th></tr></thead><tbody>' +
                    (rows || '<tr><td colspan="4" class="px-2 py-3 text-gray-500">Tidak ada item.</td></tr>') +
                '</tbody></table>' +
            '</div>' +
            '<div><span class="text-gray-500">Alur Kerja</span><br>' +
                'Diajukan: ' + escapeHtml(data.submitted_at || '-') + ' | Disetujui: ' + escapeHtml(data.approved_at || '-') + ' | Dikirim: ' + escapeHtml(data.sent_at || '-') + ' | Diterima Supplier: ' + escapeHtml(data.supplier_received_at || '-') + ' | Nota Kredit: ' + escapeHtml(data.credit_note_created_at || '-') + ' | Selesai: ' + escapeHtml(data.completed_at || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Pengiriman</span><br>' +
                escapeHtml(data.pickup_method_label || '-') + ' | Kurir: ' + escapeHtml(data.courier_name || '-') + ' | Pelacakan: ' + escapeHtml(data.tracking_number || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Penyelesaian Kredit</span><br>' +
                'Nota Kredit: ' + escapeHtml(data.credit_note_number || '-') + ' | Sisa: ' + escapeHtml(data.outstanding_credit_amount_label || '-') + ' | Status: ' + escapeHtml(data.credit_settlement_status || '-') +
            '</div>' +
            '<div><span class="text-gray-500">Linimasa</span><div class="mt-1 grid gap-2 md:grid-cols-2">' + (timeline || '<div class="text-gray-500">-</div>') + '</div></div>' +
            '<div><span class="text-gray-500">Peringatan Tata Kelola</span><ul class="mt-1 list-disc pl-5 text-amber-700">' + (governanceWarnings || '<li>-</li>') + '</ul></div>' +
            '<div><span class="text-gray-500">Peringatan Kebijakan</span><ul class="mt-1 list-disc pl-5 text-amber-700">' + (warnings || '<li>-</li>') + '</ul></div>' +
            '<div><span class="text-gray-500">Catatan</span><br>' + escapeHtml(data.notes || '-') + '</div>' +
            '<div><span class="text-gray-500">Catatan Dokumen</span><br>' + escapeHtml(data.document_notes || '-') + '</div>' +
            '<div><span class="text-gray-500">Lampiran</span><ul class="mt-1 list-disc pl-5">' + (attachments || '<li>-</li>') + '</ul></div>' +
        '</div>';
    }

    function renderSupplierInvoiceReference(data) {
        const invoice = data.supplier_invoice_official;
        if (!invoice) {
            return '<div><span class="text-gray-500">Referensi Faktur</span><br><strong>' + escapeHtml(data.supplier_invoice_number || '-') + '</strong></div>';
        }

        return '<div class="md:col-span-2 rounded-lg border border-teal-200 bg-teal-50 p-3"><span class="text-xs text-teal-700">Referensi Faktur</span><div class="mt-1 flex flex-wrap items-center justify-between gap-2"><a href="' + escapeHtml(invoice.detail_url) + '" class="font-semibold text-teal-900 hover:underline">' + escapeHtml(invoice.invoice_number) + '</a><span class="text-xs font-semibold text-teal-800">' + escapeHtml(invoice.status_label) + '</span></div><p class="mt-2 text-xs text-teal-800">Sisa Tagihan: <strong>' + escapeHtml(invoice.outstanding_amount_label) + '</strong></p></div>';
    }

    function showReturnDetail(data) {
        const open = function () { window.Swal.fire({ title: data.return_number, width: 760, html: renderDetail(data) }); };
        if (!config.canViewSupplierInvoices || !config.supplierInvoiceLookupUrl || data.type !== 'purchase' || !data.supplier_invoice_number) {
            open();
            return;
        }

        $.getJSON(config.supplierInvoiceLookupUrl, { invoice_number: data.supplier_invoice_number })
            .done(function (response) { data.supplier_invoice_official = (response.data || [])[0] || null; })
            .always(open);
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
        const quickParams = new URLSearchParams(window.location.search);
        const workspaceType = config.fixedType || quickParams.get('type');
        if (workspaceType) {
            $('#return-type-filter').val(workspaceType);
        }
        initTable();
        loadDashboard();
        const queryPrefill = supplierReturnPrefillFromQuery();
        if (!queryPrefill && quickParams.get('search')) {
            table.search(quickParams.get('search')).draw();
        }
        $('#return-type-filter, #return-status-filter, #return-branch-filter').on('change input', reloadWithDelay);
        $('[data-return-create]').on('click', function () {
            resetForm();
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-return-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });
        $('[data-return-type]').on('change', toggleType);
        $('[name="sale_id"], [name="purchase_order_id"], [name="goods_receipt_id"]').on('change', function () {
            filterReturnItemOptions();
            loadReturnItemOptions();
        });
        $('[name="exchange_sale_id"]').on('change', filterReturnItemOptions);
        $('[name="return_date"]').on('change input', updateCustomerEligibility);
        $form.on('change', '[data-customer-checklist]', updateCustomerEligibility);
        $('[data-return-add-item]').on('click', addItem);
        $items.on('click', '[data-return-remove-item]', function () {
            if ($items.find('[data-return-item-row]').length > 1) {
                $(this).closest('[data-return-item-row]').remove();
                updateCustomerEligibility();
                updateExchangeSummary();
            }
        });
        $items.on('change', '[data-sale-item-select], [data-purchase-item-select]', function () {
            updateItemInfo($(this).closest('[data-return-item-row]'));
            updateCustomerEligibility();
            updateExchangeSummary();
        });
        $items.on('change input', '[name$="[quantity]"]', function () {
            updateCustomerEligibility();
            updateExchangeSummary();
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
                    sourceItemCache.clear();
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
        $('#returns-table').on('click', '[data-return-inspection-start]', function () { startInspectionAction($(this).data('return-inspection-start')); });
        $('#returns-table').on('click', '[data-return-inspection-complete]', function () { completeInspectionAction($(this).data('return-inspection-complete')); });
        $('#returns-table').on('click', '[data-return-delete]', function () {
            const id = $(this).data('return-delete');
            window.Swal.fire({ title: 'Batalkan Retur?', html: '<div class="space-y-2 text-left text-sm"><p>Draf retur akan dibatalkan dan tidak dapat dilanjutkan ke persetujuan, pengiriman, pemeriksaan, atau penyelesaian.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status berubah menjadi Dibatalkan.</li><li>Stok dan keuangan tidak berubah.</li><li>Jejak Audit mencatat pembatalan.</li></ul></div>', icon: 'warning', showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Tutup', confirmButtonColor: '#dc2626' }).then(function (result) {
                if (result.isConfirmed) {
                    $.ajax({ url: config.baseUrl + '/' + id, method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken }, success: function (response) { notifySuccess(response.message); table.ajax.reload(null, false); }, error: function (xhr) { notifyError((xhr.responseJSON || {}).message); } });
                }
            });
        });
        $('#returns-table').on('click', '[data-return-detail]', function () {
            $.getJSON(config.baseUrl + '/' + $(this).data('return-detail'), function (response) {
                showReturnDetail(response.data);
            });
        });

        if (queryPrefill) {
            openSupplierReturnPrefill(queryPrefill);
            window.history.replaceState({}, document.title, window.location.pathname);
        }
    });
});
