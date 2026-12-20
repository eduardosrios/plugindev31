/* global Promise, URL */
(function () {
	'use strict';
	var translate = window.wp && window.wp.i18n ? window.wp.i18n.__ : function (text) { return text; };
	function mount(root) {
		if (root.dataset.pcovAppearanceMounted) { return; }
		root.dataset.pcovAppearanceMounted = 'true';
		var config;
		try { config = JSON.parse(root.dataset.pcovAppearance); } catch (error) { return; }
		var form = root.querySelector('form');
		var status = root.querySelector('[data-pcov-appearance-status]');
		var sample = root.querySelector('[data-pcov-appearance-sample]');
		var logo = root.querySelector('[data-pcov-appearance-logo]');
		var imageID = form.elements.namedItem('logo_id');
		var imageSourceID = Number(imageID.value);
		var imageURL = config.logo_url;
		var busy = false;
		var picker = null;
		var numberKeys = ['logo_id', 'logo_width', 'logo_height', 'sidebar_width', 'max_width', 'min_height'];
		var roleKeys = ['identity_hidden_roles', 'admin_bar_hidden_roles'];
		var controls = Array.prototype.slice.call(form.querySelectorAll('input,button'));
		var initialDisabled = controls.map(function (control) { return control.disabled; });
		function message(text, failed) {
			status.textContent = text;
			status.setAttribute('role', failed ? 'alert' : 'status');
			if (failed) { status.focus(); }
		}
		function foreground(color) {
			var channels = [1, 3, 5].map(function (offset) { var value = parseInt(color.slice(offset, offset + 2), 16) / 255; return value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4); });
			var luminance = channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
			return (luminance + 0.05) / 0.05 >= 1.05 / (luminance + 0.05) ? '#000000' : '#FFFFFF';
		}
		function preview() {
			var primary = form.elements.namedItem('primary_color').value.toUpperCase();
			var secondary = form.elements.namedItem('secondary_color').value.toUpperCase();
			var valid = /^#[0-9A-F]{6}$/;
			if (valid.test(primary) && valid.test(secondary)) {
				sample.style.color = foreground(primary);
				sample.style.background = form.elements.namedItem('use_gradient').checked ? 'linear-gradient(135deg,' + primary + ',' + secondary + ')' : primary;
				root.querySelector('[data-pcov-appearance-color="primary_color"]').textContent = primary;
				root.querySelector('[data-pcov-appearance-color="secondary_color"]').textContent = secondary;
			}
			logo.hidden = Number(imageID.value) === 0 || Number(imageID.value) !== imageSourceID || !imageURL;
			if (!logo.hidden) {
				logo.src = imageURL;
				logo.style.width = form.elements.namedItem('logo_width').value + 'px';
				logo.style.height = form.elements.namedItem('logo_height').value + 'px';
			}
		}
		function values() {
			var result = {primary_color: form.elements.namedItem('primary_color').value, secondary_color: form.elements.namedItem('secondary_color').value, use_gradient: form.elements.namedItem('use_gradient').checked};
			numberKeys.forEach(function (key) { result[key] = Number(form.elements.namedItem(key).value); });
			roleKeys.forEach(function (key) { result[key] = Array.prototype.map.call(form.querySelectorAll('input[name="' + key + '"]:checked'), function (input) { return input.value; }); });
			return result;
		}
		function adopt(model) {
			if (!model || !Number.isSafeInteger(model.revision) || !model.values || typeof model.nonce !== 'string' || typeof model.action_nonce !== 'string' || typeof model.logo_url !== 'string') { throw new Error(translate('The saved appearance response was incomplete. Reload to verify its current state.', 'portalcove')); }
			numberKeys.concat(['primary_color', 'secondary_color']).forEach(function (key) { form.elements.namedItem(key).value = model.values[key]; });
			form.elements.namedItem('use_gradient').checked = model.values.use_gradient;
			roleKeys.forEach(function (key) { Array.prototype.forEach.call(form.querySelectorAll('input[name="' + key + '"]'), function (input) { input.checked = model.values[key].indexOf(input.value) !== -1; }); });
			config.revision = model.revision;
			config.nonce = model.nonce;
			config.action_nonce = model.action_nonce;
			imageSourceID = model.values.logo_id;
			imageURL = model.logo_url;
			preview();
		}
		function request(method, payload) {
			if (busy) { return Promise.resolve(); }
			var url;
			try { url = new URL(config.endpoint, window.location.href); } catch (error) { message(translate('The appearance endpoint is unavailable.', 'portalcove'), true); return Promise.resolve(); }
			if (url.origin !== window.location.origin) { message(translate('The appearance endpoint must be on this site.', 'portalcove'), true); return Promise.resolve(); }
			var initiatingControl = document.activeElement;
			busy = true;
			controls.forEach(function (control) { control.disabled = true; });
			message(method === 'POST' ? translate('Saving appearance…', 'portalcove') : translate('Reloading saved appearance…', 'portalcove'), false);
			var options = {method: method, credentials: 'same-origin', headers: {'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json'}};
			if (payload) { options.body = JSON.stringify(payload); }
			return window.fetch(url.href, options).then(function (response) {
				return response.json().then(function (model) {
					if (!response.ok) { throw new Error(response.status === 409 ? translate('Another window saved newer appearance settings. Your unsaved values remain here. Reload saved appearance before trying again.', 'portalcove') : (typeof model.message === 'string' ? model.message : translate('Appearance was not saved. Your values remain here.', 'portalcove'))); }
					adopt(model);
					message(method === 'POST' ? translate('Appearance saved.', 'portalcove') : translate('Saved appearance reloaded.', 'portalcove'), false);
				});
			}).catch(function (error) { message(error.message || translate('Appearance could not be verified. Reload its current state before retrying.', 'portalcove'), true); }).then(function () {
				busy = false;
				controls.forEach(function (control, index) { control.disabled = initialDisabled[index]; });
				if (status.getAttribute('role') === 'status' && root.contains(initiatingControl)) { initiatingControl.focus(); }
			});
		}
		form.addEventListener('input', function () { if (!busy) { preview(); message(translate('Unsaved appearance changes.', 'portalcove'), false); } });
		form.addEventListener('submit', function (event) {
			event.preventDefault();
			if (!form.reportValidity() || busy) { return; }
			request('POST', {expected_revision: config.revision, values: values(), action_nonce: config.action_nonce});
		});
		root.querySelector('[data-pcov-appearance-reload]').addEventListener('click', function () { request('GET'); });
		root.querySelector('[data-pcov-appearance-remove]').addEventListener('click', function () { imageID.value = '0'; imageURL = ''; imageSourceID = 0; preview(); message(translate('Logo removed from the unsaved appearance. Save to apply it.', 'portalcove'), false); });
		root.querySelector('[data-pcov-appearance-choose]').addEventListener('click', function () {
			if (!window.wp || !window.wp.media) { message(translate('The WordPress image picker is unavailable. Enter an existing editable image ID or reload this screen.', 'portalcove'), true); return; }
			if (!picker) {
				picker = window.wp.media({title: translate('Choose a portal logo', 'portalcove'), library: {type: 'image'}, button: {text: translate('Use this image', 'portalcove')}, multiple: false});
				picker.on('select', function () {
					var chosen = picker.state().get('selection').first().toJSON();
					if (!Number.isSafeInteger(chosen.id) || chosen.id < 1 || chosen.type !== 'image' || typeof chosen.url !== 'string') { message(translate('Choose an available WordPress image.', 'portalcove'), true); return; }
					var image;
					try { image = new URL(chosen.url, window.location.href); } catch (error) { return; }
					if (image.origin !== window.location.origin || ['http:', 'https:'].indexOf(image.protocol) === -1) { message(translate('Use a local WordPress image for this logo preview.', 'portalcove'), true); return; }
					imageSourceID = chosen.id;
					imageURL = image.href;
					imageID.value = chosen.id;
					preview();
					message(translate('Logo selected. Save appearance to apply it.', 'portalcove'), false);
				});
			}
			picker.open();
		});
		preview();
	}
	function init() { Array.prototype.forEach.call(document.querySelectorAll('[data-pcov-appearance]'), mount); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
}());
