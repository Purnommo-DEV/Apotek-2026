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
    const products = config.products || [];
    const productById = new Map(products.map(function (product) { return [String(product.id), product]; }));
    const HOLD_KEY = 'apotek.pos.held-sale';

    const $form = $('[data-sale-form]');
    const $items = $('[data-sale-items]');
    const $payments = $('[data-sale-payments]');
    const $detailModal = $('[data-sale-detail-modal]');
    const itemTemplate = $('[data-sale-item-template]').html() || '';
    const paymentTemplate = $('[data-sale-payment-template]').html() || '';

    let table = null;
    let filterTimer = null;
    let itemIndex = 0;
    let paymentIndex = 0;
    let activeQuick = '';
    let lastSaleId = null;
    let salePreviewTimer = null;
    let salePreviewRequest = null;
    let latestSalePreview = null;

    function newCommandKey() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            return window.crypto.randomUUID();
        }

        return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2);
    }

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

    function notifyWarning(message) {
        if (message && window.toastr) {
            window.toastr.warning(message);
        }
    }

    function saleUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function money(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function taxModeLabel(mode) {
        return {
            include: 'Include Tax',
            exclude: 'Exclude Tax',
            none: 'Non Tax',
        }[mode] || 'Non Tax';
    }

    function number(value, digits) {
        return window.App?.formatNumber ? window.App.formatNumber(value, digits) : String(value || 0);
    }

    function escapeHtml(value) {
        return window.App?.escapeHtml
            ? window.App.escapeHtml(value)
            : String(value ?? '')
                .replaceAll('&', '&amp;')
                .replaceAll('<', '&lt;')
                .replaceAll('>', '&gt;')
                .replaceAll('"', '&quot;')
                .replaceAll("'", '&#039;');
    }

    function numericValue($input) {
        return window.App?.numeric ? window.App.numeric.number($input) : Number($input.val() || 0);
    }

    function selectedCustomerTypeId() {
        return String($('#sale-customer-type-id').val() || '');
    }

    function stockMinusCanContinue() {
        return ['approval', 'allow'].includes(String(config.stockMinusPolicy || 'deny'));
    }

    function productRequiresPrescription(product) {
        if (String(product?.product_type || 'medicine') !== 'medicine') {
            return false;
        }

        const classification = String(product?.classification || '').toLowerCase().replaceAll('-', '_').replaceAll(' ', '_');

        return Boolean(product?.requires_prescription || product?.group_requires_prescription)
            || ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'].includes(classification);
    }

    function priceForProduct(product) {
        const customerTypeId = selectedCustomerTypeId();

        if (customerTypeId && product.customer_prices && product.customer_prices[customerTypeId] !== undefined) {
            return Number(product.customer_prices[customerTypeId] || 0);
        }

        return Number(product.price || 0);
    }

    function customerPriceRule(product) {
        const customerTypeId = selectedCustomerTypeId();

        if (!customerTypeId || !product.customer_price_rules) {
            return null;
        }

        return product.customer_price_rules[customerTypeId] || null;
    }

    function setNumericValue($input, value) {
        if (window.App?.numeric) {
            window.App.numeric.set($input, value);
            return;
        }

        $input.val(value ?? '');
    }

    function setLoading(isLoading) {
        const $buttons = $form.find('[type="submit"]');

        if (isLoading) {
            $buttons.each(function () {
                const $button = $(this);
                $button.data('original-text', $button.text().trim());
                $button.text($button.data('loading-text') || 'Menyimpan...');
                $button.prop('disabled', true);
            });
            return;
        }

        $buttons.each(function () {
            const $button = $(this);
            $button.text($button.data('original-text') || $button.text());
            $button.prop('disabled', false);
        });
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function inputNameFromError(field) {
        return field.replace(/\.(\d+)\./g, '[$1][').replace(/\./g, '][') + (field.match(/\.(\d+)\./) ? ']' : '');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $targetForm.find('[data-error-for="' + field + '"]');
            const $input = $targetForm.find('[name="' + inputNameFromError(field) + '"]').first();
            const $fallback = $targetForm.find('[data-error-for="' + field.split('.')[0] + '"]');

            ($error.length ? $error : $fallback).text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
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
            '<button type="button" data-sale-print-engine="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Cetak</button>',
        ];

        if (row.can_void) {
            buttons.push('<button type="button" data-sale-void="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Void</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function initTable() {
        if (!$('#sales-table').length || !$.fn.DataTable) {
            return;
        }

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
            language: {
                emptyTable: 'Belum ada data penjualan.',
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

    function focusBarcode() {
        window.setTimeout(function () {
            $('[data-sale-barcode-scan]').trigger('focus').trigger('select');
        }, 80);
    }

    function focusSearch() {
        $('[data-pos-product-search]').trigger('focus').trigger('select');
    }

    function productCanBeAdded(product) {
        if (!product) {
            notifyError('Produk tidak ditemukan.');
            return false;
        }

        if (product.warnings?.missing_price || Number(product.price || 0) <= 0) {
            notifyError('Harga jual produk belum diatur.');
            return false;
        }

        if (product.warnings?.expired_only) {
            if (!stockMinusCanContinue()) {
                notifyError('Stok aktif habis. Batch yang tersisa sudah expired. Policy ' + String(config.stockMinusPolicy || 'deny') + ' menolak transaksi.');
                return false;
            }

            notifyWarning('Stok aktif habis. Batch tersisa expired. Transaksi akan mengikuti Stock Minus Policy: ' + String(config.stockMinusPolicy || 'deny') + '.');
        }

        if (!product.warnings?.expired_only && (product.warnings?.out_of_stock || Number(product.stock_total || 0) <= 0)) {
            if (!stockMinusCanContinue()) {
                notifyError('Stok aktif produk habis. Tersedia 0, diminta 1. Policy ' + String(config.stockMinusPolicy || 'deny') + ' menolak transaksi.');
                return false;
            }

            notifyWarning('Stok aktif produk habis. Tersedia 0, diminta 1. Transaksi akan mengikuti Stock Minus Policy: ' + String(config.stockMinusPolicy || 'deny') + '.');
        }

        if (productRequiresPrescription(product) && !$('#sale-prescription-id').val()) {
            notifyWarning('Produk ini wajib resep. Sistem akan mengikuti Prescription Policy: ' + String(config.prescriptionPolicy || 'approval') + '.');
        }

        return true;
    }

    function productMeta(product) {
        return [
            product.code || product.barcode || 'Tanpa kode',
            product.batch_number ? 'Batch ' + product.batch_number : 'Batch -',
            product.expired_at_label ? 'Exp ' + product.expired_at_label : 'Expired -',
            product.stock_label ? 'Stok ' + product.stock_label + ' ' + (product.unit_symbol || '') : null,
        ].filter(Boolean).join(' · ');
    }

    function initNumeric($root) {
        if (window.App?.numeric) {
            window.App.numeric.init($root[0] || $root);
        }
    }

    function updateTransactionContext() {
        const hasPrescription = Boolean($('#sale-prescription-id').val());
        const restrictedCount = $items.find('[data-sale-item-row]').toArray().filter(function (row) {
            const product = productById.get(String($(row).data('product-id')));

            return productRequiresPrescription(product);
        }).length;

        $('#sale-transaction-type').val(hasPrescription ? 'prescription' : 'non_prescription');

        const $status = $('[data-prescription-policy-status]');
        if (!$status.length) {
            return;
        }

        $status.removeClass('border-sky-100 bg-sky-50 text-sky-700 border-emerald-100 bg-emerald-50 text-emerald-700 border-amber-100 bg-amber-50 text-amber-700');
        if (hasPrescription) {
            $status.addClass('border-emerald-100 bg-emerald-50 text-emerald-700')
                .text('Transaksi resep. Item resep akan ditautkan ke resep terverifikasi yang dipilih.');
            return;
        }

        if (restrictedCount > 0) {
            $status.addClass('border-amber-100 bg-amber-50 text-amber-700')
                .text(restrictedCount + ' produk wajib resep ada di keranjang. Sistem akan mengikuti Prescription Policy: ' + String(config.prescriptionPolicy || 'approval') + '.');
            return;
        }

        $status.addClass('border-sky-100 bg-sky-50 text-sky-700')
            .text('Transaksi non-resep. Sistem akan memeriksa produk wajib resep secara otomatis.');
    }

    function configureQuantityInput($row, product) {
        const allowFraction = product?.allow_fraction_sale !== false;
        const $quantity = $row.find('input[name$="[quantity]"]');

        $row.attr('data-allow-fraction', allowFraction ? '1' : '0');
        $quantity
            .attr('min', allowFraction ? '0.01' : '1')
            .attr('step', allowFraction ? '0.01' : '1')
            .attr('inputmode', allowFraction ? 'decimal' : 'numeric');
        $row.find('[data-cart-qty-help]').text(allowFraction
            ? 'Produk mendukung qty pecahan sesuai unit penjualan.'
            : 'Produk tidak mendukung qty pecahan. Gunakan bilangan bulat.');
    }

    function normalizeQuantity($row) {
        const $quantity = $row.find('input[name$="[quantity]"]');
        const allowFraction = String($row.attr('data-allow-fraction')) !== '0';
        let value = numericValue($quantity);

        if (!allowFraction) {
            value = Math.max(Math.round(value || 1), 1);
        } else {
            value = Math.max(Number((value || 0.01).toFixed(2)), 0.01);
        }

        setNumericValue($quantity, value);

        return value;
    }

    function configureDiscountInput($row) {
        const enabled = config.salesDiscountEnabled !== false;
        const $input = $row.find('[data-sale-discount-input]');

        $input.prop('disabled', !enabled);
        if (!enabled) {
            setNumericValue($input, 0);
            $row.find('[data-sale-discount-help]').text('Diskon manual dimatikan dari System Setting.');
            return;
        }

        const pricingStatus = config.pricingPolicyStatus || {};
        if (pricingStatus.enabled && pricingStatus.approval_thresholds_configured === false) {
            $row.find('[data-sale-discount-help]').text(
                'Ambang approval belum diatur; konfirmasi ke supervisor sebelum memberi diskon besar.'
            );
            return;
        }

        $row.find('[data-sale-discount-help]').text('Diskon manual aktif sesuai kebijakan penjualan.');
    }

    function updateCustomerDiscountInfo($row, product) {
        const rule = customerPriceRule(product);
        const $panel = $row.find('[data-cart-customer-discount]');

        if (!rule || Number(rule.discount_amount || 0) <= 0) {
            $panel.addClass('hidden');
            return;
        }

        $row.find('[data-cart-price-before]').text(money(rule.base_price));
        $row.find('[data-cart-discount-percent]').text(number(rule.discount_percent || 0, 2) + '%');
        $row.find('[data-cart-discount-amount]').text(money(rule.discount_amount));
        $row.find('[data-cart-price-after]').text(money(rule.final_price));
        $row.find('[data-cart-discount-source]').text(rule.source || 'Diskon customer type');
        $panel.removeClass('hidden');
    }

    function updateCartStockStatus($row) {
        const product = productById.get(String($row.data('product-id'))) || {};
        const requested = numericValue($row.find('input[name$="[quantity]"]'));
        const available = Number(product.stock_total || 0);
        const shortage = Math.max(Number((requested - available).toFixed(2)), 0);
        const policy = String(config.stockMinusPolicy || 'deny');
        const $info = $row.find('[data-cart-stock-info]');
        const $message = $row.find('[data-cart-stock-policy]');

        $row.find('[data-cart-stock-available]').text(number(available, 2));
        $row.find('[data-cart-stock-unit]').text(product.unit_symbol || '-');
        $row.find('[data-cart-stock-batch]').text(product.batch_number || '-');
        $row.find('[data-cart-stock-expired]').text(product.expired_at_label || '-');
        $info.removeClass('border-emerald-100 bg-emerald-50 text-emerald-800 border-amber-100 bg-amber-50 text-amber-800 border-rose-100 bg-rose-50 text-rose-800 border-sky-100 bg-sky-50 text-sky-800');

        if (shortage <= 0) {
            $info.addClass('border-emerald-100 bg-emerald-50 text-emerald-800');
            $message.text('Stok mencukupi. Tersedia ' + number(available, 2) + ', diminta ' + number(requested, 2) + '.');
            return;
        }

        if (policy === 'approval') {
            $info.addClass('border-amber-100 bg-amber-50 text-amber-800');
            $message.text('Stok kurang ' + number(shortage, 2) + '. Policy Approval akan membuat transaksi menunggu approval stok minus.');
            return;
        }

        if (policy === 'allow') {
            $info.addClass('border-sky-100 bg-sky-50 text-sky-800');
            $message.text('Stok kurang ' + number(shortage, 2) + '. Policy Allow akan memakai stok minus sesuai audit stok.');
            return;
        }

        $info.addClass('border-rose-100 bg-rose-50 text-rose-800');
        $message.text('Stok tidak mencukupi. Tersedia ' + number(available, 2) + ', diminta ' + number(requested, 2) + '. Policy Deny menolak transaksi.');
    }

    function renderCartRow($row, product) {
        $row.find('[data-cart-product-name]').text(product.name || '-');
        $row.find('[data-cart-product-meta]').text(productMeta(product));
        $row.find('[name$="[medicine_id]"]').val(product.id);
        $row.find('[name$="[unit_id]"]').val(product.unit_id || '');
        setNumericValue($row.find('[name$="[unit_price]"]'), priceForProduct(product));
        $row.attr('data-tax-percent', product.tax_percent || 0);
        $row.attr('data-tax-mode', product.tax_mode || 'none');
        configureQuantityInput($row, product);
        configureDiscountInput($row);
        updateCustomerDiscountInfo($row, product);
        updateCartStockStatus($row);
    }

    function addItem(product, item) {
        if (!product) {
            return;
        }

        const html = itemTemplate
            .replaceAll('__INDEX__', String(itemIndex))
            .replaceAll('__PRODUCT_ID__', String(product.id));
        const $row = $(html);

        renderCartRow($row, product);
        setNumericValue($row.find('[name$="[quantity]"]'), item?.quantity || 1);
        setNumericValue($row.find('[name$="[unit_price]"]'), item?.unit_price ?? priceForProduct(product));
        setNumericValue($row.find('[name$="[discount_percent]"]'), item?.discount_percent ?? 0);
        $row.attr('data-tax-percent', item?.tax_percent ?? product.tax_percent ?? 0);
        $row.attr('data-tax-mode', item?.tax_mode ?? product.tax_mode ?? 'none');
        $row.find('[name$="[unit_id]"]').val(item?.unit_id || product.unit_id || '');
        $row.find('[name$="[prescription_item_id]"]').val(item?.prescription_item_id || '');
        $row.find('[name$="[notes]"]').val(item?.notes || '');
        normalizeQuantity($row);

        $items.append($row);
        initNumeric($row);
        itemIndex += 1;
        calculateSummary();
        updateTransactionContext();
    }

    function incrementCartRow($row, amount) {
        const $quantity = $row.find('input[name$="[quantity]"]');
        const allowFraction = String($row.attr('data-allow-fraction')) !== '0';
        const min = allowFraction ? 0.01 : 1;
        let next = Math.max(Number((numericValue($quantity) + amount).toFixed(2)), min);

        if (!allowFraction) {
            next = Math.max(Math.round(next), 1);
        }

        setNumericValue($quantity, next);
        calculateSummary();
    }

    function addProduct(product, options) {
        if (!productCanBeAdded(product)) {
            return;
        }

        const $existing = $items.find('[data-sale-item-row][data-product-id="' + product.id + '"]').first();
        if ($existing.length) {
            incrementCartRow($existing, Number(options?.quantity || 1));
            notifySuccess(product.name + ' ditambahkan.');
            return;
        }

        addItem(product, options || {});
        notifySuccess(product.name + ' masuk keranjang.');
    }

    function addPayment(payment) {
        const html = paymentTemplate.replaceAll('__PAYMENT_INDEX__', String(paymentIndex));
        const $row = $(html);

        $row.find('[name$="[payment_method]"]').val(payment?.payment_method || 'cash');
        setNumericValue($row.find('[name$="[amount]"]'), payment?.amount || 0);
        $row.find('[name$="[reference_number]"]').val(payment?.reference_number || '');

        $payments.append($row);
        initNumeric($row);
        paymentIndex += 1;
        calculateSummary();
    }

    function isMixedPayment() {
        return $('#sale-payment-method').val() === 'mixed';
    }

    function splitPaymentTotal() {
        let total = 0;

        $payments.find('[data-sale-payment-row]').each(function () {
            total += numericValue($(this).find('input[name$="[amount]"]'));
        });

        return total;
    }

    function syncMixedPaidAmount() {
        if (isMixedPayment()) {
            setNumericValue($('#sale-paid-amount'), splitPaymentTotal());
        }
    }

    function setPaymentMethod(method) {
        $('#sale-payment-method').val(method || 'cash');
        $('[data-payment-method]').removeClass('border-emerald-500 bg-emerald-600 text-white shadow-md').addClass('border-slate-200 text-slate-600');
        $('[data-payment-method="' + $('#sale-payment-method').val() + '"]').addClass('border-emerald-500 bg-emerald-600 text-white shadow-md').removeClass('border-slate-200 text-slate-600');

        const mixed = isMixedPayment();
        $('[data-sale-split-payments]').toggleClass('hidden', !mixed);
        $('#sale-paid-amount').prop('readonly', mixed);
        $('[data-sale-credit-fields]').toggleClass('hidden', $('#sale-payment-method').val() !== 'credit').toggleClass('grid', $('#sale-payment-method').val() === 'credit');

        if (mixed && !$payments.find('[data-sale-payment-row]').length) {
            addPayment({ payment_method: 'cash', amount: 0 });
            addPayment({ payment_method: 'qris', amount: 0 });
        }

        syncMixedPaidAmount();
        calculateSummary();
    }

    function cachedLine($row) {
        return $row.data('sale-preview-line') || {
            quantity: numericValue($row.find('input[name$="[quantity]"]')),
            line_total: 0,
            line_total_label: money(0),
            tax_mode: 'none',
            tax_percent: 0,
            tax_info: 'Tidak Dikenakan Pajak',
        };
    }

    function cartCustomerTypeDiscountTotal() {
        let total = 0;

        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            const product = productById.get(String($row.data('product-id'))) || {};
            const regularPrice = Number(product.price || 0);
            const unitPrice = numericValue($row.find('input[name$="[unit_price]"]'));
            const quantity = numericValue($row.find('input[name$="[quantity]"]'));

            if (regularPrice > unitPrice) {
                total += (regularPrice - unitPrice) * quantity;
            }
        });

        return Number(total.toFixed(2));
    }

    function selectedCustomerTypeName() {
        const value = $('#sale-customer-type-id').val();
        if (!value) {
            return '';
        }

        return $('#sale-customer-type-id option:selected').text().trim();
    }

    function saleDiscountBreakdown(data) {
        const rows = [];
        const manual = Number(data?.line_discount_total || 0);
        const customerType = cartCustomerTypeDiscountTotal();
        const promo = Number(data?.promo_discount_amount || 0);

        if (manual > 0) {
            rows.push({ label: 'Diskon Manual Item', amount: manual, amount_label: data.line_discount_total_label || money(manual) });
        }

        if (customerType > 0) {
            rows.push({ label: 'Diskon Customer Type' + (selectedCustomerTypeName() ? ' - ' + selectedCustomerTypeName() : ''), amount: customerType, amount_label: money(customerType) });
        }

        if (promo > 0) {
            rows.push({ label: 'Promo', amount: promo, amount_label: data.promo_discount_amount_label || money(promo) });
        }

        return rows;
    }

    function renderDiscountBreakdown(data) {
        const rows = saleDiscountBreakdown(data || {});
        const html = rows.map(function (row) {
            return '<div class="flex items-center justify-between gap-3">' +
                '<span>' + escapeHtml(row.label) + '</span>' +
                '<strong>' + escapeHtml(row.amount_label || money(row.amount)) + '</strong>' +
                '</div>';
        }).join('');

        $('[data-sale-discount-breakdown]').toggleClass('hidden', rows.length === 0).html(html);
        $('[data-receipt-discounts]').toggleClass('hidden', rows.length === 0).html(html);
    }

    function updateReceipt(total) {
        const rows = [];

        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            const product = productById.get(String($row.data('product-id'))) || {};
            const line = cachedLine($row);

            rows.push(
                '<div>' +
                    '<div class="flex justify-between gap-2"><span>' + (product.name || '-') + '</span><span>' + (line.line_total_label || money(0)) + '</span></div>' +
                    '<div class="text-slate-400">' + (line.quantity || numericValue($row.find('input[name$="[quantity]"]'))) + ' x ' + money(numericValue($row.find('input[name$="[unit_price]"]'))) + '</div>' +
                '</div>'
            );
        });

        $('[data-receipt-lines]').html(rows.join('') || '<p class="text-center text-slate-400">Keranjang kosong</p>');
        $('[data-receipt-total]').text(money(total));
    }

    function salePreviewPayload() {
        const items = [];
        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);

            items.push({
                row_index: items.length,
                medicine_id: $row.find('input[name$="[medicine_id]"]').val() || $row.data('product-id') || null,
                quantity: numericValue($row.find('input[name$="[quantity]"]')),
                unit_price: numericValue($row.find('input[name$="[unit_price]"]')),
                discount_percent: numericValue($row.find('input[name$="[discount_percent]"]')),
            });
        });

        return {
            promotion_id: $('#sale-promotion-id').val() || null,
            items,
        };
    }

    function resetSalePreview() {
        latestSalePreview = null;
        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            $row.removeData('sale-preview-line');
            $row.find('[data-line-total]').text(money(0));
            $row.find('[data-line-tax-info]').text('Tidak Dikenakan Pajak');
            updateCartStockStatus($row);
        });
        $('[data-sale-summary-subtotal], [data-sale-summary-discount], [data-sale-summary-dpp], [data-sale-summary-tax], [data-sale-summary-rounding], [data-sale-summary-total]').text(money(0));
        renderDiscountBreakdown({});
        $('[data-sale-summary-tax]').attr('title', 'Tidak Dikenakan Pajak / Non Tax.');
        $('[data-sale-summary-tax-info]').text('Tidak Dikenakan Pajak / Non Tax.');
        $('[data-sale-summary-count]').text('0 item');
        $('[data-sale-summary-change]').text('Kembali ' + money(0));
        $('[data-sale-payment-paid]').text(money(numericValue($('#sale-paid-amount'))));
        $('[data-sale-payment-change]').text(money(0));
        $('[data-sale-payment-due]').text(money(0));
        $('[data-sale-empty-cart]').toggleClass('hidden', false);
        updateReceipt(0);
        updateTransactionContext();
    }

    function renderSalePreview(data) {
        latestSalePreview = data;
        const $rows = $items.find('[data-sale-item-row]');

        (data.items || []).forEach(function (line) {
            const $row = $rows.eq(Number(line.row_index || 0));

            $row.data('sale-preview-line', line);
            $row.find('[data-line-total]').text(line.line_total_label || money(0));
            $row.find('[data-line-tax-info]').text(line.tax_info || 'Tidak Dikenakan Pajak');
            updateCartStockStatus($row);
        });

        const total = Number(data.grand_total || 0);
        syncMixedPaidAmount();

        const paid = numericValue($('#sale-paid-amount'));
        const tax = Number(data.tax_total || 0);
        $('[data-sale-summary-subtotal]').text(data.subtotal_label || money(0));
        $('[data-sale-summary-discount]').text(data.discount_total_label || money(0));
        $('[data-sale-summary-dpp]').text(data.tax_base_total_label || money(0));
        $('[data-sale-summary-tax]').text(data.tax_total_label || money(0));
        $('[data-sale-summary-tax]').attr('title', tax > 0 ? 'PPN dihitung oleh Tax Engine berdasarkan produk taxable dan System Setting.' : 'Tidak Dikenakan Pajak / Non Tax.');
        $('[data-sale-summary-tax-info]').text(tax > 0 ? 'PPN dihitung oleh Tax Engine berdasarkan produk taxable dan System Setting.' : 'Tidak Dikenakan Pajak / Non Tax.');
        $('[data-sale-summary-rounding]').text(data.rounding_amount_label || money(0));
        $('[data-sale-summary-total]').text(data.grand_total_label || money(0));
        $('[data-sale-summary-count]').text((data.total_qty_label || '0') + ' item');
        $('[data-sale-summary-change]').text('Kembali ' + money(Math.max(paid - total, 0)));
        $('[data-sale-payment-paid]').text(money(paid));
        $('[data-sale-payment-change]').text(money(Math.max(paid - total, 0)));
        $('[data-sale-payment-due]').text(money(Math.max(total - paid, 0)));
        $('[data-sale-empty-cart]').toggleClass('hidden', $items.find('[data-sale-item-row]').length > 0);
        renderDiscountBreakdown(data);
        updateReceipt(total);
        updateTransactionContext();
    }

    function loadSalePreview() {
        const payload = salePreviewPayload();

        if (!config.taxPreviewUrl || !payload.items.length) {
            resetSalePreview();
            return;
        }

        if (salePreviewRequest) {
            salePreviewRequest.abort();
        }

        salePreviewRequest = $.ajax({
            url: config.taxPreviewUrl,
            method: 'POST',
            data: JSON.stringify(payload),
            processData: false,
            contentType: 'application/json',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                renderSalePreview(response.data || {});
            },
            error: function (xhr) {
                if (xhr.statusText !== 'abort') {
                    notifyError('Preview pajak gagal dihitung. Periksa keranjang POS.');
                }
            },
            complete: function () {
                salePreviewRequest = null;
            },
        });
    }

    function calculateSummary() {
        if (latestSalePreview) {
            renderSalePreview(latestSalePreview);
        }

        window.clearTimeout(salePreviewTimer);
        salePreviewTimer = window.setTimeout(loadSalePreview, 120);
    }

    function refreshCartPricesForCustomerType() {
        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            const product = productById.get(String($row.data('product-id')));

            if (!product) {
                return;
            }

            setNumericValue($row.find('[name$="[unit_price]"]'), priceForProduct(product));
            updateCustomerDiscountInfo($row, product);
        });

        calculateSummary();
    }

    function filterProducts() {
        const keyword = String($('[data-pos-product-search]').val() || '').toLowerCase().trim();
        const category = String($('[data-pos-category-filter]').val() || '');
        const type = String($('[data-pos-type-filter]').val() || '');
        let visible = 0;

        $('[data-pos-product-card]').each(function () {
            const $card = $(this);
            let show = true;

            if (keyword && !String($card.data('search') || '').includes(keyword)) {
                show = false;
            }
            if (category && String($card.data('category') || '') !== category) {
                show = false;
            }
            if (type && String($card.data('type') || '') !== type) {
                show = false;
            }
            if (activeQuick === 'favorite' && String($card.data('favorite')) !== '1') {
                show = false;
            }
            if (activeQuick === 'top' && String($card.data('top')) !== '1') {
                show = false;
            }
            if (activeQuick === 'latest' && String($card.data('latest')) !== '1') {
                show = false;
            }
            if (activeQuick === 'free' && String($card.data('free')) !== '1') {
                show = false;
            }
            if (['medical_device', 'vitamin', 'herbal'].includes(activeQuick) && String($card.data('type')) !== activeQuick) {
                show = false;
            }

            $card.toggleClass('hidden', !show);
            if (show) {
                visible += 1;
            }
        });

        $('[data-pos-empty-products]').toggleClass('hidden', visible > 0);
    }

    function barcodeMatches(product, barcode) {
        const needle = String(barcode || '').trim().toUpperCase();
        const values = [product.barcode, product.internal_barcode, product.manufacturer_barcode, product.code]
            .map(function (value) { return String(value || '').trim().toUpperCase(); });

        return values.includes(needle);
    }

    function scanBarcode(barcode) {
        const value = String(barcode || '').trim();
        if (!value) {
            return;
        }

        const product = products.find(function (item) {
            return barcodeMatches(item, value);
        });

        if (!product) {
            notifyError('Barcode atau kode produk tidak ditemukan.');
            return;
        }

        addProduct(product, { quantity: 1 });
    }

    function resetForm() {
        clearErrors($form);
        $form[0].reset();
        $('[data-sale-idempotency-key]').val(newCommandKey());
        $form.attr('action', config.storeUrl);
        $('#sale-date').val(config.now);
        $('#sale-number').val('');
        $('#sale-promotion-id').val('');
        $('#sale-prescription-id').val('');
        $('#sale-transaction-type').val('non_prescription');
        $('#sale-patient-id').val('');
        $('#sale-customer-type-id').val('');
        setNumericValue($('#sale-paid-amount'), 0);
        $items.empty();
        $payments.empty();
        itemIndex = 0;
        paymentIndex = 0;

        if ($('#sale-branch-id option').length === 2) {
            $('#sale-branch-id').val($('#sale-branch-id option').eq(1).val());
        }
        if ($('#sale-cash-session-id option').length > 1) {
            $('#sale-cash-session-id').val($('#sale-cash-session-id option').eq(1).val()).trigger('change');
        }

        setPaymentMethod('cash');
        calculateSummary();
        updateTransactionContext();
        focusBarcode();
    }

    function cartState() {
        const items = [];
        const payments = [];

        $items.find('[data-sale-item-row]').each(function () {
            const $row = $(this);
            items.push({
                medicine_id: $row.find('[name$="[medicine_id]"]').val(),
                prescription_item_id: $row.find('[name$="[prescription_item_id]"]').val(),
                unit_id: $row.find('[name$="[unit_id]"]').val(),
                quantity: numericValue($row.find('[name$="[quantity]"]')),
                unit_price: numericValue($row.find('[name$="[unit_price]"]')),
                discount_percent: numericValue($row.find('[name$="[discount_percent]"]')),
                notes: $row.find('[name$="[notes]"]').val(),
            });
        });

        $payments.find('[data-sale-payment-row]').each(function () {
            const $row = $(this);
            payments.push({
                payment_method: $row.find('[name$="[payment_method]"]').val(),
                amount: numericValue($row.find('[name$="[amount]"]')),
                reference_number: $row.find('[name$="[reference_number]"]').val(),
            });
        });

        return {
            sale_number: $('#sale-number').val(),
            sale_date: $('#sale-date').val(),
            branch_id: $('#sale-branch-id').val(),
            patient_id: $('#sale-patient-id').val(),
            customer_type_id: $('#sale-customer-type-id').val(),
            prescription_id: $('#sale-prescription-id').val(),
            transaction_type: $('#sale-transaction-type').val(),
            cash_session_id: $('#sale-cash-session-id').val(),
            promotion_id: $('#sale-promotion-id').val(),
            payment_method: $('#sale-payment-method').val(),
            paid_amount: numericValue($('#sale-paid-amount')),
            notes: $('#sale-notes').val(),
            items,
            payments,
        };
    }

    function restoreCartState(state) {
        if (!state) {
            return;
        }

        resetForm();
        $('#sale-number').val(state.sale_number || '');
        $('#sale-date').val(state.sale_date || config.now);
        $('#sale-branch-id').val(state.branch_id || '');
        $('#sale-patient-id').val(state.patient_id || '');
        $('#sale-customer-type-id').val(state.customer_type_id || '');
        $('#sale-prescription-id').val(state.prescription_id || '');
        $('#sale-transaction-type').val(state.transaction_type || (state.prescription_id ? 'prescription' : 'non_prescription'));
        $('#sale-cash-session-id').val(state.cash_session_id || '');
        $('#sale-promotion-id').val(state.promotion_id || '');
        $('#sale-notes').val(state.notes || '');
        setPaymentMethod(state.payment_method || 'cash');

        $items.empty();
        itemIndex = 0;
        (state.items || []).forEach(function (item) {
            const product = productById.get(String(item.medicine_id));
            if (product) {
                addItem(product, item);
            }
        });

        $payments.empty();
        paymentIndex = 0;
        (state.payments || []).forEach(addPayment);
        setNumericValue($('#sale-paid-amount'), state.paid_amount || 0);
        calculateSummary();
        updateTransactionContext();
        focusBarcode();
    }

    function holdSale() {
        const state = cartState();

        if (!state.items.length) {
            notifyError('Keranjang masih kosong.');
            return;
        }

        window.localStorage.setItem(HOLD_KEY, JSON.stringify({ ...state, held_at: new Date().toISOString() }));
        notifySuccess('Transaksi berhasil di-hold.');
        resetForm();
    }

    function loadHeldSale() {
        const raw = window.localStorage.getItem(HOLD_KEY);

        if (!raw) {
            notifyError('Belum ada transaksi hold.');
            return;
        }

        restoreCartState(JSON.parse(raw));
        window.localStorage.removeItem(HOLD_KEY);
        notifySuccess('Transaksi hold dimuat.');
    }

    function printEngineUrl(template, id, extra) {
        const url = String(template || '').replace('__ID__', encodeURIComponent(String(id || '')));
        const params = new URLSearchParams(extra || {});

        return url + (params.toString() ? '?' + params.toString() : '');
    }

    function setPosPrinterStatus(status, title, message) {
        const $status = $('[data-pos-printer-status]');
        const $dot = $('[data-pos-printer-dot]');

        if (!$status.length) {
            return;
        }

        const palettes = {
            connected: {
                wrapper: 'border-emerald-100 bg-emerald-50',
                title: 'text-emerald-700',
                dot: 'bg-emerald-500 shadow-[0_0_0_4px_rgba(5,150,105,0.16)]',
            },
            offline: {
                wrapper: 'border-rose-100 bg-rose-50',
                title: 'text-rose-700',
                dot: 'bg-rose-500 shadow-[0_0_0_4px_rgba(225,29,72,0.16)]',
            },
            connecting: {
                wrapper: 'border-amber-100 bg-amber-50',
                title: 'text-amber-700',
                dot: 'bg-amber-500 shadow-[0_0_0_4px_rgba(245,158,11,0.16)]',
            },
        };
        const palette = palettes[status] || palettes.connecting;

        $status
            .attr('data-status', status || 'connecting')
            .removeClass('border-emerald-100 bg-emerald-50 border-rose-100 bg-rose-50 border-amber-100 bg-amber-50')
            .addClass(palette.wrapper);
        $('[data-pos-printer-title]')
            .removeClass('text-emerald-700 text-rose-700 text-amber-700')
            .addClass(palette.title)
            .text(title || 'Sedang Menghubungkan');
        $('[data-pos-printer-message]').text(message || 'Memeriksa status printer...');
        $dot
            .removeClass('bg-emerald-500 bg-rose-500 bg-amber-500 shadow-[0_0_0_4px_rgba(5,150,105,0.16)] shadow-[0_0_0_4px_rgba(225,29,72,0.16)] shadow-[0_0_0_4px_rgba(245,158,11,0.16)]')
            .addClass(palette.dot);
    }

    function refreshPosPrinterStatus() {
        const statusUrl = config.print?.statusUrl || config.print?.config?.status_url;
        if (!statusUrl) {
            return;
        }

        const printer = config.print?.config?.default_printer || 'browser';
        setPosPrinterStatus('connecting', 'Sedang Menghubungkan', 'Memeriksa status printer...');

        $.ajax({
            url: statusUrl,
            method: 'GET',
            data: { printer },
            headers: { Accept: 'application/json' },
            success: function (response) {
                const data = response.data || {};
                const connected = data.status === 'connected';
                setPosPrinterStatus(
                    connected ? 'connected' : 'offline',
                    connected ? 'Printer Terhubung' : 'Printer Offline',
                    data.message || (connected ? 'Printer siap digunakan.' : 'Silakan periksa printer Anda.')
                );
            },
            error: function () {
                setPosPrinterStatus('offline', 'Printer Offline', 'Status printer tidak dapat diperiksa.');
            },
        });
    }

    function openReceiptPreview(id, options) {
        if (!id || !config.print?.previewUrl) {
            notifyError('Struk tersedia setelah transaksi berhasil disimpan.');
            return;
        }

        const url = printEngineUrl(config.print.previewUrl, id, {
            auto_print: options?.autoPrint ? '1' : '',
            template: config.print.config?.default_template || '',
            printer: config.print.config?.default_printer || '',
            copy_count: config.print.config?.copy_count || 1,
        });

        window.open(url, '_blank', 'width=960,height=720');
    }

    function handlePostSalePrint(sale) {
        const saleId = sale?.id;
        if (!saleId) {
            return;
        }

        lastSaleId = saleId;

        const printConfig = config.print?.config || {};
        if (printConfig.auto_print) {
            openReceiptPreview(saleId, { autoPrint: true });
            return;
        }

        if (printConfig.preview_before_print) {
            openReceiptPreview(saleId);
        }
    }

    function printReceipt() {
        openReceiptPreview(lastSaleId);
    }

    function showApprovalPending(response) {
        const approval = response.data || {};
        const permission = approval.module === 'inventory' ? 'stocks.approve' : 'sales.approve';
        const actionLabel = approval.action || 'approval';

        notifyWarning(response.message || 'Penjualan menunggu approval.');

        if (window.Swal) {
            window.Swal.fire({
                icon: 'info',
                title: 'Transaksi Menunggu Persetujuan',
                html: '<div class="text-left text-sm">' +
                    '<p><strong>ID Approval:</strong> #' + (approval.id || '-') + '</p>' +
                    '<p><strong>Module:</strong> ' + (approval.module || '-') + '</p>' +
                    '<p><strong>Action:</strong> ' + actionLabel + '</p>' +
                    '<p><strong>Diproses oleh:</strong> user dengan permission ' + permission + ' atau Approval Matrix terkait.</p>' +
                    '<p><strong>Status kasir:</strong> transaksi belum menjadi penjualan dan belum mencetak struk sampai approval disetujui.</p>' +
                    '<p class="mt-2">' + (approval.reason || 'Silakan hubungi supervisor untuk memproses approval.') + '</p>' +
                '</div>',
            });
        }
    }

    function submitForm(event) {
        event.preventDefault();

        if (!$items.find('[data-sale-item-row]').length) {
            notifyError('Tambahkan minimal satu produk.');
            focusBarcode();
            return;
        }

        syncMixedPaidAmount();
        clearErrors($form);
        setLoading(true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: $form.serialize(),
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
            success: function (response, _status, xhr) {
                if (xhr.status === 202 || response.approval_status === 'pending') {
                    showApprovalPending(response);
                    resetForm();
                    if (table) {
                        table.ajax.reload(null, false);
                    }
                    return;
                }

                notifySuccess(response.message || 'Transaksi berhasil disimpan.');
                handlePostSalePrint(response.data || {});
                resetForm();
                if (table) {
                    table.ajax.reload(null, false);
                }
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
                setLoading(false);
                focusBarcode();
            },
        });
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
                (draft.items || []).forEach(function (item) {
                    const product = productById.get(String(item.medicine_id));
                    if (product) {
                        addItem(product, item);
                    }
                });
                calculateSummary();
                updateTransactionContext();
            },
            error: function (xhr) {
                notifyError((xhr.responseJSON || {}).message);
            },
        });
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

    function showDetail(sale) {
        $('[data-sale-detail-number]').text(sale.sale_number || '-');
        $('[data-sale-detail-date]').text(sale.sale_date_label || '-');
        $('[data-sale-detail-branch]').text([sale.branch_code, sale.branch_name].filter(Boolean).join(' - ') || '-');
        $('[data-sale-detail-status]').text(sale.status_label || '-');
        $('[data-sale-detail-patient]').text([sale.patient_number, sale.patient_name].filter(Boolean).join(' - ') || 'Umum');
        $('[data-sale-detail-prescription]').text(sale.prescription_number || '-');
        $('[data-sale-detail-cashier]').text(sale.cashier_name || '-');
        $('[data-sale-detail-payment]').text(sale.payment_breakdown || sale.payment_method_label || '-');
        $('[data-sale-detail-subtotal]').text(sale.subtotal_label || '-');
        $('[data-sale-detail-discount]').text(sale.discount_total_label || '-');
        $('[data-sale-detail-tax]').text(sale.tax_total_label || '-');
        $('[data-sale-detail-total]').text(sale.grand_total_label || '-');
        $('[data-sale-detail-change]').text(sale.change_amount_label || '-');
        $('[data-sale-detail-notes]').text(sale.notes || '-');

        const discountRows = (sale.discount_breakdown || []).map(function (discount) {
            return '<div class="flex items-center justify-between gap-3 rounded border border-blue-100 bg-white px-3 py-2">' +
                '<span class="text-blue-900">' + escapeHtml(discount.label || '-') + '</span>' +
                '<strong class="text-blue-950">' + escapeHtml(discount.amount_label || '-') + '</strong>' +
                '</div>';
        });
        $('[data-sale-detail-discount-section]').toggleClass('hidden', !discountRows.length);
        $('[data-sale-detail-discounts]').html(discountRows.join(''));

        const paymentRows = (sale.payments || []).map(function (payment) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + (payment.payment_method_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (payment.amount_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (payment.reference_number || '-') + '</td>' +
                '</tr>';
        });
        $('[data-sale-detail-payment-section]').toggleClass('hidden', !paymentRows.length);
        $('[data-sale-detail-payments]').html(paymentRows.join(''));

        const rows = (sale.items || []).map(function (item) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2">' + (item.medicine_name || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.batch_number || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.expired_at_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.quantity || '-') + ' ' + (item.unit_symbol || '') + '</td>' +
                '<td class="px-3 py-2">' + (item.unit_price_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.discount_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_base_label || '-') + '</td>' +
                '<td class="px-3 py-2">' + (item.tax_amount_label || '-') + '</td>' +
                '<td class="px-3 py-2 font-semibold">' + (item.line_total_label || '-') + '</td>' +
                '</tr>';
        });
        $('[data-sale-detail-items]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="9">Tidak ada item.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function confirmVoid(id) {
        window.Swal.fire({
            title: 'Void penjualan?',
            html: '<div class="space-y-2 text-left text-sm"><p>Penjualan lunas akan dibatalkan melalui proses void.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Stok dikembalikan ke batch asal setiap item.</li><li>Financial Recording membuat pembalik sesuai mekanisme existing.</li><li>Loyalty point terkait dibalik.</li><li>Audit Trail mencatat alasan void.</li></ul><p>Void tidak menghapus histori transaksi.</p></div>',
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
                    if (table) {
                        table.ajax.reload(null, false);
                    }
                },
                error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
            });
        });
    }

    function reloadWithDelay() {
        if (!table) {
            return;
        }

        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    function bindShortcuts() {
        $(document).on('keydown', function (event) {
            if (event.key === 'F2') {
                event.preventDefault();
                focusSearch();
            } else if (event.key === 'F4') {
                event.preventDefault();
                $('#sale-paid-amount').trigger('focus').trigger('select');
            } else if (event.key === 'F6') {
                event.preventDefault();
                holdSale();
            } else if (event.key === 'F7') {
                event.preventDefault();
                setPaymentMethod('mixed');
            } else if (event.key === 'F8') {
                event.preventDefault();
                focusBarcode();
            } else if (event.key === 'Escape') {
                if (!$detailModal.hasClass('hidden')) {
                    $detailModal.addClass('hidden').removeClass('flex');
                    return;
                }
                event.preventDefault();
                resetForm();
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                $form.trigger('submit');
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'p') {
                event.preventDefault();
                printReceipt();
            }
        });
    }

    $(function () {
        initTable();
        resetForm();
        filterProducts();
        bindShortcuts();

        $('[data-pos-product-search]').on('input', filterProducts);
        $('[data-pos-category-filter], [data-pos-type-filter]').on('change', filterProducts);
        $('[data-pos-quick]').on('click', function () {
            activeQuick = String($(this).data('pos-quick') || '');
            $('[data-pos-quick]').removeClass('border-emerald-400 bg-emerald-600 text-white').addClass('border-slate-200 text-slate-600');
            $(this).addClass('border-emerald-400 bg-emerald-600 text-white').removeClass('border-slate-200 text-slate-600');
            filterProducts();
        });
        $('[data-pos-quick=""]').trigger('click');

        $('[data-pos-products]').on('click', '[data-pos-product-card]', function () {
            addProduct(productById.get(String($(this).data('product-id'))), { quantity: 1 });
            focusBarcode();
        });

        $('[data-sale-barcode-scan]').on('keydown', function (event) {
            if (event.key !== 'Enter') {
                return;
            }

            event.preventDefault();
            scanBarcode($(this).val());
            $(this).val('');
            focusBarcode();
        });

        $items.on('click', '[data-sale-remove-item]', function () {
            $(this).closest('[data-sale-item-row]').remove();
            calculateSummary();
            focusBarcode();
        });
        $items.on('click', '[data-qty-minus]', function () {
            incrementCartRow($(this).closest('[data-sale-item-row]'), -1);
        });
        $items.on('click', '[data-qty-plus]', function () {
            incrementCartRow($(this).closest('[data-sale-item-row]'), 1);
        });
        $items.on('input', 'input[name$="[quantity]"]', calculateSummary);
        $items.on('change blur', 'input[name$="[quantity]"]', function () {
            normalizeQuantity($(this).closest('[data-sale-item-row]'));
            calculateSummary();
        });
        $items.on('input change', 'input:not([name$="[quantity]"]), select, textarea', calculateSummary);

        $('[data-payment-method]').on('click', function () {
            setPaymentMethod($(this).data('payment-method'));
        });
        $('[data-sale-add-payment]').on('click', function () {
            addPayment({ payment_method: 'cash', amount: 0 });
        });
        $payments.on('click', '[data-sale-remove-payment]', function () {
            if ($payments.find('[data-sale-payment-row]').length > 2) {
                $(this).closest('[data-sale-payment-row]').remove();
            }
            calculateSummary();
        });
        $payments.on('input change', 'input, select', calculateSummary);

        $('#sale-paid-amount, #sale-promotion-id').on('input change', calculateSummary);
        $('#sale-prescription-id').on('change', function () {
            const $option = $(this).find('option:selected');
            if ($option.data('patient')) {
                $('#sale-patient-id').val($option.data('patient'));
            }
            if ($option.data('branch')) {
                $('#sale-branch-id').val($option.data('branch'));
            }
            updateTransactionContext();
            loadPrescriptionDraft($(this).val());
        });
        $('#sale-cash-session-id').on('change', function () {
            const branch = $(this).find('option:selected').data('branch');
            if (branch) {
                $('#sale-branch-id').val(branch);
            }
        });
        $('#sale-customer-type-id').on('change', refreshCartPricesForCustomerType);

        $('[data-sale-hold]').on('click', holdSale);
        $('[data-sale-load-hold]').on('click', loadHeldSale);
        $('[data-sale-cancel]').on('click', resetForm);
        $('[data-sale-print]').on('click', printReceipt);
        refreshPosPrinterStatus();
        window.setInterval(refreshPosPrinterStatus, 60000);
        $form.on('submit', submitForm);

        $('#sale-branch-filter, #sale-payment-filter, #sale-status-filter').on('change input', reloadWithDelay);
        $('[data-sale-detail-close]').on('click', function () { $detailModal.addClass('hidden').removeClass('flex'); });
        $('#sales-table').on('click', '[data-sale-detail]', function () {
            loadSale($(this).data('sale-detail'), showDetail);
        });
        $('#sales-table').on('click', '[data-sale-print-engine]', function () {
            lastSaleId = $(this).data('sale-print-engine');
            openReceiptPreview(lastSaleId);
        });
        $('#sales-table').on('click', '[data-sale-void]', function () {
            confirmVoid($(this).data('sale-void'));
        });
    });
});
