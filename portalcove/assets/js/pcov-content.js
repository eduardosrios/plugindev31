/* global wp */
(function () {
    'use strict';
    var translate = wp.i18n.__;
    var mounted = new window.WeakSet();
    function pcovUuid() {
        var bytes = new Uint8Array(16);
        if (!window.crypto || !window.crypto.getRandomValues) { throw new Error(translate('Secure browser actions are unavailable.', 'portalcove')); }
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        return Array.prototype.map.call(bytes, function (value, index) { return (index === 4 || index === 6 || index === 8 || index === 10 ? '-' : '') + ('0' + value.toString(16)).slice(-2); }).join('');
    }
    function pcovMount(container) {
        var roots = container.matches && container.matches('[data-pcov-content]') ? [container] : container.querySelectorAll('[data-pcov-content]');
        Array.prototype.forEach.call(roots, function (root) {
            var transport;
            var busy = false;
            var opener = null;
            var activeRecord = null;
            var pending = null;
            var editorRequest = null;
            var editorSaved = false;
            var filters = root.querySelector('[data-pcov-filters]');
            var feedback = root.querySelector('[data-pcov-feedback]');
            var editor = root.querySelector('[data-pcov-editor-dialog]');
            var confirmation = root.querySelector('[data-pcov-confirm]');
            if (mounted.has(root) || !filters) { return; }
            try { transport = JSON.parse(root.getAttribute('data-pcov-transport')); } catch (error) { return; }
            mounted.add(root);
            function pcovMessage(message, failed) {
                feedback.textContent = message;
                feedback.hidden = false;
                feedback.setAttribute('role', failed ? 'alert' : 'status');
                feedback.classList.toggle('pcov-content__feedback--error', failed);
                feedback.focus();
            }
            function pcovSetBusy(value) {
                busy = value;
                root.setAttribute('aria-busy', value ? 'true' : 'false');
                Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-action], [data-pcov-bulk], [data-pcov-page], [data-pcov-confirm-accept]'), function (button) {
                    if (value) { button.setAttribute('data-pcov-was-disabled', button.disabled ? 'true' : 'false'); button.disabled = true; }
                    else if (button.hasAttribute('data-pcov-was-disabled')) { button.disabled = button.getAttribute('data-pcov-was-disabled') === 'true'; button.removeAttribute('data-pcov-was-disabled'); }
                });
            }
            function pcovFilters(page) {
                var result = {page: page || 1};
                Array.prototype.forEach.call(filters.elements, function (field) {
                    if (!field.name || field.disabled) { return; }
                    if (field.name === 'tag_ids') { result.tag_ids = Array.prototype.filter.call(field.options, function (option) { return option.selected; }).map(function (option) { return Number(option.value); }); }
                    else if (field.value !== '') { result[field.name] = field.name === 'form_id' || field.name === 'per_page' ? Number(field.value) : field.value; }
                });
                return result;
            }
            function pcovRequest(url, data, signal) {
                var target = new URL(url, window.location.href);
                if (target.origin !== window.location.origin) { return window.Promise.reject(new Error(translate('This destination is unavailable.', 'portalcove'))); }
                return window.fetch(target.href, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': transport.nonce}, body: JSON.stringify(data), signal: signal}).then(function (response) {
                    return response.json().then(function (payload) {
                        if (!response.ok || payload.code) { throw new Error(payload.message || translate('The action could not be completed.', 'portalcove')); }
                        return payload.data || payload;
                    });
                });
            }
            function pcovRefresh(page, message, failed) {
                if (!transport.list_url || busy) { return window.Promise.resolve(); }
                pcovSetBusy(true);
                return pcovRequest(transport.list_url, {instance_id: root.id, form_id: Number(root.getAttribute('data-pcov-form')), filters: pcovFilters(page)}).then(function (data) {
                    var host = document.createElement('div');
                    var replacement;
                    if (data.instance_id !== root.id || typeof data.html !== 'string') { throw new Error(translate('The refreshed content did not match this view.', 'portalcove')); }
                    host.innerHTML = data.html;
                    replacement = host.querySelector('[data-pcov-content]');
                    if (!replacement || replacement.id !== root.id) { throw new Error(translate('The refreshed content did not match this view.', 'portalcove')); }
                    root.replaceWith(replacement);
                    pcovMount(replacement);
                    if (message) { var refreshedFeedback = replacement.querySelector('[data-pcov-feedback]'); refreshedFeedback.textContent = message; refreshedFeedback.hidden = false; refreshedFeedback.setAttribute('role', failed ? 'alert' : 'status'); refreshedFeedback.classList.toggle('pcov-content__feedback--error', !!failed); refreshedFeedback.focus(); } else { replacement.querySelector('h2').focus(); }
                    replacement.dispatchEvent(new CustomEvent('pcov:content-mounted', {bubbles: true, detail: {instanceId: replacement.id}}));
                }).catch(function (error) { pcovMessage(error.message, true); }).then(function () { pcovSetBusy(false); });
            }
            function pcovCloseEditor() {
                if (editorRequest) { editorRequest.abort(); editorRequest = null; }
                if (editor.open) { editor.close(); }
                editor.querySelector('[data-pcov-editor-body]').replaceChildren();
                activeRecord = null;
                if (opener && opener.isConnected) { opener.focus(); }
                if (editorSaved) { editorSaved = false; pcovRefresh(Number(root.getAttribute('data-pcov-page-current'))); }
            }
            function pcovOpenEditor(button, reloadRecord) {
                var inline = button.getAttribute('data-pcov-open') === 'inline';
                var record = reloadRecord ? reloadRecord.id : Number(button.getAttribute('data-pcov-record-id') || 0);
                var selectedForm = reloadRecord ? reloadRecord.formId : Number(button.getAttribute('data-pcov-form-id'));
                if (!reloadRecord && !inline && root.getAttribute('data-pcov-presentation') === 'page' && button.href) { window.location.assign(button.href); return; }
                if (!transport.editor_url || typeof editor.showModal !== 'function') { pcovMessage(translate('Open the full editing page to continue.', 'portalcove'), true); return; }
                opener = button;
                activeRecord = record;
                editor.classList.toggle('pcov-content__dialog--drawer', root.getAttribute('data-pcov-presentation') === 'drawer');
                editor.querySelector('[data-pcov-editor-body]').textContent = translate('Loading editor…', 'portalcove');
                if (!editor.open) { editor.showModal(); }
                editorRequest = new window.AbortController();
                pcovRequest(transport.editor_url, {instance_id: root.id, form_id: Number(root.getAttribute('data-pcov-form')), selected_form_id: selectedForm, post_id: record || null, inline_field_id: inline ? button.getAttribute('data-pcov-field-id') : null}, editorRequest.signal).then(function (data) {
                    var body = editor.querySelector('[data-pcov-editor-body]');
                    if (!editor.open || activeRecord !== record || data.instance_id !== root.id || typeof data.html !== 'string') { return; }
                    body.innerHTML = data.html;
                    body.dispatchEvent(new CustomEvent('pcov:content-mounted', {bubbles: true, detail: {instanceId: root.id}}));
                    if (body.querySelector('h3')) { body.querySelector('h3').focus(); }
                }).catch(function (error) { if (error.name !== 'AbortError' && editor.open) { editor.querySelector('[data-pcov-editor-body]').textContent = error.message; } });
            }
            function pcovItems(rows) {
                return rows.map(function (row) { return {id: Number(row.getAttribute('data-pcov-record')), revision: Number(row.getAttribute('data-pcov-revision')), operation_id: pcovUuid()}; });
            }
            function pcovConfirm(action, rows, state, button) {
                if (busy || !rows.length || !transport.action_url) { return; }
                if (typeof confirmation.showModal !== 'function') { pcovMessage(translate('This browser cannot display the required confirmation.', 'portalcove'), true); return; }
                opener = button;
                pending = {action: action, items: pcovItems(rows), state: state};
                confirmation.querySelector('[data-pcov-confirm-text]').textContent = action === 'trash' ? translate('Move the selected content to Trash? You can restore it where your workflow allows.', 'portalcove') : translate('Apply this action to the selected content? Current permissions and workflow conditions will be checked again.', 'portalcove');
                confirmation.showModal();
                confirmation.querySelector('[data-pcov-confirm-cancel]').focus();
            }
            filters.addEventListener('submit', function (event) { if (transport.list_url) { event.preventDefault(); pcovRefresh(1); } });
            root.addEventListener('click', function (event) {
                var button = event.target.closest('button, a');
                var row;
                if (!button || !root.contains(button) || busy) { return; }
                if (button.hasAttribute('data-pcov-open')) { if (button.href && (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0 || (root.getAttribute('data-pcov-presentation') === 'page' && button.getAttribute('data-pcov-open') !== 'inline'))) { return; } event.preventDefault(); pcovOpenEditor(button); }
                if (button.hasAttribute('data-pcov-page')) { pcovRefresh(Number(button.getAttribute('data-pcov-page'))); }
                if (button.hasAttribute('data-pcov-reset')) { filters.reset(); Array.prototype.forEach.call(filters.elements, function (field) { if (field.name === 'search' || field.name === 'status' || field.name === 'date_from' || field.name === 'date_to') { field.value = ''; } if (field.name === 'tag_ids') { Array.prototype.forEach.call(field.options, function (option) { option.selected = false; }); } }); pcovRefresh(1); }
                if (button.hasAttribute('data-pcov-close')) { pcovCloseEditor(); }
                if (button.hasAttribute('data-pcov-action')) { row = button.closest('[data-pcov-record]'); pcovConfirm(button.getAttribute('data-pcov-action'), [row], button.getAttribute('data-pcov-state'), button); }
                if (button.hasAttribute('data-pcov-bulk')) { pcovConfirm(button.getAttribute('data-pcov-bulk'), Array.prototype.map.call(root.querySelectorAll('[data-pcov-select]:checked'), function (input) { return input.closest('[data-pcov-record]'); }), null, button); }
                if (button.hasAttribute('data-pcov-confirm-cancel')) { pending = null; confirmation.close(); if (opener) { opener.focus(); } }
                if (button.hasAttribute('data-pcov-confirm-accept') && pending) {
                    pcovSetBusy(true);
                    pcovRequest(transport.action_url, {instance_id: root.id, form_id: Number(root.getAttribute('data-pcov-form')), action: pending.action, items: pending.items, state: pending.state}).then(function (data) {
                        var failures = data.items.filter(function (item) { return !item.ok; });
                        var message = data.failure_count ? failures.map(function (item) { return item.error.message; }).join(' ') : translate('Content updated.', 'portalcove');
                        pending = null;
                        confirmation.close();
                        pcovSetBusy(false);
                        pcovRefresh(Number(root.getAttribute('data-pcov-page-current')), message, data.failure_count > 0);
                        root.dispatchEvent(new CustomEvent('pcov:content-updated', {bubbles: true, detail: {instanceId: root.id, successCount: data.success_count, failureCount: data.failure_count}}));
                    }).catch(function (error) { pcovMessage(error.message, true); }).then(function () { pcovSetBusy(false); });
                }
            });
            root.addEventListener('change', function (event) { if (event.target.name === 'form_id') { filters.elements.post_type.value = event.target.options[event.target.selectedIndex].getAttribute('data-pcov-type'); filters.elements.status.value = ''; } if (event.target.name === 'post_type') { Array.prototype.some.call(filters.elements.form_id.options, function (option) { if (option.getAttribute('data-pcov-type') === event.target.value) { filters.elements.form_id.value = option.value; return true; } return false; }); filters.elements.status.value = ''; } if (event.target.hasAttribute('data-pcov-select-all')) { Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-select]:not(:disabled)'), function (input) { input.checked = event.target.checked; }); } });
            editor.addEventListener('cancel', function (event) { event.preventDefault(); pcovCloseEditor(); });
            confirmation.addEventListener('cancel', function () { pending = null; if (opener) { opener.focus(); } });
            root.addEventListener('pcov:form-complete', function (event) {
                var resource = event.detail && event.detail.resource;
                if (!editor.contains(event.target) || !editor.open || !resource || (activeRecord !== 0 && resource.id !== activeRecord)) { return; }
                if (event.detail.mode === 'draft') { editorSaved = true; pcovOpenEditor(opener, {id: resource.id, formId: event.detail.formId}); return; }
                editorSaved = false; pcovCloseEditor();
                pcovRefresh(Number(root.getAttribute('data-pcov-page-current')));
            });
            root.addEventListener('submit', function (event) {
                var form = event.target;
                if (!form.hasAttribute('data-pcov-preferences')) { return; }
                event.preventDefault();
                if (!transport.preferences_url || busy) { return; }
                pcovSetBusy(true);
                pcovRequest(transport.preferences_url, {columns: Array.prototype.map.call(form.querySelectorAll('[name="columns"]:checked'), function (input) { return input.value; }), expected_revision: Number(form.getAttribute('data-pcov-revision')), per_page: Number(filters.elements.per_page.value), orderby: filters.elements.orderby.value, order: filters.elements.order.value}).then(function () { pcovSetBusy(false); pcovRefresh(1); }).catch(function (error) { pcovMessage(error.message, true); }).then(function () { pcovSetBusy(false); });
            });
        });
    }
    document.addEventListener('DOMContentLoaded', function () { pcovMount(document); });
    document.addEventListener('pcov:content-mounted', function (event) { pcovMount(event.target); });
    if (document.readyState !== 'loading') { pcovMount(document); }
}());
