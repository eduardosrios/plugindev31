/* global wp: false */
/** Owner-scoped delivery controls; no automatic replay of uncertain mutations. */
(function () {
 'use strict';
 var translate = wp.i18n.__;
 var initialized = new window.WeakSet();
 function pcovInteger(value, zero) {return typeof value === 'number' && isFinite(value) && Math.floor(value) === value && value <= 9007199254740991 && value >= (zero ? 0 : 1);}
 function pcovEndpoint(root, kind) {
  var routes = {list:'/notifications/delivery',settings:'/notifications/queue',ticket:'/notifications/delivery/ticket',action:'/notifications/delivery/actions'};
  var raw = root.dataset[kind + 'Endpoint'];var url;var route = '/portalcove/v1' + routes[kind];
  if (!raw) {throw new Error(translate('The protected delivery connection is unavailable.', 'portalcove'));}
  url = new window.URL(raw, window.location.href);
  if (url.origin !== window.location.origin || url.username || url.password || url.hash || (url.searchParams.has('rest_route') ? url.searchParams.get('rest_route') !== route : url.pathname.slice(-route.length) !== route)) {throw new Error(translate('The protected delivery connection is unavailable.', 'portalcove'));}
  return url;
 }
 function pcovRequest(url, method, payload, nonce) {
  return window.fetch(url.href, {method:method,credentials:'same-origin',redirect:'error',headers:{'Accept':'application/json','Content-Type':'application/json','X-WP-Nonce':nonce},body:method === 'GET' ? undefined : JSON.stringify(payload)}).then(function (response) {
   return response.json().then(function (body) {if (!response.ok) {var error = new Error(translate('The delivery request could not be confirmed. Reload current records before taking another action.', 'portalcove'));error.pcovStatus = response.status;throw error;}return body;});
  });
 }
 function pcovText(tag, value) {var node = document.createElement(tag);node.textContent = String(value);return node;}
 function pcovRows(root, records) {
  var states = {queued:translate('Queued', 'portalcove'),sending:translate('Sending', 'portalcove'),retrying:translate('Retrying', 'portalcove'),accepted:translate('Accepted', 'portalcove'),failed:translate('Failed', 'portalcove'),uncertain:translate('Uncertain', 'portalcove'),cancelled:translate('Cancelled', 'portalcove')};
  var tbody = root.querySelector('[data-pcov-delivery-rows]');var fragment = document.createDocumentFragment();
  if (!records || !Array.isArray(records.items) || records.items.length > 100 || !pcovInteger(records.total, true) || !pcovInteger(records.page, false) || !pcovInteger(records.per_page, false) || records.per_page > 100) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}
  records.items.forEach(function (item) {
   var row;var cell;var label;var input;var details;var list;var header;
   if (!item || !pcovInteger(item.id, false) || !pcovInteger(item.revision, false) || !Object.prototype.hasOwnProperty.call(states,item.state) || !Array.isArray(item.recipients) || item.recipients.length > 50 || !item.recipients.every(function (value) {return typeof value === 'string' && value.length <= 320;}) || !pcovInteger(item.attempt_count, true) || item.attempt_count > 4 || !Array.isArray(item.attempts) || item.attempts.length !== item.attempt_count || ['can_retry','can_cancel','can_delete'].some(function (key) {return typeof item[key] !== 'boolean';}) || !(item.next_attempt_at === null || typeof item.next_attempt_at === 'string')) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}
   row = document.createElement('tr');row.dataset.deliveryId = String(item.id);row.dataset.revision = String(item.revision);cell = document.createElement('td');
   if (item.can_delete) {label = document.createElement('label');input = document.createElement('input');input.type = 'checkbox';input.name = 'delivery_selection';input.value = String(item.id);label.appendChild(input);header = pcovText('span',translate('Select delivery', 'portalcove') + ' ' + item.id);header.className = 'screen-reader-text';label.appendChild(header);cell.appendChild(label);}row.appendChild(cell);
   header = pcovText('th',item.id);header.scope = 'row';row.appendChild(header);row.appendChild(pcovText('td',item.recipients.join(', ')));row.appendChild(pcovText('td',states[item.state]));cell = document.createElement('td');details = document.createElement('details');details.appendChild(pcovText('summary',String(item.attempt_count) + ' ' + translate('of 4', 'portalcove')));list = document.createElement('ol');
   item.attempts.forEach(function (attempt) {if (!attempt || typeof attempt.finished_at !== 'string' || typeof attempt.message !== 'string' || !pcovInteger(attempt.number, false) || ['accepted','failed','uncertain'].indexOf(attempt.outcome) === -1) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}list.appendChild(pcovText('li',attempt.finished_at + ' — ' + attempt.message));});details.appendChild(list);cell.appendChild(details);row.appendChild(cell);row.appendChild(pcovText('td',item.next_attempt_at || '—'));cell = document.createElement('td');
   [{key:'retry',label:translate('Retry delivery', 'portalcove')},{key:'cancel',label:translate('Cancel notice', 'portalcove')},{key:'delete',label:translate('Delete record', 'portalcove')}].forEach(function (action) {var button;if (item['can_' + action.key]) {button = pcovText('button',action.label);button.type = 'button';button.className = 'button';button.dataset.pcovDeliveryAction = action.key;cell.appendChild(button);}});row.appendChild(cell);fragment.appendChild(row);
  });
  if (records.items.length === 0) {var empty = document.createElement('tr');var emptyCell = pcovText('td',translate('No matching delivery records.', 'portalcove'));emptyCell.colSpan = 7;empty.appendChild(emptyCell);fragment.appendChild(empty);}
  tbody.replaceChildren(fragment);root.dataset.page = String(records.page);root.dataset.perPage = String(records.per_page);
  /* translators: %d: Exact number of currently matching delivery records. */
  root.querySelector('[data-pcov-delivery-summary]').textContent = wp.i18n.sprintf(translate('%d matching delivery records', 'portalcove'),records.total);
 }
 function pcovMount(root) {
  var search;var settings;var status;var busy = false;var locked = false;var total = Number(root.dataset.total);var nonce = root.dataset.nonce;
  if (initialized.has(root)) {return;}initialized.add(root);search = root.querySelector('[data-pcov-delivery-search]');settings = root.querySelector('[data-pcov-delivery-settings]');status = root.querySelector('[data-pcov-delivery-status]');
  function pcovPagination() {root.querySelector('[data-pcov-delivery-page="previous"]').disabled = locked || Number(root.dataset.page) <= 1;root.querySelector('[data-pcov-delivery-page="next"]').disabled = locked || Number(root.dataset.page) * Number(root.dataset.perPage) >= total;}
  function pcovRefresh(page) {
   var url = pcovEndpoint(root,'list');url.searchParams.set('page',String(page));url.searchParams.set('per_page',String(Number(root.dataset.perPage)));url.searchParams.set('state',search.elements.namedItem('state').value);url.searchParams.set('recipient',search.elements.namedItem('recipient').value);
   return pcovRequest(url,'GET',null,nonce).then(function (body) {pcovRows(root,body.records);total = body.records.total;});
  }
  function pcovRun(job, mutation) {
   var previous;
   if (busy || locked) {return;}busy = true;root.setAttribute('aria-busy','true');previous = Array.prototype.map.call(root.querySelectorAll('input,select,button'),function (node) {var entry = {node:node,disabled:node.disabled};node.disabled = true;return entry;});status.textContent = translate('Working…', 'portalcove');
   window.Promise.resolve().then(job).catch(function (error) {if (mutation && !(error.pcovStatus === 400 || error.pcovStatus === 422)) {locked = true;}status.textContent = locked ? translate('This action could not be confirmed. Reload current records before taking another action; do not blindly repeat delivery.', 'portalcove') : translate('The request was refused or unavailable. Review the values and current delivery state.', 'portalcove');}).finally(function () {busy = false;root.removeAttribute('aria-busy');previous.forEach(function (entry) {if (entry.node.isConnected) {entry.node.disabled = locked || entry.disabled;}});if (locked) {Array.prototype.forEach.call(root.querySelectorAll('input,select,button'),function (node) {node.disabled = true;});}else {pcovPagination();}});
  }
  function pcovSelection(row) {var id = Number(row.dataset.deliveryId);var revision = Number(row.dataset.revision);if (!pcovInteger(id,false) || !pcovInteger(revision,false)) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}return {id:id,revision:revision};}
  function pcovAction(action,selection) {
   if (selection.length === 0 || selection.length > 100) {status.textContent = translate('Select at least one available delivery record.', 'portalcove');return;}
   if (['delete','clear'].indexOf(action) !== -1 && !window.confirm(translate('Delete these selected delivery records? This removes delivery history and sends no message.', 'portalcove'))) {return;}
   pcovRun(function () {
    return pcovRequest(pcovEndpoint(root,'ticket'),'POST',{action:action,selection:selection},nonce).then(function (body) {
     var ticket = body.ticket;
     if (!ticket || ticket.action !== action || typeof ticket.operation_id !== 'string' || !/^[A-Za-z0-9_-]{16,64}$/.test(ticket.operation_id) || typeof ticket.operation_nonce !== 'string' || ticket.operation_nonce.length === 0 || ticket.operation_nonce.length > 4096 || JSON.stringify(ticket.selection) !== JSON.stringify(selection)) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}
     return pcovRequest(pcovEndpoint(root,'action'),'POST',{action:action,selection:selection,operation_id:ticket.operation_id,operation_nonce:ticket.operation_nonce},nonce).then(function (response) {if (!response.result || response.result.operation_id !== ticket.operation_id) {throw new Error(translate('Reload the current delivery records.', 'portalcove'));}return pcovRefresh(Number(root.dataset.page));});
    }).then(function () {status.textContent = translate('The delivery action was recorded. Current statuses are shown above; inbox delivery must be checked separately.', 'portalcove');status.focus();});
   },true);
  }
  try {['list','settings','ticket','action'].forEach(function (kind) {pcovEndpoint(root,kind);});if (!nonce || !search || !settings || !status) {throw new Error('unavailable');}}catch (unavailable) {Array.prototype.forEach.call(root.querySelectorAll('input,select,button'),function (node) {node.disabled = true;});return;}
  settings.addEventListener('submit',function (event) {var enabled = settings.elements.namedItem('queue_enabled').checked;var revision = Number(settings.dataset.revision);event.preventDefault();pcovRun(function () {if (!pcovInteger(revision,true)) {throw new Error('revision');}return pcovRequest(pcovEndpoint(root,'settings'),'POST',{enabled:enabled,expected_revision:revision},nonce).then(function (body) {if (!body.settings || !pcovInteger(body.settings.revision,false) || body.settings.enabled !== enabled) {throw new Error('acknowledgement');}settings.dataset.revision = String(body.settings.revision);status.textContent = translate('Queue settings saved.', 'portalcove');});},true);});
  search.addEventListener('submit',function (event) {event.preventDefault();pcovRun(function () {return pcovRefresh(1).then(function () {status.textContent = translate('Current matching delivery records loaded.', 'portalcove');});},false);});
  root.addEventListener('click',function (event) {
   var action = event.target.closest('[data-pcov-delivery-action]');var page = event.target.closest('[data-pcov-delivery-page]');var clear = event.target.closest('[data-pcov-delivery-clear]');var selection;
   if (action && root.contains(action)) {event.preventDefault();try {pcovAction(action.dataset.pcovDeliveryAction,[pcovSelection(action.closest('tr'))]);}catch (invalid) {status.textContent = translate('Reload the current delivery records.', 'portalcove');}}
   if (page && root.contains(page)) {event.preventDefault();pcovRun(function () {var next = Number(root.dataset.page) + (page.dataset.pcovDeliveryPage === 'next' ? 1 : -1);return pcovRefresh(Math.max(1,next));},false);}
   if (clear && root.contains(clear)) {event.preventDefault();try {selection = Array.prototype.map.call(root.querySelectorAll('[name="delivery_selection"]:checked'),function (input) {return pcovSelection(input.closest('tr'));});pcovAction('clear',selection);}catch (invalidSelection) {status.textContent = translate('Reload the current delivery records.', 'portalcove');}}
  });
 }
 function pcovInitialize() {Array.prototype.forEach.call(document.querySelectorAll('[data-pcov-delivery]'),pcovMount);}
 if (document.readyState === 'loading') {document.addEventListener('DOMContentLoaded',pcovInitialize);}else {pcovInitialize();}document.addEventListener('pcov:mounted',pcovInitialize);
}());
