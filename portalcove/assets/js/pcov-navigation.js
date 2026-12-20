/* PortalCove read-only fragment navigation with native links as the fallback. */
(function () {
	'use strict';
	var keys = ['pcov_panel', 'pcov_record', 'pcov_paged', 'pcov_orderby', 'pcov_order'];
	function pcovInit(root) {
		if (root.getAttribute('data-pcov-navigation-ready') === '1') { return; }
		var endpointText = root.getAttribute('data-fragment-url');
		var endpoint;
		try { endpoint = new window.URL(endpointText, window.location.href); } catch (error) { return; }
		if (!endpointText || endpoint.origin !== window.location.origin || !window.fetch || !window.AbortController) { return; }
		var body = root.querySelector('[data-pcov-panel-body]');
		var title = root.querySelector('[data-pcov-panel-title]');
		var content = root.querySelector('[data-pcov-panel-content]');
		var status = root.querySelector('[data-pcov-navigation-status]');
		var pending = null;
		var serial = 0;
		var current = root.getAttribute('data-current-url');
		if (!body || !title || !content || !status) { return; }
		root.setAttribute('data-pcov-navigation-ready', '1');
		function pcovState(url, replace) {
			var state = Object.assign({}, window.history.state || {});
			state.pcovPortals = Object.assign({}, state.pcovPortals || {});
			state.pcovPortals[root.id] = url;
			if (replace) { window.history.replaceState(state, '', url); } else { window.history.pushState(state, '', url); }
		}
		function pcovLoad(urlText, historyMode) {
			var destination;
			try { destination = new window.URL(urlText, window.location.href); } catch (error) { return; }
			if (destination.origin !== window.location.origin) { return; }
			var request = new window.URL(endpoint.href);
			request.searchParams.set('dashboard_id', root.getAttribute('data-dashboard'));
			keys.forEach(function (key) { if (destination.searchParams.has(key)) { request.searchParams.set(key, destination.searchParams.get(key)); } });
			serial += 1;
			var ticket = serial;
			if (pending) { pending.abort(); }
			pending = new window.AbortController();
			content.setAttribute('aria-busy', 'true');
			status.textContent = root.getAttribute('data-loading-text');
			window.fetch(request.href, { method: 'GET', credentials: 'same-origin', mode: 'same-origin', redirect: 'error', headers: { 'X-WP-Nonce': root.getAttribute('data-nonce'), 'Accept': 'application/json' }, signal: pending.signal }).then(function (response) {
				if (!response.ok || (response.headers.get('content-type') || '').indexOf('application/json') === -1) { throw new Error('Unavailable portal fragment.'); }
				return response.json();
			}).then(function (data) {
				if (ticket !== serial) { return; }
				if (!data || typeof data.html !== 'string' || typeof data.title !== 'string' || typeof data.panel_id !== 'string' || typeof data.url !== 'string') { throw new Error('Invalid portal fragment.'); }
				var safe = new window.URL(data.url, window.location.href);
				var link = Array.prototype.find.call(root.querySelectorAll('[data-pcov-panel-link]'), function (item) { return item.getAttribute('data-pcov-item') === data.panel_id; });
				if (safe.origin !== window.location.origin || !link || safe.searchParams.get('pcov_panel') !== data.panel_id) { throw new Error('Invalid portal route.'); }
				body.innerHTML = data.html;
				title.textContent = data.title;
				Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-item]'), function (item) { if (item.getAttribute('data-pcov-item') === data.panel_id) { item.setAttribute('aria-current', 'page'); } else { item.removeAttribute('aria-current'); } });
				current = safe.href;
				root.setAttribute('data-current-url', current);
				if (historyMode === 'push') { pcovState(current, false); }
				status.textContent = '';
				content.removeAttribute('aria-busy');
				pending = null;
				root.dispatchEvent(new CustomEvent('pcov:navigated', { detail: { panel: data.panel_id } }));
				document.dispatchEvent(new CustomEvent('pcov:mounted', { detail: body }));
				content.focus();
			}).catch(function (error) {
				if (ticket !== serial || error.name === 'AbortError') { return; }
				content.removeAttribute('aria-busy');
				pending = null;
				status.textContent = root.getAttribute('data-error-text');
				var fallback = document.createElement('a');
				fallback.href = destination.href;
				fallback.textContent = title.textContent;
				status.appendChild(fallback);
			});
		}
		root.addEventListener('click', function (event) {
			var link = event.target.closest('[data-pcov-panel-link]');
			if (!link || !root.contains(link) || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target === '_blank' || root.getAttribute('data-pcov-unsaved') === 'true' || body.querySelector('form')) { return; }
			event.preventDefault();
			pcovLoad(link.href, 'push');
		});
		window.addEventListener('popstate', function (event) {
			var restored = event.state && event.state.pcovPortals && event.state.pcovPortals[root.id];
			if (restored && restored !== current) {
				if (body.querySelector('form') || root.getAttribute('data-pcov-unsaved') === 'true') { window.location.reload(); return; }
				pcovLoad(restored, 'pop');
			}
		});
		pcovState(current, true);
	}
	function pcovScan() { Array.prototype.forEach.call(document.querySelectorAll('[data-pcov-portal]'), pcovInit); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovScan); } else { pcovScan(); }
	document.addEventListener('pcov:mounted', pcovScan);
}());
