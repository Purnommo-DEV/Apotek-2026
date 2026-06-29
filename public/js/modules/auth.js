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

    const csrfToken = $('meta[name="csrf-token"]').attr('content');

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

    function clearErrors($form) {
        $form.find('[data-error-for]').text('').addClass('hidden');
        $form.find('input, select, textarea').removeClass('border-red-500 focus:border-red-500 focus:ring-red-100');
    }

    function showValidationErrors($form, errors) {
        Object.keys(errors || {}).forEach(function (field) {
            const message = errors[field][0];
            const $error = $form.find('[data-error-for="' + field + '"]');
            const $input = $form.find('[name="' + field + '"]');

            $error.text(message).removeClass('hidden');
            $input.addClass('border-red-500 focus:border-red-500 focus:ring-red-100');
        });
    }

    function setLoading($form, isLoading) {
        const $button = $form.find('[type="submit"]').first();

        if (!$button.length) {
            return;
        }

        if (isLoading) {
            $button.data('original-text', $button.text().trim());
            $button.text($button.data('loading-text') || 'Memproses...');
            $button.prop('disabled', true);
            return;
        }

        $button.text($button.data('original-text'));
        $button.prop('disabled', false);
    }

    function redirectIfNeeded(response) {
        if (response && response.redirect) {
            window.setTimeout(function () {
                window.location.href = response.redirect;
            }, 500);
        }
    }

    function handleAjaxError($form, xhr) {
        const response = xhr.responseJSON || {};

        if (xhr.status === 422) {
            showValidationErrors($form, response.errors);
            notifyError(response.message || 'Periksa kembali data yang diisi.');
            return;
        }

        if ([401, 403, 409, 419].includes(xhr.status)) {
            notifyError(response.message);
            redirectIfNeeded(response);
            return;
        }

        notifyError(response.message);
    }

    function submitAuthForm(event) {
        event.preventDefault();

        const $form = $(this);
        clearErrors($form);
        setLoading($form, true);

        $.ajax({
            url: $form.attr('action'),
            method: $form.attr('method') || 'POST',
            data: $form.serialize(),
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            success: function (response) {
                notifySuccess(response.message);
                redirectIfNeeded(response);
            },
            error: function (xhr) {
                handleAjaxError($form, xhr);
            },
            complete: function () {
                setLoading($form, false);
            },
        });
    }

    function submitLogout(event) {
        event.preventDefault();

        const form = this;

        if (!window.Swal) {
            form.submit();
            return;
        }

        window.Swal.fire({
            title: 'Logout?',
            text: 'Session aktif akan ditutup.',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Logout',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            $.ajax({
                url: $(form).attr('action'),
                method: 'POST',
                data: $(form).serialize(),
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                success: function (response) {
                    notifySuccess(response.message);
                    redirectIfNeeded(response);
                },
                error: function (xhr) {
                    notifyError((xhr.responseJSON || {}).message);
                },
            });
        });
    }

    $(function () {
        $('[data-auth-form]').on('submit', submitAuthForm);
        $('[data-logout-form]').on('submit', submitLogout);

        if (window.App && window.App.flash) {
            notifySuccess(window.App.flash.status);

            (window.App.flash.errors || []).forEach(function (message) {
                notifyError(message);
            });
        }
    });
});
