/* PortalCove mobile navigation. Native scrolling remains the fallback. */
(function () {
	'use strict';
	function pcovInit(root) {
		if (root.getAttribute('data-pcov-shell-ready') === '1') { return; }
		var toggle = root.querySelector('[data-pcov-menu]');
		var drawer = root.querySelector('[data-pcov-drawer]');
		var backdrop = root.querySelector('.pcov-portal-backdrop');
		var main = root.querySelector('.pcov-portal-main');
		var header = root.querySelector('.pcov-portal-header');
		var closes = root.querySelectorAll('[data-pcov-close]');
		var media = window.matchMedia('(max-width: 782px)');
		var opened = false;
		var previous = null;
		var saved = null;
		if (!toggle || !drawer || !backdrop || !main || !header) { return; }
		root.setAttribute('data-pcov-shell-ready', '1');
		root.classList.add('pcov-portal-ready');
		function pcovFocusable() {
			return Array.prototype.filter.call(drawer.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]'), function (item) { return !item.hidden && item.getClientRects().length > 0; });
		}
		function pcovClose(restore) {
			if (!opened) { return; }
			opened = false;
			root.classList.remove('pcov-drawer-open');
			toggle.setAttribute('aria-expanded', 'false');
			drawer.removeAttribute('role');
			drawer.removeAttribute('aria-modal');
			backdrop.hidden = true;
			header.inert = saved.headerInert;
			main.inert = saved.mainInert;
			document.body.style.overflow = saved.overflow;
			window.scrollTo(saved.x, saved.y);
			if (restore && previous && previous.isConnected) { previous.focus(); }
			document.removeEventListener('keydown', pcovKeys);
		}
		function pcovOpen() {
			if (opened || !media.matches) { return; }
			document.dispatchEvent(new CustomEvent('pcov:drawer-open', { detail: root }));
			previous = document.activeElement;
			saved = { overflow: document.body.style.overflow, x: window.scrollX, y: window.scrollY, headerInert: header.inert, mainInert: main.inert };
			opened = true;
			root.classList.add('pcov-drawer-open');
			toggle.setAttribute('aria-expanded', 'true');
			drawer.setAttribute('role', 'dialog');
			drawer.setAttribute('aria-modal', 'true');
			backdrop.hidden = false;
			header.inert = true;
			main.inert = true;
			document.body.style.overflow = 'hidden';
			var focusable = pcovFocusable();
			if (focusable.length) { focusable[0].focus(); }
			document.addEventListener('keydown', pcovKeys);
		}
		function pcovKeys(event) {
			if (!opened) { return; }
			if (event.key === 'Escape') { event.preventDefault(); pcovClose(true); return; }
			if (event.key !== 'Tab') { return; }
			var items = pcovFocusable();
			if (!items.length) { event.preventDefault(); return; }
			var first = items[0];
			var last = items[items.length - 1];
			if (event.shiftKey && (document.activeElement === first || !drawer.contains(document.activeElement))) { event.preventDefault(); last.focus(); }
			else if (!event.shiftKey && (document.activeElement === last || !drawer.contains(document.activeElement))) { event.preventDefault(); first.focus(); }
		}
		function pcovResize() {
			toggle.hidden = !media.matches;
			Array.prototype.forEach.call(closes, function (button) { if (button !== backdrop) { button.hidden = !media.matches; } });
			if (!media.matches) { pcovClose(false); }
		}
		toggle.addEventListener('click', function () { if (opened) { pcovClose(true); } else { pcovOpen(); } });
		Array.prototype.forEach.call(closes, function (button) { button.addEventListener('click', function () { pcovClose(true); }); });
		drawer.addEventListener('click', function (event) { if (event.target.closest('a[href]')) { pcovClose(false); } });
		document.addEventListener('pcov:drawer-open', function (event) { if (event.detail !== root) { pcovClose(false); } });
		root.addEventListener('pcov:navigated', function () { pcovClose(false); });
		window.addEventListener('pagehide', function () { pcovClose(false); });
		media.addEventListener('change', pcovResize);
		pcovResize();
	}
	function pcovScan() { Array.prototype.forEach.call(document.querySelectorAll('[data-pcov-portal]'), pcovInit); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcovScan); } else { pcovScan(); }
	document.addEventListener('pcov:mounted', pcovScan);
}());
