/* global wp */
(function () {
    'use strict';
    var pcovTranslate = wp.i18n.__;
    function pcovMount(section) {
        var config, url, slots, busy = false, pickers = [];
        if (section.hasAttribute('data-pcov-directory-ready')) { return; }
        try {
            config = JSON.parse(section.getAttribute('data-pcov-directory-config'));
            url = new URL(config.endpoint, window.location.href);
        } catch (error) { return; }
        if (url.origin !== window.location.origin || !/\/portalcove\/v1\/directories\/[1-9][0-9]*\/images$/.test(url.searchParams.get('rest_route') || url.pathname) || typeof config.nonce !== 'string' || !config.nonce || typeof config.expected_revision !== 'number' || !config.slots) { return; }
        slots = config.slots;
        section.setAttribute('data-pcov-directory-ready', 'true');
        Array.prototype.forEach.call(section.querySelectorAll('[data-pcov-media]'), function (picker) {
            var media, slot, value, controls, label, select, button, feedback;
            try { media = JSON.parse(picker.getAttribute('data-pcov-config')); } catch (error) { return; }
            slot = Object.keys(slots).filter(function (key) { return slots[key] === media.field_id; })[0];
            if (!slot || picker.hasAttribute('data-pcov-readonly')) { return; }
            value = media.value;
            controls = document.createElement('div');
            controls.className = 'pcov-public-profile__rotation';
            label = document.createElement('label');
            label.textContent = pcovTranslate('Image rotation', 'portalcove');
            select = document.createElement('select');
            [[90, pcovTranslate('90 degrees counterclockwise', 'portalcove')], [180, pcovTranslate('180 degrees', 'portalcove')], [270, pcovTranslate('90 degrees clockwise', 'portalcove')]].forEach(function (entry) {
                var option = document.createElement('option');
                option.value = String(entry[0]);
                option.textContent = entry[1];
                select.appendChild(option);
            });
            label.appendChild(select);
            button = document.createElement('button');
            button.type = 'button';
            button.textContent = pcovTranslate('Rotate selected image', 'portalcove');
            feedback = document.createElement('p');
            feedback.setAttribute('role', 'status');
            feedback.setAttribute('aria-live', 'polite');
            controls.appendChild(label);
            controls.appendChild(button);
            controls.appendChild(feedback);
            picker.appendChild(controls);
            pickers.push(button);
            picker.addEventListener('pcov:field-value', function (event) {
                if (event.detail && event.detail.fieldId === media.field_id) { value = event.detail.value; }
            });
            picker.addEventListener('pcov:field-restored', function (event) {
                if (event.detail && event.detail.fieldId === media.field_id) { value = event.detail.value; }
            });
            button.addEventListener('click', function () {
                var bytes, operation, reference;
                if (busy) { return; }
                if (!Array.isArray(value) || value.length !== 1 || !value[0].asset_ref) {
                    feedback.textContent = pcovTranslate('Select one image before rotating it.', 'portalcove');
                    return;
                }
                reference = value[0].asset_ref;
                bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);
                operation = Array.prototype.map.call(bytes, function (item) { return ('0' + item.toString(16)).slice(-2); }).join('');
                busy = true;
                pickers.forEach(function (item) { item.disabled = true; });
                picker.dispatchEvent(new CustomEvent('pcov:field-busy', {bubbles: true, detail: {fieldId: media.field_id, busy: true}}));
                feedback.textContent = pcovTranslate('Rotating image…', 'portalcove');
                window.fetch(url.href, {
                    method: 'POST', credentials: 'same-origin', cache: 'no-store',
                    headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce},
                    body: JSON.stringify({slot: slot, asset: reference, operation_id: operation, expected_revision: config.expected_revision, rotation: Number(select.value)})
                }).then(function (response) {
                    return response.json().then(function (result) {
                        if (!response.ok || !result.data || !result.data.asset || !result.data.asset.asset) {
                            throw new Error(result.message || pcovTranslate('The image could not be rotated.', 'portalcove'));
                        }
                        return result.data.asset.asset;
                    });
                }).then(function (asset) {
                    value = [{asset_ref: asset, metadata: value[0].metadata || {}}];
                    picker.dispatchEvent(new CustomEvent('pcov:field-restore', {detail: {fieldId: media.field_id, value: value}}));
                    picker.dispatchEvent(new CustomEvent('pcov:field-value', {bubbles: true, detail: {fieldId: media.field_id, value: value}}));
                    feedback.textContent = pcovTranslate('Image rotated. Save your profile to apply it.', 'portalcove');
                }).catch(function (error) {
                    feedback.textContent = error.message;
                }).then(function () {
                    busy = false;
                    pickers.forEach(function (item) { item.disabled = false; });
                    picker.dispatchEvent(new CustomEvent('pcov:field-busy', {bubbles: true, detail: {fieldId: media.field_id, busy: false}}));
                });
            });
        });
        section.addEventListener('pcov:form-complete', function (event) {
            var resource = event.detail && event.detail.resource;
            if (resource && resource.kind === 'user' && resource.id === config.user_id && typeof resource.revision === 'number') { config.expected_revision = resource.revision; }
        });
    }
    function pcovScan(root) {
        if (!root || !root.querySelectorAll) { return; }
        if (root.matches && root.matches('[data-pcov-directory-owner]')) { pcovMount(root); }
        Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-directory-owner]'), pcovMount);
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { pcovScan(document); }); }
    else { pcovScan(document); }
    document.addEventListener('pcov:mounted', function (event) { pcovScan(event.detail || document); });
}());

(function () {
    'use strict';
    if (!wp.blocks || !wp.element || !wp.components || !wp.data || !wp.apiFetch) { return; }
    var pcovH = wp.element.createElement, pcovUseState = wp.element.useState, pcovUseEffect = wp.element.useEffect, pcovT = wp.i18n.__;
    function pcovEdit(component, props) {
        var directoriesState = pcovUseState([]), directories = directoriesState[0], setDirectories = directoriesState[1];
        var membersState = pcovUseState([]), members = membersState[0], setMembers = membersState[1];
        var pageState = pcovUseState(1), page = pageState[0], setPage = pageState[1];
        var pagesState = pcovUseState(0), pages = pagesState[0], setPages = pagesState[1];
        var searchState = pcovUseState(''), search = searchState[0], setSearch = searchState[1];
        var errorState = pcovUseState(''), error = errorState[0], setError = errorState[1];
        var previewState = pcovUseState(''), preview = previewState[0], setPreview = previewState[1];
        var postId = wp.data.useSelect(function (select) { return select('core/editor').getCurrentPostId(); }, []);
        var selected = directories.filter(function (entry) { return entry.id === props.attributes.directoryId; })[0];
        pcovUseEffect(function () {
            var current = true;
            if (!postId) { return function () { current = false; }; }
            wp.apiFetch({path: '/portalcove/v1/directories/catalog?editor_post_id=' + postId}).then(function (result) {
                if (current) { setDirectories(result.items); setError(''); }
            }).catch(function (failure) { if (current) { setError(failure.message || pcovT('The directory choices are unavailable.', 'portalcove')); } });
            return function () { current = false; };
        }, [postId]);
        pcovUseEffect(function () {
            var current = true;
            setMembers([]);
            if (!postId || !props.attributes.directoryId) { return function () { current = false; }; }
            wp.apiFetch({path: '/portalcove/v1/directories/' + props.attributes.directoryId + '/catalog-members?editor_post_id=' + postId + '&page=' + page + '&search=' + encodeURIComponent(search)}).then(function (result) {
                if (current) { setMembers(result.items); setPages(result.total_pages); setError(''); }
            }).catch(function (failure) { if (current) { setError(failure.message || pcovT('The listed members are unavailable.', 'portalcove')); } });
            return function () { current = false; };
        }, [postId, props.attributes.directoryId, page, search]);
        pcovUseEffect(function () {
            var current = true;
            setPreview('');
            if (!postId || !props.attributes.directoryId || !props.attributes.userId || (component === 'field' && !props.attributes.fieldId)) { return function () { current = false; }; }
            wp.apiFetch({path: '/portalcove/v1/directories/' + props.attributes.directoryId + '/preview?editor_post_id=' + postId + '&user_id=' + props.attributes.userId + '&component=' + component + '&field_id=' + encodeURIComponent(props.attributes.fieldId || '')}).then(function (result) {
                if (current) { setPreview(result.html); setError(''); }
            }).catch(function (failure) { if (current) { setError(failure.message || pcovT('The current public preview is unavailable.', 'portalcove')); } });
            return function () { current = false; };
        }, [postId, props.attributes.directoryId, props.attributes.userId, props.attributes.fieldId, component]);
        var memberOptions = [{label: pcovT('Select a currently listed member', 'portalcove'), value: '0'}].concat(members.map(function (entry) { return {label: entry.label, value: String(entry.id)}; }));
        if (props.attributes.userId && !members.some(function (entry) { return entry.id === props.attributes.userId; })) {
            memberOptions.push({label: pcovT('Saved member selection (current permission checked in preview)', 'portalcove'), value: String(props.attributes.userId)});
        }
        var controls = [
            pcovH(wp.components.SelectControl, {key: 'directory', label: pcovT('Directory', 'portalcove'), value: String(props.attributes.directoryId || 0), options: [{label: pcovT('Select a saved directory', 'portalcove'), value: '0'}].concat(directories.map(function (entry) { return {label: entry.label, value: String(entry.id)}; })), onChange: function (value) { props.setAttributes({directoryId: Number(value), userId: 0, fieldId: ''}); setPage(1); setSearch(''); }}),
            pcovH(wp.components.TextControl, {key: 'search', label: pcovT('Search listed members', 'portalcove'), value: search, onChange: function (value) { setSearch(value); setPage(1); }}),
            pcovH(wp.components.SelectControl, {key: 'member', label: pcovT('Listed member', 'portalcove'), value: String(props.attributes.userId || 0), options: memberOptions, onChange: function (value) { props.setAttributes({userId: Number(value)}); }})
        ];
        if (component === 'field') {
            controls.push(pcovH(wp.components.SelectControl, {key: 'field', label: pcovT('Public profile field', 'portalcove'), value: props.attributes.fieldId, options: [{label: pcovT('Select a public field', 'portalcove'), value: ''}].concat(Object.keys(selected ? selected.labels : {}).map(function (id) { return {label: selected.labels[id], value: id}; })), onChange: function (value) { props.setAttributes({fieldId: value}); }}));
        }
        controls.push(pcovH(wp.components.Button, {key: 'previous', disabled: page < 2, onClick: function () { setPage(page - 1); }}, pcovT('Previous members', 'portalcove')));
        controls.push(pcovH(wp.components.Button, {key: 'next', disabled: page >= pages, onClick: function () { setPage(page + 1); }}, pcovT('Next members', 'portalcove')));
        if (error) { controls.push(pcovH(wp.components.Notice, {key: 'error', status: 'error', isDismissible: false}, error)); }
        if (preview) { controls.push(pcovH('div', {key: 'actual-preview', 'aria-label': pcovT('Current public preview', 'portalcove'), dangerouslySetInnerHTML: {__html: preview}})); }
        controls.push(pcovH('p', {key: 'preview'}, pcovT('The published component rechecks the current directory, member and public-field permissions. This editor selection sends no profile command.', 'portalcove')));
        return pcovH('div', {className: 'pcov-directory'}, controls);
    }
    var titles = {card: pcovT('Public Profile Card', 'portalcove'), avatar: pcovT('Public Profile Avatar', 'portalcove'), cover: pcovT('Public Profile Cover', 'portalcove'), field: pcovT('Public Profile Field', 'portalcove')};
    ['card', 'avatar', 'cover', 'field'].forEach(function (component) {
        var name = 'portalcove/profile-' + component;
        if (wp.blocks.getBlockType(name)) { return; }
        wp.blocks.registerBlockType(name, {apiVersion: 3, title: titles[component], category: 'widgets', icon: 'id', attributes: {directoryId: {type: 'integer', default: 0}, userId: {type: 'integer', default: 0}, fieldId: {type: 'string', default: ''}}, edit: function (props) { return pcovEdit(component, props); }, save: function () { return null; }});
    });
}());

(function () {
    'use strict';
    var pcovT = wp.i18n.__, pcovClone = 0;
    function pcovValue(control) {
        var type = control.getAttribute('data-pcov-type'), lines;
        if (type === 'bool') { return control.checked; }
        if (type === 'number') { return Number(control.value); }
        if (type === 'nullable') { return control.value.trim() || null; }
        if (type === 'multi') { return Array.prototype.filter.call(control.options, function (option) { return option.selected; }).map(function (option) { return option.value; }); }
        if (type === 'ids' || type === 'lines') {
            lines = control.value.split(type === 'ids' ? /[\r\n,]+/ : /[\r\n]+/).map(function (value) { return value.trim(); }).filter(function (value) { return value !== ''; });
            return type === 'ids' ? lines.map(function (value) { return /^[1-9][0-9]*$/.test(value) ? Number(value) : null; }) : lines;
        }
        return control.value;
    }
    function pcovRead(root, onlyRoot) {
        var result = {};
        Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-setting]'), function (control) {
            var path, target;
            if (onlyRoot && control.closest('[data-pcov-settings-collection]')) { return; }
            path = control.getAttribute('data-pcov-setting').split('.');
            target = result;
            if (path.length === 2) { if (!target[path[0]]) { target[path[0]] = {}; } target = target[path.shift()]; }
            target[path[0]] = pcovValue(control);
        });
        return result;
    }
    function pcovSettings(form) {
        var config, url, feedback = form.querySelector('[data-pcov-settings-feedback]'), busy = false;
        if (form.hasAttribute('data-pcov-settings-ready')) { return; }
        try { config = JSON.parse(form.getAttribute('data-pcov-directory-settings')); url = new URL(config.endpoint, window.location.href); } catch (error) { return; }
        if (url.origin !== window.location.origin || !/\/portalcove\/v1\/directories\/[1-9][0-9]*\/configuration$/.test(url.searchParams.get('rest_route') || url.pathname) || typeof config.nonce !== 'string' || typeof config.revision !== 'number') { return; }
        form.setAttribute('data-pcov-settings-ready', 'true');
        form.addEventListener('click', function (event) {
            var button = event.target.closest('button'), row, collection, clone, replacement = {};
            if (!button || button.type === 'submit') { return; }
            row = button.closest('[data-pcov-settings-row]');
            collection = button.closest('[data-pcov-settings-collection]');
            if (!collection) { return; }
            if (button.hasAttribute('data-pcov-settings-add')) {
                clone = collection.querySelector('template').content.cloneNode(true);
                Array.prototype.forEach.call(clone.querySelectorAll('[id]'), function (element) { replacement[element.id] = element.id + '-clone-' + (++pcovClone); element.id = replacement[element.id]; });
                Array.prototype.forEach.call(clone.querySelectorAll('label[for]'), function (label) { label.htmlFor = replacement[label.htmlFor] || label.htmlFor; });
                collection.insertBefore(clone, collection.querySelector('template'));
                collection.querySelector('template').previousElementSibling.querySelector('input,select,textarea,button').focus();
            } else if (row && button.hasAttribute('data-pcov-settings-remove')) {
                row.remove(); collection.querySelector('[data-pcov-settings-add]').focus();
            } else if (row && button.hasAttribute('data-pcov-settings-up')) {
                if (row.previousElementSibling && row.previousElementSibling.hasAttribute('data-pcov-settings-row')) { collection.insertBefore(row, row.previousElementSibling); button.focus(); }
            } else if (row && button.hasAttribute('data-pcov-settings-down')) {
                if (row.nextElementSibling && row.nextElementSibling.hasAttribute('data-pcov-settings-row')) { collection.insertBefore(row.nextElementSibling, row); button.focus(); }
            }
        });
        form.addEventListener('submit', function (event) {
            var payload, submit = form.querySelector('button[type="submit"]');
            event.preventDefault(); if (busy) { return; }
            payload = pcovRead(form, true);
            Array.prototype.forEach.call(form.querySelectorAll('[data-pcov-settings-collection]'), function (collection) {
                var key = collection.getAttribute('data-pcov-settings-collection'), rows = Array.prototype.map.call(collection.querySelectorAll('[data-pcov-settings-row]'), function (row) { return pcovRead(row, false); });
                if (key === 'filters') { payload.filters = {}; rows.forEach(function (row) { payload.filters[row.field_id] = row.choices; }); }
                else { payload[key] = rows; }
            });
            busy = true; submit.disabled = true; feedback.textContent = pcovT('Saving directory…', 'portalcove');
            window.fetch(url.href, {method: 'PUT', credentials: 'same-origin', cache: 'no-store', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce}, body: JSON.stringify({expected_revision: config.revision, configuration: payload})}).then(function (response) {
                return response.json().then(function (result) { if (!response.ok || typeof result.revision !== 'number') { throw new Error(result.message || pcovT('The directory could not be saved.', 'portalcove')); } return result; });
            }).then(function (result) { config.revision = result.revision; feedback.textContent = result.permalinks_activated === false ? pcovT('Directory saved. Profile links could not be activated. Reload this page and save again to retry.', 'portalcove') : pcovT('Directory saved. Reload this page after changing the user form to load its current field choices.', 'portalcove'); }).catch(function (error) { feedback.textContent = error.message; }).then(function () { busy = false; submit.disabled = false; });
        });
    }
    function pcovScan(root) { if (!root || !root.querySelectorAll) { return; } if (root.matches && root.matches('[data-pcov-directory-settings]')) { pcovSettings(root); } Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-directory-settings]'), pcovSettings); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { pcovScan(document); }); } else { pcovScan(document); }
    document.addEventListener('pcov:mounted', function (event) { pcovScan(event.detail || document); });
}());
