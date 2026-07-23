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

    const config = window.AuditTrailModule || {};
    let table = null;
    let filterTimer = null;

    function language() {
        return {
            emptyTable: 'Belum ada audit trail.',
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
        table = $('#audit-trails-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.event = $('#audit-event-filter').val();
                    params.module = $('#audit-module-filter').val();
                    params.user_id = $('#audit-user-filter').val();
                    params.from = $('#audit-from-filter').val();
                    params.to = $('#audit-to-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'created_at_label', name: 'created_at' },
                { data: 'user_name', name: 'user.name', orderable: false },
                { data: 'event_label', name: 'event' },
                { data: 'action_label', name: 'action' },
                { data: 'module', name: 'module', defaultContent: '-' },
                { data: 'auditable_label', name: 'auditable_label', orderable: false },
                { data: 'changes_count', name: 'changes_count', orderable: false, searchable: false },
                { data: 'ip_address', name: 'ip_address', defaultContent: '-' },
                { data: 'description', name: 'description', defaultContent: '-' },
            ],
            language: language(),
        });
    }

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () {
            table.ajax.reload();
        }, 250);
    }

    $(function () {
        initTable();
        $('#audit-event-filter, #audit-module-filter, #audit-user-filter, #audit-from-filter, #audit-to-filter').on('change input', reloadWithDelay);
    });
});
