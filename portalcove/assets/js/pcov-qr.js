/* global Uint8Array, Blob, MutationObserver, WeakSet, Set */
(function () {
    'use strict';
    var initialized = new WeakSet(), urls = new Set();
    function pcov_revoke(url) {
        if (urls.has(url)) { URL.revokeObjectURL(url); urls.delete(url); }
    }
    function pcov_initialize(node) {
        if (initialized.has(node)) { return; }
        initialized.add(node);
        var status = node.querySelector('[data-pcov-qr-status]'), encoded = node.getAttribute('data-pcov-qr-png') || '', size = Number(node.getAttribute('data-pcov-qr-size')), url = '', image, bytes, i;
        function pcov_failure() {
            if (url) { pcov_revoke(url); }
            if (image && image.parentNode) { image.remove(); }
            if (status) { status.textContent = node.getAttribute('data-pcov-qr-failed') || ''; }
        }
        if (!status || !Number.isInteger(size) || size < 64 || size > 1024 || encoded.length < 16 || encoded.length > 524288 || encoded.length % 2 !== 0 || !/^[0-9a-f]+$/i.test(encoded)) { pcov_failure(); return; }
        try {
            if (encoded.slice(0, 16).toLowerCase() !== '89504e470d0a1a0a') { pcov_failure(); return; }
            bytes = new Uint8Array(encoded.length / 2);
            for (i = 0; i < bytes.length; i += 1) { bytes[i] = parseInt(encoded.slice(i * 2, i * 2 + 2), 16); }
            url = URL.createObjectURL(new Blob([bytes], {type: 'image/png'})); urls.add(url);
            image = document.createElement('img'); image.width = size; image.height = size;
            image.alt = node.getAttribute('data-pcov-qr-alt') || 'QR code';
            image.style.maxWidth = '100%'; image.style.height = 'auto';
            image.addEventListener('load', function () { pcov_revoke(url); status.textContent = ''; });
            image.addEventListener('error', pcov_failure); image.src = url; node.appendChild(image);
            node.removeAttribute('data-pcov-qr-png');
            if (node.getAttribute('data-pcov-qr-editable') === 'true') {
                var field = node.closest('[data-pcov-field]');
                if (field) {
                    field.addEventListener('input', function (event) {
                        if (!(event.target instanceof Element) || event.target.closest('[data-pcov-field]') !== field || !event.target.matches('[data-pcov-part]')) { return; }
                        pcov_revoke(url); image.remove(); status.textContent = node.getAttribute('data-pcov-qr-changed') || '';
                        var display = node.nextElementSibling;
                        if (display && display.classList.contains('pcov-qr-payload')) { display.hidden = true; }
                    });
                }
            }
        } catch (error) { pcov_failure(); }
    }
    function pcov_scan(root) {
        if (root instanceof Element && root.matches('[data-pcov-qr="true"]')) { pcov_initialize(root); }
        if (root.querySelectorAll) { root.querySelectorAll('[data-pcov-qr="true"]').forEach(pcov_initialize); }
    }
    function pcov_start() {
        pcov_scan(document);
        new MutationObserver(function (records) {
            records.forEach(function (record) { record.addedNodes.forEach(function (node) { if (node.nodeType === 1) { pcov_scan(node); } }); });
        }).observe(document.body, {childList: true, subtree: true});
    }
    window.addEventListener('pagehide', function () { urls.forEach(pcov_revoke); });
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', pcov_start); } else { pcov_start(); }
}());
