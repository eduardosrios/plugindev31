/* global wp: false */
/** Independent native account forms; no persistent credential storage. */
(function () {
    'use strict';
    var translate = wp.i18n.__;
    var active = new window.WeakSet();
    var paths = {login:'login',logout:'logout',recovery:'request-reset',reset:'reset-password',change:'change-password'};
    function pcovField(form,name) { var field=form.elements.namedItem(name); return field?field.value:''; }
    function pcovLocal(raw) { var url; try {url=new window.URL(raw,window.location.href);} catch(error) {return null;}return url.origin===window.location.origin&&!url.username&&!url.password&&/^https?:$/.test(url.protocol)?url:null; }
    function pcovDestination(form) { var url=pcovLocal(form.getAttribute('action'));var route='/portalcove/v1/auth/'+paths[form.dataset.mode];if(!url||!Object.prototype.hasOwnProperty.call(paths,form.dataset.mode)||!(url.pathname.slice(-route.length)===route||url.searchParams.get('rest_route')===route)){throw new Error(translate('This account form is not configured. Reload the page.', 'portalcove'));}return url.href; }
    function pcovPayload(form) {
        var mode=form.dataset.mode;var input={};
        if(mode==='login'){input={login:pcovField(form,'login'),password:pcovField(form,'password'),remember:form.elements.namedItem('remember').checked};if(pcovField(form,'redirect_to')){input.redirect_to=pcovField(form,'redirect_to');}}
        if(mode==='recovery'){input={login:pcovField(form,'login')};}
        if(mode==='reset'||mode==='change'){
            input={new_password:pcovField(form,'new_password'),confirm_password:pcovField(form,'confirm_password')};
            if(input.new_password!==input.confirm_password){throw new Error(translate('Enter matching new passwords.', 'portalcove'));}
            if(mode==='reset'){input.login=pcovField(form,'login');input.key=pcovField(form,'key');}else{input.current_password=pcovField(form,'current_password');}
        }
        var ticket=pcovField(form,'pcov_ticket');if(!ticket){throw new Error(translate('Reload the page to restore this account form.', 'portalcove'));}
        return {ticket:ticket,input:input};
    }
    function pcovProtection(form,payload) {
        var provider=form.dataset.challengeProvider||'';var recaptcha=pcovField(form,'g-recaptcha-response');var turnstile=pcovField(form,'cf-turnstile-response');var token=provider==='recaptcha'?recaptcha:turnstile;
        if(provider){if(['recaptcha','turnstile'].indexOf(provider)===-1||!token||token.length>8192||/[\r\n\x00]/.test(token)||(recaptcha&&turnstile)){throw new Error(translate('Complete the selected verification challenge and try again.', 'portalcove'));}payload.challenge={provider:provider,token:token};}else if(recaptcha||turnstile){throw new Error(translate('Reload the page to restore its verification settings.', 'portalcove'));}
        return payload;
    }
    function pcovClear(form) { Array.prototype.forEach.call(form.querySelectorAll('input[type="password"],[name="g-recaptcha-response"],[name="cf-turnstile-response"]'),function(field){field.value='';});form.dispatchEvent(new window.CustomEvent('pcov:challenge-reset',{bubbles:true,detail:{mode:form.dataset.mode}})); }
    function pcovStrength(form) {
        var output=form.querySelector('[data-pcov-password-strength]');if(!output){return;}var value=pcovField(form,'new_password');if(!value){output.textContent='';return;}
        if(!wp.passwordStrength||typeof wp.passwordStrength.meter!=='function'){output.textContent=translate('Follow the password requirements shown above.', 'portalcove');return;}
        var score=wp.passwordStrength.meter(value,[],pcovField(form,'confirm_password'));var labels=[translate('Password strength: very weak', 'portalcove'),translate('Password strength: weak', 'portalcove'),translate('Password strength: weak', 'portalcove'),translate('Password strength: good', 'portalcove'),translate('Password strength: strong', 'portalcove'),translate('The new passwords do not match.', 'portalcove')];output.textContent=labels[score]||translate('Follow the password requirements shown above.', 'portalcove');
    }
    function pcovStatus(form,message) { var status=form.querySelector('[data-pcov-auth-status]');status.textContent=message;status.focus();status.scrollIntoView({block:'nearest'}); }
    function pcovSubmit(event) {
        event.preventDefault();var form=event.currentTarget;if(active.has(form)||form.dataset.uncertain==='true'||form.dataset.complete==='true'){return;}var url;var payload;var response;var timer;var controller;var uncertain=false;var sent=false;var buttons=Array.prototype.slice.call(form.querySelectorAll('[type="submit"]'));
        try{url=pcovDestination(form);payload=pcovPayload(form);}catch(error){pcovStatus(form,error.message);return;}
        active.add(form);buttons.forEach(function(button){button.disabled=true;});pcovStatus(form,translate('Working…', 'portalcove'));controller=new window.AbortController();
        var headers={'Content-Type':'application/json'};if(form.dataset.nonce){headers['X-WP-Nonce']=form.dataset.nonce;}
        window.Promise.resolve().then(function(){
            if(form.dataset.challengeProvider){if(!window.pcovChallenge||typeof window.pcovChallenge.prepare!=='function'){throw new Error(translate('The verification challenge is unavailable. Reload this page.', 'portalcove'));}return window.pcovChallenge.prepare(form);}
            return null;
        }).then(function(){payload=pcovProtection(form,payload);sent=true;timer=window.setTimeout(function(){controller.abort();},20000);return window.fetch(url,{method:'POST',credentials:'same-origin',cache:'no-store',headers:headers,body:JSON.stringify(payload),signal:controller.signal});}).then(function(reply){response=reply;return reply.json();}).then(function(result){
            if(!response.ok){uncertain=response.status>=500||response.status===409;throw new Error(result&&typeof result.message==='string'?result.message:translate('This account action could not be completed.', 'portalcove'));}
            if(!result||typeof result.state!=='string'||!result.data||typeof result.data.message!=='string'){uncertain=true;throw new Error(translate('The account result needs review. Reload before trying again.', 'portalcove'));}
            var expected={login:['signed_in'],logout:['signed_out'],recovery:['recovery_requested'],reset:['password_reset'],change:['password_changed','password_unchanged']};
            if(expected[form.dataset.mode].indexOf(result.state)===-1){uncertain=true;throw new Error(translate('The account result needs review. Reload before trying again.', 'portalcove'));}
            var redirect=result.data.redirect_url;var destination=null;if(redirect!==null){if(typeof redirect!=='string'||!(destination=pcovLocal(redirect))){uncertain=true;throw new Error(translate('The completion destination is unavailable. Reload this page.', 'portalcove'));}}
            form.dataset.complete='true';pcovStatus(form,result.data.message);form.dispatchEvent(new window.CustomEvent('pcov:authentication-complete',{bubbles:true,detail:{mode:form.dataset.mode,state:result.state}}));if(destination){window.location.assign(destination.href);}
        }).catch(function(error){if(sent&&(!response||response.ok)){uncertain=true;}pcovStatus(form,uncertain?translate('The result could not be confirmed. Reload this page before trying again.', 'portalcove'):error.message);}).then(function(){window.clearTimeout(timer);pcovClear(form);pcovStrength(form);active.delete(form);form.dataset.uncertain=uncertain?'true':'false';buttons.forEach(function(button){button.disabled=uncertain||form.dataset.complete==='true';});},function(){window.clearTimeout(timer);pcovClear(form);active.delete(form);form.dataset.uncertain='true';buttons.forEach(function(button){button.disabled=true;});});
    }
    function pcovMount(root) { Array.prototype.forEach.call(root.querySelectorAll('[data-pcov-authentication]'),function(form){if(form.dataset.pcovBound==='true'){return;}form.dataset.pcovBound='true';form.addEventListener('submit',pcovSubmit);if(form.dataset.mode==='reset'||form.dataset.mode==='change'){['new_password','confirm_password'].forEach(function(name){form.elements.namedItem(name).addEventListener('input',function(){pcovStrength(form);});});}}); }
    function pcovStart() { pcovMount(document);if(document.querySelector('[data-pcov-authentication][data-mode="reset"]')){var url=new window.URL(window.location.href);url.searchParams.delete('pcov_key');url.searchParams.delete('pcov_login');window.history.replaceState(window.history.state,'',url.href);} }
    if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',pcovStart);}else{pcovStart();}
    document.addEventListener('pcov:mounted',function(event){if(event.detail&&typeof event.detail.querySelectorAll==='function'){pcovMount(event.detail);}});
}());
