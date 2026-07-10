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

    const config = window.DocumentTemplateModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-document-template-modal]');
    const $form = $('[data-document-template-form]');
    let table = null;
    let editId = null;
    let filterTimer = null;

    function notifySuccess(message) {
        if (window.toastr) {
            window.toastr.success(message);
            return;
        }

        alert(message);
    }

    function notifyError(message) {
        if (window.toastr) {
            window.toastr.error(message || 'Terjadi kesalahan.');
            return;
        }

        alert(message || 'Terjadi kesalahan.');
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

    function filters() {
        return {
            document_type_id: $('#document-template-type-filter').val(),
            category: $('#document-template-category-filter').val(),
            active: $('#document-template-active-filter').val(),
        };
    }

    function badge(value) {
        const active = value === 'Aktif';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' +
            (active ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-slate-50 text-slate-700') +
            '">' + escapeHtml(value || '-') + '</span>';
    }

    function actions(_value, _type, row) {
        const buttons = [
            '<button type="button" data-document-template-show="' + row.id + '" class="rounded border border-slate-200 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Preview</button>',
        ];

        if (row.storage_label === 'Tersedia') {
            buttons.push('<a href="' + escapeHtml(row.download_url) + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Excel</a>');
        }

        buttons.push('<a href="' + escapeHtml(row.pdf_url) + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">PDF</a>');

        if (row.can_edit) {
            buttons.push('<button type="button" data-document-template-edit="' + row.id + '" class="rounded border border-blue-200 px-2 py-1 text-xs font-medium text-blue-700 hover:bg-blue-50">Edit</button>');
        }

        return '<div class="flex flex-wrap gap-1">' + buttons.join('') + '</div>';
    }

    function initTable() {
        table = $('#document-templates-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: filters,
            },
            order: [[4, 'desc']],
            columns: [
                { data: 'name', name: 'name' },
                { data: 'document_type_name', name: 'documentType.name', orderable: false },
                { data: 'category', name: 'category', defaultContent: '-' },
                { data: 'template_key', name: 'template_key' },
                { data: 'version_label', name: 'version' },
                { data: 'default_label', name: 'is_default', searchable: false },
                { data: 'status_label', name: 'is_active', render: badge },
                { data: 'original_filename', name: 'original_filename', defaultContent: '-' },
                { data: 'uploaded_at_label', name: 'uploaded_at' },
                { data: 'storage_label', name: 'storage_path', searchable: false },
                { data: null, orderable: false, searchable: false, render: actions },
            ],
            language: { emptyTable: 'Belum ada template dokumen.', processing: 'Memproses...', search: 'Cari:' },
        });
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-rose-500');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const base = field.split('.')[0];
            $form.find('[data-error-for="' + base + '"]').text(errors[field][0]).removeClass('hidden');
            $form.find('[name="' + base + '"]').addClass('border-rose-500');
        });
    }

    function setLoading(isLoading) {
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

    function openCreate() {
        editId = null;
        clearErrors();
        $form[0].reset();
        $form.find('[name="_method"]').val('POST');
        $('[data-document-template-title]').text('Upload Document Template');
        $('[data-document-template-file-row]').removeClass('hidden');
        $form.find('[name="file"]').prop('disabled', false);
        $form.find('[name="is_active"], [name="is_default"]').prop('checked', true);
        $modal.removeClass('hidden').addClass('flex');
    }

    function openEdit(id) {
        editId = id;
        clearErrors();
        $.getJSON(config.baseUrl + '/' + id, function (response) {
            const data = response.data || {};
            $form[0].reset();
            $form.find('[name="_method"]').val('PUT');
            $('[data-document-template-title]').text('Edit Document Template');
            $('[data-document-template-file-row]').addClass('hidden');
            $form.find('[name="file"]').prop('disabled', true);
            $form.find('[name="document_type_id"]').val(data.document_type_id).prop('disabled', true);
            $form.find('[name="name"]').val(data.name || '');
            $form.find('[name="template_key"]').val(data.template_key || '').prop('disabled', true);
            $form.find('[name="category"]').val(data.category || '');
            $form.find('[name="paper_size"]').val(data.paper_size || '');
            $form.find('[name="mapping"]').val(JSON.stringify(data.mapping || {}, null, 2));
            $form.find('[name="notes"]').val(data.notes || '');
            $form.find('[name="is_active"]').prop('checked', Boolean(data.is_active));
            $form.find('[name="is_default"]').prop('checked', Boolean(data.is_default));
            $modal.removeClass('hidden').addClass('flex');
        });
    }

    function closeModal() {
        $modal.addClass('hidden').removeClass('flex');
        $form.find('[name="document_type_id"], [name="template_key"], [name="file"]').prop('disabled', false);
    }

    function submitForm(event) {
        event.preventDefault();
        clearErrors();
        setLoading(true);

        const formData = new FormData($form[0]);
        if (!$form.find('[name="is_active"]').is(':checked')) {
            formData.set('is_active', '0');
        }
        if (!$form.find('[name="is_default"]').is(':checked')) {
            formData.set('is_default', '0');
        }

        $.ajax({
            url: editId ? config.baseUrl + '/' + editId : config.storeUrl,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
        })
            .done(function (response) {
                notifySuccess(response.message || 'Template dokumen berhasil disimpan.');
                closeModal();
                table.ajax.reload(null, false);
            })
            .fail(function (xhr) {
                if (xhr.status === 422) {
                    showErrors(xhr.responseJSON?.errors || {});
                    return;
                }
                notifyError(xhr.responseJSON?.message);
            })
            .always(function () {
                setLoading(false);
            });
    }

    function showPreview(id) {
        $.getJSON(config.baseUrl + '/' + id, function (response) {
            const data = response.data || {};
            const sheets = (data.preview?.sheets || []).map(function (sheet) {
                return '<li>' + escapeHtml(sheet) + '</li>';
            }).join('');
            const history = (data.history || []).map(function (row) {
                return '<tr><td class="px-2 py-1">' + escapeHtml(row.version_label) + '</td><td class="px-2 py-1">' + escapeHtml(row.status_label) + '</td><td class="px-2 py-1">' + escapeHtml(row.default_label) + '</td><td class="px-2 py-1">' + escapeHtml(row.uploaded_at_label) + '</td></tr>';
            }).join('');

            if (window.Swal) {
                window.Swal.fire({
                    title: data.name || 'Document Template',
                    width: 760,
                    html: '<div class="space-y-3 text-left text-sm">' +
                        '<div class="grid gap-2 md:grid-cols-2">' +
                        '<p><span class="text-slate-500">Document Type</span><br><strong>' + escapeHtml(data.document_type_name) + '</strong></p>' +
                        '<p><span class="text-slate-500">Version</span><br><strong>' + escapeHtml(data.version_label) + '</strong></p>' +
                        '<p><span class="text-slate-500">File</span><br><strong>' + escapeHtml(data.original_filename || '-') + '</strong></p>' +
                        '<p><span class="text-slate-500">Storage</span><br><strong>' + (data.storage_exists ? 'Tersedia' : 'Tidak Ada') + '</strong></p>' +
                        '</div>' +
                        '<div class="rounded border border-slate-200 p-3"><p class="font-semibold text-slate-900">Workbook Preview</p><p class="text-xs text-slate-500">' + escapeHtml(data.preview?.message || '-') + '</p><ul class="mt-2 list-disc pl-5">' + (sheets || '<li>Metadata sheet belum tersedia.</li>') + '</ul></div>' +
                        '<div class="rounded border border-slate-200 p-3"><p class="font-semibold text-slate-900">Version History</p><div class="mt-2 overflow-x-auto"><table class="w-full text-xs"><tbody>' + (history || '<tr><td class="px-2 py-2 text-slate-500">Belum ada history.</td></tr>') + '</tbody></table></div></div>' +
                        '</div>',
                });
            }
        });
    }

    function bindEvents() {
        $('[data-document-template-open]').on('click', openCreate);
        $('[data-document-template-close]').on('click', closeModal);
        $form.on('submit', submitForm);
        $form.on('change', '[name="document_type_id"]', function () {
            const $option = $(this).find(':selected');
            if (!$form.find('[name="template_key"]').val()) {
                $form.find('[name="template_key"]').val($option.data('key') || '');
            }
            if (!$form.find('[name="name"]').val()) {
                $form.find('[name="name"]').val($option.text().trim());
            }
        });
        $('#document-template-type-filter, #document-template-category-filter, #document-template-active-filter').on('change', function () {
            clearTimeout(filterTimer);
            filterTimer = setTimeout(function () { table.ajax.reload(); }, 200);
        });
        $('#document-templates-table').on('click', '[data-document-template-show]', function () {
            showPreview($(this).data('document-template-show'));
        });
        $('#document-templates-table').on('click', '[data-document-template-edit]', function () {
            openEdit($(this).data('document-template-edit'));
        });
    }

    $(function () {
        if (!config.datatableUrl || !$('#document-templates-table').length) {
            return;
        }

        initTable();
        bindEvents();
    });
});
