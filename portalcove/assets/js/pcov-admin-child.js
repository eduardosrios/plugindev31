/* global wp: false */
/**
 * Child-owned native presentation and finite same-origin frame continuity.
 */
(function () {
    'use strict';
    var config = window.pcovNativeChild;
    var flow = '';
    var resizeObserver = null;
    var pendingGeometry = false;
    var translate = wp.i18n.__;
    if (!config || typeof config !== 'object' || typeof config.origin !== 'string' || config.origin !== window.location.origin || !Array.isArray(config.pages) || typeof config.adminPath !== 'string') {
        return;
    }
    function pcovSend(type, payload) {
        if (config.framed === true && window.parent !== window && typeof config.channel === 'string' && /^[a-zA-Z0-9]{32}$/.test(config.channel)) {
            window.parent.postMessage({namespace: 'portalcove.native', version: 1, channel: config.channel, type: type, payload: payload}, config.origin);
        }
    }
    function pcovDestination(value) {
        var url;
        var page;
        try {
            url = new window.URL(value, window.location.href);
        } catch (error) {
            return null;
        }
        if (url.origin !== config.origin || url.pathname.indexOf(config.adminPath) !== 0 || url.username || url.password) {
            return null;
        }
        page = url.pathname.slice(config.adminPath.length);
        if (page.indexOf('/') !== -1 || config.pages.indexOf(page) === -1 || url.searchParams.has('page') || (page === 'admin.php' && url.searchParams.get('import') !== 'wordpress')) {
            return null;
        }
        if (config.framed === true) {
            url.searchParams.set('pcov_frame', '1');
            url.searchParams.set('pcov_channel', config.channel);
        }
        if (flow && page === 'admin.php' && url.searchParams.get('import') === 'wordpress') {
            url.searchParams.set('pcov_import_flow', flow);
        }
        return url;
    }
    function pcovHidden(form, name, value) {
        var input = form.querySelector('input[name="' + name + '"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            form.appendChild(input);
        }
        input.value = value;
    }
    function pcovForms() {
        Array.prototype.forEach.call(document.forms, function (form) {
            var destination = pcovDestination(form.getAttribute('action') || window.location.href);
            if (!destination) {
                return;
            }
            form.setAttribute('action', destination.href);
            if (config.framed === true) {
                pcovHidden(form, 'pcov_frame', '1');
                pcovHidden(form, 'pcov_channel', config.channel);
            }
            if (flow && destination.searchParams.get('import') === 'wordpress') {
                pcovHidden(form, 'pcov_import_flow', flow);
            }
            if (config.family === 'N08' && destination.pathname.slice(config.adminPath.length) === 'options.php') {
                Array.prototype.forEach.call(form.elements, function (input) {
                    var keep = ['blogname', 'blogdescription', 'option_page', 'action', '_wpnonce', '_wp_http_referer', 'submit', 'pcov_frame', 'pcov_channel'].indexOf(input.name) !== -1;
                    var row;
                    if (!keep) {
                        input.disabled = true;
                        row = input.closest('tr');
                        if (row) {
                            row.hidden = true;
                        }
                    }
                });
            }
        });
    }
    function pcovGeometry() {
        pendingGeometry = false;
        pcovSend('geometry', {height: Math.min(20000, Math.max(320, document.documentElement.scrollHeight, document.body.scrollHeight))});
    }
    function pcovQueueGeometry() {
        if (!pendingGeometry) {
            pendingGeometry = true;
            window.requestAnimationFrame(pcovGeometry);
        }
    }
    function pcovStart() {
        var flowNode = document.getElementById('pcov-native-import-flow');
        var flowData;
        if (flowNode) {
            try {
                flowData = JSON.parse(flowNode.textContent);
            } catch (error) {
                pcovSend('failure', {code: 'navigation-denied'});
                return;
            }
            if (!flowData || typeof flowData.flow !== 'string' || !/^[a-zA-Z0-9]{40}$/.test(flowData.flow)) {
                pcovSend('failure', {code: 'navigation-denied'});
                return;
            }
            flow = flowData.flow;
        } else if (typeof config.flow === 'string' && /^[a-zA-Z0-9]{40}$/.test(config.flow)) {
            flow = config.flow;
        }
        if (config.cleanup === true) {
            document.body.classList.add('pcov-native-cleanup');
            document.documentElement.classList.add('pcov-native-cleanup');
        }
        pcovForms();
        document.addEventListener('click', function (event) {
            var link = event.target.closest ? event.target.closest('a[href]') : null;
            var destination;
            var original;
            if (!link || event.defaultPrevented || event.button !== 0) {
                return;
            }
            original = new window.URL(link.href, window.location.href);
            if (original.hash && original.pathname === window.location.pathname && !original.search) {
                return;
            }
            destination = pcovDestination(link.href);
            if (destination) {
                link.href = destination.href;
                if (link.target === '_top' || link.target === '_parent') {
                    link.target = '_self';
                }
                pcovSend('navigation', {href: destination.href, title: document.title.slice(0, 250)});
            } else if (original.origin === config.origin && original.pathname.indexOf(config.adminPath) === 0) {
                event.preventDefault();
                pcovSend('failure', {code: 'navigation-denied'});
                link.setAttribute('aria-label', translate('This administration destination is unavailable.', 'portalcove'));
            } else {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            }
        });
        document.addEventListener('submit', function (event) {
            var destination = pcovDestination(event.target.getAttribute('action') || window.location.href);
            if (!destination) {
                event.preventDefault();
                pcovSend('failure', {code: 'navigation-denied'});
                return;
            }
            pcovForms();
        });
        if (typeof window.ResizeObserver === 'function') {
            resizeObserver = new window.ResizeObserver(pcovQueueGeometry);
            resizeObserver.observe(document.body);
        }
        window.addEventListener('resize', pcovQueueGeometry);
        window.addEventListener('pagehide', function () {
            if (resizeObserver) {
                resizeObserver.disconnect();
            }
            window.removeEventListener('resize', pcovQueueGeometry);
        });
        window.addEventListener('message', function (event) {
            var message = event.data;
            if (event.origin === config.origin && event.source === window.parent && message && typeof message === 'object' && Object.keys(message).length === 5 && message.namespace === 'portalcove.native' && message.version === 1 && message.channel === config.channel && message.type === 'request-ready' && message.payload && typeof message.payload === 'object' && !Array.isArray(message.payload) && Object.keys(message.payload).length === 0) {
                pcovSend('ready', {title: document.title.slice(0, 250), href: window.location.href});
                pcovQueueGeometry();
            }
        });
        pcovSend('ready', {title: document.title.slice(0, 250), href: window.location.href});
        pcovQueueGeometry();
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pcovStart);
    } else {
        pcovStart();
    }
}());
