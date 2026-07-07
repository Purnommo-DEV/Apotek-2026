import './bootstrap';

import $ from 'jquery';
import 'datatables.net-dt';
import 'datatables.net-dt/css/dataTables.dataTables.css';
import select2 from 'select2';
import 'select2/dist/css/select2.css';
import Swal from 'sweetalert2';
import toastr from 'toastr';
import 'toastr/build/toastr.min.css';
import Chart from 'chart.js/auto';
import AutoNumeric from 'autonumeric';

window.$ = window.jQuery = $;
select2($);
window.Swal = Swal;
window.toastr = toastr;
window.Chart = Chart;
window.AutoNumeric = AutoNumeric;

window.App = window.App || {};

toastr.options = {
    closeButton: true,
    progressBar: true,
    positionClass: 'toast-top-right',
    timeOut: 3500,
};

const defaultFormatting = {
    locale: 'id-ID',
    timezone: 'Asia/Jakarta',
    currency: 'IDR',
    currencySymbol: 'Rp',
    currencyPosition: 'before',
    decimalDigits: 0,
    thousandsSeparator: '.',
    decimalSeparator: ',',
    dateFormat: 'd/m/Y',
    timeFormat: 'H:i',
    dateTimeFormat: 'd/m/Y H:i',
};

window.App.formatting = { ...defaultFormatting, ...(window.App.formatting || {}) };

window.App.escapeHtml = function (value) {
    const element = document.createElement('div');
    element.textContent = value == null ? '' : String(value);

    return element.innerHTML;
};

window.App.formatNumber = function (value, digits = null) {
    const config = window.App.formatting;
    const numeric = Number(value || 0);
    const fixedDigits = digits === null ? Number(config.decimalDigits || 0) : digits;
    const parts = numeric.toFixed(fixedDigits).split('.');

    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, config.thousandsSeparator || '.');

    return parts.length > 1 ? parts.join(config.decimalSeparator || ',') : parts[0];
};

window.App.formatCurrency = function (value, digits = null) {
    const config = window.App.formatting;
    const formatted = window.App.formatNumber(value, digits);
    const symbol = config.currencySymbol || 'Rp';

    return config.currencyPosition === 'after'
        ? `${formatted} ${symbol}`.trim()
        : `${symbol} ${formatted}`.trim();
};

window.App.formatDateTime = function (value, options = {}) {
    if (!value) {
        return '-';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '-';
    }

    return new Intl.DateTimeFormat(window.App.formatting.locale || 'id-ID', {
        timeZone: window.App.formatting.timezone || 'Asia/Jakarta',
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: options.dateOnly ? undefined : '2-digit',
        minute: options.dateOnly ? undefined : '2-digit',
    }).format(date);
};

window.App.formatDate = function (value) {
    return window.App.formatDateTime(value, { dateOnly: true });
};

window.App.formatPhone = function (value) {
    const digits = String(value || '').replace(/\D+/g, '');

    if (!digits) {
        return '-';
    }

    if (digits.startsWith('62')) {
        return `+${digits}`;
    }

    return digits.startsWith('0') ? `+62${digits.slice(1)}` : digits;
};

const numericSelector = 'input[data-numeric-input], input[type="number"]:not([data-numeric-disabled])';
const moneyNamePattern = /(amount|cash|price|fee|total|balance|debt|receivable|payment|paid|cost|salary|bonus|deduction|limit|minimum_purchase|opening_cash|expected_cash|actual_cash|service_fee)/i;

function decimalPlacesFromStep(step) {
    if (!step || step === 'any' || !step.includes('.')) {
        return step === 'any' ? 2 : 0;
    }

    return step.split('.')[1].length;
}

function escapeRegExp(value) {
    return String(value).replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function inferNumericDecimals(input) {
    if (input.dataset.numericDecimals !== undefined && input.dataset.numericDecimals !== '') {
        return Number(input.dataset.numericDecimals || 0);
    }

    const name = input.getAttribute('name') || '';

    if (moneyNamePattern.test(name) && !name.includes('percent')) {
        return 0;
    }

    return decimalPlacesFromStep(input.getAttribute('step') || '');
}

function numericOptions(input) {
    const config = window.App.formatting;
    const decimals = inferNumericDecimals(input);
    const name = input.getAttribute('name') || '';
    const isPercentInput = name.includes('percent');
    const decimalCharacter = isPercentInput ? '.' : (config.decimalSeparator || ',');
    const digitGroupSeparator = isPercentInput ? '' : (config.thousandsSeparator || '.');
    const options = {
        digitGroupSeparator,
        decimalCharacter,
        decimalPlaces: decimals,
        decimalPlacesRawValue: decimals,
        decimalPlacesShownOnFocus: decimals,
        decimalPlacesShownOnBlur: decimals,
        allowDecimalPadding: false,
        currencySymbol: '',
        emptyInputBehavior: 'null',
        formatOnPageLoad: true,
        modifyValueOnWheel: false,
        selectOnFocus: false,
        showWarnings: false,
        unformatOnSubmit: true,
        watchExternalChanges: true,
    };

    const alternativeDecimal = options.decimalCharacter === ',' ? '.' : ',';
    if (alternativeDecimal !== options.digitGroupSeparator) {
        options.decimalCharacterAlternative = alternativeDecimal;
    }

    const min = input.getAttribute('min');
    const max = input.getAttribute('max');
    if (min !== null && min !== '') {
        options.minimumValue = decimals === 0 && Number(min) > 0 && Number(min) < 1 ? '0' : min;
    }
    if (max !== null && max !== '') {
        options.maximumValue = max;
    }

    return options;
}

function resolveNumericElement(target) {
    if (!target) {
        return null;
    }

    if (target.jquery) {
        return target.get(0) || null;
    }

    if (typeof target === 'string') {
        return document.querySelector(target);
    }

    return target.nodeType === Node.ELEMENT_NODE ? target : null;
}

function isNumericInput(input) {
    return input instanceof HTMLInputElement && input.matches(numericSelector) && input.type !== 'hidden';
}

function parseFormattedNumber(value) {
    const config = window.App.formatting;
    const thousands = config.thousandsSeparator || '.';
    const decimal = config.decimalSeparator || ',';
    let normalized = String(value ?? '').trim();

    if (!normalized) {
        return '';
    }

    normalized = normalized
        .replace(new RegExp(escapeRegExp(thousands), 'g'), '')
        .replace(decimal, '.')
        .replace(/[^0-9.-]/g, '');

    return normalized;
}

function getNumericInstance(input) {
    if (!input || !window.AutoNumeric?.isManagedByAutoNumeric(input)) {
        return null;
    }

    return window.AutoNumeric.getAutoNumericElement(input);
}

function getNumericRaw(target) {
    const input = resolveNumericElement(target);
    const instance = getNumericInstance(input);

    if (instance) {
        return instance.getNumericString() ?? '';
    }

    return parseFormattedNumber(input?.value || '');
}

function getNumericNumber(target) {
    const raw = getNumericRaw(target);
    const numeric = Number(raw || 0);

    return Number.isFinite(numeric) ? numeric : 0;
}

function setNumericValue(target, value) {
    const input = resolveNumericElement(target);

    if (!input) {
        return;
    }

    const instance = getNumericInstance(input);
    if (instance) {
        instance.set(value ?? '');
        return;
    }

    input.value = value ?? '';
}

function initNumericInputs(root = document) {
    const nodes = [];
    const rootElement = resolveNumericElement(root) || document;

    if (isNumericInput(rootElement)) {
        nodes.push(rootElement);
    }

    if (rootElement.querySelectorAll) {
        nodes.push(...rootElement.querySelectorAll(numericSelector));
    }

    nodes.forEach((input) => {
        if (!isNumericInput(input) || window.AutoNumeric.isManagedByAutoNumeric(input)) {
            return;
        }

        input.dataset.numericInput = 'true';
        input.dataset.originalType = input.dataset.originalType || input.type;
        input.type = 'text';
        input.inputMode = inferNumericDecimals(input) > 0 ? 'decimal' : 'numeric';
        input.autocomplete = input.autocomplete || 'off';

        try {
            new AutoNumeric(input, null, numericOptions(input));
        } catch (error) {
            console.warn('AutoNumeric init failed for', input.name || input.id || input, error);
        }
    });
}

function numericValuesByName(elements) {
    const values = {};

    $(elements).find(numericSelector).addBack(numericSelector).each(function () {
        if (!this.name || this.disabled) {
            return;
        }

        values[this.name] = values[this.name] || [];
        values[this.name].push(getNumericRaw(this));
    });

    return values;
}

function numericFormData(form) {
    initNumericInputs(form);

    const formData = new FormData(form);
    $(form).find(numericSelector).each(function () {
        if (!this.name || this.disabled) {
            return;
        }

        formData.set(this.name, getNumericRaw(this));
    });

    return formData;
}

const numericApi = {
    init: initNumericInputs,
    raw: getNumericRaw,
    number: getNumericNumber,
    set: setNumericValue,
    formData: numericFormData,
};

window.App.numeric = numericApi;
window.AppNumeric = numericApi;

const originalSerializeArray = $.fn.serializeArray;
$.fn.serializeArray = function () {
    initNumericInputs(this);
    const rawByName = numericValuesByName(this);

    return originalSerializeArray.call(this).map((item) => {
        if (!Object.prototype.hasOwnProperty.call(rawByName, item.name)) {
            return item;
        }

        return {
            ...item,
            value: rawByName[item.name].shift() ?? '',
        };
    });
};

if ($.ajaxSetup) {
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': window.App.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'application/json',
        },
    });
}

if ($.fn.dataTable) {
    $.fn.dataTable.ext.errMode = 'none';
    $.extend(true, $.fn.dataTable.defaults, {
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        language: {
            emptyTable: 'Belum ada data yang tersedia.',
            info: 'Menampilkan _START_ sampai _END_ dari _TOTAL_ data',
            infoEmpty: 'Menampilkan 0 data',
            infoFiltered: '(difilter dari _MAX_ total data)',
            lengthMenu: 'Tampilkan _MENU_',
            loadingRecords: 'Memuat data...',
            processing: 'Memuat data...',
            search: 'Cari',
            zeroRecords: 'Data tidak ditemukan.',
            paginate: {
                first: 'Awal',
                last: 'Akhir',
                next: 'Berikutnya',
                previous: 'Sebelumnya',
            },
        },
    });
}

function ready(callback) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback, { once: true });
        return;
    }

    callback();
}

function initClock() {
    const nodes = document.querySelectorAll('[data-current-time]');
    if (!nodes.length) {
        return;
    }

    const formatter = new Intl.DateTimeFormat('id-ID', {
        weekday: 'short',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });

    const render = () => {
        const value = formatter.format(new Date()).replace('.', ':');
        nodes.forEach((node) => {
            node.textContent = value;
        });
    };

    render();
    window.setInterval(render, 30000);
}

function initSidebar() {
    const sidebar = document.querySelector('[data-sidebar]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');
    const openButtons = document.querySelectorAll('[data-sidebar-toggle]');
    const closeButtons = document.querySelectorAll('[data-sidebar-close]');

    const setOpen = (open) => {
        sidebar?.classList.toggle('is-open', open);
        backdrop?.classList.toggle('is-open', open);
        document.body.classList.toggle('overflow-hidden', open);
    };

    openButtons.forEach((button) => button.addEventListener('click', () => setOpen(true)));
    closeButtons.forEach((button) => button.addEventListener('click', () => setOpen(false)));
    backdrop?.addEventListener('click', () => setOpen(false));
    sidebar?.querySelectorAll('a[href]').forEach((link) => {
        link.addEventListener('click', () => setOpen(false));
    });

    document.querySelectorAll('[data-nav-group]').forEach((group) => {
        const key = group.getAttribute('data-nav-group-key');
        const button = group.querySelector('[data-nav-group-toggle]');
        const hasActiveItem = group.querySelector('.app-sidebar-link.is-active');
        const savedState = key ? window.localStorage.getItem(`nav:${key}`) : null;

        if (savedState === 'collapsed' && !hasActiveItem) {
            group.classList.add('is-collapsed');
            button?.setAttribute('aria-expanded', 'false');
        } else {
            button?.setAttribute('aria-expanded', 'true');
        }

        button?.addEventListener('click', () => {
            const collapsed = group.classList.toggle('is-collapsed');
            button.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            if (key) {
                window.localStorage.setItem(`nav:${key}`, collapsed ? 'collapsed' : 'open');
            }
        });
    });
}

function initGlobalSearch() {
    const inputs = document.querySelectorAll('[data-global-search]');
    const items = Array.isArray(window.App?.navItems) ? window.App.navItems : [];

    if (!inputs.length || !items.length) {
        return;
    }

    const closeAll = () => {
        document.querySelectorAll('[data-global-search-panel]').forEach((panel) => {
            panel.classList.remove('is-open');
        });
    };

    const render = (input) => {
        const panel = input.parentElement?.querySelector('[data-global-search-panel]');
        if (!panel) {
            return;
        }

        const term = input.value.trim().toLowerCase();
        const matches = items
            .filter((item) => !term || `${item.label} ${item.group}`.toLowerCase().includes(term))
            .slice(0, 8);

        panel.innerHTML = matches.length
            ? matches.map((item) => (
                `<a class="app-search-item" href="${window.App.escapeHtml(item.url)}">` +
                    `<span>${window.App.escapeHtml(item.label)}</span>` +
                    `<span class="text-xs font-semibold text-slate-400">${window.App.escapeHtml(item.group)}</span>` +
                '</a>'
            )).join('')
            : '<div class="px-3 py-4 text-sm font-medium text-slate-500">Tidak ada menu yang cocok.</div>';

        panel.classList.add('is-open');
    };

    inputs.forEach((input) => {
        input.addEventListener('focus', () => render(input));
        input.addEventListener('input', () => render(input));
        input.addEventListener('keydown', (event) => {
            const panel = input.parentElement?.querySelector('[data-global-search-panel]');

            if (event.key === 'Escape') {
                panel?.classList.remove('is-open');
                input.blur();
            }

            if (event.key === 'Enter') {
                const first = panel?.querySelector('a');
                if (first) {
                    window.location.href = first.href;
                }
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            const visibleInput = Array.from(inputs).find((input) => input.offsetParent !== null) || inputs[0];
            visibleInput.focus();
        }
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.app-global-search')) {
            closeAll();
        }
    });
}

function initEnterpriseUI() {
    initNumericInputs();
    initClock();
    initSidebar();
    initGlobalSearch();

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    initNumericInputs(node);
                }
            });
        });
    });

    if (document.body) {
        observer.observe(document.body, { childList: true, subtree: true });
    }
}

ready(initEnterpriseUI);

window.dispatchEvent(new Event('app:ready'));
