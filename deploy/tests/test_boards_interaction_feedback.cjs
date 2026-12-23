// Synthetic unit tests of the actual presentation functions; no database or network.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname,'../../custom/chinaplanetoperations/js/boards.js'),'utf8');
function section(start,end){const a=source.indexOf(start),b=source.indexOf(end,a);assert.ok(a>=0&&b>a);return source.slice(a,b);}
function deferred(){let resolve,reject;const promise=new Promise((a,b)=>{resolve=a;reject=b;});return {promise,resolve,reject};}
async function testLanguage(lang){
 const statuses=[],root={dataset:{}},writes=[],pending=deferred(),refresh=deferred();
 const context=vm.createContext({busy:false,root,cfg:{board:42,lang},state:{board:{version:8}},liveSync:{invalidate(){}},wsText:(ar,en)=>lang==='ar'?ar:en,note:s=>statuses.push(s),
  api:(action,payload)=>{writes.push({action,payload});return pending.promise;},load:()=>refresh.promise});
 vm.runInContext(section('async function save(action,','\nfunction run(fn)'),context);
 const first=context.save('move_card',{task:15,list:7,position:0});
 assert.equal(context.busy,true);assert.equal(root.dataset.saving,'true');
 assert.match(statuses.at(-1),lang==='ar'?/جارٍ الحفظ/:/Saving/);
 await assert.rejects(context.save('move_card',{task:15,list:7,position:0}));
 assert.equal(writes.length,1);
 assert.equal(writes[0].action,'move_card');assert.equal(writes[0].payload.version,8);
 assert.equal(writes[0].payload.status,undefined);
 pending.resolve({ok:true});await new Promise(setImmediate);
 assert.match(statuses.at(-1),lang==='ar'?/تم الحفظ؛ جارٍ/:/Saved; refreshing/);
 refresh.resolve(false);await first;
 assert.match(statuses.at(-1),lang==='ar'?/لا تكرر الحفظ/:/do not repeat/);
 assert.equal(context.busy,false);assert.equal(root.dataset.saving,undefined);
 context.api=async()=>{throw new Error('conflict');};
 await assert.rejects(context.save('move_card'),/conflict/);
 assert.match(statuses.at(-1),/conflict/);assert.equal(context.busy,false);
 context.api=async()=>({id:15});context.load=async()=>true;
 await context.save('move_card');assert.equal(statuses.at(-1),'Saved');
}
function testTile(){
 let click,selected='',navigations=0;
 const context=vm.createContext({window:{getSelection:()=>selected}});
 vm.runInContext(section('function makeTileClickable(', 'function boardGalleryTile('),context);
 const tile={classList:{add(){}},addEventListener:(name,fn)=>{assert.equal(name,'click');click=fn;}};
 context.makeTileClickable(tile,{click:()=>navigations++});
 click({target:{closest:()=>null}});assert.equal(navigations,1);
 click({target:{closest:()=>true}});assert.equal(navigations,1); // menu/star/link
 selected='customer';click({target:{closest:()=>null}});assert.equal(navigations,1);
}
function testCardFrame(){
 let frame,timeout;
 const feedback={hidden:true,children:[],replaceChildren(...children){this.children=children;}};
 function element(tag,cls,text){
  return {tag,text,hidden:false,title:'Card details',listeners:{},attributes:{},setAttribute(k,v){this.attributes[k]=v;},
   addEventListener(k,fn){this.listeners[k]=fn;},replaceWith(next){frame=next;}};
 }
 frame=element('iframe');
 const cardDialog={open:true,querySelector:s=>s==='iframe'?frame:feedback};
 const context=vm.createContext({cardDialog,el:element,wsText:(ar,en)=>en,button:(text,click)=>({text,click}),theme:'dark',localizedUrl:x=>x,
  setTimeout:fn=>{timeout=fn;return 1;},clearTimeout:()=>{}});
 vm.runInContext(section('let cardLoadTimer;', 'function openCard(id)'),context);
 context.loadCardFrame(15);
 assert.equal(frame.hidden,true);assert.equal(feedback.hidden,false);assert.match(feedback.children[0].text,/Loading/);
 timeout();assert.match(feedback.children[0].text,/Unable to load/);
 const old=frame;feedback.children[1].click();assert.notEqual(frame,old);
 old.listeners.error();assert.match(feedback.children[0].text,/Loading/); // stale attempt must not replace current status
 frame.contentDocument={body:{classList:{contains:()=>false}}};frame.listeners.load();
 assert.match(feedback.children[0].text,/Unable to load/);
 feedback.children[1].click();frame.contentDocument={body:{classList:{contains:v=>v==='cpo-task-embed'}}};frame.listeners.load();
 assert.equal(feedback.hidden,true);assert.equal(frame.hidden,false);
}
(async()=>{testTile();testCardFrame();await testLanguage('en');await testLanguage('ar');console.log('PASS: tile actions, iframe loading/failure/retry, EN/AR pending, duplicate prevention, acknowledged write + failed refresh, rejected write, success.');})().catch(e=>{console.error(e);process.exitCode=1;});
