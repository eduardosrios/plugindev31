(function () {
    'use strict';

    function pcovParse(text, fallback) {
        try { return JSON.parse(text); } catch (error) { return fallback; }
    }

    function pcovList(root, selector) {
        return Array.prototype.slice.call(root.querySelectorAll(selector));
    }

    function pcovOwnFields(container) {
        return pcovList(container, '[data-pcov-field]').filter(function (field) {
            var parent = field.parentElement.closest('[data-pcov-field]');
            return !parent || parent === container || !container.contains(parent);
        });
    }

    function pcovBlank(value) {
        return value === null || value === false || value === '' || (Array.isArray(value) && value.length === 0);
    }

    function pcovDecimal(value) {
        var text = String(value), sign = '', parts;
        if (!/^-?\d+(?:\.\d{1,6})?$/.test(text)) { return null; }
        if (text.charAt(0) === '-') { sign = '-'; text = text.slice(1); }
        parts = text.split('.');
        parts[0] = parts[0].replace(/^0+(?=\d)/, '');
        parts[1] = (parts[1] || '').replace(/0+$/, '');
        if (parts[0] === '0' && !parts[1]) { sign = ''; }
        return sign + parts[0] + (parts[1] ? '.' + parts[1] : '');
    }

    function pcovDecimalCompare(a, b) {
        var negativeA = a.charAt(0) === '-', negativeB = b.charAt(0) === '-', partsA, partsB, intA, intB, fracA, fracB, result;
        if (negativeA !== negativeB) { return negativeA ? -1 : 1; }
        partsA = (negativeA ? a.slice(1) : a).split('.');
        partsB = (negativeB ? b.slice(1) : b).split('.');
        intA = partsA[0]; intB = partsB[0];
        fracA = ((partsA[1] || '') + '000000').slice(0, 6);
        fracB = ((partsB[1] || '') + '000000').slice(0, 6);
        result = intA.length === intB.length ? (intA === intB ? (fracA === fracB ? 0 : (fracA < fracB ? -1 : 1)) : (intA < intB ? -1 : 1)) : (intA.length < intB.length ? -1 : 1);
        return negativeA ? -result : result;
    }

    function pcovEvaluate(rule, values, available, fields, rowValues, rowAvailable) {
        var actual, expected, ref, source, scope, operation, comparison, decimal, found;
        if (rule === null || typeof rule === 'undefined') { return true; }
        if (rule.kind === 'all') { return rule.rules.every(function (child) { return pcovEvaluate(child, values, available, fields, rowValues, rowAvailable); }); }
        if (rule.kind === 'any') { return rule.rules.some(function (child) { return pcovEvaluate(child, values, available, fields, rowValues, rowAvailable); }); }
        if (rule.kind !== 'rule' || !rule.ref) { return false; }
        ref = rule.ref.field_id;
        source = rule.ref.scope === 'row' ? rowValues : values;
        scope = rule.ref.scope === 'row' ? rowAvailable : available;
        if (!scope || !scope[ref] || !source || !Object.prototype.hasOwnProperty.call(source, ref)) { return false; }
        actual = source[ref];
        if (rule.ref.part) {
            if (!actual || !Object.prototype.hasOwnProperty.call(actual, rule.ref.part)) { return false; }
            actual = actual[rule.ref.part];
        }
        expected = rule.value; operation = rule.operator;
        if (operation === 'is_empty') { return pcovBlank(actual); }
        if (operation === 'is_not_empty') { return !pcovBlank(actual); }
        if (operation.indexOf('count_') === 0) {
            if (!Array.isArray(actual) || typeof expected !== 'number') { return false; }
            return operation === 'count_eq' ? actual.length === expected : (operation === 'count_gte' ? actual.length >= expected : (operation === 'count_lte' && actual.length <= expected));
        }
        decimal = fields[ref] && ['number', 'range'].indexOf(fields[ref].type) !== -1;
        if (operation === 'in' || operation === 'not_in') {
            if (!Array.isArray(expected)) { return false; }
            if (decimal) {
                actual = pcovDecimal(actual); expected = expected.map(pcovDecimal);
                if (actual === null || expected.indexOf(null) !== -1) { return false; }
            }
            found = expected.indexOf(actual) !== -1;
            return operation === 'in' ? found : !found;
        }
        if ((operation === 'contains' || operation === 'not_contains') && Array.isArray(actual)) {
            found = actual.indexOf(expected) !== -1;
            return operation === 'contains' ? found : !found;
        }
        if (decimal) {
            actual = pcovDecimal(actual); expected = pcovDecimal(expected);
            if (actual === null || expected === null) { return false; }
            comparison = pcovDecimalCompare(actual, expected);
        } else {
            if (typeof actual !== typeof expected || ['string', 'number', 'boolean'].indexOf(typeof actual) === -1) { return false; }
            if (typeof actual === 'string' && rule.case_sensitive === false) { actual = actual.toLowerCase(); expected = expected.toLowerCase(); }
            comparison = actual === expected ? 0 : (actual < expected ? -1 : 1);
        }
        if (operation === 'eq') { return comparison === 0; }
        if (operation === 'ne') { return comparison !== 0; }
        if (operation === 'gt' || operation === 'after') { return comparison > 0; }
        if (operation === 'gte' || operation === 'on_or_after') { return comparison >= 0; }
        if (operation === 'lt' || operation === 'before') { return comparison < 0; }
        if (operation === 'lte' || operation === 'on_or_before') { return comparison <= 0; }
        if (typeof actual !== 'string' || typeof expected !== 'string') { return false; }
        if (operation === 'contains') { return actual.indexOf(expected) !== -1; }
        if (operation === 'not_contains') { return actual.indexOf(expected) === -1; }
        if (operation === 'starts_with') { return actual.indexOf(expected) === 0; }
        if (operation === 'ends_with') { return actual.slice(-expected.length) === expected || expected === ''; }
        return false;
    }

    function pcovEscape(text) {
        return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function pcovMarkers(html, decorate, messages) {
        var parsed = new window.DOMParser().parseFromString(html, 'text/html'), replacements = [], prefix = '__pcov_marker__', output;
        while (html.indexOf(prefix) !== -1) { prefix += '_'; }
        pcovList(parsed.body, 'span.pcov-private-media').forEach(function (marker) {
            var id = marker.getAttribute('data-pcov-asset-id'), revision = marker.getAttribute('data-pcov-asset-revision'), kind = marker.getAttribute('data-pcov-media-kind'), alt = marker.getAttribute('data-pcov-media-alt'), token, canonical, label;
            if (marker.className !== 'pcov-private-media' || !/^[1-9][0-9]{0,15}$/.test(id || '') || !/^[1-9][0-9]{0,15}$/.test(revision || '') || Number(id) > 9007199254740991 || Number(revision) > 9007199254740991 || ['image', 'link'].indexOf(kind) === -1 || alt === null || Array.prototype.slice.call(marker.attributes).some(function (attribute) { return ['class', 'data-pcov-asset-id', 'data-pcov-asset-revision', 'data-pcov-media-kind', 'data-pcov-media-alt', 'contenteditable'].indexOf(attribute.name) === -1; })) { return; }
            canonical = '<span class="pcov-private-media" data-pcov-asset-id="' + id + '" data-pcov-asset-revision="' + revision + '" data-pcov-media-kind="' + kind + '" data-pcov-media-alt="' + pcovEscape(alt) + '"';
            label = alt || (kind === 'image' ? messages.private_image : messages.private_file);
            canonical += decorate ? ' contenteditable="false">' + pcovEscape(label) + '</span>' : '></span>';
            token = prefix + replacements.length;
            marker.parentNode.replaceChild(parsed.createComment(token), marker); replacements.push({ token: '<!--' + token + '-->', html: canonical });
        });
        output = parsed.body.innerHTML;
        replacements.forEach(function (replacement) { output = output.split(replacement.token).join(replacement.html); });
        return output;
    }

    function pcovNativeMedia(node) {
        var result, valid = true, allowed = { DIV: ['class'], SPAN: ['class'], IMG: ['class', 'src', 'alt', 'width', 'height', 'loading', 'decoding'], A: ['class', 'href'], AUDIO: ['class', 'src', 'controls', 'preload', 'loop'], VIDEO: ['class', 'src', 'controls', 'preload', 'width', 'height', 'poster', 'loop'], SOURCE: ['src', 'type'] };
        if (node.nodeType === 3) { return document.createTextNode(node.textContent); }
        if (node.nodeType !== 1 || !allowed[node.tagName] || node.classList.contains('pcov-private-media')) { return null; }
        result = document.createElement(node.tagName.toLowerCase());
        Array.prototype.slice.call(node.attributes).forEach(function (attribute) {
            var url;
            if (allowed[node.tagName].indexOf(attribute.name) === -1) { return; }
            if (['href', 'src', 'poster'].indexOf(attribute.name) !== -1) { try { url = new window.URL(attribute.value, window.location.href); } catch (error) { valid = false; return; } if (['http:', 'https:'].indexOf(url.protocol) === -1 || url.username || url.password) { valid = false; return; } }
            result.setAttribute(attribute.name, attribute.value);
        });
        Array.prototype.slice.call(node.childNodes).forEach(function (child) { var safe = pcovNativeMedia(child); if (!safe) { valid = false; } else { result.appendChild(safe); } });
        return valid ? result : null;
    }

    function pcovMount(form) {
        var config, state, feedback, steps, nextButton, previousButton, submitButton, draftButton, previewPanel, rowCounter = 0;
        if (form.pcovFormRuntime) { return; }
        config = pcovParse(form.querySelector('[data-pcov-form-config]').getAttribute('data-pcov-form-config'), null);
        if (!config) { return; }
        state = { step: 0, busy: false, terminal: false, uncertain: false, attempt: null, fields: {}, values: {}, available: {}, autosaveTimer: null, previewTimer: null, previewRequest: 0, saveRequest: 0, progressReady: false, progressInFlight: false, progressPromise: null, progressQueued: false };
        form.pcovFormRuntime = state;
        feedback = form.querySelector('[data-pcov-feedback]');
        steps = pcovList(form, '[data-pcov-step]');
        nextButton = form.querySelector('[data-pcov-next]'); previousButton = form.querySelector('[data-pcov-previous]');
        submitButton = form.querySelector('[data-pcov-submit]'); draftButton = form.querySelector('[data-pcov-draft]');
        previewPanel = form.querySelector('[data-pcov-preview]');

        function pcovFeedback(message, error) {
            feedback.textContent = message; feedback.classList.toggle('pcov-form-feedback-error', error === true);
        }

        function pcovDirect(field, selector) {
            return pcovList(field, selector).filter(function (node) { return node.closest('[data-pcov-field]') === field; });
        }

        function pcovControl(field) {
            var data = field.pcovControl;
            if (!data) {
                data = { config: pcovParse(field.getAttribute('data-pcov-config'), {}), initial: pcovParse(field.getAttribute('data-pcov-value'), null), dirty: false, clear: false, external: undefined };
                field.pcovControl = data;
                state.fields[data.config.id] = data.config;
                field.removeAttribute('data-pcov-value');
            }
            return data;
        }

        function pcovRead(field, includeAll) {
            var data = pcovControl(field), type = data.config.type, options = data.config.options, controls, input, parts = {}, rows, output, selected, editor;
            if (data.external !== undefined) { return data.external; }
            if (type === 'repeat' || type === 'table') {
                rows = pcovDirect(field, '[data-pcov-rows]')[0];
                return Array.prototype.slice.call(rows.children).filter(function (row) { return row.hasAttribute('data-pcov-row'); }).map(function (row) {
                    var rowInput = pcovCollect(row, includeAll || !row.getAttribute('data-pcov-row-id'), false);
                    return { row_id: row.getAttribute('data-pcov-row-id') || null, values: rowInput.values, clear_fields: rowInput.clear_fields };
                });
            }
            controls = pcovDirect(field, '[data-pcov-input]'); input = controls[0];
            if (type === 'checkbox' || type === 'terms') { return !!(input && input.checked); }
            if (type === 'address' || type === 'qr' || type === 'map' || type === 'embed') {
                pcovDirect(field, '[data-pcov-part]').forEach(function (part) { parts[part.getAttribute('data-pcov-part')] = part.type === 'checkbox' ? part.checked : part.value; });
                if (type === 'address') { return parts; }
                if (type === 'qr') { parts.type = options.payload_type; if (parts.type === 'calendar') { ['start', 'end'].forEach(function (member) { if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(parts[member] || '')) { parts[member] += ':00'; } }); } return parts; }
                if (type === 'embed') { return { url: parts.url || '', mode: options.mode }; }
                if (type === 'map' && options.manual_allowed) { return { address: parts.address || '', place_id: null, manual: true }; }
                return data.initial;
            }
            if (['select', 'multiselect', 'country'].indexOf(type) !== -1) {
                if (!input) { return data.initial; }
                selected = Array.prototype.slice.call(input.options).filter(function (option) { return option.selected && !option.hasAttribute('data-pcov-empty'); }).map(function (option) { return option.hasAttribute('data-pcov-choice') ? pcovParse(option.getAttribute('data-pcov-choice'), null) : option.value; });
                return type === 'multiselect' ? selected : (selected.length ? selected[0] : '');
            }
            if (['radio', 'checkbox_group', 'pricing_choice'].indexOf(type) !== -1) {
                selected = controls.filter(function (control) { return control.checked; }).map(function (control) { return pcovParse(control.getAttribute('data-pcov-choice'), null); });
                return type === 'checkbox_group' || (type === 'pricing_choice' && options.selection === 'many') ? selected : (selected.length ? selected[0] : '');
            }
            if (!input) { return data.initial; }
            if (type === 'rich_text' || type === 'teeny') {
                editor = window.tinymce && window.tinymce.get(input.id);
                return pcovMarkers(editor && !editor.isHidden() ? editor.getContent() : input.value, false, config.messages);
            }
            if (type === 'rating' || type === 'pricing_quantity') { return input.value === '' ? '' : parseInt(input.value, 10); }
            output = input.value;
            return output;
        }

        function pcovCollect(container, includeAll, nonsecret) {
            var values = {}, clearFields = [];
            pcovOwnFields(container).forEach(function (field) {
                var data = pcovControl(field), type = data.config.type, value;
                if (field.getAttribute('data-pcov-applicable') === 'false' || data.config.read_only || type === 'pricing_total' || type === 'hidden') { return; }
                if (nonsecret && (['password', 'terms', 'captcha', 'math_captcha'].indexOf(type) !== -1 || (type === 'qr' && data.config.options.payload_type === 'wifi'))) { return; }
                if (data.clear) { clearFields.push(data.config.id); return; }
                if (!includeAll && !data.dirty && type !== 'terms' && type !== 'captcha' && type !== 'math_captcha') { return; }
                value = pcovRead(field, includeAll);
                if (value === null || typeof value === 'undefined') { return; }
                if (value === '' && ['number', 'range', 'rating', 'pricing_quantity', 'date', 'date_of_birth', 'time', 'country', 'select', 'radio', 'pricing_choice'].indexOf(type) !== -1) {
                    if (data.dirty && config.target.id !== null) { clearFields.push(data.config.id); }
                    return;
                }
                if (nonsecret && (type === 'repeat' || type === 'table')) {
                    value = pcovSanitizeRows(field, value);
                }
                values[data.config.id] = value;
            });
            return { values: values, clear_fields: clearFields };
        }

        function pcovSanitizeRows(field, value) {
            var rows = pcovDirect(field, '[data-pcov-rows]')[0];
            return value.map(function (row, index) {
                var clean = pcovCollect(rows.children[index], true, true);
                return { row_id: row.row_id, values: clean.values, clear_fields: clean.clear_fields };
            });
        }

        function pcovServerValues(container) {
            var result = {};
            pcovList(container, '[data-pcov-server-field]').forEach(function (input) {
                var parent = input.parentElement.closest('[data-pcov-field]'), data;
                if (parent && container.contains(parent)) { return; }
                data = pcovParse(input.getAttribute('data-pcov-config'), {});
                state.fields[data.id] = data; result[data.id] = { config: data, value: pcovParse(input.getAttribute('data-pcov-value'), null) };
            });
            return result;
        }

        function pcovApplicable() {
            var values = {}, available = {}, rootFields = pcovOwnFields(form), byId = {}, server = pcovServerValues(form);
            Object.keys(server).forEach(function (id) { values[id] = server[id].value; });
            rootFields.forEach(function (field) { var data = pcovControl(field); byId[data.config.id] = field; values[data.config.id] = data.clear ? null : pcovRead(field, true); });
            config.order.forEach(function (id) {
                var field = byId[id], data, applicable;
                if (!field && !server[id]) { return; }
                data = field ? pcovControl(field) : server[id];
                applicable = (config.ancestors[id] || []).concat([data.config.condition]).every(function (rule) { return pcovEvaluate(rule, values, available, state.fields); });
                if (field) { field.setAttribute('data-pcov-applicable', applicable ? 'true' : 'false'); field.hidden = !applicable; }
                if (applicable) { available[id] = true; } else { delete values[id]; }
                if (field) { pcovRowConditions(field, values, available); }
            });
            state.values = values; state.available = available;
            pcovList(form, '[data-pcov-condition]').forEach(function (node) { node.setAttribute('data-pcov-condition-active', pcovEvaluate(pcovParse(node.getAttribute('data-pcov-condition'), null), values, available, state.fields) ? 'true' : 'false'); });
        }

        function pcovRowConditions(parent, values, available) {
            var rows = pcovDirect(parent, '[data-pcov-rows]')[0];
            if (!rows) { return; }
            Array.prototype.slice.call(rows.children).forEach(function (row) {
                var rowValues = {}, rowAvailable = {}, rowFields = {}, server = pcovServerValues(row);
                Object.keys(server).forEach(function (id) { rowValues[id] = server[id].value; });
                pcovOwnFields(row).forEach(function (field) { var data = pcovControl(field); rowFields[data.config.id] = field; rowValues[data.config.id] = data.clear ? null : pcovRead(field, true); });
                config.order.forEach(function (id) {
                    var field = rowFields[id], data, active;
                    if (!field && !server[id]) { return; }
                    data = field ? pcovControl(field) : server[id];
                    active = pcovEvaluate(data.config.condition, values, available, state.fields, rowValues, rowAvailable);
                    if (field) { field.setAttribute('data-pcov-applicable', active ? 'true' : 'false'); field.hidden = !active; }
                    if (active) { rowAvailable[id] = true; } else { delete rowValues[id]; }
                    if (field) { pcovRowConditions(field, values, available); }
                });
            });
        }

        function pcovVisibleSteps() {
            return steps.filter(function (step) { return step.getAttribute('data-pcov-condition-active') !== 'false'; });
        }

        function pcovShowStep(focus) {
            var visible = pcovVisibleSteps(), current;
            if (state.step >= visible.length) { state.step = Math.max(0, visible.length - 1); }
            current = visible[state.step];
            steps.forEach(function (step) { step.hidden = step.getAttribute('data-pcov-condition-active') === 'false' || (config.multi_step && step !== current); });
            pcovList(form, '.pcov-form-section[data-pcov-condition]').forEach(function (section) { section.hidden = section.getAttribute('data-pcov-condition-active') === 'false'; });
            pcovList(form, '[data-pcov-step-link]').forEach(function (button) {
                var step = steps[parseInt(button.getAttribute('data-pcov-step-link'), 10)], index = visible.indexOf(step);
                button.parentElement.hidden = index === -1;
                button.disabled = state.busy || state.uncertain || state.terminal || index > state.step;
                if (step === current) { button.setAttribute('aria-current', 'step'); } else { button.removeAttribute('aria-current'); }
                if (config.progress_style) { button.style.borderColor = index < state.step ? config.progress_style.complete_color : (index === state.step ? config.progress_style.active_color : ''); button.style.color = index <= state.step ? button.style.borderColor : ''; }
            });
            pcovList(form, '[data-pcov-progress]').forEach(function (bar) { bar.value = state.step + 1; bar.max = visible.length; if (config.progress_style) { bar.style.accentColor = config.progress_style.active_color; } });
            if (previousButton) { previousButton.hidden = !config.multi_step || state.step === 0; }
            if (nextButton) { nextButton.hidden = !config.multi_step || state.step >= visible.length - 1; }
            if (submitButton) { submitButton.hidden = config.multi_step && state.step < visible.length - 1; }
            if (focus && current) { current.querySelector('h3').focus(); }
        }

        function pcovFieldError(field, message) {
            var error = pcovDirect(field, '[data-pcov-field-error]')[0];
            if (error) { error.textContent = message; }
            pcovDirect(field, 'input,textarea,select').forEach(function (input) { input.setAttribute('aria-invalid', message ? 'true' : 'false'); if (error) { input.setAttribute('aria-describedby', error.id); } });
        }

        function pcovReadOnlyAncestor(field) {
            var parent = field.parentElement.closest('[data-pcov-field]');
            while (parent) { if (pcovControl(parent).config.read_only) { return true; } parent = parent.parentElement.closest('[data-pcov-field]'); }
            return false;
        }

        function pcovValidate(container) {
            var first = null;
            pcovList(container, '[data-pcov-field]').forEach(function (field) {
                var data = pcovControl(field), value, message = '', controls;
                if (field.closest('[data-pcov-applicable="false"]') || data.config.read_only || pcovReadOnlyAncestor(field)) { return; }
                value = data.clear ? null : pcovRead(field, true);
                if (data.config.required && !(data.config.type === 'password' && config.target.id !== null && !data.dirty) && pcovBlank(value)) { message = config.messages.required; }
                controls = pcovDirect(field, 'input,textarea,select');
                if (!message && controls.some(function (input) { return !input.disabled && !input.checkValidity(); })) { message = config.messages.invalid; }
                if (!message && ['repeat', 'table'].indexOf(data.config.type) !== -1 && Array.isArray(value) && (value.length < data.config.options.min_rows || value.length > data.config.options.max_rows)) { message = config.messages.rows; }
                if (pcovDirect(field, '[data-pcov-unavailable]').length) { message = config.messages.unavailable; }
                pcovFieldError(field, message);
                if (message && !first) { first = field; }
            });
            if (first) { pcovReveal(first); pcovFeedback(config.messages.review, true); }
            return !first;
        }

        function pcovReveal(field) {
            var step = field.closest('[data-pcov-step]'), visible = pcovVisibleSteps(), input;
            if (step && visible.indexOf(step) !== -1) { state.step = visible.indexOf(step); pcovShowStep(false); }
            input = field.querySelector('input:not([disabled]),textarea:not([disabled]),select:not([disabled]),button:not([disabled])');
            if (input) { input.focus(); } else { feedback.focus(); }
        }

        function pcovLock(locked) {
            state.busy = locked;
            pcovList(form, 'input,textarea,select,button').forEach(function (control) {
                if (!Object.prototype.hasOwnProperty.call(control, 'pcovOriginalDisabled')) { control.pcovOriginalDisabled = control.disabled; }
                control.disabled = locked || state.terminal || state.uncertain || config.preview_only || control.pcovOriginalDisabled;
            });
            if (!locked && !state.terminal && !config.preview_only) {
                if (submitButton) { submitButton.disabled = false; }
                if (draftButton) { draftButton.disabled = state.uncertain; }
            }
            form.setAttribute('aria-busy', locked ? 'true' : 'false');
            pcovShowStep(false);
        }

        function pcovRequest(url, method, body, transport) {
            var headers = { 'Accept': 'application/json', 'X-WP-Nonce': transport.nonce || config.transport.nonce || '' };
            if (new window.URL(url, window.location.href).origin !== window.location.origin) { return window.Promise.reject({ status: 403, data: { message: config.messages.unavailable } }); }
            if (body) { headers['Content-Type'] = 'application/json'; }
            return window.fetch(url, { method: method, credentials: 'same-origin', cache: 'no-store', headers: headers, body: body ? JSON.stringify(body) : undefined }).then(function (response) {
                return response.json().then(function (data) { if (!response.ok) { throw { status: response.status, data: data }; } return data; });
            });
        }

        function pcovFindField(container, id) {
            return pcovOwnFields(container).filter(function (candidate) { return pcovControl(candidate).config.id === id; })[0];
        }

        function pcovServerErrors(error) {
            var data = error.data && error.data.data ? error.data.data : {}, fieldErrors = data.field_errors || {}, first = null;
            Object.keys(fieldErrors).forEach(function (path) {
                var parts = path.split('/'), container = form, field = null, index = 2;
                if (parts[1] === 'clear_fields') { parts[1] = 'values'; }
                while (index < parts.length) {
                    field = pcovFindField(container, parts[index]);
                    if (!field) { break; }
                    if (parts[index + 1] === 'rows') { index += 2; }
                    if (/^\d+$/.test(parts[index + 1] || '')) {
                        container = pcovDirect(field, '[data-pcov-rows]')[0].children[parseInt(parts[index + 1], 10)];
                        index += parts[index + 2] === 'values' ? 3 : 2;
                    } else { break; }
                }
                if (field) { pcovFieldError(field, fieldErrors[path].map(function (item) { return item.message; }).join(' ')); if (!first) { first = field; } }
            });
            pcovFeedback(error.data && error.data.message ? error.data.message : config.messages.network, true);
            if (first) { pcovReveal(first); } else { feedback.focus(); }
        }

        function pcovSubmit(mode) {
            var input, query, request;
            if (state.busy || state.terminal || config.preview_only) { return; }
            if (form.querySelector('[data-pcov-media][aria-busy="true"],[data-pcov-media-restore-error]')) { pcovFeedback(config.messages.unavailable, true); return; }
            window.clearTimeout(state.autosaveTimer);
            if (state.progressInFlight) { state.progressPromise.then(function () { pcovSubmit(mode); }, function () { pcovSubmit(mode); }); return; }
            pcovApplicable(); pcovShowStep(false);
            if (!state.uncertain && mode === 'final' && !pcovValidate(form)) { return; }
            if (!config.transport.ticket_url || !config.transport.submit_url) { pcovFeedback(config.messages.unavailable, true); return; }
            input = mode === 'draft' ? pcovCollect(form, config.target.id === null, true) : pcovCollect(form, config.target.id === null, false);
            pcovLock(true); pcovFeedback(config.messages.working, false);
            if (state.attempt) {
                request = window.Promise.resolve(state.attempt);
            } else {
                query = new window.URL(config.transport.ticket_url, window.location.href);
                if (config.target.id !== null) { query.searchParams.set('post_id', config.target.id); }
                query.searchParams.set('mode', mode);
                request = pcovRequest(query.href, 'GET', null, config.transport).then(function (ticket) {
                    if (ticket.form_revision !== config.form_revision || ticket.expected_revision !== config.target.revision) { throw { status: 409, data: { message: config.messages.changed, data: {} } }; }
                    state.attempt = { form_revision: ticket.form_revision, post_id: ticket.post_id, expected_revision: ticket.expected_revision, mode: mode, operation_id: ticket.operation_id, operation_nonce: ticket.operation_nonce, input: input };
                    return state.attempt;
                });
            }
            request.then(function (payload) {
                if ((config.guest !== true && typeof config.inline_field_id !== 'string') || mode !== 'final' || payload.challenge) { return payload; }
                var holder = form.querySelector('[data-pcov-challenge]'), challenge;
                if (!holder) { return payload; }
                try { challenge = JSON.parse(holder.getAttribute('data-pcov-challenge')); } catch (error) { throw {status: 422, data: {message: config.messages.unavailable}}; }
                if (!window.pcovChallenge || challenge.action !== (config.guest === true ? 'pcov_guest_submit' : 'pcov_content_edit') || ['recaptcha', 'turnstile'].indexOf(challenge.provider) === -1) { throw {status: 422, data: {message: config.messages.unavailable}}; }
                return window.pcovChallenge.prepare(form).then(function (token) { payload.challenge = {provider: challenge.provider, token: token}; return payload; }, function () { throw {status: 422, data: {message: config.messages.unavailable}}; });
            }).then(function (payload) { return pcovRequest(config.transport.submit_url, 'POST', payload, config.transport); }).then(function (result) {
                state.terminal = true; state.uncertain = false; state.values = {};
                window.clearTimeout(state.previewTimer);
                pcovList(form, 'input[type="password"],textarea[data-pcov-secret]').forEach(function (secret) { secret.value = ''; });
                pcovFeedback(mode === 'draft' ? config.messages.draft : config.messages.saved, false);
                pcovList(form, '.pcov-form-retention').forEach(function (retention) { retention.hidden = true; });
                form.dispatchEvent(new window.CustomEvent('pcov:form-complete', { bubbles: true, detail: { formId: config.form_id, instanceId: form.id, mode: state.attempt.mode, resource: result.resource, state: result.state, operationId: result.operation_id } }));
                state.attempt = null; pcovLock(false); feedback.focus(); pcovAfterSuccess(result, mode);
            }).catch(function (error) {
                state.uncertain = !!state.attempt && (!error.status || error.status >= 500 || (error.data && error.data.data && error.data.data.retryable === true));
                if (!state.uncertain) { state.attempt = null; form.dispatchEvent(new window.CustomEvent('pcov:challenge-reset', {bubbles: true})); }
                pcovLock(false);
                if (state.uncertain) { pcovFeedback(config.messages.network, true); submitButton.textContent = config.messages.retry; submitButton.hidden = false; submitButton.disabled = false; }
                else { pcovServerErrors(error); }
            });
        }

        function pcovAfterSuccess(result, mode) {
            var action = mode === 'final' ? config.success_action : 'refresh', query, cleared = window.Promise.resolve(), transport = config.refresh_transport || {};
            if (!form.isConnected) { return; }
            if (action === 'hide') { pcovList(form, '.pcov-form-body,.pcov-form-actions,.pcov-form-retention,.pcov-form-progress,[data-pcov-preview]').forEach(function (node) { node.hidden = true; }); return; }
            if (action === 'redirect' && config.success_redirect_url) {
                query = new window.URL(config.success_redirect_url, window.location.href);
                if (query.origin === window.location.origin && !query.username && !query.password) { window.location.assign(query.href); }
                return;
            }
            if (action !== 'reset' && action !== 'refresh') { return; }
            if (!transport.url || (config.progress_transport.save_url && !config.progress_transport.clear_url)) { pcovFeedback(config.messages.reload, false); return; }
            if (config.progress_transport.clear_url) { cleared = pcovRequest(config.progress_transport.clear_url, 'POST', { form_revision: config.form_revision, post_id: config.target.id, expected_revision: config.target.revision, placement_key: config.placement_key }, config.progress_transport); }
            cleared.then(function () {
                query = new window.URL(transport.url, window.location.href);
                if (action === 'refresh' || config.target.id !== null) { query.searchParams.set('post_id', String(result.resource.id)); }
                query.searchParams.set('placement_key', config.placement_key); query.searchParams.set('form_revision', String(config.form_revision));
                return pcovRequest(query.href, 'GET', null, transport);
            }).then(function (response) {
                var wrapper, replacement;
                if (!form.isConnected) { return; }
                if (!response || typeof response.html !== 'string') { throw new Error('refresh'); }
                wrapper = document.createElement('div'); wrapper.innerHTML = response.html;
                replacement = wrapper.firstElementChild;
                if (!replacement || !(replacement.matches('form[data-pcov-form]') || (config.guest === true && mode === 'final' && action === 'reset' && replacement.matches('form[data-pcov-guest-entry]'))) || wrapper.children.length !== 1 || wrapper.querySelector('script')) { throw new Error('refresh'); }
                form.dispatchEvent(new window.CustomEvent('pcov:destroy', { bubbles: false }));
                pcovList(form, '[data-pcov-media]').forEach(function (picker) { picker.dispatchEvent(new window.CustomEvent('pcov:destroy')); });
                pcovList(form, 'textarea').forEach(function (area) { if (window.wp && window.wp.editor && window.tinymce && window.tinymce.get(area.id)) { window.wp.editor.remove(area.id); } });
                form.replaceWith(replacement); pcovMountAll(replacement);
                if (window.pcovGuest) { window.pcovGuest.mount(replacement); }
                if (window.pcovChallenge) { window.pcovChallenge.mount(replacement); }
                var nextFeedback = replacement.querySelector('[data-pcov-feedback]') || replacement.querySelector('[data-pcov-guest-status]');
                if (nextFeedback) { nextFeedback.textContent = mode === 'draft' ? config.messages.draft : config.messages.saved; nextFeedback.setAttribute('tabindex', '-1'); nextFeedback.focus(); }
                replacement.dispatchEvent(new window.CustomEvent('pcov:mounted', {bubbles: true}));
            }).catch(function () { if (form.isConnected) { pcovFeedback(config.messages.reload, false); } });
        }

        function pcovMark(field) {
            var data = pcovControl(field), parent = field.parentElement.closest('[data-pcov-field]');
            data.dirty = true; data.clear = false; field.classList.remove('pcov-form-cleared');
            while (parent) { pcovControl(parent).dirty = true; parent = parent.parentElement.closest('[data-pcov-field]'); }
            pcovFieldError(field, ''); pcovApplicable(); pcovShowStep(false); pcovScheduleProgress(); pcovSchedulePreview();
        }

        function pcovInitialize(container) {
            if (window.pcovMedia) { window.pcovMedia.mount(container); }
            pcovList(container, '[data-pcov-field]').forEach(function (field) {
                var data = pcovControl(field), input, editorMode;
                if (['rich_text', 'teeny'].indexOf(data.config.type) !== -1) {
                    input = pcovDirect(field, 'textarea')[0]; editorMode = data.config.options.editor_mode;
                    if (data.config.read_only || config.preview_only || !window.wp || !window.wp.editor) { pcovDirect(field, '.pcov-form-editor-modes').forEach(function (modes) { modes.hidden = true; }); }
                    if (!data.config.read_only && !config.preview_only && ['visual', 'combined', 'teeny'].indexOf(editorMode) !== -1 && window.wp && window.wp.editor) {
                        window.wp.editor.initialize(input.id, { tinymce: { extended_valid_elements: 'span[class|data-pcov-asset-id|data-pcov-asset-revision|data-pcov-media-kind|data-pcov-media-alt|contenteditable]', menubar: false, toolbar1: data.config.type === 'teeny' || editorMode === 'teeny' ? 'bold italic bullist numlist link unlink' : 'formatselect bold italic bullist numlist blockquote alignleft aligncenter alignright link unlink undo redo', setup: function (editor) { editor.on('BeforeSetContent', function (event) { event.content = pcovMarkers(event.content, true, config.messages); }); editor.on('GetContent', function (event) { event.content = pcovMarkers(event.content, false, config.messages); }); editor.on('change input undo redo', function () { input.value = editor.getContent(); pcovMark(field); }); } }, quicktags: editorMode === 'combined', mediaButtons: false });
                    }
                }
            });
        }

        function pcovAddRow(field) {
            var data = pcovControl(field), rows = pcovDirect(field, '[data-pcov-rows]')[0], template = pcovDirect(field, '[data-pcov-row-template]')[0], wrapper = document.createElement('div'), token = rows.getAttribute('data-pcov-row-token'), row;
            if (rows.children.length >= data.config.options.max_rows || state.busy || state.uncertain) { return; }
            rowCounter += 1;
            wrapper.innerHTML = template.innerHTML.split(token).join('new-' + rowCounter);
            row = wrapper.firstElementChild; rows.appendChild(row); pcovInitialize(row); pcovMark(field);
            if (row.querySelector('input,textarea,select,button')) { row.querySelector('input,textarea,select,button').focus(); }
        }

        function pcovRestoreMedia(field, id, value, reset) {
            pcovDirect(field, '[data-pcov-media]').forEach(function (picker) { picker.dispatchEvent(new window.CustomEvent(reset ? 'pcov:field-reset' : 'pcov:field-restore', { detail: { fieldId: id, value: value } })); });
        }

        function pcovApply(container, input) {
            pcovOwnFields(container).forEach(function (field) {
                var data = pcovControl(field), value, controls, rows;
                if (!Object.prototype.hasOwnProperty.call(input.values, data.config.id)) { return; }
                value = input.values[data.config.id]; controls = pcovDirect(field, '[data-pcov-input]');
                if (data.config.type === 'repeat' || data.config.type === 'table') {
                    rows = pcovDirect(field, '[data-pcov-rows]')[0];
                    pcovList(rows, 'textarea').forEach(function (area) { if (window.wp && window.wp.editor && window.tinymce && window.tinymce.get(area.id)) { window.wp.editor.remove(area.id); } });
                    rows.textContent = '';
                    value.forEach(function (rowValue) { pcovAddRow(field); var row = rows.lastElementChild; row.setAttribute('data-pcov-row-id', rowValue.row_id || ''); pcovApply(row, rowValue); });
                } else if (field.querySelector('[data-pcov-media]')) { data.external = value; pcovRestoreMedia(field, data.config.id, value, false); }
                else if (data.config.type === 'checkbox') { if (controls[0]) { controls[0].checked = value === true; } }
                else if (['select', 'multiselect', 'radio', 'checkbox_group', 'pricing_choice'].indexOf(data.config.type) !== -1) {
                    pcovDirect(field, '[data-pcov-choice]').forEach(function (choice) { var selected = (Array.isArray(value) ? value : [value]).indexOf(pcovParse(choice.getAttribute('data-pcov-choice'), null)) !== -1; if (choice.tagName === 'OPTION') { choice.selected = selected; } else { choice.checked = selected; } });
                } else if (value && typeof value === 'object' && !Array.isArray(value)) {
                    pcovDirect(field, '[data-pcov-part]').forEach(function (part) { var member = part.getAttribute('data-pcov-part'); if (Object.prototype.hasOwnProperty.call(value, member)) { if (part.type === 'checkbox') { part.checked = value[member] === true; } else if (part.type !== 'password') { part.value = value[member]; } } });
                } else if (controls[0]) { controls[0].value = value; if (window.tinymce && window.tinymce.get(controls[0].id)) { window.tinymce.get(controls[0].id).setContent(value); } }
                else { data.external = value; field.dispatchEvent(new window.CustomEvent('pcov:field-restore', { bubbles: true, detail: { fieldId: data.config.id, value: value } })); }
                data.dirty = true;
            });
            (input.clear_fields || []).forEach(function (id) { var field = pcovOwnFields(container).filter(function (candidate) { return pcovControl(candidate).config.id === id; })[0]; if (field) { pcovControl(field).clear = true; pcovControl(field).dirty = true; field.classList.add('pcov-form-cleared'); pcovRestoreMedia(field, id, null, true); } });
        }

        function pcovFlushGuestProgress() {
            window.clearTimeout(state.autosaveTimer);
            if (config.guest !== true || state.busy || state.terminal || state.uncertain || !state.progressReady || !config.progress_transport.save_url) { return window.Promise.reject(new Error(config.messages.progress_failed)); }
            if (state.progressInFlight) { return state.progressPromise.then(pcovFlushGuestProgress); }
            state.progressInFlight = true;
            var sequence = ++state.saveRequest;
            state.progressPromise = pcovRequest(config.progress_transport.save_url, 'POST', {form_revision: config.form_revision, post_id: config.target.id, expected_revision: config.target.revision, placement_key: config.placement_key, input: pcovCollect(form, config.target.id === null, true), step: state.step, remember: false}, config.progress_transport).then(function (result) {
                if (sequence === state.saveRequest) { form.querySelector('[data-pcov-progress-feedback]').textContent = config.messages.progress_saved; }
                return result;
            }).finally(function () { state.progressInFlight = false; state.progressQueued = false; });
            return state.progressPromise;
        }
        if (config.guest === true) { form.pcovGuestProgress = pcovFlushGuestProgress; }

        function pcovScheduleProgress() {
            window.clearTimeout(state.autosaveTimer);
            if (state.progressInFlight) { state.progressQueued = true; return; }
            if (!state.progressReady || !config.progress_transport.save_url || state.terminal || state.uncertain || state.busy || state.progressInFlight) { return; }
            state.autosaveTimer = window.setTimeout(function () {
                var sequence = ++state.saveRequest, input = pcovCollect(form, config.target.id === null, true), remember = form.querySelector('[data-pcov-remember]');
                state.progressInFlight = true;
                state.progressPromise = pcovRequest(config.progress_transport.save_url, 'POST', { form_revision: config.form_revision, post_id: config.target.id, expected_revision: config.target.revision, placement_key: config.placement_key, input: input, step: state.step, remember: !!(remember && remember.checked) }, config.progress_transport).then(function () { if (sequence === state.saveRequest && !state.terminal) { form.querySelector('[data-pcov-progress-feedback]').textContent = config.messages.progress_saved; } }).catch(function () { if (sequence === state.saveRequest && !state.terminal) { form.querySelector('[data-pcov-progress-feedback]').textContent = config.messages.progress_failed; } }).then(function () { state.progressInFlight = false; if (state.progressQueued) { state.progressQueued = false; pcovScheduleProgress(); } });
            }, 1500);
        }

        function pcovSchedulePreview() {
            window.clearTimeout(state.previewTimer);
            if (previewPanel.hidden || state.terminal) { return; }
            state.previewTimer = window.setTimeout(function () {
                var container = form.querySelector('[data-pcov-preview-content]'), sequence = ++state.previewRequest;
                if (config.preview_transport.url) {
                    pcovRequest(config.preview_transport.url, 'POST', { form_revision: config.form_revision, post_id: config.target.id, expected_revision: config.target.revision, input: pcovCollect(form, true, true) }, config.preview_transport).then(function (result) { if (sequence === state.previewRequest && !previewPanel.hidden) { container.innerHTML = result.html; } }).catch(function () { if (sequence === state.previewRequest) { container.textContent = config.messages.review; } });
                } else {
                    container.textContent = '';
                    pcovOwnFields(form).forEach(function (field) { var data = pcovControl(field), value, paragraph; if (['text', 'textarea', 'rich_text', 'teeny'].indexOf(data.config.type) === -1 || field.getAttribute('data-pcov-applicable') === 'false') { return; } value = pcovRead(field, true); paragraph = document.createElement('p'); paragraph.textContent = data.config.type === 'rich_text' || data.config.type === 'teeny' ? new window.DOMParser().parseFromString(value, 'text/html').body.textContent : value; container.appendChild(paragraph); });
                }
            }, 250);
        }

        pcovInitialize(form); pcovApplicable(); pcovShowStep(false);
        if (config.preview_only) { return; }
        pcovList(form, '[data-pcov-preview-toggle],[data-pcov-submit],[data-pcov-draft]').forEach(function (button) { button.disabled = false; });
        form.addEventListener('submit', function (event) { event.preventDefault(); pcovSubmit(state.attempt ? state.attempt.mode : 'final'); });
        form.addEventListener('input', function (event) { var field = event.target.closest('[data-pcov-field]'); if (field && !state.busy && !state.uncertain && !state.terminal) { pcovMark(field); var range = pcovDirect(field, '[data-pcov-range-output]')[0]; if (range) { range.textContent = event.target.value; } } });
        form.addEventListener('change', function (event) { var field = event.target.closest('[data-pcov-field]'); if (field && !state.busy && !state.uncertain && !state.terminal) { pcovMark(field); } else if (event.target.hasAttribute('data-pcov-remember')) { pcovScheduleProgress(); } });
        form.addEventListener('pcov:field-value', function (event) { var field = event.target.closest('[data-pcov-field]'); if (field && event.detail && pcovControl(field).config.id === event.detail.fieldId && !state.busy && !state.uncertain && !state.terminal) { pcovControl(field).external = event.detail.value; pcovMark(field); } });

        form.addEventListener('pcov:field-restored', function (event) { var field = event.target.closest('[data-pcov-field]'); if (field && event.detail && pcovControl(field).config.id === event.detail.fieldId) { pcovControl(field).external = event.detail.value; } });

        form.addEventListener('pcov:rich-media-insert', function (event) {
            var field = event.target.closest('[data-pcov-field]'), data, input, parsed, marker, safe, editor, start;
            if (!field || !event.detail || state.busy || state.uncertain || state.terminal) { return; }
            data = pcovControl(field);
            if (event.detail.fieldId !== data.config.id || ['rich_text', 'teeny'].indexOf(data.config.type) === -1 || data.config.options.media_controls !== true || typeof event.detail.html !== 'string') { return; }
            parsed = new window.DOMParser().parseFromString(event.detail.html, 'text/html'); marker = parsed.body.firstElementChild;
            if (!marker || parsed.body.children.length !== 1) { return; }
            if (marker.tagName === 'SPAN' && marker.className === 'pcov-private-media') {
                if (!/^[1-9][0-9]{0,15}$/.test(marker.getAttribute('data-pcov-asset-id') || '') || !/^[1-9][0-9]{0,15}$/.test(marker.getAttribute('data-pcov-asset-revision') || '') || ['image', 'link'].indexOf(marker.getAttribute('data-pcov-media-kind')) === -1) { return; }
                safe = document.createElement('span'); safe.className = 'pcov-private-media';
                ['data-pcov-asset-id', 'data-pcov-asset-revision', 'data-pcov-media-kind', 'data-pcov-media-alt'].forEach(function (attribute) { safe.setAttribute(attribute, marker.getAttribute(attribute) || ''); });
            } else { safe = pcovNativeMedia(marker); if (!safe) { return; } }
            input = pcovDirect(field, 'textarea')[0]; editor = window.tinymce && window.tinymce.get(input.id);
            if (editor && !editor.isHidden()) { editor.insertContent(pcovMarkers(safe.outerHTML, true, config.messages)); input.value = pcovMarkers(editor.getContent(), false, config.messages); }
            else { start = input.selectionStart || 0; input.value = input.value.slice(0, start) + pcovMarkers(safe.outerHTML, false, config.messages) + input.value.slice(input.selectionEnd || start); input.selectionStart = start + safe.outerHTML.length; input.selectionEnd = input.selectionStart; }
            pcovMark(field);
        });
        form.addEventListener('click', function (event) {
            var button = event.target.closest('button'), field, data, row, editor;
            if (!button || !form.contains(button) || button.disabled || state.busy || state.terminal) { return; }
            field = button.closest('[data-pcov-field]');
            if (button.hasAttribute('data-pcov-next')) { if (pcovValidate(pcovVisibleSteps()[state.step])) { state.step += 1; pcovShowStep(true); pcovScheduleProgress(); } }
            else if (button.hasAttribute('data-pcov-previous')) { state.step = Math.max(0, state.step - 1); pcovShowStep(true); pcovScheduleProgress(); }
            else if (button.hasAttribute('data-pcov-step-link')) { state.step = pcovVisibleSteps().indexOf(steps[parseInt(button.getAttribute('data-pcov-step-link'), 10)]); pcovShowStep(true); }
            else if (button.hasAttribute('data-pcov-draft')) { pcovSubmit('draft'); }
            else if (button.hasAttribute('data-pcov-preview-toggle')) { previewPanel.hidden = !previewPanel.hidden; button.setAttribute('aria-expanded', previewPanel.hidden ? 'false' : 'true'); pcovSchedulePreview(); }
            else if (button.hasAttribute('data-pcov-add-row')) { pcovAddRow(field); }
            else if (button.hasAttribute('data-pcov-remove-row')) { row = button.closest('[data-pcov-row]'); field = row.parentElement.closest('[data-pcov-field]'); data = pcovControl(field); if (row.parentElement.children.length <= data.config.options.min_rows) { pcovFieldError(field, config.messages.rows); return; } pcovList(row, 'textarea').forEach(function (area) { if (window.wp && window.wp.editor && window.tinymce && window.tinymce.get(area.id)) { window.wp.editor.remove(area.id); } }); row.remove(); pcovMark(field); }
            else if (button.hasAttribute('data-pcov-clear')) { data = pcovControl(field); data.clear = true; data.dirty = true; field.classList.add('pcov-form-cleared'); pcovRestoreMedia(field, data.config.id, null, true); pcovApplicable(); pcovScheduleProgress(); }
            else if (button.hasAttribute('data-pcov-editor-mode')) { editor = window.tinymce && window.tinymce.get(pcovDirect(field, 'textarea')[0].id); if (editor) { if (button.getAttribute('data-pcov-editor-mode') === 'html') { editor.save(); editor.hide(); } else { editor.show(); } } }
        });
        if (config.progress_transport.load_url) {
            pcovRequest(config.progress_transport.load_url, 'GET', null, config.progress_transport).then(function (saved) { if (saved && saved.input && !form.querySelector('[data-pcov-media][aria-busy="true"]') && !pcovList(form, '[data-pcov-field]').some(function (field) { return pcovControl(field).dirty; })) { pcovApply(form, saved.input); state.step = saved.step || 0; if (form.querySelector('[data-pcov-remember]')) { form.querySelector('[data-pcov-remember]').checked = saved.remember === true; } pcovApplicable(); pcovShowStep(false); } state.progressReady = true; }).catch(function () { state.progressReady = true; form.querySelector('[data-pcov-progress-feedback]').textContent = config.messages.progress_failed; });
        } else { state.progressReady = true; }
        pcovList(form, '[data-pcov-js-required]').forEach(function (notice) { notice.hidden = true; });
    }

    function pcovMountAll(container) {
        if (container.matches && container.matches('[data-pcov-form]')) { pcovMount(container); }
        pcovList(container, '[data-pcov-form]').forEach(pcovMount);
    }

    window.pcovFormRuntime = { mount: pcovMountAll };
    document.addEventListener('pcov:content-mounted', function (event) { pcovMountAll(event.target); });
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { pcovMountAll(document); }); }
    else { pcovMountAll(document); }
}());
