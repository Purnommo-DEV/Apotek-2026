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

    const config = window.LoyaltyPointModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $modal = $('[data-loyalty-modal]');
    const $form = $('[data-loyalty-form]');
    let table = null;
    let filterTimer = null;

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

    function badge(value) {
        const classes = {
            Perolehan: 'bg-green-50 text-green-700 border-green-200',
            Penukaran: 'bg-blue-50 text-blue-700 border-blue-200',
            Penyesuaian: 'bg-gray-50 text-gray-700 border-gray-200',
            Kadaluarsa: 'bg-amber-50 text-amber-700 border-amber-200',
        }[value] || 'bg-gray-50 text-gray-700 border-gray-200';
        return '<span class="inline-flex rounded border px-2 py-1 text-xs font-medium ' + classes + '">' + value + '</span>';
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]').first();
            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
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

    function initTable() {
        table = $('#loyalty-points-table').DataTable({
            processing: true,
            serverSide: true,
            ajax: {
                url: config.datatableUrl,
                data: function (params) {
                    params.type = $('#loyalty-type-filter').val();
                    params.patient_id = $('#loyalty-patient-filter').val();
                },
            },
            order: [[0, 'desc']],
            columns: [
                { data: 'occurred_label', name: 'occurred_at' },
                { data: 'patient_name', name: 'patient.name', orderable: false },
                { data: 'member_number', name: 'membership.member_number', orderable: false },
                { data: 'type_label', name: 'type', orderable: false, searchable: false, render: badge },
                { data: 'points_label', name: 'points', searchable: false },
                { data: 'balance_before', name: 'balance_before', searchable: false },
                { data: 'balance_after', name: 'balance_after', searchable: false },
                { data: 'expires_label', name: 'expires_at' },
                { data: 'reference_number', name: 'reference_number', defaultContent: '-' },
                { data: 'created_by_name', name: 'creator.name', orderable: false },
                { data: 'description', name: 'description', defaultContent: '-' },
            ],
            language: {
                emptyTable: 'Belum ada transaksi poin.',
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

    function reloadWithDelay() {
        window.clearTimeout(filterTimer);
        filterTimer = window.setTimeout(function () { table.ajax.reload(); }, 300);
    }

    $(function () {
        initTable();

        $('#loyalty-type-filter, #loyalty-patient-filter').on('change input', reloadWithDelay);
        $('[data-loyalty-create]').on('click', function () {
            clearErrors();
            $form[0].reset();
            $form.find('[name="type"]').val('adjustment');
            $modal.removeClass('hidden').addClass('flex');
        });
        $('[data-loyalty-close]').on('click', function () { $modal.addClass('hidden').removeClass('flex'); });

        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
            setLoading(true);
            $.ajax({
                url: config.storeUrl,
                method: 'POST',
                data: $form.serialize(),
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    $modal.addClass('hidden').removeClass('flex');
                    table.ajax.reload(null, false);
                },
                error: function (xhr) {
                    const response = xhr.responseJSON || {};
                    if (xhr.status === 422) {
                        showErrors(response.errors);
                        notifyError(response.message || 'Periksa kembali data yang diisi.');
                        return;
                    }
                    notifyError(response.message);
                },
                complete: function () { setLoading(false); },
            });
        });

        $('[data-loyalty-expire]').on('click', function () {
            window.Swal.fire({
                title: 'Proses kadaluarsa poin?',
                text: 'Poin yang melewati tanggal expired akan dikurangi dari saldo member.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Proses',
                cancelButtonText: 'Batal',
            }).then(function (result) {
                if (!result.isConfirmed) {
                    return;
                }
                $.ajax({
                    url: config.expireUrl,
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    success: function (response) {
                        notifySuccess(response.message);
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) { notifyError((xhr.responseJSON || {}).message); },
                });
            });
        });
    });
});
