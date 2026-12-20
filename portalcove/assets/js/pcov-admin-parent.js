/* global wp: false */
/**
 * PortalCove native frame parent. The child owns its DOM and native protocols.
 */
(function () {
    'use strict';
    var namespace = 'portalcove.native';
    var translate = wp.i18n.__;
    function pcovInitialize(root) {
        var frame = root.querySelector('iframe[data-pcov-native-child]');
        var status = root.querySelector('[data-pcov-native-status]');
        var openLink = root.querySelector('[data-pcov-native-open]');
        var origin = root.getAttribute('data-pcov-origin');
        var channel = root.getAttribute('data-pcov-channel');
        var adminPath = root.getAttribute('data-pcov-admin-path');
        var timer = null;
        var initialized = false;
        var timeout = Number(root.getAttribute('data-pcov-timeout'));
        if (!frame || !status || !openLink || !origin || !channel || !adminPath || root.getAttribute('data-pcov-bound') === '1') {
            return;
        }
        if (!/^[a-zA-Z0-9]{32}$/.test(channel) || !isFinite(timeout) || timeout < 5000 || timeout > 60000) {
            status.textContent = translate('The administration frame is not configured correctly.', 'portalcove');
            return;
        }
        root.setAttribute('data-pcov-bound', '1');
        function pcovNativeUrl(value) {
            var url;
            if (typeof value !== 'string' || value.length > 8192) {
                return null;
            }
            try {
                url = new window.URL(value);
            } catch (error) {
                return null;
            }
            return url.origin === origin && url.pathname.indexOf(adminPath) === 0 && !url.username && !url.password ? url.href : null;
        }
        function pcovPending() {
            if (timer !== null) {
                window.clearTimeout(timer);
            }
            initialized = false;
            root.setAttribute('data-pcov-state', 'loading');
            frame.setAttribute('aria-busy', 'true');
            status.textContent = translate('Loading WordPress administration…', 'portalcove');
            timer = window.setTimeout(function () {
                if (!initialized) {
                    root.setAttribute('data-pcov-state', 'unavailable');
                    frame.setAttribute('aria-busy', 'false');
                    status.textContent = translate('The administration screen has not confirmed readiness. Review the visible screen or open administration separately. A save, upload or installation may still have completed; do not submit it again automatically.', 'portalcove');
                }
            }, timeout);
        }
        function pcovMessage(event) {
            var message = event.data;
            var payload;
            var href;
            if (event.origin !== origin || event.source !== frame.contentWindow || !message || typeof message !== 'object' || Array.isArray(message) || Object.keys(message).length !== 5 || message.namespace !== namespace || message.version !== 1 || message.channel !== channel || typeof message.type !== 'string' || !message.payload || typeof message.payload !== 'object' || Array.isArray(message.payload)) {
                return;
            }
            payload = message.payload;
            if (message.type === 'ready' || message.type === 'navigation') {
                href = pcovNativeUrl(payload.href);
                if (!href || typeof payload.title !== 'string' || payload.title.length > 250 || Object.keys(payload).length !== 2) {
                    return;
                }
                openLink.href = href;
                if (message.type === 'ready') {
                    initialized = true;
                    window.clearTimeout(timer);
                    timer = null;
                    root.setAttribute('data-pcov-state', 'ready');
                    frame.setAttribute('aria-busy', 'false');
                    status.textContent = translate('WordPress administration is ready.', 'portalcove');
                }
            } else if (message.type === 'geometry') {
                if (Object.keys(payload).length !== 1 || typeof payload.height !== 'number' || !isFinite(payload.height) || payload.height < 320 || payload.height > 20000) {
                    return;
                }
                frame.style.height = Math.ceil(payload.height) + 'px';
            } else if (message.type === 'failure') {
                if (Object.keys(payload).length !== 1 || payload.code !== 'navigation-denied') {
                    return;
                }
                status.textContent = translate('That destination is outside the selected administration workflows.', 'portalcove');
            }
        }
        window.addEventListener('message', pcovMessage);
        function pcovLoaded() {
            pcovPending();
            frame.contentWindow.postMessage({namespace: namespace, version: 1, channel: channel, type: 'request-ready', payload: {}}, origin);
        }
        function pcovDispose() {
            window.removeEventListener('message', pcovMessage);
            window.removeEventListener('pagehide', pcovDispose);
            document.removeEventListener('pcov:navigated', pcovUnmount);
            frame.removeEventListener('load', pcovLoaded);
            window.clearTimeout(timer);
        }
        function pcovUnmount() {
            if (!root.isConnected) {
                pcovDispose();
            }
        }
        frame.addEventListener('load', pcovLoaded);
        window.addEventListener('pagehide', pcovDispose);
        document.addEventListener('pcov:navigated', pcovUnmount);
        pcovPending();
    }
    function pcovStart() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-pcov-native-frame]'), pcovInitialize);
    }
    document.addEventListener('pcov:mounted', pcovStart);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pcovStart);
    } else {
        pcovStart();
    }
}());
