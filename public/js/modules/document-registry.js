(function () {
    'use strict';

    const $ = window.jQuery;
    const config = window.DocumentRegistryModule || {};
    let table = null;
    let printHistoryTable = null;
    let reloadTimer = null;

    if (!$) {
        return;
    }

    function csrfToken() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    }

    function notify(message, type) {
        if (window.Swal) {
            window.Swal.fire({
                text: message,
                icon: type === 'error' ? 'error' : 'success',
                timer: 2200,
                showConfirmButton: false,
            });
            return;
        }

        if (type === 'error') {
            alert(message);
            return;
        }

        console.info(message);
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (character) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            }[character];
        });
    }

    function filters() {
        return {
            search: $('#document-search-filter').val(),
            document_type: $('#document-type-filter').val(),
            source_module: $('#document-module-filter').val(),
            status: $('#document-status-filter').val(),
            branch_id: $('#document-branch-filter').val(),
            from: $('#document-from-filter').val(),
        };
    }

    function universalExportUrl(target, id, format) {
        return [String(config.universalExportBaseUrl || '').replace(/\/$/, ''), encodeURIComponent(target), encodeURIComponent(id), encodeURIComponent(format)].join('/');
    }

    function scheduleReload() {
        window.clearTimeout(reloadTimer);
        reloadTimer = window.setTimeout(function () {
            table?.ajax.reload();
            printHistoryTable?.ajax.reload();
            loadDashboard();
        }, 250);
    }

    function statusBadge(status, label) {
        const safeLabel = escapeHtml(label || status);
        const colors = {
            generated: 'bg-blue-50 text-blue-700 border-blue-200',
            published: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            archived: 'bg-slate-50 text-slate-700 border-slate-200',
            superseded: 'bg-amber-50 text-amber-700 border-amber-200',
            voided: 'bg-rose-50 text-rose-700 border-rose-200',
        };

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-semibold ' + (colors[status] || colors.generated) + '">' + safeLabel + '</span>';
    }

    function renderList(selector, rows, formatter, emptyText) {
        const $target = $(selector);
        if (!$target.length) {
            return;
        }

        if (!rows || !rows.length) {
            $target.html('<p class="text-slate-500">' + emptyText + '</p>');
            return;
        }

        $target.html(rows.map(formatter).join(''));
    }

    function loadDashboard() {
        if (!config.dashboardUrl) {
            return;
        }

        $.getJSON(config.dashboardUrl, { branch_id: $('#document-branch-filter').val() || '' })
            .done(function (response) {
                const data = response.data || {};
                const cards = data.cards || {};
                Object.keys(cards).forEach(function (key) {
                    $('[data-document-card="' + key + '"]').text(cards[key]);
                });

                renderList('[data-document-recent]', data.recent_documents, function (item) {
                    return '<div class="flex items-center justify-between rounded border border-slate-100 px-3 py-2">' +
                        '<div><p class="font-semibold text-slate-900">' + escapeHtml(item.document_number) + ' <span class="text-xs text-slate-500">v' + escapeHtml(item.version) + '</span></p>' +
                        '<p class="text-xs text-slate-500">' + escapeHtml(item.document_type_name) + ' / ' + escapeHtml(item.generated_at) + '</p></div>' +
                        statusBadge(item.status, item.status_label) +
                    '</div>';
                }, 'Belum ada data.');

                renderList('[data-document-by-type]', data.by_type, function (item) {
                    return '<div class="flex items-center justify-between rounded border border-slate-100 px-3 py-2">' +
                        '<span class="font-semibold text-slate-700">' + escapeHtml(item.document_type) + '</span>' +
                        '<span class="rounded bg-slate-100 px-2 py-1 text-xs font-bold text-slate-700">' + escapeHtml(item.total) + '</span>' +
                    '</div>';
                }, 'Belum ada data.');
            });
    }

    function initTable() {
        if (!config.datatableUrl || !$('#documents-table').length) {
            return;
        }

        table = $('#documents-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (data) {
                    Object.assign(data, filters());
                },
            },
            order: [[5, 'desc']],
            columns: [
                { data: 'document_number', name: 'document_number', render: function (value) { return escapeHtml(value); } },
                { data: 'document_type_name', name: 'document_type', render: function (value) { return escapeHtml(value); } },
                { data: 'source_module', name: 'source_module', render: function (value) { return escapeHtml(value); } },
                { data: 'source_number', name: 'source_number', defaultContent: '-', render: function (value) { return escapeHtml(value || '-'); } },
                { data: 'version', name: 'version', render: function (value) { return 'v' + value; } },
                { data: 'generated_at_label', name: 'generated_at', render: function (value) { return escapeHtml(value); } },
                { data: 'generated_by_name', name: 'generatedBy.name', orderable: false, render: function (value) { return escapeHtml(value); } },
                { data: 'print_count', name: 'print_count' },
                { data: 'status_label', name: 'status', render: function (value, type, row) { return statusBadge(row.status, value); } },
                { data: 'storage_label', name: 'storage_path', orderable: false, render: function (value) { return escapeHtml(value); } },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    render: function (row) {
                        const archive = row.can_archive
                            ? '<button type="button" data-document-archive="' + row.id + '" class="rounded border border-amber-300 px-2 py-1 text-xs font-semibold text-amber-700 hover:bg-amber-50">Archive</button>'
                            : '';
                        const download = row.storage_label === 'Tersedia'
                            ? '<a href="' + escapeHtml(row.download_url) + '" class="rounded border border-emerald-300 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Download</a>'
                            : '';
                        const exportLinks = config.canUniversalExport && config.universalExportBaseUrl
                            ? '<a href="' + universalExportUrl('document-registry', row.id, 'excel') + '" class="rounded border border-emerald-300 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Excel</a>' +
                                '<a href="' + universalExportUrl('document-registry', row.id, 'pdf') + '" class="rounded border border-rose-300 px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">PDF</a>'
                            : '';

                        return '<div class="flex flex-wrap gap-1">' +
                            '<button type="button" data-document-show="' + row.id + '" class="rounded border border-slate-300 px-2 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50">Detail</button>' +
                            exportLinks +
                            download +
                            archive +
                        '</div>';
                    },
                },
            ],
        });
    }

    function initPrintHistoryTable() {
        if (!config.printHistoryUrl || !$('#document-print-history-table').length) {
            return;
        }

        printHistoryTable = $('#document-print-history-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.printHistoryUrl,
                data: function (data) {
                    data.from = $('#document-from-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'printed_at_label', name: 'printed_at', render: function (value) { return escapeHtml(value); } },
                { data: 'document_number', name: 'documentRegistry.document_number', orderable: false, render: function (value) { return escapeHtml(value); } },
                { data: 'document_type', name: 'documentRegistry.document_type', orderable: false, render: function (value) { return escapeHtml(value); } },
                { data: 'version', name: 'documentRegistry.version', orderable: false, render: function (value) { return escapeHtml(value); } },
                { data: 'printed_by_name', name: 'printedBy.name', orderable: false, render: function (value) { return escapeHtml(value); } },
                { data: 'printer', name: 'printer', defaultContent: '-', render: function (value) { return escapeHtml(value || '-'); } },
                { data: 'copy_count', name: 'copy_count' },
                { data: 'status', name: 'status', render: function (value) { return escapeHtml(value); } },
                { data: 'message', name: 'message', defaultContent: '-', render: function (value) { return escapeHtml(value || '-'); } },
            ],
        });
    }

    function showDetail(id) {
        $.getJSON(config.baseUrl + '/' + id)
            .done(function (response) {
                const item = response.data || {};
                const histories = item.print_histories || [];
                const historyHtml = histories.length
                    ? histories.map(function (history) {
                        return '<li class="rounded border border-slate-100 px-3 py-2">' +
                            '<div class="flex items-center justify-between"><span class="font-semibold">' + escapeHtml(history.status) + '</span><span class="text-xs text-slate-500">' + escapeHtml(history.printed_at) + '</span></div>' +
                            '<p class="text-xs text-slate-500">' + escapeHtml(history.printer || '-') + ' / ' + escapeHtml(history.copy_count) + ' copy / ' + escapeHtml(history.printed_by_name || 'System') + '</p>' +
                            (history.error ? '<p class="mt-1 text-xs text-rose-600">' + escapeHtml(history.error) + '</p>' : '') +
                        '</li>';
                    }).join('')
                    : '<li class="text-slate-500">Belum ada print history.</li>';

                $('[data-document-detail]').html(
                    '<dl class="grid gap-3 md:grid-cols-2">' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Nomor</dt><dd class="font-semibold text-slate-900">' + escapeHtml(item.document_number) + '</dd></div>' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Tipe</dt><dd>' + escapeHtml(item.document_type_name) + '</dd></div>' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Source</dt><dd>' + escapeHtml(item.source_number || '-') + '</dd></div>' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Version</dt><dd>v' + escapeHtml(item.version) + '</dd></div>' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Status</dt><dd>' + statusBadge(item.status, item.status_label) + '</dd></div>' +
                        '<div><dt class="text-xs font-semibold uppercase text-slate-500">Storage</dt><dd>' + escapeHtml(item.storage_path || '-') + '</dd></div>' +
                    '</dl>' +
                    '<h4 class="mt-5 text-sm font-semibold text-slate-900">Print History</h4>' +
                    '<ul class="mt-2 space-y-2">' + historyHtml + '</ul>'
                );
                $('[data-document-modal]').removeClass('hidden').addClass('flex');
            })
            .fail(function () {
                notify('Gagal memuat detail dokumen.', 'error');
            });
    }

    function archiveDocument(id) {
        const reason = window.prompt('Alasan arsip dokumen:') || '';

        $.ajax({
            url: config.baseUrl + '/' + id + '/archive',
            method: 'POST',
            data: { reason: reason },
            headers: { 'X-CSRF-TOKEN': csrfToken(), Accept: 'application/json' },
        })
            .done(function (response) {
                notify(response.message || 'Dokumen berhasil diarsipkan.');
                table?.ajax.reload(null, false);
                loadDashboard();
            })
            .fail(function (xhr) {
                notify(xhr.responseJSON?.message || 'Gagal mengarsipkan dokumen.', 'error');
            });
    }

    $(function () {
        initTable();
        initPrintHistoryTable();
        loadDashboard();

        $('#document-search-filter').on('input', scheduleReload);
        $('#document-type-filter, #document-module-filter, #document-status-filter, #document-branch-filter, #document-from-filter').on('change', scheduleReload);
        $('[data-document-refresh]').on('click', scheduleReload);
        $('#documents-table').on('click', '[data-document-show]', function () { showDetail($(this).data('document-show')); });
        $('#documents-table').on('click', '[data-document-archive]', function () { archiveDocument($(this).data('document-archive')); });
        $('[data-document-close]').on('click', function () { $('[data-document-modal]').addClass('hidden').removeClass('flex'); });
    });
})();
