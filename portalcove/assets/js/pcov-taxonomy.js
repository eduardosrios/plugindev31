(function () {
	'use strict';
	var mounted = new window.WeakSet();
	var mountedForms = new window.WeakSet();
	function pcovText(text) { return window.wp && window.wp.i18n ? window.wp.i18n.__(text, 'portalcove') : text; }
	function pcovUuid() {
		var bytes = new Uint8Array(16);
		if (!window.crypto || !window.crypto.getRandomValues) { throw new Error(pcovText('Secure action identifiers are unavailable. Refresh in a secure browser.')); }
		window.crypto.getRandomValues(bytes); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
		return Array.prototype.map.call(bytes, function (value, index) { return ([4, 6, 8, 10].indexOf(index) >= 0 ? '-' : '') + ('0' + value.toString(16)).slice(-2); }).join('');
	}
	function pcovFeedback(element, text, failed) { if (element) { element.hidden = false; element.textContent = text; element.classList.toggle('pcov-content__error', !!failed); element.focus(); } }
	function pcovJson(element, attribute) { try { return JSON.parse(element.getAttribute(attribute) || '{}'); } catch (error) { return {}; } }
	function pcovRequest(url, transport, body, signal) {
		if (!url || !transport.nonce) { return window.Promise.reject(new Error(pcovText('This category connection is not configured. Ask the site owner to check its setup.'))); }
		return window.fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': transport.nonce}, body: JSON.stringify(body), signal: signal}).then(function (response) {
			return response.json().then(function (payload) {
				if (!response.ok || payload.success === false || payload.code) { var error = new Error(payload.message || (payload.data && payload.data.message) || pcovText('The term action failed. Your changes remain available.')); error.uncertain = response.status >= 500 || payload.code === 'pcov_term_reconciliation' || payload.code === 'pcov_operation_uncertain'; throw error; }
				return payload.success === true ? payload.data : payload;
			});
		}).catch(function (error) { if (typeof error.uncertain !== 'boolean') { error.uncertain = true; } throw error; });
	}
	function pcovFilters(root) {
		var form = root.querySelector('[data-pcov-term-filters]');
		return {search: form.elements.search.value, orderby: form.elements.orderby.value, order: form.elements.order.value, page: Number(root.getAttribute('data-pcov-page')) || 1};
	}
	function pcovBindForm(form, owner) {
		if (mountedForms.has(form)) { return; } mountedForms.add(form);
		var transport = pcovJson(form, 'data-pcov-transport');
		var feedback = form.querySelector('[data-pcov-term-form-feedback]');
		var pending = null;
		var busy = false;
		var original = {name: form.elements.name.value, description: form.elements.description.value, parent: form.elements.parent ? Number(form.elements.parent.value) : null, slug: form.elements.slug.value, image: form.querySelector('[data-pcov-term-image]') ? form.querySelector('[data-pcov-term-image]').value : null};
		form.addEventListener('submit', function (event) {
			event.preventDefault(); if (busy) { return; }
			if (!form.reportValidity()) { return; }
			var id = Number(form.getAttribute('data-pcov-term-id')) || null;
			var values = {};
			['name', 'description', 'slug', 'parent'].forEach(function (key) {
				var field = form.elements[key]; if (!field || field.disabled) { return; }
				var value = key === 'parent' ? Number(field.value) : field.value;
				if (id === null || value !== original[key]) { values[key] = value; }
			});
			var clear = [];
			var image = form.querySelector('[data-pcov-term-image]');
			var imageClear = form.querySelector('[data-pcov-term-image-clear]');
			if (imageClear && imageClear.checked) { clear.push('image'); }
			else if (image && image.value && image.value !== original.image) { try { values.image = JSON.parse(image.value); } catch (error) { pcovFeedback(feedback, pcovText('Choose an available image again.'), true); return; } }
			var body = {taxonomy: form.getAttribute('data-pcov-taxonomy'), term_id: id, revision: Number(form.getAttribute('data-pcov-term-revision')) || null, input: {values: values, clear_fields: clear}};
			var fingerprint = JSON.stringify(body);
			if (pending && pending.uncertain && pending.fingerprint !== fingerprint) { pcovFeedback(feedback, pcovText('The previous save is uncertain. Retry its unchanged values or refresh to check the saved term before sending another change.'), true); return; }
			if (!pending || pending.fingerprint !== fingerprint) { try { pending = {fingerprint: fingerprint, operationId: pcovUuid(), uncertain: false}; } catch (error) { pcovFeedback(feedback, error.message, true); return; } }
			body.operation_id = pending.operationId; busy = true; form.setAttribute('aria-busy', 'true');
			pcovRequest(transport.save_url, transport, body).then(function (result) {
				if (!result || !result.resource || result.resource.kind !== 'term' || !Number.isSafeInteger(result.resource.id) || result.resource.id < 1) { var invalid = new Error(pcovText('The save response is uncertain. Refresh to check the saved term.')); invalid.uncertain = true; throw invalid; }
				pending = null; busy = false; form.removeAttribute('aria-busy');
				form.dispatchEvent(new CustomEvent('pcov:term-complete', {bubbles: true, detail: {resource: result.resource, effect: result.effect}}));
				if (owner) { owner.saved(result); }
				else {
					Array.prototype.forEach.call(form.querySelectorAll('input,select,textarea,button'), function (field) { field.disabled = true; });
					pcovRequest(transport.editor_url, transport, {taxonomy: body.taxonomy, term_id: result.resource.id}).then(function (data) {
						var box = document.createElement('div'); box.innerHTML = data.html || ''; var replacement = box.querySelector('[data-pcov-term-form]');
						if (!replacement) { throw new Error(pcovText('The saved term could not be reopened. Refresh this page.')); }
						form.replaceWith(replacement); pcovBindForm(replacement, null); pcovFeedback(replacement.querySelector('[data-pcov-term-form-feedback]'), pcovText('Term saved.'), false);
					}).catch(function () { pcovFeedback(feedback, pcovText('Term saved. Refresh this page before making another change.'), false); });
				}
			}).catch(function (error) { busy = false; form.removeAttribute('aria-busy'); pending.uncertain = error.uncertain === true; if (!pending.uncertain) { pending = null; } pcovFeedback(feedback, error.message, true); });
		});
		form.addEventListener('click', function (event) {
			var find = event.target.closest('[data-pcov-parent-find]');
			if (find) {
				event.preventDefault();
				pcovRequest(transport.choices_url, transport, {taxonomy: form.getAttribute('data-pcov-taxonomy'), search: form.querySelector('[data-pcov-parent-search]').value, term_id: Number(form.getAttribute('data-pcov-term-id')) || null}).then(function (data) {
					var select = form.elements.parent; var selected = select.value; var retained = Array.prototype.filter.call(select.options, function (option) { return option.value === selected; })[0];
					select.replaceChildren(); var empty = document.createElement('option'); empty.value = '0'; empty.textContent = pcovText('No Parent'); select.appendChild(empty);
					(data.items || []).forEach(function (term) { var option = document.createElement('option'); option.value = String(term.id); option.textContent = term.name; select.appendChild(option); });
					if (retained && !Array.prototype.some.call(select.options, function (option) { return option.value === selected; })) { select.appendChild(retained); } select.value = selected;
				}).catch(function (error) { pcovFeedback(feedback, error.message, true); });
			}
			if (event.target.closest('[data-pcov-term-image-choose]')) {
				event.preventDefault();
				if (!window.wp || !window.wp.media) { pcovFeedback(feedback, pcovText('Image selection is not connected. Ask the site owner to check media access.'), true); return; }
				var frame = window.wp.media({title: pcovText('Choose Term Image'), library: {type: 'image'}, multiple: false});
				frame.on('select', function () { var selectedImage = frame.state().get('selection').first().toJSON(); var preview = form.querySelector('[data-pcov-term-image-preview]'); form.querySelector('[data-pcov-term-image]').value = JSON.stringify({kind: 'attachment', id: selectedImage.id, revision: null}); preview.src = selectedImage.url; preview.alt = selectedImage.alt || ''; preview.hidden = false; form.querySelector('[data-pcov-term-image-clear]').checked = false; }); frame.open();
			}
		});
	}
	function pcovMountRoot(root) {
		if (mounted.has(root)) { return; } mounted.add(root);
		var transport = pcovJson(root, 'data-pcov-transport');
		var taxonomy = root.getAttribute('data-pcov-taxonomy');
		var instance = root.getAttribute('data-pcov-instance');
		var feedback = root.querySelector('[data-pcov-term-feedback]');
		var dialog = root.querySelector('[data-pcov-term-dialog]');
		var confirm = root.querySelector('[data-pcov-term-confirm]');
		var body = root.querySelector('[data-pcov-term-editor]');
		var opener = null;
		var reading = null;
		var deletion = null;
		var deleting = false;
		function pcovClose() { if (reading) { reading.abort(); reading = null; } if (dialog.open) { dialog.close(); } body.replaceChildren(); if (opener) { opener.focus(); } }
		function pcovRefresh(page, message) {
			var filters = pcovFilters(root); filters.page = page;
			return pcovRequest(transport.list_url, transport, {taxonomy: taxonomy, instance_id: instance, query: filters}).then(function (data) {
				var box = document.createElement('div'); box.innerHTML = data.html || ''; var next = box.querySelector('[data-pcov-taxonomy]');
				if (!next || next.getAttribute('data-pcov-instance') !== instance || next.getAttribute('data-pcov-taxonomy') !== taxonomy || data.instance_id !== instance) { throw new Error(pcovText('The term list response does not match this view. Refresh it.')); }
				root.replaceWith(next); pcovMountRoot(next); var heading = next.querySelector('h2'); if (message) { pcovFeedback(next.querySelector('[data-pcov-term-feedback]'), message, false); } else if (heading) { heading.focus(); }
			}).catch(function (error) { pcovFeedback(feedback, error.message, true); });
		}
		root.querySelector('[data-pcov-term-filters]').addEventListener('submit', function (event) { event.preventDefault(); pcovRefresh(1); });
		root.addEventListener('click', function (event) {
			var button = event.target.closest('button,a'); if (!button || button.disabled) { return; }
			if (button.hasAttribute('data-pcov-term-edit')) {
				if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button > 0 || !dialog.showModal) { return; } event.preventDefault(); opener = button; pcovClose(); opener = button;
				reading = new window.AbortController(); var controller = reading; dialog.showModal(); body.textContent = pcovText('Loading term…');
				pcovRequest(transport.editor_url, transport, {taxonomy: taxonomy, term_id: Number(button.getAttribute('data-pcov-term-edit')) || null, instance_id: instance}, controller.signal).then(function (data) { if (reading !== controller || !dialog.open) { return; } body.innerHTML = data.html || ''; var form = body.querySelector('[data-pcov-term-form]'); if (!form) { throw new Error(pcovText('The term editor is unavailable.')); } pcovBindForm(form, {saved: function (result) { pcovClose(); pcovRefresh(Number(root.getAttribute('data-pcov-page')), result.data && result.data.reused ? pcovText('Existing term reused.') : pcovText('Term saved.')); }}); form.querySelector('h3').focus(); }).catch(function (error) { if (error.name !== 'AbortError' && reading === controller) { body.textContent = error.message; } });
			}
			if (button.hasAttribute('data-pcov-term-close')) { event.preventDefault(); pcovClose(); }
			if (button.hasAttribute('data-pcov-term-page')) { event.preventDefault(); pcovRefresh(Number(button.getAttribute('data-pcov-term-page'))); }
			if (button.hasAttribute('data-pcov-term-reset')) { event.preventDefault(); root.querySelector('[data-pcov-term-filters]').reset(); root.querySelector('[data-pcov-term-filters]').elements.search.value = ''; pcovRefresh(1); }
			if (button.hasAttribute('data-pcov-term-delete')) {
				event.preventDefault(); if (deleting || !confirm.showModal) { return; } var row = button.closest('[data-pcov-term-id]');
				if (!deletion || deletion.term_id !== Number(row.getAttribute('data-pcov-term-id'))) { try { deletion = {taxonomy: taxonomy, term_id: Number(row.getAttribute('data-pcov-term-id')), revision: Number(row.getAttribute('data-pcov-term-revision')), operation_id: pcovUuid()}; } catch (error) { pcovFeedback(feedback, error.message, true); return; } }
				opener = button; confirm.showModal();
			}
			if (button.hasAttribute('data-pcov-term-confirm-cancel')) { event.preventDefault(); confirm.close(); if (opener) { opener.focus(); } }
			if (button.hasAttribute('data-pcov-term-confirm-delete')) {
				event.preventDefault(); if (deleting || !deletion) { return; } deleting = true;
				pcovRequest(transport.delete_url, transport, deletion).then(function () { deleting = false; deletion = null; confirm.close(); pcovRefresh(Number(root.getAttribute('data-pcov-page')), pcovText('Term deleted.')); }).catch(function (error) { deleting = false; if (error.uncertain === false) { deletion = null; } confirm.close(); pcovFeedback(feedback, error.message, true); });
			}
		});
		dialog.addEventListener('cancel', function (event) { event.preventDefault(); pcovClose(); });
	}
	function pcovMount(container) {
		if (container.matches && container.matches('[data-pcov-taxonomy][data-pcov-instance]')) { pcovMountRoot(container); }
		Array.prototype.forEach.call(container.querySelectorAll('[data-pcov-taxonomy][data-pcov-instance]'), pcovMountRoot);
		if (container.matches && container.matches('[data-pcov-term-form]')) { pcovBindForm(container, null); }
		Array.prototype.forEach.call(container.querySelectorAll('[data-pcov-term-form]'), function (form) { if (!form.closest('[data-pcov-instance]')) { pcovBindForm(form, null); } });
	}
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { pcovMount(document); }); } else { pcovMount(document); }
	document.addEventListener('pcov:taxonomy-mounted', function (event) { pcovMount(event.target); });
}());
