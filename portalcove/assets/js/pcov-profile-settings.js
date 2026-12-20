(function () {
 'use strict';
 function pcovMount(container) {
  container.querySelectorAll('[data-pcov-profile-settings]').forEach(function (form) {
   if (form.dataset.pcovMounted) { return; }
   form.dataset.pcovMounted = '1';
   form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (form.dataset.busy) { return; }
    var status = form.querySelector('[data-pcov-profile-settings-status]');
    var button = form.querySelector('button[type="submit"]');
    var fallback = form.querySelector('[data-pcov-profile-fallback]');
    var mappings = Object.create(null);
    form.querySelectorAll('[data-pcov-profile-role]').forEach(function (select) {
     if (select.value !== '') { mappings[select.dataset.pcovProfileRole] = Number(select.value); }
    });
    form.dataset.busy = '1';
    button.disabled = true;
    status.textContent = '';
    var url;
    try {
     url = new URL(form.dataset.endpoint, window.location.href);
     var path = '/portalcove/v1/settings/profile-forms';
     if (url.origin !== window.location.origin || !(url.pathname.endsWith(path) || url.searchParams.get('rest_route') === path)) { throw new Error('route'); }
    } catch (error) {
     status.textContent = status.dataset.failed;
     status.focus();
     delete form.dataset.busy;
     button.disabled = false;
     return;
    }
    fetch(url.href, {method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/json', 'X-WP-Nonce':form.dataset.restNonce}, body:JSON.stringify({revision:Number(form.dataset.revision),nonce:form.dataset.actionNonce,values:{profile_form_id:fallback.value === '' ? null : Number(fallback.value),profile_role_forms:mappings}})}).then(function (response) {
     return response.json().then(function (data) {
      if (!response.ok || !Number.isSafeInteger(data.revision)) { throw new Error('save'); }
      var settingsRevision = document.querySelector('[data-pcov-settings-form] input[name="pcov_revision"]');
      if (settingsRevision && settingsRevision.value === form.dataset.revision) { settingsRevision.value = String(data.revision); }
      form.dataset.revision = String(data.revision);
      status.textContent = status.dataset.saved;
     });
    }).catch(function () {
     status.textContent = status.dataset.failed;
     status.focus();
    }).then(function () {
     delete form.dataset.busy;
     button.disabled = false;
    });
   });
  });
 }
 document.addEventListener('DOMContentLoaded', function () { pcovMount(document); });
 document.addEventListener('pcov:mounted', function (event) { if (event.detail && event.detail.querySelectorAll) { pcovMount(event.detail); } });
}());
