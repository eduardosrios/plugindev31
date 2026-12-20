/* global wp: false */
/* jshint esversion: 11 */
/** Per-form approved provider widgets; ephemeral tokens never enter persistent storage. */
(function () {
    'use strict';
    if (window.pcovChallenge) { return; }
    var translate=wp.i18n.__;
    var instances=new window.WeakMap();
    var loaders=new window.Map();
    var fields={recaptcha:'g-recaptcha-response',turnstile:'cf-turnstile-response'};
    function pcovMessage(state,text,retry) {state.status.textContent=text;state.retry.hidden=!retry;}
    function pcovToken(state,token) {
        Array.from(state.widget.querySelectorAll('[name="'+fields[state.config.provider]+'"]')).forEach(function(element){element.removeAttribute('name');});
        state.field.value=typeof token==='string'?token:'';
    }
    function pcovClear(state,message) {state.generation+=1;window.clearTimeout(state.expiry);pcovToken(state,'');pcovMessage(state,message,true);}
    function pcovFailure() {return new Error(translate('Complete a fresh verification challenge and try again.','portalcove'));}
    function pcovDeadline(promise,milliseconds) {return new Promise(function(resolve,reject){var timer=window.setTimeout(function(){reject(new Error(translate('Verification is taking longer than expected. Try again when it is ready.','portalcove')));},milliseconds);promise.then(function(value){window.clearTimeout(timer);resolve(value);},function(error){window.clearTimeout(timer);reject(error);});});}
    function pcovLoad(provider) {
        if(loaders.has(provider)){return loaders.get(provider);}
        var promise=new Promise(function(resolve,reject){
            var api=provider==='recaptcha'?window.grecaptcha:window.turnstile;
            if(api&&typeof api.render==='function'){resolve(api);return;}
            var script=document.createElement('script');
            var callback=provider==='recaptcha'?'pcovChallengeGoogleReady':'pcovChallengeTurnstileReady';
            window[callback]=function(){var loaded=provider==='recaptcha'?window.grecaptcha:window.turnstile;if(!loaded||typeof loaded.render!=='function'){reject(pcovFailure());return;}resolve(loaded);};
            script.async=true;script.defer=true;script.dataset.pcovChallengeScript=provider;
            script.src=provider==='recaptcha'?'https://www.google.com/recaptcha/api.js?onload=pcovChallengeGoogleReady&render=explicit':'https://challenges.cloudflare.com/turnstile/v0/api.js?onload=pcovChallengeTurnstileReady&render=explicit';
            script.onerror=function(){loaders.delete(provider);script.remove();reject(new Error(translate('Verification could not load. Check the connection and retry.','portalcove')));};
            document.head.appendChild(script);
        });
        loaders.set(provider,promise);return promise;
    }
    function pcovConfig(root) {
        var config;
        try{config=JSON.parse(root.getAttribute('data-pcov-challenge'));}catch(error){throw pcovFailure();}
        if(!config||!Object.prototype.hasOwnProperty.call(fields,config.provider)||typeof config.site_key!=='string'||!/^[A-Za-z0-9_-]{10,200}$/.test(config.site_key)||typeof config.action!=='string'||!/^pcov_(login|recovery|reset|change|registration|submission|content_create|content_edit|guest_open|guest_submit)$/.test(config.action)||(config.provider==='recaptcha'&&['v2','v3'].indexOf(config.version)===-1)||(config.provider==='turnstile'&&config.version!=='managed')){throw pcovFailure();}
        return config;
    }
    function pcovReady(state) {
        if(state.ready){return state.ready;}
        pcovMessage(state,translate('Loading verification…','portalcove'),false);
        var delayed=window.setTimeout(function(){pcovMessage(state,translate('Verification is taking longer than expected. Check the connection or try again.','portalcove'),true);},10000);
        state.ready=pcovLoad(state.config.provider).then(function(api){
            window.clearTimeout(delayed);if(!state.root.isConnected){throw pcovFailure();}
            state.api=api;
            var options={sitekey:state.config.site_key,theme:state.config.theme,size:state.config.size,callback:function(token){
                if(state.config.provider==='recaptcha'&&state.config.version==='v3'){return;}
                if(typeof token!=='string'||!token||token.length>(state.config.provider==='turnstile'?2048:8192)||/[\x00-\x20\x7f]/.test(token)){pcovClear(state,translate('Verification failed. Complete a fresh challenge.','portalcove'));return;}
                window.clearTimeout(state.expiry);pcovToken(state,token);pcovMessage(state,translate('Verification is ready.','portalcove'),false);state.expiry=window.setTimeout(function(){pcovClear(state,translate('Verification expired. Complete a fresh challenge.','portalcove'));},state.config.provider==='turnstile'?290000:110000);
            },'expired-callback':function(){pcovClear(state,translate('Verification expired. Complete a fresh challenge.','portalcove'));},'error-callback':function(){pcovClear(state,translate('Verification is unavailable. Check the connection and retry.','portalcove'));}};
            if(state.config.provider==='turnstile'){options.action=state.config.action;options['response-field']=false;options['timeout-callback']=function(){pcovClear(state,translate('Verification timed out. Try again.','portalcove'));};}
            if(state.config.provider==='recaptcha'&&state.config.version==='v3'){options.size='invisible';options.badge=state.config.badge;}
            state.id=api.render(state.widget,options);pcovToken(state,'');pcovMessage(state,state.config.version==='v3'?translate('Verification will run when you continue.','portalcove'):translate('Complete the verification challenge.','portalcove'),false);
            return state;
        }).catch(function(error){window.clearTimeout(delayed);state.ready=null;pcovMessage(state,error.message,true);throw error;});
        return state.ready;
    }
    function pcovResetState(state) {
        pcovClear(state,translate('Complete a fresh verification challenge.','portalcove'));
        if(state.api&&state.id!==null){try{state.api.reset(state.id);pcovMessage(state,state.config.version==='v3'?translate('Verification will run when you continue.','portalcove'):translate('Complete the verification challenge.','portalcove'),false);}catch(error){pcovMessage(state,translate('Verification could not reset. Reload this form.','portalcove'),true);}}
        else{pcovReady(state).catch(function(){});}
    }
    function pcovMount(container) {
        var roots=Array.from(container.querySelectorAll('[data-pcov-challenge]'));if(container.matches&&container.matches('[data-pcov-challenge]')){roots.unshift(container);}
        roots.forEach(function(root){
            if(instances.has(root)){return;}
            var status=root.querySelector('.pcov-challenge-status');var config;
            try{config=pcovConfig(root);}catch(error){if(status){status.textContent=translate('Verification is not configured. Reload this form.','portalcove');}return;}
            var widget=root.querySelector('.pcov-challenge-widget');var field=root.querySelector('input[name="'+fields[config.provider]+'"]');if(!status||!widget||!field){return;}
            var retry=document.createElement('button');retry.type='button';retry.className='pcov-button button pcov-challenge-retry';retry.textContent=translate('Retry verification','portalcove');retry.hidden=true;root.appendChild(retry);
            status.setAttribute('aria-live','polite');
            var state={root:root,widget:widget,field:field,status:status,retry:retry,config:config,id:null,api:null,ready:null,expiry:null,pending:null,generation:0};
            instances.set(root,state);retry.addEventListener('click',function(){pcovResetState(state);});pcovReady(state).catch(function(){});
        });
    }
    function pcovStates(form) {pcovMount(form);return Array.from(form.querySelectorAll('[data-pcov-challenge]')).map(function(root){return instances.get(root);});}
    function pcovPrepare(form) {
        var states=pcovStates(form);
        if(states.length!==1||!states[0]){return Promise.reject(new Error(translate('The selected verification challenge is unavailable. Reload this form.','portalcove')));}
        var state=states[0];if(state.pending){return state.pending;}
        var generation=state.generation;
        state.pending=pcovDeadline(pcovReady(state),12000).then(function(){
            if(state.config.provider==='recaptcha'&&state.config.version==='v3'){
                pcovToken(state,'');pcovMessage(state,translate('Checking verification…','portalcove'),false);
                return pcovDeadline(Promise.resolve(state.api.execute(state.id,{action:state.config.action})),12000).then(function(token){
                    if(generation!==state.generation||typeof token!=='string'||!token||token.length>8192||/[\x00-\x20\x7f]/.test(token)){throw pcovFailure();}
                    pcovToken(state,token);pcovMessage(state,translate('Verification is ready.','portalcove'),false);window.clearTimeout(state.expiry);state.expiry=window.setTimeout(function(){pcovClear(state,translate('Verification expired. Try again.','portalcove'));},110000);return token;
                });
            }
            if(generation!==state.generation||!state.field.value){throw pcovFailure();}pcovToken(state,state.field.value);return state.field.value;
        }).catch(function(error){pcovToken(state,'');pcovMessage(state,error.message,true);throw error;}).finally(function(){state.pending=null;});
        return state.pending;
    }
    function pcovReset(form) {pcovStates(form).forEach(function(state){if(state){pcovResetState(state);}});}
    window.pcovChallenge={mount:pcovMount,prepare:pcovPrepare,reset:pcovReset};
    document.addEventListener('pcov:challenge-reset',function(event){var form=event.target.closest('form');if(form){pcovReset(form);}});
    ['pcov:mounted','pcov:content-mounted'].forEach(function(name){document.addEventListener(name,function(event){pcovMount(event.detail&&event.detail.querySelectorAll?event.detail:event.target);});});
    if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',function(){pcovMount(document);});}else{pcovMount(document);}
}());
