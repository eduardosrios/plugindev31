/* jshint esversion: 11 */
/* global wp */
(function () {
 'use strict';
 var mounted = new WeakSet();
 var translate = wp.i18n.__;
 function safeURL(value) {
  try { var url = new URL(value, window.location.href); return url.origin === window.location.origin && !url.username && !url.password ? url.href : ''; } catch (error) { return ''; }
 }
 function operationID() {
  if (!window.crypto || !window.crypto.getRandomValues) { throw new Error(translate('Secure request identity is unavailable.', 'portalcove')); }
  var bytes = new Uint8Array(16); window.crypto.getRandomValues(bytes); bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
  var hex = Array.from(bytes, function (value) { return value.toString(16).padStart(2, '0'); }).join('');
  return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
 }
 async function request(root, key, body) {
  var endpoint = safeURL(root.dataset[key] || '');
  if (!root.dataset.pcovNonce || !root.dataset[key] || !endpoint) { var unavailable = new Error(translate('Account controls are not configured. Reload this page.', 'portalcove')); unavailable.uncertain = false; throw unavailable; }
  var response, payload;
  try { response = await window.fetch(endpoint, {method: 'POST', credentials: 'same-origin', headers: {'Content-Type': 'application/json', 'X-WP-Nonce': root.dataset.pcovNonce}, body: JSON.stringify(body)}); payload = await response.json(); }
  catch (cause) { var unknown = new Error(translate('The result is unknown. Retry the same decision or reload the current status.', 'portalcove')); unknown.uncertain = true; throw unknown; }
  if (!response.ok || !payload || typeof payload !== 'object') { var failure = new Error(payload && typeof payload.message === 'string' ? payload.message : translate('This account action could not be completed.', 'portalcove')); failure.uncertain = response.status >= 500 || response.status === 409 || response.ok; throw failure; }
  return payload.success === true ? payload.data : payload;
 }
 function mount(root) {
  if (mounted.has(root)) { return; } mounted.add(root);
  var message = root.querySelector('[data-pcov-request-message]');
  var dialog = root.querySelector('[data-pcov-request-dialog]');
  var selection = [], decision = '', busy = false, opener = null, pending = new Map();
  async function refresh(page) {
   var filter = root.querySelector('[name="state"]');
   var result = await request(root, 'pcovListUrl', {query: {state: filter.value, page: page, per_page: 20}});
   if (!result || typeof result.html !== 'string') { throw new Error(translate('Reload the page to see the current request list.', 'portalcove')); }
   var template = document.createElement('template'); template.innerHTML = result.html;
   var replacement = template.content.querySelector('[data-pcov-account-requests]');
   if (!replacement) { throw new Error(translate('The current request list could not be loaded.', 'portalcove')); }
   root.replaceWith(replacement); mount(replacement); return replacement;
  }
  root.addEventListener('submit', async function (event) {
   if (!event.target.matches('[data-pcov-request-filter]')) { return; } event.preventDefault(); if (busy) { return; }
   if (pending.size) { message.textContent = translate('Resolve the previous decision before changing the list.', 'portalcove'); return; }
   busy = true; try { await refresh(1); } catch (error) { message.textContent = error.message; } finally { busy = false; }
  });
  root.addEventListener('click', async function (event) {
   var button = event.target.closest('button'); if (!button || !root.contains(button) || busy) { return; }
   if (button.hasAttribute('data-pcov-request-page')) {
    if (pending.size) { message.textContent = translate('Resolve the previous decision before changing the list.', 'portalcove'); return; }
    busy = true; try { await refresh(Number(button.dataset.pcovRequestPage)); } catch (error) { message.textContent = error.message; } finally { busy = false; } return;
   }
   if (button.hasAttribute('data-pcov-request-cancel')) { dialog.close(); if (opener) { opener.focus(); } return; }
   if (button.hasAttribute('data-pcov-request-decision')) {
    decision = button.dataset.pcovRequestDecision; if (decision !== 'approve' && decision !== 'deny') { return; }
    selection = Array.from(root.querySelectorAll('[data-pcov-request-select]:checked')).map(function (item) { return {id: Number(item.value), revision: Number(item.dataset.pcovRevision)}; });
    if (!selection.length) { message.textContent = translate('Select at least one pending request.', 'portalcove'); return; }
    if (selection.some(function (item) { var prior = pending.get(item.id); return prior && (prior.decision !== decision || prior.revision !== item.revision); })) { message.textContent = translate('Retry the unchanged previous decision or reload its current status.', 'portalcove'); return; }
    root.querySelector('[data-pcov-request-confirm-text]').textContent = decision === 'approve' ? translate('Approve the selected pending requests?', 'portalcove') : translate('Deny the selected pending requests?', 'portalcove');
    opener = button; dialog.showModal(); return;
   }
   if (!button.hasAttribute('data-pcov-request-confirm')) { return; }
   busy = true; button.disabled = true; var completed = 0, failed = false;
   try {
    for (var item of selection) {
     var command = pending.get(item.id);
     if (!command) { command = {request_id: item.id, revision: item.revision, decision: decision, operation_id: operationID()}; pending.set(item.id, command); }
     try {
      var result = await request(root, 'pcovReviewUrl', command);
      if (!result || !result.resource || result.resource.kind !== 'definition' || result.resource.id !== item.id || (result.state !== 'approved' && result.state !== 'rejected')) { var malformed = new Error(translate('The decision result is unknown. Reload its current status.', 'portalcove')); malformed.uncertain = true; throw malformed; }
      pending.delete(item.id); completed += 1;
     } catch (error) { if (!error.uncertain) { pending.delete(item.id); } message.textContent = error.message; failed = true; break; }
    }
    dialog.close();
    if (!failed) { var replacement = await refresh(1); replacement.querySelector('[data-pcov-request-message]').textContent = translate('The selected decisions were saved.', 'portalcove'); }
    else if (completed) { message.textContent += ' ' + translate('Earlier decisions were saved. Reload to inspect their current status.', 'portalcove'); }
   } catch (error) { message.textContent = error.message; } finally { busy = false; button.disabled = false; if (opener && root.isConnected) { opener.focus(); } }
  });
  dialog.addEventListener('cancel', function (event) { if (busy) { event.preventDefault(); } });
 }
 function discover(container) {
  if (container.matches && container.matches('[data-pcov-account-requests]')) { mount(container); }
  container.querySelectorAll('[data-pcov-account-requests]').forEach(mount);
 }
 document.addEventListener('pcov:mounted', function (event) { discover(event.target); });
 document.addEventListener('pcov:form-complete', function (event) {
  var root = event.target.closest('[data-pcov-registration]'); if (!root || !event.detail || Number(root.dataset.pcovFormId) !== event.detail.formId) { return; }
  root.querySelector('[data-pcov-registration-message]').textContent = event.detail.state === 'pending' ? translate('Your request was received. Complete any email verification and wait for approval before signing in.', 'portalcove') : translate('Your account request was saved. Complete any required verification before signing in.', 'portalcove');
 });
 if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { discover(document); }); } else { discover(document); }
}());
