/* jshint strict: true, undef: true, unused: true, browser: true */
(function () {
    'use strict';

    function pcovInitTabs(root) {
        var tabs = root.querySelectorAll('[data-pcov-tab]');
        var panels = root.querySelectorAll('[data-pcov-panel]');
        var list = root.querySelector('.pcov-admin__categories');
        var current = 0;
        var index;

        function pcovActivate(selected, focus) {
            var selectedId = tabs[selected].getAttribute('data-pcov-tab');
            Array.prototype.forEach.call(tabs, function (tab, position) {
                tab.setAttribute('aria-selected', position === selected ? 'true' : 'false');
                tab.tabIndex = position === selected ? 0 : -1;
            });
            Array.prototype.forEach.call(panels, function (panel) {
                panel.hidden = panel.id !== selectedId;
            });
            current = selected;
            if (focus) {
                tabs[selected].focus();
            }
        }

        function pcovReveal(control) {
            var panel = control;
            while (panel && panel !== root && !panel.hasAttribute('data-pcov-panel')) {
                panel = panel.parentElement;
            }
            if (panel && panel !== root) {
                Array.prototype.forEach.call(tabs, function (tab, position) {
                    if (tab.getAttribute('data-pcov-tab') === panel.id) {
                        pcovActivate(position, false);
                    }
                });
            }
        }

        if (!tabs.length || !list || root.getAttribute('data-pcov-ready') === '1') {
            return;
        }
        root.setAttribute('data-pcov-ready', '1');
        list.setAttribute('role', 'tablist');
        Array.prototype.forEach.call(tabs, function (tab, position) {
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-controls', tab.getAttribute('data-pcov-tab'));
            tab.addEventListener('click', function () {
                pcovActivate(position, false);
            });
            tab.addEventListener('keydown', function (event) {
                var selected = current;
                if (event.key === 'ArrowRight') {
                    selected = (current + 1) % tabs.length;
                } else if (event.key === 'ArrowLeft') {
                    selected = (current + tabs.length - 1) % tabs.length;
                } else if (event.key === 'Home') {
                    selected = 0;
                } else if (event.key === 'End') {
                    selected = tabs.length - 1;
                } else {
                    return;
                }
                event.preventDefault();
                pcovActivate(selected, true);
            });
        });
        Array.prototype.forEach.call(panels, function (panel) {
            panel.setAttribute('role', 'tabpanel');
        });
        pcovActivate(0, false);
        root.addEventListener('invalid', function (event) {
            pcovReveal(event.target);
        }, true);
        for (index = 0; index < panels.length; index += 1) {
            if (panels[index].querySelector('[aria-invalid="true"]')) {
                pcovReveal(panels[index]);
                break;
            }
        }
    }

    function pcovInitForm(form) {
        var status = form.querySelector('.pcov-admin__save-status');
        if (form.getAttribute('data-pcov-ready') === '1') {
            return;
        }
        form.setAttribute('data-pcov-ready', '1');
        form.addEventListener('change', function () {
            form.setAttribute('data-pcov-dirty', '1');
            if (status) {
                status.textContent = form.getAttribute('data-unsaved');
            }
        });
        form.addEventListener('submit', function () {
            Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (button) {
                button.disabled = true;
            });
            if (status) {
                status.textContent = form.getAttribute('data-saving');
            }
        });
    }

    function pcovInit() {
        var error = document.querySelector('.pcov-admin #pcov-settings-errors');
        Array.prototype.forEach.call(document.querySelectorAll('#toplevel_page_pcov-overview a[href="https://codecanyon.net/user/webdesigntrade"]'), function (link) {
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
        });
        Array.prototype.forEach.call(document.querySelectorAll('.pcov-admin [data-pcov-tabs]'), pcovInitTabs);
        Array.prototype.forEach.call(document.querySelectorAll('.pcov-admin [data-pcov-settings-form]'), pcovInitForm);
        if (error) {
            error.focus();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pcovInit);
    } else {
        pcovInit();
    }
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            Array.prototype.forEach.call(document.querySelectorAll('.pcov-admin [data-pcov-settings-form]'), function (form) {
                var status = form.querySelector('.pcov-admin__save-status');
                Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (button) {
                    button.disabled = false;
                });
                if (status) {
                    status.textContent = form.getAttribute('data-pcov-dirty') === '1' ? form.getAttribute('data-unsaved') : '';
                }
            });
        }
    });
}());
