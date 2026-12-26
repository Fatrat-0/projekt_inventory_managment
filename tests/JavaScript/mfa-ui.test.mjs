import test from 'node:test';
import assert from 'node:assert/strict';
import {secondsRemaining,mfaCodeMode,mfaCopy,securityFormReadiness,securityDialog} from '../../resources/js/components/mfa-ui.js';

test('a nested dialog only aborts its own controller, never an inherited parent request', t => {
 const original=Object.getOwnPropertyDescriptor(globalThis,'window');
 Object.defineProperty(globalThis,'window',{configurable:true,value:new EventTarget()});
 t.after(()=>{if(original)Object.defineProperty(globalThis,'window',original);else delete globalThis.window;});
 const parent=new AbortController(),component=securityDialog({});
 Object.setPrototypeOf(component,{controller:parent});
 component.root={matches:()=>false,querySelectorAll:()=>[],querySelector:()=>null};
 component.clear();assert.equal(parent.signal.aborted,false);
 const own=new AbortController();component.controller=own;component.clear();
 assert.equal(own.signal.aborted,true);assert.equal(parent.signal.aborted,false);
});

test('a stale timeout cannot abort the controller of a newer dialog request',async()=>{
 const originals=Object.fromEntries(['window','navigator','FormData','fetch','setTimeout','clearTimeout'].map(key=>[key,Object.getOwnPropertyDescriptor(globalThis,key)]));
 const timers=[],pending=[],signals=[],operations=[];
 try{
  Object.defineProperty(globalThis,'window',{configurable:true,value:new EventTarget()});
  Object.defineProperty(globalThis,'navigator',{configurable:true,value:{onLine:true}});
  globalThis.FormData=class {};
  globalThis.setTimeout=callback=>{timers.push(callback);return timers.length;};globalThis.clearTimeout=()=>{};
  globalThis.fetch=(_url,options)=>{signals.push(options.signal);return new Promise(resolve=>pending.push(resolve));};
  const component=securityDialog({}),root={isConnected:true,matches:()=>false,querySelectorAll:()=>[],querySelector:()=>null};component.root=root;
  const form={action:'/isolated',reportValidity:()=>true,matches:()=>true,querySelectorAll:()=>[],dispatchEvent(){}};
  const event={preventDefault(){},target:form};
  operations.push(component.submit(event));component.clear();operations.push(component.submit(event));timers[0]();
  assert.equal(signals[0].aborted,true);assert.equal(signals[1].aborted,false);
 }finally{
  pending.forEach(resolve=>resolve({status:429}));await Promise.all(operations);
  for(const [key,descriptor] of Object.entries(originals)){if(descriptor)Object.defineProperty(globalThis,key,descriptor);else delete globalThis[key];}
 }
});

test('security readiness follows native constraints and ignores disabled inactive factors',()=>{
 const field=(name,valid,selector='',type='text',willValidate=true)=>({name,type,willValidate,validity:{valid},matches:s=>s===selector});
 const password=field('current_password',false),totp=field('factor',false,'[data-mfa-code]'),recovery=field('factor',false,'[data-mfa-recovery]','text',false),confirmed=field('confirmed',false,'','checkbox');
 const form={elements:[password,totp,recovery,confirmed]};
 assert.match(securityFormReadiness(form).message,/jelszavadat/);password.validity.valid=true;
 assert.match(securityFormReadiness(form).message,/hatjegyű/);totp.validity.valid=true;
 assert.match(securityFormReadiness(form).message,/megerősítését/);confirmed.validity.valid=true;
 assert.equal(securityFormReadiness(form).ready,true);
 totp.willValidate=false;recovery.willValidate=true;
 assert.match(securityFormReadiness(form).message,/helyreállítási/);recovery.validity.valid=true;
 assert.equal(securityFormReadiness(form).ready,true);
});

test('password-only readiness exposes no credentials and missing forms are never ready',()=>{
 assert.equal(securityFormReadiness(null).ready,false);
 const secret='  existing password  ';
 const form={elements:[{name:'current_password',value:secret,willValidate:true,validity:{valid:true}},{name:'confirmed',willValidate:true,validity:{valid:true}}]};
 const result=securityFormReadiness(form);assert.equal(result.ready,true);assert.equal(form.elements[0].value,secret);
 assert.equal(JSON.stringify(result).includes(secret),false);
});

test('countdown uses server remaining time and elapsed duration instead of the workstation clock',()=>{
 assert.equal(secondsRemaining(1300,1000,0),300);
 assert.equal(secondsRemaining(1300,1120,0),180);
 assert.equal(secondsRemaining(1300,1120,181000),0);
 assert.equal(secondsRemaining(1300,1400,0),0);
 assert.equal(secondsRemaining(1300,1000,-100000),300);
});

test('mode changes clear both secret fields and move focus without changing a server deadline',()=>{
 const inputs=[{value:'012345',setCustomValidity(){},setAttribute(){}},{value:'11111111-11111111-11111111-11111111',setCustomValidity(){},setAttribute(){}}];
 let focused='';const root={querySelectorAll:()=>inputs,dispatchEvent(){},querySelector:selector=>({focus:()=>{focused=selector;}})};
 const mode=mfaCodeMode(false);mode.$el=root;mode.$nextTick=callback=>callback();mode.init();mode.changeMode();
 assert.equal(mode.recovery,true);assert.equal(focused,'[data-mfa-recovery]');assert.ok(inputs.every(input=>input.value===''));
 mode.changeMode();assert.equal(mode.recovery,false);assert.equal(focused,'[data-mfa-code]');
});

test('closing a secret presentation invalidates in-flight clipboard feedback',()=>{
 const copy=mfaCopy();copy.copying=true;copy.notice='régi visszajelzés';const generation=copy.generation;copy.resetCopy();
 assert.equal(copy.copying,false);assert.equal(copy.notice,'');assert.ok(copy.generation>generation);
});
