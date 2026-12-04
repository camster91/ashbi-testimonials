const {test}=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const source=fs.readFileSync(require('node:path').join(__dirname,'../assets/js/frontend.js'),'utf8');
function formHarness(fail=false,responseQuery='ashbte_status=thanks',tokens={}){
 let sent,reset=false;const bodies=[];
 const attributes={action:'https://example.test/wp-admin/admin-post.php'};
 const note={setAttribute(k,v){this[k]=v;},focus(){}};
 const button={textContent:'Submit review',disabled:false};
 const field={value:'ftp://example.test',setAttribute(k,v){this[k]=v;},removeAttribute(k){delete this[k];},addEventListener(_type,listener){this.onInput=listener;},focus(){this.focused=true;}};
 const form={action:{name:'action',value:'ashbte_submit'},elements:{namedItem:name=>name==='ashbte_custom[website]'?field:(name==='ashbte_target'?{value:'7:0'}:null)},getAttribute:key=>attributes[key]??null,setAttribute:(k,v)=>attributes[k]=v,removeAttribute:key=>delete attributes[key],querySelector:selector=>selector.startsWith('[type')?button:null,closest:()=>({id:'review-form',querySelector:()=>note}),reset(){reset=true;}};
 const context={cfg:{form:{thanks:'Review received',error:'Keep your review and try again',custom_url:'Use https:// or http://'}},t:(_key,fallback)=>fallback,FormData:class {constructor(){this.values={};bodies.push(this);} set(k,v){this.values[k]=v;} append(){}},freshNonce:async()=>'test-nonce',signedTarget:target=>tokens[target]||'',AbortController,URL,setTimeout,clearTimeout,document:{},async fetch(url){sent=url;if(fail)throw Error('network');return {ok:true,url:'https://example.test/reviews/?'+responseQuery};}};
 vm.createContext(context);
 vm.runInContext(source.slice(source.indexOf('async function submitReview('),source.indexOf("\n\tdocument.addEventListener( 'submit'")),context);
 return {run:()=>context.submitReview(form),get sent(){return sent;},get reset(){return reset;},bodies,note,button,field};
}
test('form transport uses its URL attribute even when WordPress action input shadows form.action',async()=>{
 const h=formHarness();await h.run();assert.equal(h.sent,'https://example.test/wp-admin/admin-post.php');assert.equal(h.reset,true);assert.equal(h.note.role,'status');
});
test('network failure retains review values and restores an accessible retry action',async()=>{
 const h=formHarness(true);await h.run();assert.equal(h.reset,false);assert.equal(h.note.role,'alert');assert.equal(h.button.disabled,false);assert.match(h.note.textContent,/Keep your review/);
});
test('custom URL errors focus and describe the field without discarding its answer',async()=>{
 const h=formHarness(false,'ashbte_status=custom_url&ashbte_field=website');await h.run();
 assert.equal(h.reset,false);assert.equal(h.field.value,'ftp://example.test');
 assert.equal(h.field.focused,true);assert.equal(h.field['aria-invalid'],'true');
 assert.equal(h.field['aria-errormessage'],h.note.id);assert.match(h.note.textContent,/https/);
 h.field.onInput();assert.equal(h.field['aria-invalid'],undefined);
});
test('a stalled nonce refresh is aborted and falls back so form and Load more recover',async()=>{
 let calls=0;
 const context={cfg:{ajaxUrl:'/wp-admin/admin-ajax.php',nonce:'page-nonce'},FormData:class {append(){}},AbortController,clearTimeout(){},
  setTimeout:fn=>{queueMicrotask(fn);return 0;},
  fetch:(_url,opts)=>{calls++;return new Promise((_resolve,reject)=>opts.signal.addEventListener('abort',()=>reject(Error('aborted'))));}};
 vm.createContext(context);
 vm.runInContext(source.slice(source.indexOf('\tlet noncePromise'),source.indexOf('\tconst t = ')),context);
 assert.equal(await context.freshNonce(),'page-nonce');
 assert.equal(await context.freshNonce(),'page-nonce');
 assert.equal(calls,2,'a failed refresh is retried on the next interaction');
});
function ratingHarness(responseQuery='ashbte_status=thanks',checked=false){
 let sent=false,reset=false;
 const element=()=>({attrs:{},setAttribute(k,v){this.attrs[k]=v;},removeAttribute(k){delete this.attrs[k];},getAttribute(k){return this.attrs[k]??null;},focus(){this.focused=true;}});
 const radios=[1,2,3,4,5].map(value=>Object.assign(element(),{value:String(value),matches:s=>s==='.ashbte-form__rating input'}));
 const error=Object.assign(element(),{hidden:true,textContent:''});
 const group={querySelectorAll:s=>s==='input[name="rating"]'?radios:[],querySelector:s=>s==='input[name="rating"]:checked'?(checked?radios[2]:null):null};
 const note={setAttribute(k,v){this[k]=v;},focus(){this.focused=true;}};
 const button={textContent:'Submit review',disabled:false};
 const attributes={action:'https://example.test/wp-admin/admin-post.php'};
 const form={elements:{namedItem:()=>null},getAttribute:key=>attributes[key]??null,setAttribute:(k,v)=>attributes[k]=v,removeAttribute:key=>delete attributes[key],
  querySelector:s=>s.startsWith('[type')?button:s==='.ashbte-form__rating[aria-required="true"]'?group:s==='.ashbte-form__field-error'?error:null,
  closest:()=>({id:'review-form',querySelector:()=>note}),reset(){reset=true;}};
 radios.forEach(radio=>{radio.form=form;});
 const context={cfg:{form:{rating:'Choose a star rating from 1 to 5.',error:'Try again'}},t:(_key,fallback)=>fallback,FormData:class {set(){} append(){}},freshNonce:async()=>'test-nonce',AbortController,URL,setTimeout,clearTimeout,document:{},async fetch(){sent=true;return {ok:true,url:'https://example.test/reviews/?'+responseQuery};}};
 vm.createContext(context);
 vm.runInContext(source.slice(source.indexOf('async function submitReview('),source.indexOf("\n\tdocument.addEventListener( 'submit'")),context);
 return {context,form,radios,error,note,get sent(){return sent;},get reset(){return reset;}};
}
test('a required star rating left empty is explained in the page and focused without sending',async()=>{
 const h=ratingHarness();await h.context.submitReview(h.form);
 assert.equal(h.sent,false,'no request is sent without a rating');
 assert.equal(h.error.hidden,false);assert.match(h.error.textContent,/star rating/);
 assert.ok(h.radios.every(r=>r.attrs['aria-invalid']==='true'),'every star is marked invalid');
 assert.equal(h.radios[0].focused,true,'keyboard focus moves to the first star');
 h.context.ratingChanged({target:h.radios[3]});
 assert.equal(h.error.hidden,true);assert.equal(h.error.textContent,'');
 assert.ok(h.radios.every(r=>r.attrs['aria-invalid']===undefined),'choosing a star clears the error');
});
test('a chosen star rating submits normally',async()=>{
 const h=ratingHarness('ashbte_status=thanks',true);await h.context.submitReview(h.form);
 assert.equal(h.sent,true);assert.equal(h.reset,true);assert.equal(h.error.hidden,true);
});
test('the server rating error marks and focuses the stars without discarding the review',async()=>{
 const h=ratingHarness('ashbte_status=rating',true);await h.context.submitReview(h.form);
 assert.equal(h.reset,false);assert.equal(h.radios[0].focused,true);
 assert.match(h.note.textContent,/star rating/);assert.equal(h.note.role,'alert');
 assert.ok(h.radios.every(r=>r.attrs['aria-invalid']==='true'));
});
test('native validation of an empty star rating shows the in-page message instead of a hidden-input bubble',()=>{
 const h=ratingHarness();let prevented=false;
 h.form.querySelector=(orig=>s=>s.startsWith('input:invalid')?null:orig(s))(h.form.querySelector);
 h.context.ratingInvalid({target:h.radios[0],preventDefault(){prevented=true;}});
 assert.equal(prevented,true);assert.equal(h.error.hidden,false);assert.equal(h.radios[0].focused,true);
});
test('a cached form submits with the target token re-signed by the refresh endpoint',async()=>{
 const h=formHarness(false,'ashbte_status=thanks',{'7:0':'1700000000.resigned'});await h.run();
 assert.equal(h.bodies[0].values.ashbte_nonce,'test-nonce');
 assert.equal(h.bodies[0].values.ashbte_token,'1700000000.resigned');
 const untouched=formHarness();await untouched.run();
 assert.equal(untouched.bodies[0].values.ashbte_token,undefined,'without a refreshed token the rendered one is kept');
});
test('nonce refresh asks the server to re-sign each cached form target once',async()=>{
 const appended=[];
 const context={cfg:{ajaxUrl:'/wp-admin/admin-ajax.php',nonce:'page-nonce'},FormData:class {append(k,v){appended.push([k,v]);}},AbortController,clearTimeout(){},setTimeout:()=>0,
  document:{querySelectorAll:selector=>selector.includes('ashbte_target')?[{value:'7:0'},{value:'7:0'},{value:'8:12'}]:[]},
  fetch:async()=>({json:async()=>({success:true,data:{nonce:'new-nonce',tokens:{'7:0':'1700000000.a','8:12':'1700000000.b'}}})})};
 vm.createContext(context);
 vm.runInContext(source.slice(source.indexOf('\tlet noncePromise'),source.indexOf('\tconst t = ')),context);
 assert.equal(await context.freshNonce(),'new-nonce');
 assert.deepEqual(appended.filter(([key])=>key==='targets[]').map(([,value])=>value),['7:0','8:12']);
 assert.equal(context.signedTarget('7:0'),'1700000000.a');
 assert.equal(context.signedTarget('8:12'),'1700000000.b');
 assert.equal(context.signedTarget('9:0'),'');
 assert.equal(context.signedTarget('constructor'),'');
});
