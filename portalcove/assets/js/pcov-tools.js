/* PortalCove scoped tools: native validation, explicit confirmation and duplicate-submit prevention. */
(function () {
    'use strict';
    function pcovBind(form) {
        if (form.dataset.pcovBound === '1') {
            return;
        }
        form.dataset.pcovBound = '1';
        form.addEventListener('submit', function (event) {
            var message = form.getAttribute('data-pcov-confirm');
            if (form.dataset.pcovSubmitting === '1') {
                event.preventDefault();
                return;
            }
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
                return;
            }
            if (message && !window.confirm(message)) {
                event.preventDefault();
                return;
            }
            form.dataset.pcovSubmitting = '1';
            form.setAttribute('aria-busy', 'true');
            window.setTimeout(function () {
                form.querySelectorAll('button[type="submit"]').forEach(function (button) {
                    if (!button.disabled) {
                        button.dataset.pcovPending = '1';
                        button.disabled = true;
                    }
                });
            }, 0);
        });
    }
    function pcovInit() {
        document.querySelectorAll('.pcov-admin [data-pcov-tools-form]').forEach(pcovBind);
    }
    document.addEventListener('DOMContentLoaded', pcovInit);
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('.pcov-admin [data-pcov-tools-form]').forEach(function (form) {
            delete form.dataset.pcovSubmitting;
            form.removeAttribute('aria-busy');
            form.querySelectorAll('[data-pcov-pending="1"]').forEach(function (button) {
                button.disabled = false;
                delete button.dataset.pcovPending;
            });
        });
        pcovInit();
    });
    if (document.readyState !== 'loading') {
        pcovInit();
    }
}());
