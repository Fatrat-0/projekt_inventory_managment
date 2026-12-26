import {test} from 'node:test';
import assert from 'node:assert/strict';
import passwordField, {copyPassword} from '../../resources/js/components/password-field.js';
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
function field(config={}) {
    const form=new EventTarget(), input=new EventTarget(), confirmation={value:''}, attributes=new Map();
    Object.assign(input,{value:'',name:'password',form,disabled:false,getAttribute:key=>attributes.get(key),setAttribute:(key,value)=>attributes.set(key,value),setCustomValidity(value){this.validationMessage=value;},focus(){this.focused=true;}});
    const primary={value:''};
    form.elements={namedItem:name=>config.confirmation ? (name==='password'?primary:input) : name==='password'?input:confirmation};form.querySelector=()=>input;
    globalThis.window=new EventTarget();let requests=0,lastId;
    globalThis.Worker=class {postMessage(data){requests++;lastId=data.id;}terminate(){this.terminated=true;}};
    const state=passwordField({newPassword:true,confirmation:false,min:15,max:1024,...config});
    state.$el={querySelector:()=>input};state.$nextTick=callback=>callback();state.init();
    return {state,input,primary,requests:()=>requests,id:()=>lastId};
}
test('focus and visibility-independent refresh retain the same estimate without another worker request',async()=>{
    const {state,input,requests,id}=field();try {
        input.value='egy saját egyedi kerti jelmondat';state.refresh({type:'input',target:input});await pause(200);
        state.worker.onmessage({data:{id:id(),score:4,partial:false}});assert.equal(state.score,4);
        for(const type of ['focusin','focusout','change']) state.refresh({type,target:input});
        await pause(200);assert.equal(requests(),1);assert.equal(state.score,4);assert.equal(state.pending,false);
    }finally{state.destroy();}
});
test('changed values invalidate old scores and late responses cannot overwrite the current pending or empty state',async()=>{
    const {state,input,id}=field();try {
        input.value='egy saját egyedi kerti jelmondat';state.refresh({type:'input',target:input});await pause(200);const old=id(),worker=state.worker;
        input.value='egy másik önálló kerti jelmondat';state.refresh({type:'focusin',target:input});
        assert.equal(state.pending,true);assert.equal(state.score,null);
        worker.onmessage({data:{id:old,score:4,partial:false}});assert.equal(state.score,null);
        await pause(200);worker.onmessage({data:{id:id(),score:3,partial:false}});assert.equal(state.score,3);
        input.value='';state.refresh({type:'input',target:input});worker.onmessage({data:{id:id(),score:4,partial:false}});
        assert.equal(state.score,null);assert.equal(state.pending,false);assert.equal(worker.terminated,true);
    }finally{state.destroy();}
});
test('password invalid feedback cancels the native bubble and focuses the first invalid input',async()=>{
    const {state,input}=field();try {
        let prevented=false;state.invalid({preventDefault(){prevented=true;}});await pause(0);
        assert.equal(prevented,true);assert.equal(input.focused,true);assert.equal(input.validationMessage,'Add meg az új jelszót.');
    }finally{state.destroy();}
});

test('confirmation mismatch stays feedback while the existing server confirmed rule remains authoritative',()=>{
    const {state,input,primary}=field({newPassword:false,confirmation:true});try {
        primary.value='egy saját egyedi kerti jelmondat';input.value='egy másik önálló kerti jelmondat';
        state.refresh({type:'input',target:input});
        assert.equal(state.matches,false);assert.equal(input.getAttribute('aria-invalid'),'true');
        assert.equal(input.validationMessage,'');
    }finally{state.destroy();}
});

test('unrelated input does not hide a required password error, but restored pages clear it',()=>{
    const {state,input}=field();try {
        state.invalid({preventDefault(){}});
        state.refresh({type:'input',target:{name:'name'}});
        assert.equal(state.requiredError,true);
        state.restore({persisted:true});
        assert.equal(state.requiredError,false);assert.equal(input.validationMessage,'');
    }finally{state.destroy();}
});
test('a terminated worker error cannot terminate a replacement worker',async()=>{
    const {state,input}=field();try {
        input.value='egy saját egyedi kerti jelmondat';state.refresh({type:'input',target:input});await pause(200);const old=state.worker;
        input.value='';state.refresh({type:'input',target:input});
        input.value='egy másik önálló kerti jelmondat';state.refresh({type:'input',target:input});await pause(200);const current=state.worker;
        old.onerror();assert.equal(state.worker,current);assert.equal(state.pending,true);assert.equal(state.strengthUnavailable,false);
    }finally{state.destroy();}
});
test('a silent password-manager replacement invalidates an arriving result before it can be displayed',async()=>{
    const {state,input,id}=field();try {
        input.value='egy saját egyedi kerti jelmondat';state.refresh({type:'input',target:input});await pause(200);
        input.value='egy másik önálló kerti jelmondat';
        state.worker.onmessage({data:{id:id(),score:4,partial:false}});
        assert.equal(state.score,null);assert.equal(state.pending,true);
    }finally{state.destroy();}
});
test('an obsolete rejected clipboard request must not fall back to copying the newly edited password',async()=>{
    const nav=Object.getOwnPropertyDescriptor(globalThis,'navigator'),doc=globalThis.document,secure=globalThis.isSecureContext;
    let rejectCopy,fallbacks=0,current=true;
    Object.defineProperty(globalThis,'navigator',{configurable:true,value:{clipboard:{writeText:()=>new Promise((resolve,reject)=>{rejectCopy=reject;})}}});
    globalThis.isSecureContext=true;
    globalThis.document={createElement:()=>{fallbacks++;return{setAttribute(){},style:{},select(){},remove(){}};},body:{append(){}},execCommand:()=>false};
    try {
        const input={value:'synthetic earlier input',focus(){}};
        const result=copyPassword(input,()=>current);input.value='synthetic replacement input';current=false;rejectCopy(new Error('Test permission denied'));
        assert.equal(await result,null);assert.equal(fallbacks,0);
    }finally{
        if(nav)Object.defineProperty(globalThis,'navigator',nav);else delete globalThis.navigator;
        globalThis.document=doc;globalThis.isSecureContext=secure;
    }
});
