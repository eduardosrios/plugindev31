/* global wp */
(function () {
	'use strict';
	var root = document.querySelector('[data-pcov-access]');
	if (!root) { return; }
	var feedback = root.querySelector('.pcov-access-feedback');
	var dialog = root.querySelector('.pcov-access-confirm');
	var pendingConfirmation = null;
	var translate = wp.i18n.__;
	function pcov_message(message, error) {
		feedback.textContent = message;
		feedback.setAttribute('role', error ? 'alert' : 'status');
		feedback.focus();
	}
	function pcov_identifier() {
		var bytes = new Uint8Array(16);
		window.crypto.getRandomValues(bytes);
		bytes[6] = (bytes[6] & 15) | 64;
		bytes[8] = (bytes[8] & 63) | 128;
		return Array.prototype.map.call(bytes, function (value, index) {
			return ([4, 6, 8, 10].indexOf(index) !== -1 ? '-' : '') + ('0' + value.toString(16)).slice(-2);
		}).join('');
	}
	function pcov_set(target, path, value) {
		var parts = path.split('.');
		var current = target;
		parts.forEach(function (part, index) {
			if (!/^[a-zA-Z0-9_]+$/.test(part) || ['__proto__', 'prototype', 'constructor'].indexOf(part) !== -1) { throw new Error(translate('This access field is invalid.', 'portalcove')); }
			if (index === parts.length - 1) { current[part] = value; }
			else { if (!Object.prototype.hasOwnProperty.call(current, part)) { current[part] = {}; } current = current[part]; }
		});
	}
	function pcov_payload(form) {
		var payload = {operation_id: pcov_identifier(), input: {}};
		Array.prototype.forEach.call(form.elements, function (field) {
			var value;
			if (!field.name || field.disabled || field.matches(':disabled') || ['submit', 'button', 'fieldset'].indexOf(field.type) !== -1) { return; }
			if (field.type === 'checkbox') { value = field.checked; }
			else if (field.multiple) { value = Array.prototype.filter.call(field.options, function (option) { return option.selected; }).map(function (option) { return option.value; }); }
			else { value = field.value; }
			if (field.getAttribute('data-pcov-type') === 'number') { value = Number(value); }
			if (field.getAttribute('data-pcov-type') === 'number-list') { value = value.map(Number); }
			if (field.name === 'clone_from' && value === '') { return; }
			if (['expected_revision', 'group', 'role_key', 'user_id'].indexOf(field.name) !== -1) { payload[field.name] = value; }
			else { pcov_set(payload.input, field.name, value); }
		});
		return payload;
	}
	function pcov_submit(form) {
		var payload;
		var buttons;
		if (form.getAttribute('aria-busy') === 'true') { return; }
		try { payload = pcov_payload(form); }
		catch (error) { pcov_message(error.message, true); return; }
		form.setAttribute('aria-busy', 'true');
		buttons = Array.prototype.map.call(form.querySelectorAll('button[type="submit"]'), function (button) { var saved = {button: button, disabled: button.disabled}; button.disabled = true; return saved; });
		pcov_message(translate('Saving…', 'portalcove'), false);
		window.fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': form.getAttribute('data-pcov-nonce')}, body: JSON.stringify(payload)}).then(function (response) {
			return response.json().then(function (body) {
				if (!response.ok) { throw new Error(body.message || translate('The change could not be saved.', 'portalcove')); }
				return body;
			});
		}).then(function (body) {
			var result = body.data || body;
			var revision = result.revision || (result.data && result.data.access_revision);
			if (typeof revision === 'number') { Array.prototype.forEach.call(root.querySelectorAll('[name="expected_revision"]'), function (field) { field.value = String(revision); }); }
			pcov_message(result.message || translate('Saved. Reload to review the current access settings and roles.', 'portalcove'), false);
		}, function (error) { pcov_message(error.message || translate('The result is unavailable. Reload before trying again.', 'portalcove'), true); }).then(function () {
			form.removeAttribute('aria-busy');
			buttons.forEach(function (saved) { saved.button.disabled = saved.disabled; });
		});
	}
	root.addEventListener('submit', function (event) {
		var form = event.target;
		var confirmation;
		if (!form.hasAttribute('data-pcov-access-form')) { return; }
		event.preventDefault();
		confirmation = form.getAttribute('data-pcov-confirm');
		if (confirmation) {
			if (!dialog || typeof dialog.showModal !== 'function') { pcov_message(translate('Deletion confirmation is unavailable in this browser.', 'portalcove'), true); return; }
			pendingConfirmation = form;
			dialog.querySelector('[data-pcov-confirm-message]').textContent = confirmation;
			dialog.returnValue = 'cancel';
			dialog.showModal();
			dialog.querySelector('[value="cancel"]').focus();
		} else { pcov_submit(form); }
	});
	if (dialog) {
		dialog.addEventListener('close', function () {
			var form = pendingConfirmation;
			pendingConfirmation = null;
			if (form && dialog.returnValue === 'confirm') { pcov_submit(form); }
			else if (form) { form.querySelector('button[type="submit"]').focus(); }
		});
	}
}());
