/* global wp */
(function () {
	'use strict';
	var pcovTranslate = window.wp && wp.i18n ? wp.i18n.__ : function (text) { return text; };
	function pcovMount(root) {
		var data = root.querySelector('[data-pcov-dashboard-model]');
		var form = root.querySelector('[data-pcov-dashboard-form]');
		var model;
		try { model = JSON.parse(data.textContent); } catch (error) { return; }
		if (root.dataset.pcovMounted === 'true' || !model || !model.definition || !model.choices) { return; }
		root.dataset.pcovMounted = 'true';
		var definition = model.definition;
		var choices = model.choices;
		var panelsRoot = root.querySelector('[data-pcov-panels]');
		var template = root.querySelector('[data-pcov-panel-template]');
		var feedback = root.querySelector('[data-pcov-feedback]');
		var save = root.querySelector('[data-pcov-save]');
		var home = root.querySelector('[data-pcov-home]');
		var rows = [];
		var busy = false;
		var blocked = false;
		var sequence = 0;
		var dirty = false;
		function pcovControl(scope, key) { return scope.querySelector('[data-pcov-control="' + key + '"]'); }
		function pcovCopy(value) { return JSON.parse(JSON.stringify(value)); }
		function pcovOptions(select, values, current, empty) {
			select.replaceChildren();
			if (empty) { select.add(new Option(pcovTranslate('Choose an item', 'portalcove'), '')); }
			Object.keys(values).forEach(function (key) {
				var item = values[key];
				select.add(new Option(typeof item === 'object' ? item.label : String(item), key));
			});
			if (current !== null && current !== undefined && String(current) !== '' && !Object.prototype.hasOwnProperty.call(values, String(current))) {
				select.add(new Option(pcovTranslate('Saved selection is unavailable', 'portalcove') + ' (' + String(current) + ')', String(current)));
			}
			select.value = current === null || current === undefined ? '' : String(current);
		}
		function pcovIds(raw) {
			if (!raw.trim()) { return []; }
			var seen = {};
			return raw.split(',').map(function (part) {
				part = part.trim();
				var value = Number(part);
				if (!/^[1-9][0-9]*$/.test(part) || !Number.isSafeInteger(value) || seen[part]) { throw new Error(pcovTranslate('Enter distinct positive user IDs separated by commas.', 'portalcove')); }
				seen[part] = true;
				return value;
			});
		}
		function pcovAudience(container, access, prefix) {
			['roles', 'users', 'plans'].forEach(function (key) {
				var control = container.querySelector('[data-pcov-audience="' + key + '"]');
				var label = container.querySelector('[data-pcov-audience-label="' + key + '"]');
				control.id = prefix + '-' + key;
				label.htmlFor = control.id;
				if (key === 'users') { control.value = access.audience.user_ids.join(', '); return; }
				var selected = key === 'roles' ? access.audience.roles : access.plan_ids;
				var values = Object.assign({}, key === 'roles' ? choices.roles : choices.plans);
				selected.forEach(function (value) { if (!Object.prototype.hasOwnProperty.call(values, value)) { values[value] = pcovTranslate('Saved selection is unavailable', 'portalcove') + ' (' + value + ')'; } });
				pcovOptions(control, values, null, false);
				Array.from(control.options).forEach(function (option) { option.selected = selected.map(String).indexOf(option.value) >= 0; });
			});
		}
		function pcovReadAudience(container) {
			return { audience: { authentication: 'logged_in', roles: Array.from(container.querySelector('[data-pcov-audience="roles"]').selectedOptions).map(function (item) { return item.value; }), user_ids: pcovIds(container.querySelector('[data-pcov-audience="users"]').value) }, plan_ids: Array.from(container.querySelector('[data-pcov-audience="plans"]').selectedOptions).map(function (item) { return Number(item.value); }) };
		}
		function pcovMessage(text, error) {
			feedback.textContent = text;
			feedback.setAttribute('role', error ? 'alert' : 'status');
			feedback.focus();
		}
		function pcovHome(selected) {
			var value = selected === undefined ? home.value : selected;
			home.replaceChildren(new Option(pcovTranslate('First permitted panel', 'portalcove'), ''));
			rows.forEach(function (row) { home.add(new Option(pcovControl(row.element, 'label').value || pcovTranslate('Untitled panel', 'portalcove'), row.id)); });
			home.value = value || '';
			if (home.selectedIndex < 0) { home.value = ''; }
			root.querySelector('[data-pcov-empty]').hidden = rows.length > 0;
			root.querySelector('[data-pcov-add]').disabled = rows.length >= 50 || busy;
			rows.forEach(function (row, index) {
				row.element.querySelector('[data-pcov-up]').disabled = index === 0 || busy;
				row.element.querySelector('[data-pcov-down]').disabled = index === rows.length - 1 || busy;
			});
		}
		function pcovParams(row, values) {
			var container = row.element.querySelector('[data-pcov-native-params]');
			container.replaceChildren();
			var surface = pcovControl(row.element, 'surface').value;
			var catalog = choices.native[surface];
			Object.keys(catalog ? catalog.params : {}).forEach(function (key) {
				var kind = catalog.params[key];
				var wrapper = document.createElement('div');
				wrapper.className = 'pcov-dashboard-editor__row';
				var label = document.createElement('label');
				var control = document.createElement(kind === 'id' ? 'input' : 'select');
				control.id = 'pcov-dashboard-' + row.sequence + '-native-' + key;
				control.dataset.pcovParam = key;
				label.htmlFor = control.id;
				var labels = {post_type: pcovTranslate('Content type', 'portalcove'), taxonomy: pcovTranslate('Taxonomy', 'portalcove'), post: pcovTranslate('Post or attachment ID', 'portalcove'), revision: pcovTranslate('Revision ID', 'portalcove'), tag_ID: pcovTranslate('Term ID', 'portalcove'), c: pcovTranslate('Comment ID', 'portalcove'), user_id: pcovTranslate('User ID', 'portalcove'), menu: pcovTranslate('Menu ID (optional)', 'portalcove')};
				label.textContent = labels[key] || key;
				if (kind === 'id') { control.type = 'number'; control.min = '1'; control.max = '9007199254740991'; control.step = '1'; control.value = values[key] || ''; control.required = key !== 'menu'; }
				else { pcovOptions(control, kind === 'post_type' ? choices.post_types : choices.taxonomies, values[key] || (kind === 'post_type' ? 'post' : 'category'), false); }
				wrapper.append(label, control);
				container.append(wrapper);
			});
		}
		function pcovVisibility(row) {
			var type = pcovControl(row.element, 'destination').value;
			row.element.querySelectorAll('[data-pcov-destination]').forEach(function (section) {
				var shown = section.dataset.pcovDestination === type || (section.dataset.pcovDestination === 'page' && (type === 'local_page' || type === 'internal'));
				section.hidden = !shown;
				section.querySelectorAll('input,select').forEach(function (control) { control.disabled = !shown || (row.protected && control.dataset.pcovControl === 'component'); });
			});
			pcovControl(row.element, 'component').required = type === 'panel';
			var content = type === 'panel' && pcovControl(row.element, 'component').value === 'content';
			row.element.querySelector('[data-pcov-content-form]').hidden = !content;
			pcovControl(row.element, 'form').disabled = !content;
			pcovControl(row.element, 'form').required = content;
			pcovControl(row.element, 'page').required = type === 'local_page' || type === 'internal';
			pcovControl(row.element, 'url').required = type === 'external';
		}
		function pcovRow(panel) {
			sequence += 1;
			var element = template.content.firstElementChild.cloneNode(true);
			var row = {element: element, id: panel.id, sequence: sequence, original: pcovCopy(panel.destination), protected: panel.destination.type === 'panel' && Boolean(choices.panels[panel.destination.key] && choices.panels[panel.destination.key].protected)};
			element.dataset.pcovPanelId = panel.id;
			element.querySelectorAll('[data-pcov-label-for]').forEach(function (label) { var control = pcovControl(element, label.dataset.pcovLabelFor); control.id = 'pcov-dashboard-' + sequence + '-' + label.dataset.pcovLabelFor; label.htmlFor = control.id; });
			pcovControl(element, 'label').value = panel.label;
			element.querySelector('[data-pcov-panel-heading]').textContent = panel.label;
			pcovControl(element, 'destination').value = panel.destination.type;
			pcovOptions(pcovControl(element, 'component'), choices.panels, panel.destination.key, true);
			pcovOptions(pcovControl(element, 'form'), choices.forms, panel.destination.form_id, true);
			pcovOptions(pcovControl(element, 'surface'), choices.native, panel.destination.surface || 'posts', false);
			pcovOptions(pcovControl(element, 'page'), choices.pages, panel.destination.page_id, true);
			pcovControl(element, 'url').value = panel.destination.url || '';
			pcovControl(element, 'new_tab').checked = Boolean(panel.destination.new_tab);
			pcovAudience(element.querySelector('[data-pcov-panel-audience]'), panel.access, 'pcov-dashboard-panel-' + sequence);
			pcovParams(row, panel.destination.params || {});
			if (row.protected) { pcovControl(element, 'destination').disabled = true; pcovControl(element, 'component').disabled = true; element.querySelector('[data-pcov-remove]').disabled = true; element.querySelector('[data-pcov-protected]').hidden = false; }
			function pcovMove(delta) {
				var index = rows.indexOf(row);
				var next = index + delta;
				if (busy || next < 0 || next >= rows.length) { return; }
				rows.splice(index, 1); rows.splice(next, 0, row);
				rows.forEach(function (item) { panelsRoot.append(item.element); });
				pcovHome(); dirty = true;
				element.querySelector('summary').focus();
			}
			element.querySelector('[data-pcov-up]').addEventListener('click', function () { pcovMove(-1); });
			element.querySelector('[data-pcov-down]').addEventListener('click', function () { pcovMove(1); });
			element.querySelector('[data-pcov-remove]').addEventListener('click', function () {
				if (row.protected || busy) { return; }
				rows.splice(rows.indexOf(row), 1); element.remove(); pcovHome(); dirty = true; root.querySelector('[data-pcov-add]').focus();
			});
			pcovControl(element, 'label').addEventListener('input', function () { element.querySelector('[data-pcov-panel-heading]').textContent = this.value || pcovTranslate('Untitled panel', 'portalcove'); pcovHome(); });
			pcovControl(element, 'destination').addEventListener('change', function () { pcovVisibility(row); });
			pcovControl(element, 'component').addEventListener('change', function () { pcovVisibility(row); });
			pcovControl(element, 'surface').addEventListener('change', function () { pcovParams(row, row.original.type === 'native' && row.original.surface === this.value ? row.original.params : {}); });
			pcovVisibility(row); rows.push(row); panelsRoot.append(element);
			return row;
		}
		function pcovReadRow(row) {
			var type = pcovControl(row.element, 'destination').value;
			var destination = {type: type};
			if (type === 'panel') { destination.key = pcovControl(row.element, 'component').value; if (destination.key === 'content') { destination.form_id = Number(pcovControl(row.element, 'form').value); } }
			if (type === 'local_page' || type === 'internal') { destination.page_id = Number(pcovControl(row.element, 'page').value); }
			if (type === 'external') { destination.url = pcovControl(row.element, 'url').value; destination.new_tab = pcovControl(row.element, 'new_tab').checked; }
			if (type === 'native') {
				destination.surface = pcovControl(row.element, 'surface').value; destination.params = {};
				row.element.querySelectorAll('[data-pcov-param]').forEach(function (control) { if (control.value !== '') { destination.params[control.dataset.pcovParam] = control.type === 'number' ? Number(control.value) : control.value; } });
			}
			return {id: row.id, label: pcovControl(row.element, 'label').value, destination: destination, access: pcovReadAudience(row.element.querySelector('[data-pcov-panel-audience]'))};
		}
		function pcovRender(saved) {
			definition = saved;
			root.querySelector('[data-pcov-heading]').textContent = saved.id ? pcovTranslate('Edit dashboard', 'portalcove') : pcovTranslate('Add dashboard', 'portalcove');
			root.querySelector('[data-pcov-title]').value = saved.payload.title;
			root.querySelector('[data-pcov-state]').value = saved.state;
			root.querySelector('[data-pcov-layout]').value = saved.payload.layout;
			root.querySelector('[data-pcov-shell]').value = saved.payload.shell;
			pcovAudience(root.querySelector('[data-pcov-dashboard-audience]'), saved.payload.access, 'pcov-dashboard');
			rows = []; panelsRoot.replaceChildren();
			saved.payload.panels.forEach(pcovRow); pcovHome(saved.payload.home_panel);
			if (saved.id) {
				var url = new URL(window.location.href); url.searchParams.set('dashboard_id', String(saved.id));
				root.querySelector('[data-pcov-reopen]').href = url.href;
				root.querySelector('[data-pcov-shortcode]').value = '[pcov_portal id="' + saved.id + '"]';
				root.querySelector('[data-pcov-placement]').hidden = false;
			}
		}
		root.querySelector('[data-pcov-add]').addEventListener('click', function () {
			if (busy || rows.length >= 50) { return; }
			var random = window.crypto.randomUUID().replace(/-/g, '');
			var row = pcovRow({id: 'panel_' + random, label: pcovTranslate('New panel', 'portalcove'), destination: {type: 'native', surface: 'posts', params: {post_type: 'post'}}, access: {audience: {authentication: 'logged_in', roles: [], user_ids: [model.owner_user_id]}, plan_ids: []}});
			pcovHome(); dirty = true; pcovControl(row.element, 'label').focus();
		});
		form.addEventListener('input', function () { dirty = true; });
		form.addEventListener('change', function () { dirty = true; });
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (busy || blocked || !form.reportValidity()) { return; }
			var command;
			try { command = {id: definition.id, expected_revision: definition.revision, state: root.querySelector('[data-pcov-state]').value, action_nonce: model.action_nonce, payload: {title: root.querySelector('[data-pcov-title]').value, layout: root.querySelector('[data-pcov-layout]').value, shell: root.querySelector('[data-pcov-shell]').value, home_panel: home.value || null, access: pcovReadAudience(root.querySelector('[data-pcov-dashboard-audience]')), panels: rows.map(pcovReadRow)}}; }
			catch (error) { pcovMessage(error.message, true); return; }
			busy = true; save.disabled = true; root.setAttribute('aria-busy', 'true');
			var enabled = Array.from(form.querySelectorAll('input,select,button')).filter(function (control) { return !control.disabled; });
			enabled.forEach(function (control) { control.disabled = true; });
			feedback.textContent = pcovTranslate('Saving dashboard…', 'portalcove');
			fetch(model.url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': model.nonce}, body: JSON.stringify(command)}).then(function (response) {
				return response.json().then(function (result) {
				if (!response.ok) { blocked = response.status === 409 || response.status === 403 || response.status >= 500; throw new Error(typeof result.message === 'string' ? result.message : pcovTranslate('The dashboard was not confirmed. Open the saved dashboard before trying again.', 'portalcove')); }
				if (!result || result.kind !== 'dashboard' || !Number.isSafeInteger(result.id) || result.id < 1 || !Number.isSafeInteger(result.revision) || result.revision < 1 || !result.payload || (definition.id !== null && result.id !== definition.id) || result.revision !== (definition.revision === null ? 1 : definition.revision + 1)) { blocked = true; throw new Error(pcovTranslate('The save result could not be confirmed. Open the saved dashboard before trying again.', 'portalcove')); }
				pcovRender(result); dirty = false; pcovMessage(pcovTranslate('Dashboard saved. Reopen it to check the saved configuration.', 'portalcove'), false);
				});
			}).catch(function (error) {
				if (error instanceof TypeError || error instanceof SyntaxError) { blocked = true; }
				pcovMessage(error.message + (blocked ? ' ' + pcovTranslate('Your edits are preserved. Do not repeat an uncertain create; open Dashboards and check the existing saved item.', 'portalcove') : ''), true);
			}).finally(function () {
				busy = false; enabled.forEach(function (control) { if (control.isConnected) { control.disabled = false; } });
				root.removeAttribute('aria-busy'); save.disabled = blocked; pcovHome();
			});
		});
		window.addEventListener('beforeunload', function (event) { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
		pcovRender(definition); form.hidden = false;
	}
	function pcovStart() { document.querySelectorAll('[data-pcov-dashboard-editor]').forEach(pcovMount); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovStart); } else { pcovStart(); }
}());
