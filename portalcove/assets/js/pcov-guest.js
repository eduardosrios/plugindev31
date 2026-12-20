/* global wp */
(function () {
	'use strict';
	var translate = wp.i18n.__;
	function pcovMount(root) {
		if (root.dataset.pcovGuestMounted === '1') { return; }
		root.dataset.pcovGuestMounted = '1';
		var config;
		try { config = JSON.parse(root.dataset.config); } catch (error) { return; }
		var status = root.querySelector('[data-pcov-guest-status]');
		var busy = false;
		root.addEventListener('click', function (event) {
			var button = event.target.closest('[data-pcov-guest-action]');
			if (!button || !root.contains(button) || busy) { return; }
			var key = button.dataset.pcovGuestAction;
			if (['open', 'request_verification', 'verify'].indexOf(key) === -1 || !Object.prototype.hasOwnProperty.call(config, key)) { return; }
			var action = config[key];
			var url;
			try { url = new URL(action.url, window.location.href); } catch (error) { return; }
			if (url.origin !== window.location.origin || url.username || url.password || typeof action.ticket !== 'string' || typeof action.nonce !== 'string') { return; }
			busy = true;
			root.querySelectorAll('button').forEach(function (item) { item.disabled = true; });
			status.textContent = translate('Checking this guest session…', 'portalcove');
			var acknowledged = false;
			var sent = false;
			var actualForm = root.closest('form');
			var payload = {ticket: action.ticket};
			window.Promise.resolve().then(function () {
				if (action.challenge_required !== true) { return; }
				if (key !== 'open' || !actualForm || !window.pcovChallenge) { throw new Error(translate('Verification is unavailable. Reload the form before continuing.', 'portalcove')); }
				var holder = actualForm.querySelector('[data-pcov-challenge]');
				var challenge;
				try { challenge = JSON.parse(holder.getAttribute('data-pcov-challenge')); } catch (error) { throw new Error(translate('Verification is unavailable. Reload the form before continuing.', 'portalcove')); }
				if (challenge.action !== 'pcov_guest_open' || ['recaptcha', 'turnstile'].indexOf(challenge.provider) === -1) { throw new Error(translate('Reload the form for the correct verification challenge.', 'portalcove')); }
				return window.pcovChallenge.prepare(actualForm).then(function (token) { payload.challenge = {provider: challenge.provider, token: token}; });
			}).then(function () {
				sent = true;
				return fetch(url.href, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': action.nonce}, body: JSON.stringify(payload)});
			}).then(function (response) {
				return response.json().then(function (body) {
					if (!response.ok) {
						acknowledged = response.status >= 400 && response.status < 500 && response.status !== 409 && response.status !== 429;
						throw new Error(translate('This guest action could not be completed. Reload the form before trying again.', 'portalcove'));
					}
					if (!body || ['open', 'pending', 'verified'].indexOf(body.state) === -1 || typeof body.message !== 'string' || body.message.length > 1000 || Object.prototype.hasOwnProperty.call(body, 'raw_handle')) { throw new Error(translate('The guest session response could not be confirmed. Reload the form.', 'portalcove')); }
					root.dataset.state = body.state;
					status.textContent = body.message;
					root.dispatchEvent(new CustomEvent('pcov:guest-updated', {bubbles: true, detail: {state: body.state}}));
				});
			}).catch(function (error) {
				status.textContent = error.message || translate('This action could not be confirmed. Reload the form.', 'portalcove');
				(actualForm || root).dispatchEvent(new CustomEvent('pcov:challenge-reset', {bubbles: true}));
			}).finally(function () {
				if (acknowledged || !sent) {
					busy = false;
					root.querySelectorAll('button').forEach(function (item) { item.disabled = false; });
				}
			});
		});
	}
	function pcovMountAll() { document.querySelectorAll('[data-pcov-guest]').forEach(pcovMount); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovMountAll); } else { pcovMountAll(); }
	document.addEventListener('pcov:mounted', pcovMountAll);
}());
