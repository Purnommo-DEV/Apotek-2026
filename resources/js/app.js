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

window.App.friendlyMessage = function (message, fallback = 'Terjadi kendala. Silakan coba lagi.') {
    const value = String(message || '').trim();

    if (!value) {
        return fallback;
    }

    const requiredField = value.match(/^The (.+) field is required\.?$/i);
    if (requiredField) {
        return `${requiredField[1].replaceAll('_', ' ')} wajib diisi.`;
    }

    const invalidDate = value.match(/^The (.+) field must be a valid date\.?$/i);
    if (invalidDate) {
        return `${invalidDate[1].replaceAll('_', ' ')} harus berupa tanggal yang valid.`;
    }

    if (/validation failed|must be present|is required/i.test(value)) {
        return 'Data belum dapat disimpan. Periksa kembali kolom yang ditandai.';
    }

    const replacements = [
        [/unauthenticated|unauthorized|forbidden/i, 'Anda tidak memiliki akses untuk melakukan tindakan ini.'],
        [/not found/i, 'Data yang diminta tidak ditemukan.'],
        [/already exists|has already been taken/i, 'Data dengan nilai yang sama sudah tersedia.'],
        [/too many requests/i, 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.'],
        [/server error|internal server error/i, 'Sistem sedang mengalami kendala. Silakan coba lagi.'],
    ];

    const match = replacements.find(([pattern]) => pattern.test(value));

    return match ? match[1] : value;
};

toastr.options = {
    closeButton: true,
    progressBar: true,
    positionClass: 'toast-top-right',
    timeOut: 3500,
};

const toastTitles = {
    success: 'Berhasil',
    warning: 'Perhatian',
    info: 'Informasi',
    error: 'Terjadi Kendala',
};

Object.keys(toastTitles).forEach((type) => {
    const original = toastr[type].bind(toastr);
    toastr[type] = function (message, title, options) {
        const content = type === 'error' ? window.App.friendlyMessage(message) : message;
        return original(content, title || toastTitles[type], options);
    };
});

const originalSwalFire = Swal.fire.bind(Swal);
Swal.fire = function (...args) {
    if (args[0] && typeof args[0] === 'object' && args[0].showCancelButton) {
        const options = { ...args[0] };
        const destructive = /hapus|delete|batalkan|cancel|tolak|reject|void/i.test(`${options.title || ''} ${options.text || ''}`);
        options.icon = options.icon || 'question';
        options.cancelButtonText = options.cancelButtonText || 'Batal';
        options.confirmButtonText = options.confirmButtonText || (destructive ? 'Ya, lanjutkan' : 'Konfirmasi');
        options.focusCancel = options.focusCancel ?? destructive;
        options.reverseButtons = options.reverseButtons ?? true;
        options.footer = options.footer || '<span class="text-xs text-slate-500">Pilih Batal untuk menutup konfirmasi tanpa mengubah data atau status proses.</span>';
        args[0] = options;
    }

    return originalSwalFire(...args);
};

window.App.confirmAction = function (options = {}) {
    return Swal.fire({
        title: options.title || 'Konfirmasi tindakan',
        text: options.text || 'Pastikan data sudah benar sebelum melanjutkan.',
        icon: options.icon || 'question',
        showCancelButton: true,
        confirmButtonText: options.confirmText || 'Ya, lanjutkan',
        cancelButtonText: options.cancelText || 'Batal',
        confirmButtonColor: options.confirmButtonColor || '#059669',
    });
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
        overrideMinMaxLimits: 'invalid',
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

const pendingMutationRequests = new Map();
let pendingActionButton = null;

function setGlobalProgress(active) {
    const progress = document.querySelector('[data-app-progress]');
    progress?.classList.toggle('is-active', active);
    progress?.setAttribute('aria-hidden', active ? 'false' : 'true');
    document.body?.setAttribute('aria-busy', active ? 'true' : 'false');
}

function setActionButtonLoading(button, loading) {
    if (!button || !(button instanceof HTMLButtonElement) || (!button.dataset.loadingText && button.type !== 'submit')) {
        return;
    }

    if (loading) {
        button.dataset.hardeningOriginalText = button.dataset.hardeningOriginalText || button.textContent.trim();
        button.classList.add('is-loading');
        button.disabled = true;
        if (button.dataset.loadingText) {
            button.textContent = button.dataset.loadingText;
        }
        return;
    }

    button.classList.remove('is-loading');
    button.disabled = false;
    if (button.dataset.hardeningOriginalText) {
        button.textContent = button.dataset.hardeningOriginalText;
        delete button.dataset.hardeningOriginalText;
    }
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (button) {
        pendingActionButton = button;
    }
}, true);

document.addEventListener('submit', (event) => {
    if (event.submitter instanceof HTMLButtonElement) {
        pendingActionButton = event.submitter;
    }
}, true);

$(document)
    .on('ajaxStart', function () {
        setGlobalProgress(true);
        setActionButtonLoading(pendingActionButton, true);
    })
    .on('ajaxStop', function () {
        window.setTimeout(() => setGlobalProgress(false), 160);
        setActionButtonLoading(pendingActionButton, false);
        pendingActionButton = null;
    })
    .on('ajaxSend', function (_event, xhr, settings) {
        const method = String(settings.type || settings.method || 'GET').toUpperCase();
        if (['GET', 'HEAD', 'OPTIONS'].includes(method)) {
            return;
        }

        const key = `${method}:${String(settings.url || '').split('?')[0]}`;
        if (pendingMutationRequests.has(key)) {
            xhr.responseJSON = { message: 'Permintaan yang sama masih diproses. Tunggu hingga selesai.' };
            xhr.abort('duplicate');
            return;
        }

        pendingMutationRequests.set(key, xhr);
        xhr.always(() => {
            if (pendingMutationRequests.get(key) === xhr) {
                pendingMutationRequests.delete(key);
            }
        });
    });

function tableLabel(table) {
    const heading = table.closest('section')?.querySelector('h2, h3, h4');
    if (heading?.textContent.trim()) {
        return heading.textContent.trim();
    }

    return String(table.id || 'data')
        .replace(/-table(s)?$/i, '')
        .replaceAll('-', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());
}

function visibleCreateAction(table) {
    let scope = table.closest('section') || table.parentElement;
    while (scope && scope.matches('main, [data-app-root]') === false) {
        const action = Array.from(scope.querySelectorAll('button, a')).find((element) => {
            const label = element.textContent.trim();
            return /^(Tambah|Buat|Registrasi|Catat|Buka)\b/i.test(label)
                && !element.closest('table')
                && element.offsetParent !== null
                && !element.disabled;
        });
        if (action) {
            return action;
        }
        scope = scope.parentElement;
    }

    return null;
}

function dataTableState(table, state, filtered = false) {
    const wrapper = table.closest('.dt-container');
    if (!wrapper) {
        return;
    }

    let panel = wrapper.querySelector(':scope > [data-datatable-state]');
    if (!panel) {
        panel = document.createElement('div');
        panel.dataset.datatableState = 'true';
        const tableLayout = wrapper.querySelector('.dt-layout-table');
        wrapper.insertBefore(panel, tableLayout || wrapper.firstChild);
    }

    wrapper.classList.toggle('is-loading', state === 'loading');
    wrapper.classList.toggle('is-empty', state === 'empty');
    wrapper.classList.toggle('is-error', state === 'error');
    panel.replaceChildren();

    if (!state) {
        panel.hidden = true;
        return;
    }

    panel.hidden = false;
    if (state === 'loading') {
        panel.className = 'ui-table-skeleton';
        panel.setAttribute('role', 'status');
        panel.setAttribute('aria-label', 'Memuat data');
        for (let index = 0; index < 5; index += 1) {
            const row = document.createElement('span');
            row.className = 'ui-skeleton';
            panel.appendChild(row);
        }
        return;
    }

    panel.className = `ui-empty-state ${state === 'error' ? 'ui-empty-state-error' : ''}`;
    panel.setAttribute('role', state === 'error' ? 'alert' : 'status');

    const icon = document.createElement('span');
    icon.className = 'ui-empty-state-icon';
    icon.textContent = state === 'error' ? '!' : filtered ? '0' : '+';
    const title = document.createElement('p');
    title.className = 'ui-empty-state-title';
    title.textContent = state === 'error'
        ? 'Data belum dapat dimuat'
        : filtered ? 'Data tidak ditemukan' : `Belum ada ${tableLabel(table)}`;
    const description = document.createElement('p');
    description.className = 'ui-empty-state-description';
    description.textContent = state === 'error'
        ? 'Periksa koneksi lalu muat ulang data.'
        : filtered ? 'Ubah kata kunci atau filter untuk melihat hasil lain.' : 'Belum ada data untuk ditampilkan pada halaman ini.';
    panel.append(icon, title, description);

    const action = state === 'empty' && !filtered ? visibleCreateAction(table) : null;
    if (action) {
        const proxy = document.createElement('button');
        proxy.type = 'button';
        proxy.className = 'ui-empty-state-action';
        proxy.textContent = action.textContent.trim();
        proxy.addEventListener('click', () => action.click());
        panel.appendChild(proxy);
    }
}

$(document)
    .on('processing.dt', 'table.dataTable', function (_event, _settings, processing) {
        if (processing) {
            dataTableState(this, 'loading');
        }
    })
    .on('draw.dt', 'table.dataTable', function () {
        const api = $(this).DataTable();
        const info = api.page.info();
        dataTableState(this, info.recordsDisplay === 0 ? 'empty' : null, info.recordsTotal > 0);
    })
    .on('dt-error.dt error.dt', 'table.dataTable', function () {
        dataTableState(this, 'error');
        toastr.error('Data belum dapat dimuat. Periksa koneksi lalu coba lagi.');
    });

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

function storageValue(key) {
    try {
        return window.localStorage.getItem(key);
    } catch (_error) {
        return null;
    }
}

function setStorageValue(key, value) {
    try {
        window.localStorage.setItem(key, value);
    } catch (_error) {
        // Local storage can be unavailable in private browsing contexts.
    }
}

function initGuidedInterface() {
    const page = window.App?.page || {};
    const helpPanel = document.querySelector('[data-help-panel]');
    const helpBackdrop = document.querySelector('[data-help-backdrop]');
    const helpButtons = document.querySelectorAll('[data-help-toggle]');
    const closeButton = document.querySelector('[data-help-close]');

    const setHelpOpen = (open) => {
        helpPanel?.classList.toggle('is-open', open);
        helpBackdrop?.classList.toggle('is-open', open);
        helpPanel?.setAttribute('aria-hidden', open ? 'false' : 'true');
        helpButtons.forEach((button) => button.setAttribute('aria-expanded', open ? 'true' : 'false'));
        document.body.classList.toggle('overflow-hidden', open);
    };

    helpButtons.forEach((button) => button.addEventListener('click', () => setHelpOpen(true)));
    closeButton?.addEventListener('click', () => setHelpOpen(false));
    helpBackdrop?.addEventListener('click', () => setHelpOpen(false));

    const onboarding = document.querySelector('[data-onboarding-panel]');
    const onboardingKey = `ux:onboarding:${page.key || window.location.pathname}`;
    const setOnboardingVisible = (visible) => onboarding?.classList.toggle('hidden', !visible);

    if (onboarding) {
        setOnboardingVisible(storageValue(onboardingKey) !== 'dismissed');
        onboarding.querySelector('[data-onboarding-dismiss]')?.addEventListener('click', () => {
            setStorageValue(onboardingKey, 'dismissed');
            setOnboardingVisible(false);
        });
        document.querySelector('[data-onboarding-show]')?.addEventListener('click', () => {
            setStorageValue(onboardingKey, 'visible');
            setOnboardingVisible(true);
            setHelpOpen(false);
        });
    }

    document.querySelectorAll('[data-disabled-reason]').forEach((element) => {
        const reason = element.getAttribute('data-disabled-reason');
        if (!reason) {
            return;
        }

        element.setAttribute('title', reason);
        element.setAttribute('aria-label', `${element.getAttribute('aria-label') || element.textContent.trim()}. ${reason}`);
    });

    document.querySelectorAll('[data-tooltip]').forEach((element) => {
        const tooltip = element.getAttribute('data-tooltip');
        if (tooltip && !element.getAttribute('aria-description')) {
            element.setAttribute('aria-description', tooltip);
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setHelpOpen(false);
        }
    });
}

function modalCloseButton(modal) {
    return Array.from(modal.querySelectorAll('button')).find((button) => (
        Array.from(button.attributes).some((attribute) => attribute.name.startsWith('data-') && attribute.name.endsWith('-close'))
    ));
}

function focusableElements(container) {
    return Array.from(container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
        .filter((element) => element.offsetParent !== null);
}

function initDialogKeyboard() {
    const modalSelector = '[class*="fixed"][class*="inset-0"]';
    const previousFocus = new WeakMap();

    const prepareModal = (modal) => {
        if (modal.classList.contains('hidden') || modal.offsetParent === null) {
            return;
        }

        modal.setAttribute('role', modal.getAttribute('role') || 'dialog');
        modal.setAttribute('aria-modal', 'true');
        if (!previousFocus.has(modal)) {
            previousFocus.set(modal, document.activeElement);
            window.requestAnimationFrame(() => {
                const focusables = focusableElements(modal);
                (focusables.find((element) => !element.matches('[data-disabled-reason]')) || focusables[0])?.focus();
            });
        }
    };

    document.querySelectorAll(modalSelector).forEach(prepareModal);

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            const modal = mutation.target;
            const isOpen = !modal.classList.contains('hidden') && modal.offsetParent !== null;
            if (isOpen) {
                prepareModal(modal);
                return;
            }

            const focusTarget = previousFocus.get(modal);
            if (focusTarget instanceof HTMLElement && focusTarget.isConnected) {
                focusTarget.focus();
            }
            previousFocus.delete(modal);
        });
    });

    document.querySelectorAll(modalSelector).forEach((modal) => {
        observer.observe(modal, { attributes: true, attributeFilter: ['class'] });
    });

    document.addEventListener('keydown', (event) => {
        const openModals = Array.from(document.querySelectorAll(modalSelector))
            .filter((modal) => !modal.classList.contains('hidden') && modal.offsetParent !== null);
        const modal = openModals.at(-1);
        if (!modal || modal.classList.contains('swal2-container')) {
            return;
        }

        if (event.key === 'Escape') {
            const closeButton = modalCloseButton(modal);
            if (closeButton) {
                event.preventDefault();
                closeButton.click();
            }
            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        const focusables = focusableElements(modal);
        if (!focusables.length) {
            return;
        }

        const first = focusables[0];
        const last = focusables.at(-1);
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
}

const fieldGuidance = {
    branch_id: { helper: 'Pilih cabang tempat transaksi atau data ini dicatat.', relation: 'Master Cabang' },
    primary_branch_id: { helper: 'Pilih cabang utama pengguna untuk menentukan konteks kerja awal.', relation: 'Master Cabang' },
    supplier_id: { helper: 'Pilih supplier yang terkait dengan pembelian, retur, atau tagihan ini.', relation: 'Master Supplier' },
    patient_id: { helper: 'Pilih pasien yang menerima layanan atau melakukan transaksi.', relation: 'Master Pasien' },
    doctor_id: { helper: 'Pilih dokter yang bertanggung jawab atas layanan ini.', relation: 'Master Dokter' },
    pharmacist_id: { helper: 'Pilih apoteker yang bertanggung jawab atas proses farmasi.', relation: 'Master Apoteker' },
    medicine_id: { helper: 'Pilih produk yang akan diproses pada transaksi ini.', relation: 'Master Produk' },
    buy_medicine_id: { helper: 'Pilih produk yang diberikan pelanggan pada transaksi tukar barang.', relation: 'Master Produk' },
    get_medicine_id: { helper: 'Pilih produk pengganti yang diterima pelanggan.', relation: 'Master Produk' },
    medicine_stock_id: { helper: 'Pilih batch stok sumber yang tersedia untuk proses ini.', relation: 'Stok Produk' },
    medicine_category_id: { helper: 'Kategori digunakan untuk mengelompokkan produk agar mudah dicari dan dilaporkan.', relation: 'Master Kategori Produk' },
    medicine_group_id: { helper: 'Golongan membantu penerapan informasi dan pengelompokan obat.', relation: 'Master Golongan Obat' },
    dosage_form_id: { helper: 'Bentuk sediaan menjelaskan bentuk fisik obat, misalnya tablet atau sirup.', relation: 'Master Bentuk Sediaan' },
    medicine_unit_id: { helper: 'Satuan dasar adalah satuan terkecil penyimpanan stok, misalnya tablet, pcs, atau botol.', relation: 'Master Satuan' },
    purchase_unit_id: { helper: 'Satuan pembelian adalah kemasan yang digunakan saat membeli dari supplier.', relation: 'Master Satuan' },
    selling_unit_id: { helper: 'Satuan penjualan adalah satuan utama yang ditampilkan pada POS.', relation: 'Master Satuan' },
    unit_id: { helper: 'Pilih satuan yang digunakan untuk jumlah produk ini.', relation: 'Master Satuan' },
    medicine_manufacturer_id: { helper: 'Pilih produsen yang tercantum pada produk atau kemasan.', relation: 'Master Produsen' },
    warehouse_id: { helper: 'Pilih gudang tempat stok disimpan atau dipindahkan.', relation: 'Master Gudang' },
    source_warehouse_id: { helper: 'Pilih gudang asal stok yang akan dipindahkan.', relation: 'Master Gudang' },
    destination_warehouse_id: { helper: 'Pilih gudang tujuan penerimaan stok.', relation: 'Master Gudang' },
    purchase_order_id: { helper: 'Data berasal dari Purchase Order yang sudah dibuat.', relation: 'Purchase Order' },
    goods_receipt_id: { helper: 'Data berasal dari dokumen Barang Diterima.', relation: 'Goods Receive' },
    sale_id: { helper: 'Data berasal dari transaksi penjualan yang dipilih.', relation: 'Penjualan' },
    exchange_sale_id: { helper: 'Data berasal dari penjualan pengganti pada penyelesaian tukar barang.', relation: 'Penjualan Pengganti' },
    return_order_id: { helper: 'Data berasal dari transaksi retur yang dipilih.', relation: 'Retur' },
    cash_session_id: { helper: 'Pilih sesi kas aktif yang sesuai dengan cabang transaksi.', relation: 'Kas Harian' },
    shift_id: { helper: 'Pilih shift kerja yang berlaku untuk jadwal atau sesi ini.', relation: 'Master Shift' },
    shift_session_id: { helper: 'Pilih sesi shift aktif yang terkait dengan aktivitas ini.', relation: 'Sesi Shift' },
    procurement_letter_id: { helper: 'Pilih jenis surat yang menentukan format nomor dokumen pembelian.', relation: 'Master Procurement Letter' },
    customer_type_id: { helper: 'Pilih kelompok pelanggan yang menentukan klasifikasi transaksi.', relation: 'Master Tipe Pelanggan' },
    document_type_id: { helper: 'Pilih jenis dokumen yang akan dicatat atau diterbitkan.', relation: 'Master Jenis Dokumen' },
    medical_examination_id: { helper: 'Pilih pemeriksaan medis yang menjadi sumber data ini.', relation: 'Pemeriksaan Medis' },
    membership_level_id: { helper: 'Pilih tingkat membership yang menentukan klasifikasi manfaat.', relation: 'Master Level Membership' },
    patient_membership_id: { helper: 'Pilih membership aktif milik pasien.', relation: 'Membership Pasien' },
    patient_queue_id: { helper: 'Pilih antrean pasien yang sedang dilayani.', relation: 'Antrean Pasien' },
    patient_visit_id: { helper: 'Pilih kunjungan pasien yang menjadi konteks layanan.', relation: 'Kunjungan Pasien' },
    prescription_id: { helper: 'Pilih resep yang menjadi sumber penyerahan obat.', relation: 'Resep' },
    promotion_id: { helper: 'Pilih promosi yang diterapkan pada transaksi ini.', relation: 'Master Promosi' },
    primary_user_id: { helper: 'Pilih pengguna utama yang bertanggung jawab atas data ini.', relation: 'Master Pengguna' },
    user_id: { helper: 'Pilih pengguna yang terkait atau bertanggung jawab atas data ini.', relation: 'Master Pengguna' },
    role_ids: { helper: 'Role menentukan menu dan tindakan yang dapat diakses pengguna.', relation: 'Master Role' },
    payment_method: { helper: 'Pilih cara pembayaran yang benar sesuai transaksi.' },
    due_date: { helper: 'Tanggal jatuh tempo adalah batas penyelesaian pembayaran.' },
    expired_at: { helper: 'Tanggal kedaluwarsa digunakan untuk pemantauan FEFO dan keamanan stok.' },
    batch_number: { helper: 'Nomor batch menghubungkan stok dengan kemasan dan tanggal kedaluwarsa.' },
    quantity: { helper: 'Masukkan jumlah sesuai satuan yang dipilih.' },
    unit_price: { helper: 'Masukkan harga per satuan sebelum diskon dan pajak.' },
    discount_percent: { helper: 'Masukkan persentase diskon jika tercantum pada transaksi.' },
    tax_percent: { helper: 'Persentase pajak mengikuti kebijakan pajak yang berlaku.' },
    notes: { helper: 'Gunakan catatan untuk informasi penting yang perlu diketahui pengguna berikutnya.' },
};

function normalizedFieldName(input) {
    const parts = String(input.getAttribute('name') || '')
        .match(/[^\[\].]+/g)
        ?.filter((part) => !/^\d+$/.test(part)) || [];
    return parts.at(-1) || '';
}

function appendDescription(input, element) {
    if (!element.id) {
        element.id = `guide-${Math.random().toString(36).slice(2, 10)}`;
    }
    const descriptions = new Set(String(input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
    descriptions.add(element.id);
    input.setAttribute('aria-describedby', Array.from(descriptions).join(' '));
}

function inferredHelper(field) {
    if (field.endsWith('_date') || field.endsWith('_at')) {
        return 'Pilih tanggal yang sesuai dengan dokumen atau kejadian sebenarnya.';
    }
    if (/(amount|price|cost|total|balance|cash|payment|paid)/i.test(field)) {
        return 'Masukkan nominal tanpa simbol Rupiah. Pemisah ribuan ditampilkan otomatis.';
    }
    if (field.endsWith('_number')) {
        return 'Isi nomor sesuai dokumen sumber. Kosongkan apabila sistem membuat nomor otomatis.';
    }
    if (field === 'status') {
        return 'Status menunjukkan posisi data dalam proses saat ini.';
    }
    return null;
}

function initFormGuidance(root = document) {
    const controls = [];
    if (root.matches?.('input, select, textarea')) {
        controls.push(root);
    }
    controls.push(...(root.querySelectorAll?.('input, select, textarea') || []));

    controls.forEach((input) => {
        if (input.dataset.guidanceReady || input.matches('[type="hidden"], [type="button"], [type="submit"], [type="reset"]')) {
            return;
        }

        const field = normalizedFieldName(input);
        if (!field || !input.id) {
            return;
        }

        const label = document.querySelector(`label[for="${CSS.escape(input.id)}"]`);
        if (!label) {
            return;
        }

        const container = label.parentElement;
        if (!container || container.closest('table')) {
            return;
        }

        const guidance = fieldGuidance[field] || {};
        const helperText = guidance.helper || inferredHelper(field);
        if (helperText && !container.querySelector(':scope > [data-auto-helper]') && !container.querySelector(':scope > .ui-helper-text')) {
            const helper = document.createElement('p');
            helper.className = 'ui-helper-text';
            helper.dataset.autoHelper = field;
            helper.textContent = helperText;
            container.appendChild(helper);
            appendDescription(input, helper);
        }

        if (guidance.relation && !container.querySelector(':scope > [data-auto-relation]') && !container.querySelector(':scope > .ui-relation-note')) {
            const relation = document.createElement('p');
            relation.className = 'ui-relation-note';
            relation.dataset.autoRelation = field;
            relation.textContent = `Relasi data: ${guidance.relation}`;
            container.appendChild(relation);
            appendDescription(input, relation);
        }

        input.dataset.guidanceReady = 'true';
    });
}

const smartTerms = {
    'Net Receive': 'Jumlah barang diterima dikurangi jumlah yang sudah diretur.',
    'Outstanding': 'Nilai atau jumlah yang masih belum diselesaikan.',
    'Outstanding Receive': 'Jumlah pesanan yang belum diterima dari supplier.',
    'Lead Time': 'Rata-rata lama pengiriman sejak Purchase dibuat sampai barang diterima.',
    'DPP': 'Dasar Pengenaan Pajak sebelum nilai pajak dihitung.',
    'FEFO': 'Stok dengan tanggal kedaluwarsa terdekat digunakan lebih dahulu.',
    'Credit Note': 'Dokumen kredit dari supplier yang dapat mengurangi tagihan berikutnya.',
    'Goods Receive': 'Dokumen penerimaan fisik barang dari supplier.',
    'Settlement': 'Penyelesaian selisih nilai pada transaksi retur atau pertukaran.',
};

const statusDescriptions = {
    Draft: 'Data masih disiapkan dan belum diajukan ke proses berikutnya.',
    Diajukan: 'Data sudah diajukan dan menunggu proses berikutnya.',
    Submitted: 'Data sudah diajukan dan menunggu proses berikutnya.',
    Disetujui: 'Data telah disetujui oleh pengguna yang berwenang.',
    Dipesan: 'Purchase sudah dikirim sebagai pesanan dan menunggu penerimaan barang.',
    'Diterima Sebagian': 'Sebagian barang sudah diterima dan sisanya masih outstanding.',
    'Diterima Penuh': 'Seluruh jumlah pesanan sudah diterima.',
    Ditutup: 'Proses telah diselesaikan dan dokumen ditutup.',
    Dibatalkan: 'Proses dihentikan dan tidak dapat dilanjutkan.',
    'Menunggu Persetujuan': 'Data menunggu pemeriksaan dan keputusan pengguna yang berwenang.',
    'Waiting Approval': 'Data menunggu pemeriksaan dan keputusan pengguna yang berwenang.',
    'Menunggu Persetujuan Apoteker': 'Apoteker perlu meninjau kelayakan retur sebelum proses dilanjutkan.',
    'Menunggu Persetujuan Owner': 'Nilai transaksi memerlukan keputusan Owner sebelum dilanjutkan.',
    'Menunggu Penjemputan': 'Retur telah disetujui dan menunggu barang dijemput atau dikirim.',
    'Sedang Dikirim': 'Barang retur sedang dalam perjalanan menuju supplier.',
    'Diterima Supplier': 'Supplier telah menerima barang retur.',
    'Menunggu Credit Note': 'Supplier telah menerima retur dan sistem menunggu Credit Note sebelum penyelesaian.',
    'Waiting Credit Note': 'Supplier telah menerima retur dan sistem menunggu Credit Note sebelum penyelesaian.',
    'Menunggu Pemeriksaan': 'Barang retur belum kembali menjadi stok dan menunggu pemeriksaan kondisi.',
    Selesai: 'Seluruh tahap proses telah diselesaikan.',
    Ditolak: 'Permintaan tidak disetujui. Baca alasan penolakan sebelum membuat perbaikan.',
    Aktif: 'Data dapat digunakan pada transaksi sesuai hak akses pengguna.',
    'Terpakai Sebagian': 'Sebagian saldo sudah digunakan dan sisanya masih tersedia.',
    Kedaluwarsa: 'Masa berlaku telah berakhir dan data tidak dapat digunakan lagi.',
    Expired: 'Masa berlaku telah berakhir dan data tidak dapat digunakan lagi.',
};

function applySmartExplanation(element, description) {
    if (!description || element.dataset.smartExplanation) {
        return;
    }
    element.dataset.smartExplanation = 'true';
    element.dataset.tooltip = description;
    element.setAttribute('title', description);
    element.setAttribute('aria-description', description);
    element.classList.add('ui-smart-term');
    if (!element.matches('a, button, input, select, textarea') && !element.hasAttribute('tabindex')) {
        element.tabIndex = 0;
    }
}

function initSmartExplanations(root = document) {
    const candidates = [];
    if (root.matches?.('th, label, p, span, strong')) {
        candidates.push(root);
    }
    candidates.push(...(root.querySelectorAll?.('th, label, p, span, strong') || []));

    candidates.forEach((element) => {
        const text = element.textContent.trim().replace(/\s+/g, ' ');
        if (!text || text.length > 70) {
            return;
        }
        const term = Object.keys(smartTerms).find((key) => text === key || text.startsWith(`${key} (`));
        if (term) {
            applySmartExplanation(element, smartTerms[term]);
            return;
        }
        if (statusDescriptions[text]) {
            applySmartExplanation(element, statusDescriptions[text]);
        }
    });
}

function initEnterpriseUI() {
    initNumericInputs();
    initClock();
    initSidebar();
    initGlobalSearch();
    initGuidedInterface();
    initDialogKeyboard();
    initFormGuidance();
    initSmartExplanations();

    const observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    initNumericInputs(node);
                    initFormGuidance(node);
                    initSmartExplanations(node);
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
