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

    const config = window.MedicineModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $medicineModal = $('[data-medicine-modal]');
    const $medicineDetailModal = $('[data-medicine-detail-modal]');
    const $medicineForm = $('[data-medicine-form]');
    const $medicineMethod = $('[data-medicine-method]');
    const $supportModal = $('[data-support-modal]');
    const $supportForm = $('[data-support-form]');
    const $supportMethod = $('[data-support-method]');

    let medicineTable = null;
    let supportTable = null;
    let currentSupportType = $('[data-support-type]').val() || 'categories';
    let currentMedicineId = null;
    let pricingSimulationTimer = null;
    let pricingSimulationRequest = 0;
    let isApplyingPricingSimulation = false;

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

    function medicineUrl(id) {
        return config.baseUrl + '/' + id;
    }

    function purchaseHistoryUrl(id) {
        return String(config.purchaseHistoryUrl || (config.baseUrl + '/' + id + '/purchase-history'))
            .replace('__ID__', encodeURIComponent(id));
    }

    function supportUrl(type, id) {
        return config.supportBaseUrl + '/' + type + (id ? '/' + id : '');
    }

    function supportOptionsUrl(type) {
        return String(config.supportOptionsUrl || (config.supportBaseUrl + '/__TYPE__/options'))
            .replace('__TYPE__', encodeURIComponent(type));
    }

    function supportLabel(type) {
        return ((config.supportDefinitions || {})[type] || {}).label || 'Master Pendukung';
    }

    function formatDate(value) {
        return window.App?.formatDateTime ? window.App.formatDateTime(value) : '-';
    }

    function formatCurrency(value) {
        return window.App?.formatCurrency ? window.App.formatCurrency(value) : String(value || 0);
    }

    function formatPercent(value) {
        const number = Number(value || 0);

        return (Number.isFinite(number) ? number.toFixed(2).replace(/\.00$/, '') : '0') + '%';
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
        const displayed = normalizeNumericValue($input.val());
        const raw = window.App?.numeric ? window.App.numeric.number($input) : Number(displayed || 0);
        const displayedNumber = Number(displayed);

        if (displayed !== '' && Number.isFinite(displayedNumber) && displayedNumber !== raw) {
            return displayedNumber;
        }

        return raw;
    }

    function escapeRegExp(value) {
        return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function normalizeNumericValue(value) {
        if (value === null || value === undefined || value === '') {
            return '';
        }

        if (typeof value === 'number') {
            return Number.isFinite(value) ? value : '';
        }

        const text = String(value).trim();
        const formatting = window.App?.formatting || {};
        const thousands = formatting.thousandsSeparator || '.';
        const decimal = formatting.decimalSeparator || ',';
        const thousandsPattern = new RegExp('^\\d{1,3}(' + escapeRegExp(thousands) + '\\d{3})+$');
        let normalized = text;

        if (decimal && text.includes(decimal)) {
            normalized = text
                .replace(new RegExp(escapeRegExp(thousands), 'g'), '')
                .replace(decimal, '.');
        } else if (thousands && thousandsPattern.test(text)) {
            normalized = text.replace(new RegExp(escapeRegExp(thousands), 'g'), '');
        } else {
            const direct = Number(text);
            if (Number.isFinite(direct)) {
                return direct;
            }
        }

        normalized = normalized.replace(/[^0-9.-]/g, '');
        const numeric = Number(normalized);

        return Number.isFinite(numeric) ? numeric : '';
    }

    function setNumericValue($input, value) {
        const normalized = normalizeNumericValue(value);

        if (window.App?.numeric) {
            window.App.numeric.set($input, normalized);
            return;
        }

        $input.val(normalized);
    }

    function currentProductType() {
        return String($medicineForm.find('[name="product_type"]').val() || 'medicine');
    }

    function syncProductTypeFields() {
        const isMedicine = currentProductType() === 'medicine';
        const $medicineOnly = $medicineForm.find('[data-medicine-only-field]');

        $medicineOnly.toggleClass('hidden', !isMedicine);
        $medicineOnly.find('input, select, textarea').prop('disabled', !isMedicine);
        $('[data-product-type-help]').toggleClass('hidden', isMedicine);

        if (!isMedicine) {
            $medicineForm.find('[name="requires_prescription"][type="checkbox"]').prop('checked', false);
        }
    }

    function marginMode() {
        return $medicineForm.find('[name="margin_mode"]').val() === 'override' ? 'override' : 'auto';
    }

    function setMarginMode(mode, label) {
        const normalized = mode === 'override' ? 'override' : 'auto';
        const $label = $('[data-medicine-margin-mode-label]');

        $medicineForm.find('[name="margin_mode"]').val(normalized);
        $label
            .attr('class', normalized === 'auto'
                ? 'inline-flex rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-emerald-700'
                : 'inline-flex rounded border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide text-amber-700')
            .text(label || (normalized === 'auto' ? 'Auto' : 'Override'));
    }

    function pricingSimulationUrl() {
        return config.pricingSimulationUrl || (config.baseUrl + '/pricing-simulation');
    }

    function pricingSimulationPayload() {
        return {
            medicine_id: currentMedicineId || '',
            classification: $medicineForm.find('[name="classification"]').val() || 'produk_lainnya',
            tax_class: $medicineForm.find('[name="tax_class"]').val() || 'taxable',
            cost_reference_value: numericValue($medicineForm.find('[name="cost_reference_value"]')),
            manual_cost_reference: numericValue($medicineForm.find('[name="manual_cost_reference"]')),
            selling_price: numericValue($medicineForm.find('[name="selling_price"]')),
            margin_percent: numericValue($medicineForm.find('[name="margin_percent"]')),
            margin_mode: marginMode(),
        };
    }

    function renderPricingSimulation(simulation) {
        $('[data-medicine-pricing-cost-reference]').text(simulation.cost_reference_label || formatCurrency(simulation.cost_reference || 0));
        $('[data-medicine-pricing-tax]').text(simulation.tax_amount_label || formatCurrency(simulation.tax_amount || 0));
        $('[data-medicine-pricing-margin]').text(simulation.margin_amount_label || formatCurrency(simulation.margin_amount || 0));
        $('[data-medicine-pricing-raw-price]').text(simulation.raw_price_label || formatCurrency(simulation.raw_price || 0));
        $('[data-medicine-pricing-rounded-price]').text(simulation.rounded_price_label || formatCurrency(simulation.rounded_price || 0));
        $('[data-medicine-pricing-tax-percent]').text(simulation.tax_percent_label || formatPercent(simulation.tax_percent || 0));
        $('[data-medicine-pricing-margin-percent]').text(simulation.margin_percent_label || formatPercent(simulation.margin_percent || 0));
        $('[data-medicine-pricing-rounding]').text(simulation.rounding_label || '-');
        $('[data-medicine-pricing-policy]').text(simulation.pricing_policy_label || ('Policy: ' + (simulation.pricing_policy || 'recommendation')));
    }

    function applyPricingSimulation(simulation, syncSelling) {
        isApplyingPricingSimulation = true;

        try {
            if (simulation.pricing_config) {
                config.pricingConfig = simulation.pricing_config;
            }

            setMarginMode(simulation.margin_mode || marginMode(), simulation.margin_mode_label);

            if (marginMode() === 'auto' && simulation.margin_percent !== null && simulation.margin_percent !== undefined) {
                setNumericValue($medicineForm.find('[name="margin_percent"]'), simulation.margin_percent);
            }

            renderPricingSimulation(simulation);

            if (syncSelling && Number(simulation.rounded_price || 0) > 0) {
                const policy = simulation.pricing_policy || config.pricingConfig?.policy || 'recommendation';
                const currentSelling = numericValue($medicineForm.find('[name="selling_price"]'));

                if (policy === 'automatic' || currentSelling <= 0) {
                    setNumericValue($medicineForm.find('[name="selling_price"]'), simulation.rounded_price);
                }
            }
        } finally {
            isApplyingPricingSimulation = false;
        }
    }

    function requestPricingSimulation(syncSelling) {
        const requestId = ++pricingSimulationRequest;

        $.ajax({
            url: pricingSimulationUrl(),
            method: 'POST',
            data: pricingSimulationPayload(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                if (requestId !== pricingSimulationRequest) {
                    return;
                }

                applyPricingSimulation(response.data || {}, syncSelling);
            },
        });
    }

    function updatePricingSimulation(syncSelling) {
        requestPricingSimulation(syncSelling);
    }

    function schedulePricingSimulation(syncSelling) {
        clearTimeout(pricingSimulationTimer);
        pricingSimulationTimer = setTimeout(function () {
            requestPricingSimulation(syncSelling);
        }, 180);
    }

    function selectedUnitId(fieldName) {
        return $medicineForm.find('[name="' + fieldName + '"]').val() || $medicineForm.find('[name="medicine_unit_id"]').val() || '';
    }

    function selectedUnitLabel(fieldName, fallback) {
        const $field = $medicineForm.find('[name="' + fieldName + '"]');
        const value = $field.val() || $medicineForm.find('[name="medicine_unit_id"]').val();
        const $option = value ? $medicineForm.find('[name="medicine_unit_id"], [name="purchase_unit_id"], [name="selling_unit_id"]').find('option[value="' + value + '"]').first() : $();

        return ($option.text() || fallback || 'unit').replace(/^[^-]+ - /, '');
    }

    function updateConversionUnits() {
        const baseLabel = selectedUnitLabel('medicine_unit_id', 'unit dasar');

        $medicineForm.find('[data-conversion-unit="purchase"]').val(selectedUnitId('purchase_unit_id'));
        $medicineForm.find('[data-conversion-unit="selling"]').val(selectedUnitId('selling_unit_id'));
        $medicineForm.find('[data-conversion-label="purchase"]').text(selectedUnitLabel('purchase_unit_id', 'unit pembelian'));
        $medicineForm.find('[data-conversion-label="selling"]').text(selectedUnitLabel('selling_unit_id', 'unit penjualan'));
        $medicineForm.find('[data-conversion-base-label]').text(baseLabel);
    }

    function resetConversionFactors() {
        $medicineForm.find('[data-conversion-factor]').each(function () {
            setNumericValue($(this), 1);
        });
        updateConversionUnits();
    }

    function conversionFor(medicine, unitId) {
        return (medicine.unit_conversions || []).find(function (conversion) {
            return String(conversion.unit_id) === String(unitId);
        });
    }

    function fillMedicineConversions(medicine) {
        updateConversionUnits();

        ['purchase', 'selling'].forEach(function (type) {
            const unitId = $medicineForm.find('[data-conversion-unit="' + type + '"]').val();
            const conversion = unitId ? conversionFor(medicine, unitId) : null;
            setNumericValue($medicineForm.find('[data-conversion-factor="' + type + '"]'), conversion?.conversion_factor || 1);
        });
    }

    function renderStatus(value) {
        const active = value === 'Aktif';
        const classes = active
            ? 'bg-green-50 text-green-700 border-green-200'
            : 'bg-gray-50 text-gray-700 border-gray-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function setLoading($form, isLoading) {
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

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $form.find('[data-error-for="' + baseField + '"]');
            const $input = $form.find('[name="' + baseField + '"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function medicineActions(row) {
        const buttons = [
            '<button type="button" data-medicine-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_edit) {
            buttons.push('<button type="button" data-medicine-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-medicine-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function supportActions(row) {
        const buttons = [];

        if (row.can_edit) {
            buttons.push('<button type="button" data-support-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        if (row.can_delete) {
            buttons.push('<button type="button" data-support-delete="' + row.id + '" class="rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50">Hapus</button>');
        }

        return buttons.length ? '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>' : '-';
    }

    function supportInfo(row) {
        if (currentSupportType === 'groups') {
            return row.requires_prescription ? 'Wajib resep' : 'Tidak wajib resep';
        }

        if (currentSupportType === 'units') {
            return row.symbol || '-';
        }

        if (currentSupportType === 'manufacturers') {
            return [row.phone, row.email].filter(Boolean).join(' / ') || '-';
        }

        return row.description || '-';
    }

    function initMedicineTable() {
        medicineTable = $('#medicines-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#medicine-status-filter').val();
                    params.category_id = $('#medicine-category-filter').val();
                    params.group_id = $('#medicine-group-filter').val();
                },
            },
            order: [[1, 'asc']],
            columns: [
                { data: 'code', name: 'code', defaultContent: '-' },
                { data: 'barcode', name: 'barcode', defaultContent: '-' },
                { data: 'product_type_label', name: 'product_type', orderable: false },
                { data: 'classification_label', name: 'classification', orderable: false },
                { data: 'name', name: 'name' },
                { data: 'generic_name', name: 'generic_name', defaultContent: '-' },
                { data: 'brand', name: 'brand', defaultContent: '-' },
                { data: 'category_name', name: 'category.name', orderable: false },
                { data: 'group_name', name: 'group.name', orderable: false },
                { data: 'dosage_form_name', name: 'dosageForm.name', orderable: false },
                { data: 'unit_name', name: 'unit.name', orderable: false },
                { data: 'manufacturer_name', name: 'manufacturer.name', orderable: false },
                { data: 'cost_reference_label', name: 'purchase_price', orderable: false, searchable: false },
                { data: 'selling_price_label', name: 'selling_price', searchable: false },
                { data: 'minimum_stock', name: 'minimum_stock', searchable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return medicineActions(row); } },
            ],
            language: datatableLanguage('Belum ada data produk.'),
        });
    }

    function selectTargetsForSupport(type) {
        return {
            categories: [
                { selector: '[name="medicine_category_id"]', empty: 'Pilih kategori' },
                { selector: '#medicine-category-filter', empty: 'Semua' },
            ],
            groups: [
                { selector: '[name="medicine_group_id"]', empty: 'Pilih golongan' },
                { selector: '#medicine-group-filter', empty: 'Semua' },
            ],
            'dosage-forms': [
                { selector: '[name="dosage_form_id"]', empty: 'Pilih bentuk' },
            ],
            units: [
                { selector: '[name="medicine_unit_id"]', empty: 'Pilih unit dasar' },
                { selector: '[name="purchase_unit_id"]', empty: 'Ikuti unit dasar' },
                { selector: '[name="selling_unit_id"]', empty: 'Ikuti unit dasar' },
            ],
            manufacturers: [
                { selector: '[name="medicine_manufacturer_id"]', empty: 'Tidak ada' },
            ],
        }[type] || [];
    }

    function optionText(row) {
        return [row.code, row.name].filter(Boolean).join(' - ') || row.name || row.code || '-';
    }

    function refreshDependentProductSelects(type) {
        const targets = selectTargetsForSupport(type);

        if (!targets.length) {
            return;
        }

        $.ajax({
            url: supportOptionsUrl(type),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                const rows = response.data || [];

                targets.forEach(function (target) {
                    $(target.selector).each(function () {
                        const $select = $(this);
                        const selected = String($select.val() || '');
                        const options = ['<option value="">' + target.empty + '</option>'].concat(rows.map(function (row) {
                            const extra = row.requires_prescription ? ' data-requires-prescription="1"' : '';
                            return '<option value="' + row.id + '"' + extra + '>' + optionText(row) + '</option>';
                        }));

                        $select.html(options.join(''));
                        if (selected && $select.find('option[value="' + selected + '"]').length) {
                            $select.val(selected);
                        }
                    });
                });

                updateConversionUnits();
            },
        });
    }

    function initSupportTable() {
        if (supportTable) {
            supportTable.destroy();
            $('#medicine-supports-table tbody').empty();
        }

        supportTable = $('#medicine-supports-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: supportUrl(currentSupportType) + '/datatable',
                data: function (params) {
                    params.status = $('#medicine-support-status-filter').val();
                },
            },
            order: [[1, 'asc']],
            columns: [
                { data: 'code', name: 'code' },
                { data: 'name', name: 'name' },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return supportInfo(row); } },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: renderStatus },
                { data: 'updated_at', name: 'updated_at', render: formatDate },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return supportActions(row); } },
            ],
            language: datatableLanguage('Belum ada data master pendukung.'),
        });
    }

    function datatableLanguage(emptyText) {
        return {
            emptyTable: emptyText,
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
        };
    }

    function resetMedicineForm() {
        currentMedicineId = null;
        clearErrors($medicineForm);

        if (window.App?.numeric) {
            window.App.numeric.init($medicineForm[0]);
        }

        $medicineForm.find('input, select, textarea').each(function () {
            const $field = $(this);
            const name = $field.attr('name') || '';

            if ($field.is('[type="hidden"]')) {
                if ($field.is('[data-medicine-method]')) {
                    $field.val('POST');
                    return;
                }

                if ($field.is('[data-conversion-unit]')) {
                    $field.val('');
                    return;
                }

                if (/^unit_conversions\[\d+]\[status]$/.test(name)) {
                    $field.val('active');
                    return;
                }

                return;
            }

            if ($field.is('[type="checkbox"], [type="radio"]')) {
                $field.prop('checked', this.defaultChecked);
                return;
            }

            if ($field.is('[data-numeric-input]')) {
                setNumericValue($field, '');
                return;
            }

            if ($field.is('select')) {
                $field.prop('selectedIndex', 0);
                return;
            }

            $field.val('');
        });

        $medicineForm.attr('action', config.storeUrl);
        $medicineMethod.val('POST');
        $medicineForm.find('[name="status"]').val('active');
        $medicineForm.find('[name="product_type"]').val('medicine');
        $medicineForm.find('[name="allow_fraction_sale"][type="checkbox"]').prop('checked', true);
        $medicineForm.find('[name="uses_batch"][type="checkbox"], [name="uses_expiry"][type="checkbox"]').prop('checked', true);
        $medicineForm.find('[name="requires_prescription"][type="checkbox"]').prop('checked', false);
        $medicineForm.find('[name="tax_class"]').val('taxable');
        setMarginMode('auto');
        $medicineForm.find('[name="cost_reference_value"], [name="purchase_price"], [name="manual_cost_reference"], [name="selling_price"], [name="margin_percent"], [name="minimum_stock"], [name="maximum_stock"]').each(function () {
            setNumericValue($(this), 0);
        });
        $('[data-medicine-cost-reference-help]').text('Diambil dari pembelian, stok awal, atau referensi manual.');
        resetConversionFactors();
        syncProductTypeFields();
        updatePricingSimulation(false);
    }

    function fillMedicineForm(medicine) {
        currentMedicineId = medicine.id || null;

        if (window.App?.numeric) {
            window.App.numeric.init($medicineForm[0]);
        }

        const numericFields = [
            'cost_reference_value',
            'purchase_price',
            'manual_cost_reference',
            'selling_price',
            'margin_percent',
            'minimum_stock',
            'maximum_stock',
        ];

        Object.keys(medicine).forEach(function (key) {
            const $field = $medicineForm.find('[name="' + key + '"]');

            if (!$field.length) {
                return;
            }

            if ($field.is('[data-numeric-input]') || numericFields.includes(key)) {
                setNumericValue($field, medicine[key] ?? '');
                return;
            }

            if ($field.is('[type="checkbox"]')) {
                $field.prop('checked', Boolean(medicine[key]));
                return;
            }

            $field.val(medicine[key] ?? '');
        });

        setMarginMode(medicine.margin_mode || 'override', medicine.margin_mode_label);
        $('[data-medicine-cost-reference-help]').text(
            medicine.cost_reference?.source_label
                ? 'Sumber aktif: ' + medicine.cost_reference.source_label + (medicine.cost_reference.reference ? ' - ' + medicine.cost_reference.reference : '')
                : 'Belum ada cost reference aktif.'
        );
        fillMedicineConversions(medicine);
        renderPricingSimulation(medicine.pricing_simulation || {});
        syncProductTypeFields();
        updatePricingSimulation(false);
    }

    function loadMedicine(id, callback) {
        $.ajax({
            url: medicineUrl(id),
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

    function submitMedicine(event) {
        event.preventDefault();
        updateConversionUnits();
        clearErrors($medicineForm);
        setLoading($medicineForm, true);

        $.ajax({
            url: $medicineForm.attr('action'),
            method: 'POST',
            data: window.App?.numeric ? window.App.numeric.formData($medicineForm[0]) : new FormData($medicineForm[0]),
            processData: false,
            contentType: false,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                $medicineModal.addClass('hidden').removeClass('flex');
                medicineTable.ajax.reload(null, false);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($medicineForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($medicineForm, false);
            },
        });
    }

    function confirmMedicineDelete(id) {
        window.Swal.fire({
            title: 'Hapus produk?',
            text: 'Produk akan dipindahkan ke arsip.',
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
                url: medicineUrl(id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    medicineTable.ajax.reload(null, false);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function showMedicineDetail(medicine) {
        $('[data-medicine-detail-barcode]').text(medicine.barcode || '-');
        $('[data-medicine-detail-code]').text(medicine.code || '-');
        $('[data-medicine-detail-product-type]').text(medicine.product_type_label || '-');
        $('[data-medicine-detail-manufacturer-barcode]').text(medicine.manufacturer_barcode || '-');
        $('[data-medicine-detail-brand]').text(medicine.brand || '-');
        $('[data-medicine-detail-sub-category]').text(medicine.sub_category || '-');
        $('[data-medicine-detail-name]').text(medicine.name);
        $('[data-medicine-detail-generic-name]').text(medicine.generic_name || '-');
        $('[data-medicine-detail-category]').text(medicine.category || '-');
        $('[data-medicine-detail-group]').text((medicine.group || '-') + (medicine.group_requires_prescription ? ' (Wajib resep)' : ''));
        $('[data-medicine-detail-dosage-form]').text(medicine.dosage_form || '-');
        $('[data-medicine-detail-unit]').text(medicine.base_unit || medicine.unit || '-');
        $('[data-medicine-detail-purchase-unit]').text(medicine.purchase_unit || '-');
        $('[data-medicine-detail-selling-unit]').text(medicine.selling_unit || '-');
        $('[data-medicine-detail-fraction]').text(medicine.allow_fraction_sale ? 'Ya' : 'Tidak');
        $('[data-medicine-detail-uses-batch]').text(medicine.uses_batch ? 'Ya' : 'Tidak');
        $('[data-medicine-detail-uses-expiry]').text(medicine.uses_expiry ? 'Ya' : 'Tidak');
        $('[data-medicine-detail-requires-prescription]').text(medicine.requires_prescription || medicine.group_requires_prescription ? 'Ya' : 'Tidak');
        $('[data-medicine-detail-manufacturer]').text(medicine.manufacturer || '-');
        $('[data-medicine-detail-cost-reference]').text(medicine.cost_reference?.value_label || '-');
        $('[data-medicine-detail-cost-reference-source]').text(medicine.cost_reference?.source_label || '-');
        $('[data-medicine-detail-purchase-price]').text(formatCurrency(medicine.purchase_price));
        $('[data-medicine-detail-selling-price]').text(formatCurrency(medicine.selling_price));
        $('[data-medicine-detail-margin]').text(Number(medicine.margin_percent || 0) + '%');
        $('[data-medicine-detail-tax]').text(medicine.tax_class_label || '-');
        $('[data-medicine-detail-rack]').text(medicine.rack || '-');
        $('[data-medicine-detail-minimum-stock]').text(medicine.minimum_stock || 0);
        $('[data-medicine-detail-maximum-stock]').text(medicine.maximum_stock || 0);
        $('[data-medicine-detail-status]').text(medicine.status_label);
        $('[data-medicine-detail-notes]').text(medicine.notes || '-');
        renderCostReference(medicine.cost_reference || {});
        renderPricingTimeline(medicine.pricing_timeline || []);
        loadPurchaseTrace(medicine.id);
        $medicineDetailModal.removeClass('hidden').addClass('flex');
    }

    function renderCostReference(reference) {
        const detail = reference.detail || {};
        const supplier = [detail.supplier_code, detail.supplier_name].filter(Boolean).join(' - ') || detail.branch || '-';
        const invoice = reference.reference || detail.supplier_invoice_number || detail.opening_number || '-';
        const qty = (detail.quantity_label || detail.quantity || '-') + (detail.unit_symbol ? ' ' + detail.unit_symbol : '');
        const discount = detail.discount_amount_label
            ? detail.discount_amount_label + ' (' + Number(detail.discount_percent || 0) + '%)'
            : '-';
        const tax = detail.tax_amount_label
            ? detail.tax_amount_label + ' (' + Number(detail.tax_percent || 0) + '% ' + (detail.tax_mode || 'none') + ')'
            : '-';

        $('[data-medicine-cost-reference-value]').text(reference.value_label || '-');
        $('[data-medicine-cost-reference-source]').text(reference.source_label || '-');
        $('[data-medicine-cost-reference-date]').text(reference.date_label || '-');
        $('[data-medicine-cost-reference-reference]').text(reference.reference || '-');
        $('[data-medicine-cost-reference-detail-button]').text(reference.action_label || {
            purchase_history: 'Lihat Faktur',
            opening_stock: 'Buka Saldo Awal Stok',
            manual: 'Lihat Riwayat Manual',
        }[reference.source] || 'Lihat Detail');
        $('[data-medicine-cost-reference-badge]')
            .attr('class', reference.badge_class || 'rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs font-semibold text-slate-600')
            .text(reference.source_label || 'Belum Ada');
        $('[data-medicine-cost-detail-supplier]').text(supplier);
        $('[data-medicine-cost-detail-invoice]').text(invoice);
        $('[data-medicine-cost-detail-qty]').text(qty);
        $('[data-medicine-cost-detail-batch]').text(detail.batch_number || '-');
        $('[data-medicine-cost-detail-expired]').text(detail.expired_at_label || '-');
        $('[data-medicine-cost-detail-discount]').text(discount);
        $('[data-medicine-cost-detail-tax]').text(tax);
        $('[data-medicine-cost-detail-total]').text(detail.line_total_label || detail.inventory_value_label || '-');
        $('[data-medicine-cost-detail-notes]').text(detail.notes || detail.opening_source || '-');
        $('[data-medicine-cost-reference-detail]').addClass('hidden');
    }

    function renderPricingTimeline(timeline) {
        if (!timeline.length) {
            $('[data-medicine-pricing-timeline-empty]').removeClass('hidden');
            $('[data-medicine-pricing-timeline]').html('');
            return;
        }

        $('[data-medicine-pricing-timeline-empty]').addClass('hidden');
        $('[data-medicine-pricing-timeline]').html(timeline.map(function (item) {
            const current = item.is_current
                ? '<span class="rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">Current</span>'
                : '';

            return '<div class="rounded border border-slate-200 bg-white p-3">' +
                '<div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">' +
                '<div>' +
                '<div class="flex flex-wrap items-center gap-2">' +
                '<span class="' + escapeHtml(item.badge_class || '') + '">' + escapeHtml(item.source_label || '-') + '</span>' +
                current +
                '</div>' +
                '<p class="mt-2 text-sm font-semibold text-slate-900">' + escapeHtml(item.value_label || '-') + '</p>' +
                '<p class="mt-1 text-xs text-slate-500">' + escapeHtml(item.reference || '-') + (item.description ? ' - ' + escapeHtml(item.description) : '') + '</p>' +
                '</div>' +
                '<p class="text-xs font-semibold text-slate-500">' + escapeHtml(item.date_label || '-') + '</p>' +
                '</div>' +
                '</div>';
        }).join(''));
    }

    function resetPurchaseTrace() {
        $('[data-medicine-purchase-loading]').removeClass('hidden');
        $('[data-medicine-purchase-empty], [data-medicine-purchase-content], [data-medicine-last-purchase-detail], [data-medicine-purchase-history]').addClass('hidden');
        $('[data-medicine-purchase-history-body]').html('');
        $('[data-medicine-purchase-history-count]').text('0 transaksi');
    }

    function loadPurchaseTrace(medicineId) {
        resetPurchaseTrace();

        $.ajax({
            url: purchaseHistoryUrl(medicineId),
            method: 'GET',
            headers: { Accept: 'application/json' },
            success: function (response) {
                renderPurchaseTrace(response.data || {});
            },
            error: function (xhr) {
                $('[data-medicine-purchase-loading]').addClass('hidden');
                $('[data-medicine-purchase-empty]').removeClass('hidden').text((xhr.responseJSON || {}).message || 'Histori pembelian belum dapat dimuat.');
            },
        });
    }

    function renderPurchaseTrace(data) {
        const latest = data.latest || null;
        const history = data.history || [];

        $('[data-medicine-purchase-loading]').addClass('hidden');

        if (!latest) {
            $('[data-medicine-purchase-empty]').removeClass('hidden').text('Belum ada transaksi pembelian diterima untuk produk ini.');
            return;
        }

        $('[data-medicine-purchase-content]').removeClass('hidden');
        $('[data-medicine-last-purchase-price]').text(latest.unit_price_label || '-');
        $('[data-medicine-last-purchase-date]').text(latest.purchase_date_label || '-');
        $('[data-medicine-last-purchase-supplier]').text([latest.supplier_code, latest.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-medicine-last-purchase-invoice]').text(latest.invoice_number || '-');
        $('[data-medicine-last-purchase-qty]').text((latest.quantity_label || latest.quantity || '0') + (latest.unit_symbol ? ' ' + latest.unit_symbol : ''));

        renderLastPurchaseDetail(latest);
        renderPurchaseHistory(history);
    }

    function renderLastPurchaseDetail(latest) {
        $('[data-medicine-last-detail-invoice]').text(latest.invoice_number || '-');
        $('[data-medicine-last-detail-supplier]').text([latest.supplier_code, latest.supplier_name].filter(Boolean).join(' - ') || '-');
        $('[data-medicine-last-detail-date]').text(latest.purchase_date_label || '-');
        $('[data-medicine-last-detail-qty]').text((latest.quantity_label || latest.quantity || '0') + (latest.unit_symbol ? ' ' + latest.unit_symbol : ''));
        $('[data-medicine-last-detail-price]').text(latest.unit_price_label || '-');
        $('[data-medicine-last-detail-discount]').text((latest.discount_amount_label || '-') + ' (' + Number(latest.discount_percent || 0) + '%)');
        $('[data-medicine-last-detail-tax]').text((latest.tax_amount_label || '-') + ' (' + Number(latest.tax_percent || 0) + '% ' + (latest.tax_mode || 'none') + ')');
        $('[data-medicine-last-detail-batch]').text(latest.batch_number || '-');
        $('[data-medicine-last-detail-expired]').text(latest.expired_at_label || '-');
        $('[data-medicine-last-detail-total]').text(latest.grand_total_label || latest.line_total_label || '-');
    }

    function renderPurchaseHistory(history) {
        const rows = history.map(function (item) {
            const qty = (item.quantity_label || item.quantity || '0') + (item.unit_symbol ? ' ' + item.unit_symbol : '');

            return '<tr class="border-b border-gray-100">' +
                '<td class="px-2 py-2">' + escapeHtml(item.purchase_date_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml([item.supplier_code, item.supplier_name].filter(Boolean).join(' - ') || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.invoice_number || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(qty) + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.unit_price_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.discount_amount_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.tax_amount_label || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.batch_number || '-') + '</td>' +
                '<td class="px-2 py-2">' + escapeHtml(item.expired_at_label || '-') + '</td>' +
                '</tr>';
        });

        $('[data-medicine-purchase-history-body]').html(rows.join('') || '<tr><td colspan="9" class="px-2 py-3 text-gray-500">Belum ada histori pembelian.</td></tr>');
        $('[data-medicine-purchase-history-count]').text(history.length + ' transaksi');
    }

    function resetSupportForm() {
        clearErrors($supportForm);
        $supportForm[0].reset();
        $supportForm.attr('action', supportUrl(currentSupportType));
        $supportMethod.val('POST');
        $supportForm.find('[name="status"]').val('active');
        setSupportFields();
    }

    function setSupportFields() {
        $('[data-support-extra]').addClass('hidden');
        $('[data-support-extra-input]').prop('disabled', true);
        $('[data-support-extra="' + currentSupportType + '"]').removeClass('hidden');
        $('[data-support-extra-input="' + currentSupportType + '"]').prop('disabled', false);
    }

    function fillSupportForm(row) {
        $supportForm.find('[name="code"]').val(row.code);
        $supportForm.find('[name="name"]').val(row.name);
        $supportForm.find('[name="description"]').val(row.description || '');
        $supportForm.find('[name="status"]').val(row.status);
        $supportForm.find('[name="requires_prescription"][type="checkbox"]').prop('checked', Boolean(row.requires_prescription));
        $supportForm.find('[name="symbol"]').val(row.symbol || '');
        $supportForm.find('[name="phone"]').val(row.phone || '');
        $supportForm.find('[name="email"]').val(row.email || '');
        $supportForm.find('[name="address"]').val(row.address || '');
    }

    function loadSupport(id, callback) {
        $.ajax({
            url: supportUrl(currentSupportType, id),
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

    function submitSupport(event) {
        event.preventDefault();
        clearErrors($supportForm);
        setLoading($supportForm, true);

        $.ajax({
            url: $supportForm.attr('action'),
            method: 'POST',
            data: $supportForm.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                $supportModal.addClass('hidden').removeClass('flex');
                supportTable.ajax.reload(null, false);
                refreshDependentProductSelects(currentSupportType);
            },
            error: function (xhr) {
                const response = xhr.responseJSON || {};

                if (xhr.status === 422) {
                    showErrors($supportForm, response.errors);
                    notifyError(response.message || 'Periksa kembali data yang diisi.');
                    return;
                }

                notifyError(response.message);
            },
            complete: function () {
                setLoading($supportForm, false);
            },
        });
    }

    function confirmSupportDelete(id) {
        window.Swal.fire({
            title: 'Hapus master pendukung?',
            text: 'Data akan dipindahkan ke arsip.',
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
                url: supportUrl(currentSupportType, id),
                method: 'DELETE',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    supportTable.ajax.reload(null, false);
                    refreshDependentProductSelects(currentSupportType);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    $(function () {
        initMedicineTable();
        initSupportTable();
        setSupportFields();

        $('[data-medicine-tab]').on('click', function () {
            const tab = $(this).data('medicine-tab');

            $('[data-medicine-tab]').removeClass('bg-blue-50 text-blue-700').addClass('text-gray-700 hover:bg-gray-50');
            $(this).addClass('bg-blue-50 text-blue-700').removeClass('text-gray-700 hover:bg-gray-50');
            $('[data-medicine-panel]').addClass('hidden');
            $('[data-medicine-panel="' + tab + '"]').removeClass('hidden');
        });

        $('#medicine-status-filter, #medicine-category-filter, #medicine-group-filter').on('change', function () {
            medicineTable.ajax.reload();
        });

        $('#medicine-support-status-filter').on('change', function () {
            supportTable.ajax.reload();
        });

        $('[data-support-type]').on('change', function () {
            currentSupportType = $(this).val();
            setSupportFields();
            initSupportTable();
        });

        $('[data-medicine-create]').on('click', function () {
            resetMedicineForm();
            $('[data-medicine-modal-title]').text('Tambah Produk');
            $medicineModal.removeClass('hidden').addClass('flex');
        });

        $('[data-medicine-close]').on('click', function () {
            $medicineModal.addClass('hidden').removeClass('flex');
        });

        $('[data-medicine-detail-close]').on('click', function () {
            $medicineDetailModal.addClass('hidden').removeClass('flex');
        });

        $('[data-medicine-last-purchase-detail-button]').on('click', function () {
            $('[data-medicine-last-purchase-detail]').toggleClass('hidden');
        });

        $('[data-medicine-purchase-history-button]').on('click', function () {
            $('[data-medicine-purchase-history]').toggleClass('hidden');
        });

        $('[data-medicine-cost-reference-detail-button]').on('click', function () {
            $('[data-medicine-cost-reference-detail]').toggleClass('hidden');
        });

        $('[data-support-create]').on('click', function () {
            resetSupportForm();
            $('[data-support-modal-title]').text('Tambah ' + supportLabel(currentSupportType));
            $supportModal.removeClass('hidden').addClass('flex');
        });

        $('[data-support-close]').on('click', function () {
            $supportModal.addClass('hidden').removeClass('flex');
        });

        $medicineForm.on('submit', submitMedicine);
        $medicineForm.on('change', '[name="medicine_unit_id"], [name="purchase_unit_id"], [name="selling_unit_id"]', updateConversionUnits);
        $medicineForm.on('change', '[name="product_type"]', syncProductTypeFields);
        $supportForm.on('submit', submitSupport);
        $medicineForm.on('change', '[name="classification"]', function () {
            schedulePricingSimulation(true);
        });
        $medicineForm.find('[name="cost_reference_value"], [name="manual_cost_reference"], [name="tax_class"]').on('input change', function () {
            schedulePricingSimulation(true);
        });
        $medicineForm.find('[name="margin_percent"]').on('input change', function () {
            if (! isApplyingPricingSimulation) {
                setMarginMode('override');
            }

            schedulePricingSimulation(true);
        });
        $medicineForm.find('[name="selling_price"]').on('input', function () {
            schedulePricingSimulation(false);
        });
        $('[data-medicine-margin-auto-button]').on('click', function () {
            setMarginMode('auto');
            updatePricingSimulation(true);
        });

        $('#medicines-table').on('click', '[data-medicine-edit]', function () {
            const id = $(this).data('medicine-edit');

            loadMedicine(id, function (medicine) {
                resetMedicineForm();
                $medicineForm.attr('action', medicineUrl(id));
                $medicineMethod.val('PUT');
                fillMedicineForm(medicine);
                $('[data-medicine-modal-title]').text('Edit Produk');
                $medicineModal.removeClass('hidden').addClass('flex');
            });
        });

        $('#medicines-table').on('click', '[data-medicine-detail]', function () {
            loadMedicine($(this).data('medicine-detail'), showMedicineDetail);
        });

        $('#medicines-table').on('click', '[data-medicine-delete]', function () {
            confirmMedicineDelete($(this).data('medicine-delete'));
        });

        $('#medicine-supports-table').on('click', '[data-support-edit]', function () {
            const id = $(this).data('support-edit');

            loadSupport(id, function (row) {
                resetSupportForm();
                $supportForm.attr('action', supportUrl(currentSupportType, id));
                $supportMethod.val('PUT');
                fillSupportForm(row);
                $('[data-support-modal-title]').text('Edit ' + supportLabel(currentSupportType));
                $supportModal.removeClass('hidden').addClass('flex');
            });
        });

        $('#medicine-supports-table').on('click', '[data-support-delete]', function () {
            confirmSupportDelete($(this).data('support-delete'));
        });
    });
});
