import {test} from 'node:test';
import assert from 'node:assert/strict';
import sessionTimeout,{timeoutView} from '../../resources/js/components/session-timeout.js';
const state={idle:1000,absolute:2000,effective:1000,idle_seconds:900,idle_warning:120,absolute_warning:300};
test('absolute warning remains combined when the idle warning threshold is crossed',()=>{
 const s={...state,idle:1360,absolute:1480,effective:1360,idle_seconds:180};
 for(const now of [1181,1240,1241]){const v=timeoutView(s,now);assert.equal(v.kind,'absolute');assert.equal(v.mode,'overlap');assert.equal(v.canRenew,true);}
});
test('an acknowledged absolute warning prompts again only for a newly imminent idle deadline',()=>{
 const s={...state,idle:1360,absolute:1480,effective:1360,idle_seconds:180};
 const ack={absolute:1480,idle:1360,idle_warning:false};
 assert.equal(timeoutView(s,1181,ack).prompt,false);assert.equal(timeoutView(s,1241,ack).prompt,true);
 assert.equal(timeoutView(s,1241,{...ack,idle_warning:true}).prompt,false);
});
test('renewal is meaningful up to the absolute cap but never at or beyond an equal deadline',()=>{
 const s={...state,idle:1050,absolute:1100,effective:1050,idle_seconds:180};
 assert.equal(timeoutView(s,1000).canRenew,true);
 for(const idle of [1100,1150]){const v=timeoutView({...s,idle,effective:1100},1000);assert.equal(v.canRenew,false);assert.equal(v.mode,'absolute');}
});
test('normal work has no permanent warning',()=>assert.equal(timeoutView(state,800).warning,false));
test('absolute warning does not masquerade as an idle warning after a short-policy renewal',()=>{
 const v=timeoutView({...state,idle:1361,absolute:1480,effective:1361},1181);
 assert.equal(v.kind,'absolute');assert.equal(v.idleEarlier,true);assert.equal(v.idleSoon,false);assert.equal(v.countdown,'03:00');assert.equal(v.absoluteCountdown,'04:59');
});
test('idle warning starts exactly two minutes early',()=>{assert.equal(timeoutView(state,879).warning,false);assert.equal(timeoutView(state,880).warning,true);assert.equal(timeoutView(state,881).countdown,'01:59');});
test('absolute warning starts five minutes early and wins a tie',()=>{const s={...state,idle:2000,effective:2000};assert.equal(timeoutView(s,1700).kind,'absolute');assert.equal(timeoutView(s,1700).warning,true);});
test('the earlier idle boundary is emphasized inside the combined absolute warning',()=>{const v=timeoutView({...state,absolute:1100},900);assert.equal(v.kind,'absolute');assert.equal(v.mode,'overlap');assert.equal(v.idleEarlier,true);assert.equal(v.absoluteSoon,true);});
test('the effective server deadline clamps a technical expiry and never goes negative',()=>{assert.equal(timeoutView({...state,effective:950},950).remaining,0);assert.equal(timeoutView(state,3000).countdown,'00:00');});
test('activity is coalesced and has no autonomous retry without new interaction',()=>{
 const c=sessionTimeout({...state,activity_interval:60});let calls=0;c.request=()=>{calls++;};
 c.pendingInput=true;c.sendActivity();assert.equal(calls,1);c.sendActivity();assert.equal(calls,1);
 c.pendingInput=true;c.sendActivity();assert.equal(calls,1);c.lastActivity=performance.now()-60001;c.sendActivity();assert.equal(calls,2);c.sendActivity();assert.equal(calls,2);
});

test('acknowledging a warning cannot flush an older unsent activity on the next timer tick',()=>{
 const c=sessionTimeout({...state,scope:'queue-proof'});let posts=0;
 c.dialog={open:true,close(){this.open=false;}};c.rememberAcknowledgement=()=>{};c.signal=()=>{};c.render=()=>{};
 c.pendingInput=true;c.warning=true;c.kind='absolute';c.lastActivity=-Infinity;c.request=activity=>{if(activity)posts++;};
 c.acknowledge();c.sendActivity();assert.equal(posts,0);assert.equal(c.pendingInput,false);
});

test('a visible expiry modal never sends sampled activity from an earlier queued edit',()=>{
 const c=sessionTimeout({...state});let posts=0;c.dialog={open:true};c.warning=true;c.kind='absolute';
 c.pendingInput=true;c.request=()=>posts++;c.sendActivity();assert.equal(posts,0);
});

function requestFixture(t) {
 const originalDocument=globalThis.document;
 globalThis.document={visibilityState:'visible',querySelector:selector=>selector.includes('csrf-token')?{content:'isolated-csrf'}:null};
 t.after(()=>{if(originalDocument===undefined)delete globalThis.document;else globalThis.document=originalDocument;});
 const c=sessionTimeout({...state,scope:'scope-a',server_now:0});c.$el={dataset:{statusUrl:'/state',activityUrl:'/activity'}};c.root=c.$el;c.dialog={open:false};c.render=()=>{};c.signal=()=>{};
 return c;
}

test('all four deadline fields take canonical server text without browser locale formatting',t=>{
 const c=requestFixture(t);const fields=Object.fromEntries(['idle','absolute','effective','reason'].map(k=>[`[data-security-${k}]`,{textContent:'régi'}]));
 t.mock.method(globalThis.document,'querySelector',s=>fields[s]??null);
 const presentation={idle:'2026.01.05. 08:18',absolute:'2026.01.05. 16:03',effective:'2026.01.05. 08:18',reason:'Inaktivitás miatt.'};
 c.accept({...state,scope:'scope-a',server_now:0,presentation});
 for(const [key,value] of Object.entries(presentation))assert.equal(fields[`[data-security-${key}]`].textContent,value);
 c.accept({...state,scope:'scope-a',server_now:0});
 for(const field of Object.values(fields))assert.equal(field.textContent,'Nem állapítható meg');
});

test('a late authentication-error body cannot terminate a newer successful state',async t=>{
 const c=requestFixture(t);let release,started;const ready=new Promise(r=>started=r),body=new Promise(r=>release=r);let calls=0;
 t.mock.method(globalThis,'fetch',async()=>++calls===1?{status:401,ok:false,json:()=>{started();return body;}}:{status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0,idle:1200,effective:1200})});
 const first=c.request();await ready;await c.request();release({message:'Régi elutasítás'});await first;
 assert.equal(c.state.idle,1200);assert.equal(c.ended,false);assert.notEqual(c.banner,'Régi elutasítás');
});

test('a sibling continuation received during an activity is verified once after that request settles',async t=>{
 const c=requestFixture(t);let release;const result=new Promise(r=>release=r);let checks=0;
 c.verify=()=>{if(!c.busy)checks++;};
 t.mock.method(globalThis,'fetch',async()=>result);
 const activity=c.request(true);assert.equal(c.busy,true);c.receive({scope:'scope-a',type:'changed'});assert.equal(checks,0);
 release({status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0})});await activity;await Promise.resolve();
 assert.equal(checks,1);assert.equal(c.busy,false);
});

test('an authentication rejection remains final when its JSON body is null',async t=>{
 const c=requestFixture(t);t.mock.method(globalThis,'fetch',async()=>({status:401,ok:false,json:async()=>null}));
 await c.request();assert.equal(c.ended,true);assert.match(c.banner,/jelentkezz be újra/);
});

test('confirmed termination replaces an earlier network error instead of presenting both states',async t=>{
 const c=requestFixture(t);c.error='Korábbi hálózati bizonytalanság';
 t.mock.method(globalThis,'fetch',async()=>({status:401,ok:false,json:async()=>({message:'Inaktivitás miatt lejárt a munkameneted.'})}));
 await c.request();assert.equal(c.error,'');assert.equal(c.ended,true);assert.match(c.banner,/Inaktivitás/);
});

test('a late cancellation after navigation intent cannot create a network warning',async t=>{
 const c=requestFixture(t);c.release=()=>{};let reject;
 t.mock.method(globalThis,'fetch',()=>new Promise((resolve,fail)=>{reject=fail;}));
 const request=c.request(true);c.leave();reject(new DOMException('Navigation cancelled the request','AbortError'));await request;
 assert.equal(c.error,'');assert.equal(c.banner,'');assert.equal(c.busy,false);clearTimeout(c.navigationTimer);
});

test('a genuinely lost activity response remains uncertain and blocks unverified actions',async t=>{
 const c=requestFixture(t);let calls=0;
 t.mock.method(globalThis,'fetch',async()=>{calls++;throw new Error('offline');});
 await c.request(true,true);assert.equal(c.checking,true);assert.match(c.error,/nem ellenőrizhető/);assert.equal(calls,1);
});

test('a button expression uses the captured component endpoint instead of the current Alpine element',async t=>{
 const c=requestFixture(t);c.$el={dataset:{}};let url;
 t.mock.method(globalThis,'fetch',async target=>{url=target;return {status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0})};});
 await c.request(true,true);assert.equal(url,'/activity');assert.equal(c.error,'');
});

test('a queued sibling verification cannot restart a component after it is destroyed',async t=>{
 const c=requestFixture(t);let release,queued;const result=new Promise(r=>release=r);let checks=0;
 c.verify=()=>checks++;c.cleanups=[];c.release=()=>{};
 t.mock.method(globalThis,'queueMicrotask',callback=>{queued=callback;});
 t.mock.method(globalThis,'fetch',async()=>result);
 const activity=c.request(true);c.receive({scope:'scope-a',type:'changed'});checks=0;
 release({status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0})});await activity;
 assert.equal(typeof queued,'function');c.destroy();queued();assert.equal(checks,0);
});

function dialogFocusFixture(t) {
 const saved=Object.fromEntries(['document','requestAnimationFrame','getComputedStyle'].map(key=>[key,globalThis[key]]));
 t.after(()=>{for(const [key,value] of Object.entries(saved)){if(value===undefined)delete globalThis[key];else globalThis[key]=value;}});
 const frames=[];globalThis.document={activeElement:null};globalThis.requestAnimationFrame=callback=>frames.push(callback);globalThis.getComputedStyle=element=>({visibility:element.hidden?'hidden':'visible'});
 const action=()=>({disabled:false,hidden:false,focused:0,scrolled:0,getClientRects(){return this.hidden?[]:[{}];},focus(){this.focused++;document.activeElement=this;},scrollIntoView(){this.scrolled++;}});
 const primary=action(),verify=action(),logout=action(),c=sessionTimeout({...state});
 c.sequence=10;c.mode='idle';c.$nextTick=callback=>callback();c.dialog={open:true,contains:element=>[primary,verify,logout].includes(element),querySelector:selector=>selector==='[data-timeout-verify]'?verify:primary};
 return {c,primary,verify,logout,flush:()=>frames.shift()()};
}

test('a failed continuation restores focus from its disabled button to the visible verification action',t=>{
 const {c,primary,verify,flush}=dialogFocusFixture(t);c.error='Bizonytalan válasz';primary.disabled=true;document.activeElement=primary;
 c.focusAvailableAction(10);flush();assert.equal(document.activeElement,verify);assert.equal(verify.scrolled,1);
});

test('successful verification replaces focus on a now-hidden verification action with its enabled primary action',t=>{
 const {c,primary,verify,flush}=dialogFocusFixture(t);verify.hidden=true;document.activeElement=verify;
 c.focusAvailableAction(10);flush();assert.equal(document.activeElement,primary);assert.equal(primary.scrolled,1);
});

test('focus recovery preserves a deliberate focus on another visible enabled action',t=>{
 const {c,primary,verify,logout,flush}=dialogFocusFixture(t);c.error='Bizonytalan válasz';document.activeElement=logout;
 c.focusAvailableAction(10);flush();assert.equal(document.activeElement,logout);assert.equal(primary.focused+verify.focused,0);
});

test('queued focus recovery cannot affect a closed, superseded, leaving, suspended, busy or ended dialog',t=>{
 const {c,primary,verify,flush}=dialogFocusFixture(t);
 for(const change of [()=>c.sequence++,()=>c.dialog.open=false,()=>c.leaving=true,()=>c.suspended=true,()=>c.busy=true,()=>c.ended=true]){
  Object.assign(c,{sequence:10,leaving:false,suspended:false,busy:false,ended:false});c.dialog.open=true;document.activeElement=null;
  c.focusAvailableAction(10);change();flush();assert.equal(primary.focused+verify.focused,0);
 }
});

test('a normal status read never queues dialog focus recovery',async t=>{
 const c=requestFixture(t);c.dialog.open=true;let moves=0;c.focusAvailableAction=()=>moves++;
 t.mock.method(globalThis,'fetch',async()=>({status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0})}));
 await c.request();assert.equal(moves,0);
});

test('an activity started before a warning can recover focus if the warning opens before its response',async t=>{
 const c=requestFixture(t);let release,moves=0;const response=new Promise(resolve=>release=resolve);c.focusAvailableAction=()=>moves++;
 t.mock.method(globalThis,'fetch',async()=>response);
 const pending=c.request(true);c.dialog.open=true;
 release({status:200,ok:true,json:async()=>({...state,scope:'scope-a',server_now:0})});await pending;assert.equal(moves,1);
});
