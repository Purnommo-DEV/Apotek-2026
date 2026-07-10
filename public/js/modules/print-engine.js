(function () {
    'use strict';

    const config = window.PrintEngine || {};

    function ready(callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
            return;
        }

        callback();
    }

    function element(selector) {
        return document.querySelector(selector);
    }

    function elements(selector) {
        return Array.from(document.querySelectorAll(selector));
    }

    function value(selector, fallback = '') {
        return element(selector)?.value || fallback;
    }

    function sanitizeCopyCount(raw) {
        const copyCount = Number(raw || config.defaultCopyCount || 1);

        return String(Math.max(1, Math.min(10, Number.isFinite(copyCount) ? Math.floor(copyCount) : 1)));
    }

    function csrfToken() {
        return config.csrfToken || element('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function currentOptions(source) {
        const prefix = source === 'reprint' ? 'reprint' : 'print';

        return {
            template: value('[data-' + prefix + '-template]', value('[data-print-template]')),
            printer: value('[data-' + prefix + '-printer]', value('[data-print-printer]', 'browser')),
            copy_count: sanitizeCopyCount(value('[data-' + prefix + '-copy-count]', value('[data-print-copy-count]'))),
        };
    }

    function currentQuery(extra) {
        const params = new URLSearchParams(window.location.search);

        Object.keys(extra || {}).forEach((key) => {
            const itemValue = extra[key];
            if (itemValue === null || itemValue === undefined || itemValue === '') {
                params.delete(key);
                return;
            }

            params.set(key, itemValue);
        });

        return params.toString();
    }

    function urlWithOptions(baseUrl, options, extra) {
        const query = currentQuery({
            template: options.template || '',
            printer: options.printer || '',
            copy_count: options.copy_count || '',
            ...(extra || {}),
        });

        return baseUrl + (query ? '?' + query : '');
    }

    function postForm(url, data) {
        const formData = new FormData();

        Object.keys(data || {}).forEach((key) => {
            if (data[key] !== undefined && data[key] !== null && data[key] !== '') {
                formData.set(key, data[key]);
            }
        });

        return fetch(url, {
            method: 'POST',
            body: formData,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
            },
        }).then((response) => response.json().then((payload) => ({ ok: response.ok, payload })));
    }

    function toast(message, type) {
        const node = element('[data-print-toast]');
        if (!node) {
            if (type === 'error') {
                alert(message);
            } else {
                console.info(message);
            }
            return;
        }

        node.textContent = message;
        node.classList.toggle('is-error', type === 'error');
        node.classList.add('is-visible');
        window.setTimeout(() => node.classList.remove('is-visible'), 3600);
    }

    function setButtonsDisabled(disabled) {
        elements('[data-print-action]').forEach((button) => {
            button.disabled = disabled;
            button.classList.toggle('is-loading', disabled);
        });
    }

    function setOverlay(visible, title, message, steps) {
        const overlay = element('[data-print-overlay]');
        if (!overlay) {
            return;
        }

        overlay.classList.toggle('is-visible', visible);
        overlay.setAttribute('aria-hidden', visible ? 'false' : 'true');
        element('[data-print-overlay-title]').textContent = title || 'Sedang mencetak...';
        element('[data-print-overlay-message]').textContent = message || 'Mohon tunggu dan jangan menutup halaman.';

        const list = element('[data-print-steps]');
        if (list) {
            list.innerHTML = (steps || []).map((step) => (
                '<li class="' + (step.state === 'active' ? 'is-active' : (step.state === 'error' ? 'is-error' : '')) + '">' +
                    step.label +
                '</li>'
            )).join('');
        }
    }

    function updateStep(label, activeIndex, errorIndex) {
        return [
            'Sedang menghubungkan printer...',
            'Printer ditemukan...',
            'Mengirim data ke printer...',
            label || 'Berhasil dicetak.',
        ].map((item, index) => ({
            label: item,
            state: index === errorIndex ? 'error' : (index <= activeIndex ? 'active' : ''),
        }));
    }

    function setPrinterStatus(status, title, message) {
        const node = element('[data-printer-status]');
        if (!node) {
            return;
        }

        node.dataset.status = status || 'connecting';
        element('[data-printer-status-title]').textContent = title || 'Sedang Menghubungkan';
        element('[data-printer-status-message]').textContent = message || 'Memeriksa status printer...';
    }

    function refreshPrinterStatus() {
        if (!config.statusUrl) {
            return Promise.resolve();
        }

        const printer = value('[data-print-printer]', 'browser');
        setPrinterStatus('connecting', 'Sedang Menghubungkan', 'Memeriksa status printer...');

        return fetch(config.statusUrl + '?printer=' + encodeURIComponent(printer), {
            headers: { Accept: 'application/json' },
        })
            .then((response) => response.json())
            .then((payload) => {
                const data = payload.data || {};
                const connected = data.status === 'connected';
                setPrinterStatus(
                    data.status || 'offline',
                    connected ? 'Printer Terhubung' : 'Printer Offline',
                    data.message || (connected ? 'Printer siap digunakan.' : 'Silakan periksa printer Anda.')
                );

                return data;
            })
            .catch(() => {
                setPrinterStatus('offline', 'Printer Offline', 'Status printer tidak dapat diperiksa.');
                return { status: 'offline', message: 'Status printer tidak dapat diperiksa.' };
            });
    }

    function recordActivity(status, options, message, error) {
        if (!config.activityUrl) {
            return Promise.resolve();
        }

        return postForm(config.activityUrl, {
            ...options,
            status,
            message,
            error,
        }).catch(() => null);
    }

    function waitForBrowserPrint() {
        return new Promise((resolve) => {
            let done = false;
            const finish = () => {
                if (done) {
                    return;
                }
                done = true;
                window.removeEventListener('afterprint', finish);
                resolve();
            };

            window.addEventListener('afterprint', finish, { once: true });
            window.setTimeout(finish, 1200);
            window.print();
        });
    }

    function optionMatchesCurrent(options) {
        const current = currentOptions();

        return ['template', 'printer', 'copy_count'].every((key) => String(current[key] || '') === String(options[key] || ''));
    }

    async function browserPrintWorkflow(options) {
        if (!optionMatchesCurrent(options)) {
            window.location.href = urlWithOptions(config.previewUrl, options, { auto_print: '1' });
            return;
        }

        setButtonsDisabled(true);
        setOverlay(true, 'Sedang mencetak...', 'Mohon tunggu dan jangan menutup halaman.', [
            { label: 'Menyiapkan template receipt...', state: 'active' },
            { label: 'Membuka dialog print browser...' },
        ]);

        try {
            await recordActivity('attempt', options, 'Browser print dimulai.');
            await waitForBrowserPrint();
            await recordActivity('success', options, 'Struk berhasil dikirim ke browser print.');
            toast('Struk berhasil dicetak.', 'success');
        } catch (error) {
            await recordActivity('failed', options, null, error.message || 'Gagal mencetak struk.');
            toast('Gagal mencetak struk. Silakan periksa printer Anda.', 'error');
        } finally {
            setOverlay(false);
            setButtonsDisabled(false);
        }
    }

    async function pdfWorkflow(options) {
        setButtonsDisabled(true);
        setOverlay(true, 'Menyiapkan PDF...', 'Mohon tunggu, file PDF sedang dibuka.', [
            { label: 'Menyiapkan template receipt...', state: 'active' },
            { label: 'Membuka file PDF...' },
        ]);

        try {
            await recordActivity('attempt', options, 'PDF print dimulai.');
            window.open(urlWithOptions(config.pdfUrl, options), '_blank');
            await recordActivity('success', options, 'PDF berhasil dibuat.');
            toast('PDF berhasil dibuka.', 'success');
        } catch (error) {
            await recordActivity('failed', options, null, error.message || 'Gagal membuat PDF.');
            toast('Gagal mencetak struk. Silakan periksa printer Anda.', 'error');
        } finally {
            setOverlay(false);
            setButtonsDisabled(false);
        }
    }

    async function networkPrintWorkflow(options) {
        setButtonsDisabled(true);
        setPrinterStatus('connecting', 'Sedang Menghubungkan', 'Menghubungkan ke network printer...');
        setOverlay(true, 'Sedang mencetak...', 'Mohon tunggu dan jangan menutup halaman.', updateStep(null, 0));
        let networkRequestStarted = false;

        try {
            const status = await refreshPrinterStatus();
            if (status && status.driver === 'network' && status.status !== 'connected') {
                throw new Error(status.message || 'Printer offline.');
            }

            setOverlay(true, 'Sedang mencetak...', 'Printer ditemukan, mengirim data...', updateStep(null, 1));
            setOverlay(true, 'Sedang mencetak...', 'Mengirim data ke printer...', updateStep(null, 2));

            networkRequestStarted = true;
            const result = await postForm(config.networkUrl, {
                ...options,
                printer: 'network',
            });

            if (!result.ok) {
                throw new Error(result.payload.message || 'Gagal mencetak struk.');
            }

            setPrinterStatus('connected', 'Printer Terhubung', result.payload.message || 'Struk berhasil dicetak.');
            setOverlay(true, 'Berhasil dicetak.', 'Struk berhasil dikirim ke printer.', updateStep('Berhasil dicetak.', 3));
            toast('Struk berhasil dicetak.', 'success');
            window.setTimeout(() => setOverlay(false), 500);
        } catch (error) {
            if (!networkRequestStarted) {
                await recordActivity('failed', { ...options, printer: 'network' }, null, error.message || 'Printer offline.');
            }
            setPrinterStatus('offline', 'Printer Offline', error.message || 'Silakan periksa printer Anda.');
            setOverlay(true, 'Gagal mencetak.', error.message || 'Silakan periksa printer Anda.', updateStep(error.message || 'Gagal mencetak struk.', 2, 3));
            toast('Gagal mencetak struk. Silakan periksa printer Anda.', 'error');
            window.setTimeout(() => setOverlay(false), 1400);
        } finally {
            setButtonsDisabled(false);
        }
    }

    function runPrint(options) {
        const printer = String(options.printer || 'browser');

        if (printer === 'network') {
            return networkPrintWorkflow(options);
        }

        if (printer === 'pdf') {
            return pdfWorkflow(options);
        }

        return browserPrintWorkflow(options);
    }

    function reloadPreview() {
        window.location.href = urlWithOptions(config.previewUrl, currentOptions());
    }

    function syncPdfLink() {
        const link = element('[data-print-pdf]');
        if (link && config.pdfUrl) {
            link.setAttribute('href', urlWithOptions(config.pdfUrl, currentOptions()));
        }
    }

    function syncExcelLink() {
        const link = element('[data-print-excel]');
        if (link && config.excelUrl) {
            link.setAttribute('href', urlWithOptions(config.excelUrl, currentOptions()));
        }
    }

    function openReprintModal() {
        const options = currentOptions();
        const modal = element('[data-reprint-modal]');

        if (!modal) {
            return;
        }

        if (element('[data-reprint-printer]')) {
            element('[data-reprint-printer]').value = options.printer;
        }
        if (element('[data-reprint-template]')) {
            element('[data-reprint-template]').value = options.template;
        }
        if (element('[data-reprint-copy-count]')) {
            element('[data-reprint-copy-count]').value = options.copy_count;
        }

        modal.classList.add('is-visible');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeReprintModal() {
        const modal = element('[data-reprint-modal]');
        if (modal) {
            modal.classList.remove('is-visible');
            modal.setAttribute('aria-hidden', 'true');
        }
    }

    async function confirmReprint() {
        const options = currentOptions('reprint');

        setButtonsDisabled(true);
        setOverlay(true, 'Mencatat cetak ulang...', 'Mohon tunggu sebentar.', [
            { label: 'Mencatat audit trail reprint...', state: 'active' },
        ]);

        try {
            const result = await postForm(config.reprintUrl, options);
            if (!result.ok) {
                throw new Error(result.payload.message || 'Proses cetak ulang gagal.');
            }

            closeReprintModal();
            toast(result.payload.message || 'Cetak ulang dicatat.', 'success');
            setOverlay(false);
            await runPrint(options);
        } catch (error) {
            setOverlay(false);
            toast(error.message || 'Gagal mencetak ulang struk.', 'error');
        } finally {
            setButtonsDisabled(false);
        }
    }

    ready(() => {
        element('[data-print-browser]')?.addEventListener('click', () => runPrint(currentOptions()));
        element('[data-print-pdf]')?.addEventListener('click', (event) => {
            event.preventDefault();
            pdfWorkflow(currentOptions());
        });
        element('[data-print-reprint]')?.addEventListener('click', openReprintModal);
        element('[data-reprint-cancel]')?.addEventListener('click', closeReprintModal);
        element('[data-reprint-confirm]')?.addEventListener('click', confirmReprint);
        element('[data-print-template]')?.addEventListener('change', reloadPreview);
        element('[data-print-copy-count]')?.addEventListener('change', reloadPreview);
        element('[data-print-printer]')?.addEventListener('change', () => {
            syncPdfLink();
            syncExcelLink();
            refreshPrinterStatus();
        });

        syncPdfLink();
        syncExcelLink();
        refreshPrinterStatus();

        if (config.autoPrint) {
            window.setTimeout(() => runPrint(currentOptions()), 450);
        }
    });
})();
