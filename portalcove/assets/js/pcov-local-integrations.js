/* global window, document, URL, CustomEvent */
(function () {
	'use strict';
	function pcovMount(form) {
		if (form.dataset.pcovMounted) { return; }
		var model, text, endpoint;
		try {
			model = JSON.parse(form.dataset.pcovModel);
			text = JSON.parse(form.dataset.pcovText);
			endpoint = new URL(form.action, window.location.href);
			if (endpoint.origin !== window.location.origin || !/^https?:$/.test(endpoint.protocol)) { return; }
		} catch (error) { return; }
		form.dataset.pcovMounted = '1';
		var fallback = form.querySelector('[data-pcov-js-required]');
		if (fallback) { fallback.hidden = true; }
		var enabled = form.querySelector('[data-pcov-enabled]');
		var feedback = form.querySelector('[data-pcov-feedback]');
		var body = form.querySelector('[data-pcov-connections]');
		var forms = form.querySelector('[data-pcov-form]');
		var fields = form.querySelector('[data-pcov-field]');
		var native = form.querySelector('[data-pcov-native]');
		var summary = form.querySelector('[data-pcov-native-summary]');
		var add = form.querySelector('[data-pcov-add]');
		var save = form.querySelector('[data-pcov-save]');
		var reload = form.querySelector('[data-pcov-reload]');
		var selections = [], busy = false, dirty = false, stale = false;
		function pcovMessage(message, failed, moveFocus) {
			feedback.textContent = message;
			feedback.setAttribute('role', failed ? 'alert' : 'status');
			if (failed && moveFocus !== false) { feedback.focus(); }
		}
		function pcovNative(mapping) {
			return model.key === 'acf' ? mapping.acf_key : (model.key === 'buddypress' ? String(mapping.xprofile_id) : mapping.key);
		}
		function pcovRow(selection) {
			return model.fields.find(function (row) { return row.form_id === selection.form_id && row.field_id === selection.field_id && row.native_key === selection.native_key; });
		}
		function pcovOption(select, value, label) {
			var option = document.createElement('option');
			option.value = value;
			option.textContent = label;
			select.appendChild(option);
		}
		function pcovControls() {
			forms.disabled = busy || !model.status.available;
			fields.disabled = busy || !model.status.available || !forms.value;
			native.disabled = busy || !fields.value;
			add.disabled = busy || !fields.value || !model.status.available;
			save.disabled = busy || stale;
			reload.disabled = busy;
			enabled.disabled = busy;
			form.querySelectorAll('[data-pcov-remove]').forEach(function (button) { button.disabled = busy; });
			form.setAttribute('aria-busy', busy ? 'true' : 'false');
		}
		function pcovTable() {
			body.replaceChildren();
			if (selections.length === 0) {
				var emptyRow = document.createElement('tr'), emptyCell = document.createElement('td');
				emptyRow.className = 'no-items'; emptyCell.colSpan = 3; emptyCell.textContent = text.empty;
				emptyRow.appendChild(emptyCell); body.appendChild(emptyRow);
			}
			selections.forEach(function (selection, index) {
				var row = pcovRow(selection), tr = document.createElement('tr');
				var label = document.createElement('th'), target = document.createElement('td'), action = document.createElement('td');
				var button = document.createElement('button');
				label.scope = 'row';
				label.textContent = row ? row.form_label + ' — ' + row.field_label : '#' + selection.form_id + ' — ' + selection.field_id;
				target.textContent = row ? row.native_label + (row.native_type ? ' (' + row.native_type + ')' : '') : selection.native_key;
				if (!row || !row.eligible || (selection.definition_hash && selection.definition_hash !== row.definition_hash)) {
					var warning = document.createElement('p'); warning.textContent = text.unavailable; target.appendChild(warning);
				}
				button.type = 'button'; button.className = 'button'; button.textContent = text.remove;
				button.dataset.pcovRemove = String(index);
				button.addEventListener('click', function () { selections.splice(index, 1); dirty = true; pcovTable(); reload.focus(); });
				action.appendChild(button); tr.appendChild(label); tr.appendChild(target); tr.appendChild(action); body.appendChild(tr);
			});
			pcovControls();
		}
		function pcovFields() {
			fields.replaceChildren(); pcovOption(fields, '', text.choose_field);
			model.fields.filter(function (row) { return row.eligible && String(row.form_id) === forms.value; }).forEach(function (row) { pcovOption(fields, row.field_id, row.field_label + ' (' + row.field_type + ')'); });
			native.replaceChildren(); summary.textContent = ''; pcovControls();
		}
		function pcovSelected() {
			return model.fields.find(function (row) { return row.eligible && String(row.form_id) === forms.value && row.field_id === fields.value; });
		}
		function pcovInstall(next) {
			model = next;
			enabled.checked = model.config.enabled;
			selections = model.config.mappings.map(function (mapping) {
				var selection = {form_id: mapping.form_id, field_id: mapping.field_id, native_key: pcovNative(mapping), definition_hash: mapping.definition_hash || null};
				var row = pcovRow(selection); selection.form_revision = row ? row.form_revision : 1; return selection;
			});
			forms.replaceChildren(); pcovOption(forms, '', text.choose_form);
			var seen = {};
			model.fields.forEach(function (row) { if (row.eligible && !seen[row.form_id]) { seen[row.form_id] = true; pcovOption(forms, String(row.form_id), row.form_label); } });
			dirty = false; stale = false; pcovFields(); pcovTable();
		}
		forms.addEventListener('change', pcovFields);
		fields.addEventListener('change', function () {
			var row = pcovSelected(); native.replaceChildren(); summary.textContent = '';
			if (row) {
				pcovOption(native, row.native_key, row.native_label + (row.native_type ? ' (' + row.native_type + ')' : ''));
				summary.textContent = row.summary || '';
				if (row.choices && row.choices.length) { summary.textContent += ' ' + row.choices.map(function (choice) { return typeof choice === 'string' ? choice : String(choice.name || choice.label || choice.id); }).join(', '); }
			}
			pcovControls();
		});
		enabled.addEventListener('change', function () { dirty = true; });
		add.addEventListener('click', function () {
			var row = pcovSelected(); if (!row || busy) { return; }
			if (selections.length >= 200) { pcovMessage(text.limit, true); return; }
			if (selections.some(function (s) { return s.form_id === row.form_id && (s.field_id === row.field_id || s.native_key === row.native_key); })) { pcovMessage(text.duplicate, true); return; }
			selections.push({form_id: row.form_id, form_revision: row.form_revision, field_id: row.field_id, native_key: row.native_key, definition_hash: row.definition_hash || null});
			dirty = true; pcovTable();
		});
		function pcovFetch(method, data) {
			return window.fetch(endpoint.href, {method: method, credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': form.dataset.pcovRestNonce}, body: data ? JSON.stringify(data) : undefined}).then(function (response) {
				return response.json().then(function (result) { if (!response.ok) { var failure = new Error(text.failed); failure.status = response.status; throw failure; } return result; });
			});
		}
		form.addEventListener('submit', function (event) {
			event.preventDefault(); if (busy || stale) { return; }
			var payload = {revision: model.revision, nonce: model.nonce, values: {enabled: enabled.checked, mappings: selections}};
			busy = true; pcovControls();
			pcovFetch('POST', payload).then(function (next) {
				pcovInstall(next); pcovMessage(text.saved, false);
				document.dispatchEvent(new CustomEvent('pcov:local-integrations-saved', {detail: {key: model.key, revision: model.revision}}));
			}).catch(function (error) { if (error.status === 409) { stale = true; } pcovMessage(error.status === 409 ? text.conflict : text.failed, true); }).finally(function () { busy = false; pcovControls(); });
		});
		reload.addEventListener('click', function () {
			if (busy || (dirty && !window.confirm(text.discard))) { return; }
			busy = true; pcovControls();
			pcovFetch('GET').then(function (next) { pcovInstall(next); pcovMessage('', false); }).catch(function () { pcovMessage(text.failed, true); }).finally(function () { busy = false; pcovControls(); });
		});
		document.addEventListener('pcov:local-integrations-saved', function (event) { if (event.detail.revision !== model.revision) { stale = true; pcovMessage(text.changed, true, false); pcovControls(); } });
		pcovInstall(model);
	}
	function pcovMountAll() { document.querySelectorAll('.pcov-local-integrations-form').forEach(pcovMount); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovMountAll); } else { pcovMountAll(); }
	document.addEventListener('pcov:content-mounted', pcovMountAll);
}());
