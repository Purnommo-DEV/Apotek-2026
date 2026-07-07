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

    const config = window.ImportExportModule || {};
    const csrfToken = $('meta[name="csrf-token"]').attr('content');
    const $form = $('[data-import-export-form]');

    function notifySuccess(message) {
        if (message && window.toastr) {
            window.toastr.success(message);
        }
    }

    function notifyError(message) {
        if (window.toastr) {
            window.toastr.error(message || 'Terjadi kesalahan.');
            return;
        }
        alert(message || 'Terjadi kesalahan.');
    }

    function clearErrors() {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showErrors(errors) {
        Object.keys(errors || {}).forEach(function (field) {
            $form.find('[data-error-for="' + field + '"]').text(errors[field][0]).removeClass('hidden');
            $form.find('[name="' + field + '"]').addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading(loading) {
        const $button = $form.find('[type="submit"]');
        if (loading) {
            $button.data('original-text', $button.text().trim()).text($button.data('loading-text')).prop('disabled', true);
            return;
        }
        $button.text($button.data('original-text') || 'Import').prop('disabled', false);
    }

    function renderResult(data) {
        const errors = (data.errors || []).slice(0, 8).map(function (error) {
            return '<li>' + error + '</li>';
        }).join('');
        $('[data-import-result]').removeClass('hidden').html(
            '<p><span class="font-semibold">Sukses:</span> ' + data.success + '</p>' +
            '<p><span class="font-semibold">Gagal:</span> ' + data.failed + '</p>' +
            (errors ? '<ul class="mt-2 list-disc pl-5 text-red-700">' + errors + '</ul>' : '')
        );
    }

    $(function () {
        $form.on('submit', function (event) {
            event.preventDefault();
            clearErrors();
            setLoading(true);
            $.ajax({
                url: config.importUrl,
                method: 'POST',
                data: window.App?.numeric ? window.App.numeric.formData($form[0]) : new FormData($form[0]),
                processData: false,
                contentType: false,
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
                success: function (response) {
                    notifySuccess(response.message);
                    renderResult(response.data || {});
                    $form[0].reset();
                },
                error: function (xhr) {
                    const response = xhr.responseJSON || {};
                    if (xhr.status === 422) {
                        showErrors(response.errors);
                        notifyError(response.message || 'Periksa kembali file import.');
                        return;
                    }
                    notifyError(response.message);
                },
                complete: function () {
                    setLoading(false);
                },
            });
        });
    });
});
