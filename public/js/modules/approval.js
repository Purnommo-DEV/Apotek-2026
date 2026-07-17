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

    const config = window.ApprovalModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $detailModal = $('[data-approval-detail-modal]');

    let table = null;
    let filterTimer = null;

    function approvalUrl(id, action) {
        return config.baseUrl + '/' + id + (action ? '/' + action : '');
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

    function escape(value) {
        return window.App?.escapeHtml ? window.App.escapeHtml(value) : $('<div>').text(value || '').html();
    }

    function badge(value) {
        const classes = {
            'Menunggu Persetujuan': 'bg-amber-50 text-amber-700 border-amber-200',
            Disetujui: 'bg-emerald-50 text-emerald-700 border-emerald-200',
            Ditolak: 'bg-rose-50 text-rose-700 border-rose-200',
        }[value] || 'bg-slate-50 text-slate-700 border-slate-200';

        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-semibold ' + classes + '">' + escape(value || '-') + '</span>';
    }

    function renderActions(row) {
        const buttons = [
            '<button type="button" data-approval-detail="' + row.id + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Detail</button>',
        ];

        if (row.can_process) {
            buttons.push('<button type="button" data-approval-approve="' + row.id + '" class="rounded border border-emerald-200 px-2 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-50">Approve</button>');
            buttons.push('<button type="button" data-approval-reject="' + row.id + '" class="rounded border border-rose-200 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">Reject</button>');
        }

        return '<div class="flex flex-wrap gap-2">' + buttons.join('') + '</div>';
    }

    function dataTableLanguage() {
        return {
            emptyTable: 'Belum ada request approval.',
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
        table = $('#approvals-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.status = $('#approval-status-filter').val();
                    params.module = $('#approval-module-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'id', name: 'id' },
                { data: 'created_at_label', name: 'created_at' },
                { data: 'module_label', name: 'module', orderable: false },
                { data: 'action_label', name: 'action', orderable: false },
                { data: 'matrix_name', name: 'matrix.name', orderable: false },
                { data: 'requested_by_name', name: 'requester.name', orderable: false },
                { data: 'status_label', name: 'status', orderable: false, searchable: false, render: badge },
                { data: 'approved_by_name', name: 'approver.name', orderable: false },
                { data: 'approved_at_label', name: 'approved_at' },
                { data: 'payload_preview', name: 'payload', orderable: false },
                { data: null, orderable: false, searchable: false, render: function (_data, _type, row) { return renderActions(row); } },
            ],
            language: dataTableLanguage(),
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 250);
    }

    function loadApproval(id, callback) {
        $.ajax({
            url: approvalUrl(id),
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

    function showDetail(approval) {
        $('[data-approval-detail-id]').text('#' + approval.id);
        $('[data-approval-detail-module]').text(approval.module_label || '-');
        $('[data-approval-detail-action]').text(approval.action_label || '-');
        $('[data-approval-detail-status]').text(approval.status_label || '-');
        $('[data-approval-detail-matrix]').text(approval.matrix_name || '-');
        $('[data-approval-detail-requester]').text(approval.requested_by_name || '-');
        $('[data-approval-detail-approver]').text(approval.approved_by_name || '-');
        $('[data-approval-detail-approved-at]').text(approval.approved_at || '-');
        $('[data-approval-detail-reason]').text(approval.reason || '-');
        $('[data-approval-detail-notes]').text(approval.approval_notes || '-');

        const rows = (approval.payload || []).map(function (row) {
            return '<tr class="border-b border-gray-100">' +
                '<td class="px-3 py-2 font-semibold text-gray-700">' + escape(row.label) + '</td>' +
                '<td class="px-3 py-2 text-gray-800">' + escape(row.value) + '</td>' +
                '</tr>';
        });

        $('[data-approval-detail-payload]').html(rows.join('') || '<tr><td class="px-3 py-3 text-gray-500" colspan="2">Tidak ada payload.</td></tr>');
        $detailModal.removeClass('hidden').addClass('flex');
    }

    function processApproval(id, action) {
        const isApprove = action === 'approve';

        window.Swal.fire({
            title: isApprove ? 'Setujui Permintaan?' : 'Tolak Permintaan?',
            html: '<div class="space-y-2 text-left text-sm"><p>' + (isApprove ? 'Permintaan akan dilanjutkan ke aksi business yang menunggu persetujuan.' : 'Permintaan akan dihentikan dan aksi business tidak dijalankan.') + '</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Status approval diperbarui.</li><li>Service pemilik modul tetap memvalidasi aturan sebelum eksekusi.</li><li>Keputusan dan catatan disimpan pada Audit Trail.</li></ul></div>',
            input: 'textarea',
            inputLabel: 'Catatan Approval',
            inputPlaceholder: 'Tulis catatan singkat...',
            showCancelButton: true,
            confirmButtonText: isApprove ? 'Setujui' : 'Tolak',
            cancelButtonText: 'Batal',
            confirmButtonColor: isApprove ? '#059669' : '#e11d48',
            showLoaderOnConfirm: true,
            allowOutsideClick: () => !window.Swal.isLoading(),
            preConfirm: function (notes) {
                return $.ajax({
                    url: approvalUrl(id, action),
                    method: 'POST',
                    data: { approval_notes: notes || '' },
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                }).then(function (response) {
                    return response;
                }).catch(function (xhr) {
                    const response = xhr.responseJSON || {};
                    window.Swal.showValidationMessage(response.message || 'Approval gagal diproses.');
                });
            },
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            notifySuccess(result.value?.message || 'Approval berhasil diproses.');
            table.ajax.reload(null, false);
        });
    }

    $(function () {
        initTable();

        $('#approval-status-filter, #approval-module-filter').on('change input', reloadWithDelay);
        $('[data-approval-detail-close]').on('click', function () {
            $detailModal.addClass('hidden').removeClass('flex');
        });

        $('#approvals-table').on('click', '[data-approval-detail]', function () {
            loadApproval($(this).data('approval-detail'), showDetail);
        });

        $('#approvals-table').on('click', '[data-approval-approve]', function () {
            processApproval($(this).data('approval-approve'), 'approve');
        });

        $('#approvals-table').on('click', '[data-approval-reject]', function () {
            processApproval($(this).data('approval-reject'), 'reject');
        });
    });
});
