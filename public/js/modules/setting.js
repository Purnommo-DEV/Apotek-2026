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

    const config = window.SystemSettingModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $form = $('[data-setting-form]');
    const $restoreModal = $('[data-setting-restore-modal]');
    const $restoreForm = $('[data-setting-restore-form]');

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

    function setLoading($targetForm, isLoading) {
        const $button = $targetForm.find('[type="submit"]');

        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Memproses...');
            $button.prop('disabled', true);
            return;
        }

        $button.text($button.data('original-text') || 'Simpan');
        $button.prop('disabled', false);
    }

    function clearErrors($targetForm) {
        $targetForm.find('[data-error-for]').text('').addClass('hidden');
        $targetForm.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors($targetForm, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const baseField = field.split('.')[0];
            const $error = $targetForm.find('[data-error-for="' + baseField + '"]');
            const $input = $targetForm.find('[name="' + baseField + '"]');

            $error.text(errors[field][0]).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function submitSettings(event) {
        event.preventDefault();
        clearErrors($form);
        setLoading($form, true);

        $.ajax({
            url: config.updateUrl,
            method: 'POST',
            data: window.App?.numeric ? window.App.numeric.formData($form[0]) : new FormData($form[0]),
            processData: false,
            contentType: false,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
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
                setLoading($form, false);
            },
        });
    }

    function appendBackupRow(backup) {
        const sizeKb = backup.size ? (backup.size / 1024).toFixed(1) + ' KB' : '0 KB';
        const row = [
            '<tr class="border-b border-gray-100">',
            '<td class="px-3 py-3 font-medium text-gray-900">' + backup.file_name + '</td>',
            '<td class="px-3 py-3">' + sizeKb + '</td>',
            '<td class="px-3 py-3">' + backup.status + '</td>',
            '<td class="px-3 py-3">' + (backup.creator || '-') + '</td>',
            '<td class="px-3 py-3">' + (backup.completed_at || '-') + '</td>',
            '<td class="px-3 py-3"><a href="' + backup.download_url + '" class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Download</a></td>',
            '</tr>',
        ].join('');

        $('[data-setting-backup-list]').find('tr td[colspan]').closest('tr').remove();
        $('[data-setting-backup-list]').prepend(row);
    }

    function createBackup() {
        window.Swal.fire({
            title: 'Buat backup database?',
            html: '<div class="space-y-2 text-left text-sm"><p>Data aplikasi dan file terkelola akan dibuat sebagai recovery set ZIP di storage private.</p><p class="font-semibold">Dampak:</p><ul class="list-disc space-y-1 pl-5"><li>Data operasional tidak berubah.</li><li>File hanya dapat diakses melalui permission backup existing.</li><li>Recovery set diverifikasi dan aktivitas backup dicatat pada Audit Trail.</li></ul></div>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Backup',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: config.backupUrl,
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    appendBackupRow(response.data);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    function submitRestore(event) {
        event.preventDefault();
        clearErrors($restoreForm);
        setLoading($restoreForm, true);

        window.Swal.fire({
            title: 'Restore database?',
            html: '<div class="space-y-2 text-left text-sm"><p>Data aplikasi akan diganti sesuai isi file backup yang dipilih.</p><p class="font-semibold">Konsekuensi:</p><ul class="list-disc space-y-1 pl-5"><li>Data setelah waktu backup dapat tergantikan.</li><li>Sistem menjalankan validasi dan mekanisme recovery existing.</li><li>Aktivitas restore dicatat untuk audit.</li></ul><p class="font-semibold text-rose-700">Pastikan file dan waktu backup sudah benar sebelum melanjutkan.</p></div>',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Restore',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#dc2626',
        }).then(function (result) {
            if (!result.isConfirmed) {
                setLoading($restoreForm, false);
                return;
            }

            $.ajax({
                url: config.restoreUrl,
                method: 'POST',
                data: window.App?.numeric ? window.App.numeric.formData($restoreForm[0]) : new FormData($restoreForm[0]),
                processData: false,
                contentType: false,
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    $restoreModal.addClass('hidden').removeClass('flex');
                    $restoreForm[0].reset();
                },
                error: function (xhr) {
                    const response = xhr.responseJSON || {};

                    if (xhr.status === 422) {
                        showErrors($restoreForm, response.errors);
                        notifyError(response.message || 'Periksa kembali data yang diisi.');
                        return;
                    }

                    notifyError(response.message);
                },
                complete: function () {
                    setLoading($restoreForm, false);
                },
            });
        });
    }

    function activateTab(group) {
        $('[data-setting-tab]').removeClass('bg-blue-50 text-blue-700').addClass('text-gray-700 hover:bg-gray-50');
        $('[data-setting-tab="' + group + '"]').addClass('bg-blue-50 text-blue-700').removeClass('text-gray-700 hover:bg-gray-50');
        $('[data-setting-panel]').addClass('hidden');
        $('[data-setting-panel="' + group + '"]').removeClass('hidden');
    }

    $(function () {
        $('[data-setting-tab]').on('click', function () {
            activateTab($(this).data('setting-tab'));
        });

        $form.on('submit', submitSettings);
        $('[data-setting-backup]').on('click', createBackup);

        $('[data-setting-restore-open]').on('click', function () {
            clearErrors($restoreForm);
            $restoreModal.removeClass('hidden').addClass('flex');
        });

        $('[data-setting-restore-close]').on('click', function () {
            $restoreModal.addClass('hidden').removeClass('flex');
        });

        $restoreForm.on('submit', submitRestore);
    });
});
