// Execute actual account presentation helpers in an isolated synthetic VM.
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),vm=require('node:vm');
const dir=path.join(__dirname,'../../custom/chinaplanetoperations/js');
const account=fs.readFileSync(path.join(dir,'customer_account.js'),'utf8');
const views=require(path.join(dir,'customer_account_presentations.js'));
for(const lang of ['en','ar']){
 const c={lang,print:false,finance_link:{url:'/qa',states:{1:'pending'},reviewed:{}},options:{projects:[{rowid:31,ref:'P31',title:'Sea freight'}],tasks:[{rowid:15,project:31,label:'Order supplier 1'}],supplier_orders:[{rowid:5,project:31,currency:'USD',ref:'PO-DEMO',supplier:'<Vendor>'},{rowid:6,project:32,currency:'USD',ref:'Wrong project',supplier:'X'},{rowid:7,project:31,currency:'CNY',ref:'Wrong currency',supplier:'Y'}]}};
 const r={id:1,payload:{description:'Transfer',date:'2026-12-18',direction:'spent',currency:'USD',amount:'1000',rate:'1',rate_date:'2026-12-18',rate_source:'USD'},scoped_original_minor:'100000',scoped_base_minor:'100000',rounding_minor:'0',running_minor:'900000',allocations:[{project:31,task:15,original_minor:'100000',base_minor:'100000',supplier_order:5}]};
 const s={columns:[],permissions:{},rows:[r]};
 const context=vm.createContext({c,s,t:(en,ar)=>lang==='ar'?ar:en,h:v=>String(v??'').replace(/[<>&"']/g,x=>({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[x])),money:views.money});
 vm.runInContext(account.slice(account.indexOf('function financeState('),account.indexOf('root.innerHTML=')),context);
 const choices=context.supplierOrderOptions(31,'USD',5);
 assert.match(choices,/value="5" selected/);assert.match(choices,/&lt;Vendor&gt;/);assert.doesNotMatch(choices,/Wrong project|Wrong currency/);
 const html=context.details(r);assert.match(html,/PO-DEMO/);assert.match(html,/Order supplier 1/);assert.match(html,lang==='ar'?/بانتظار المراجعة المالية/:/Pending finance review/);assert.doesNotMatch(html,/<details|<Vendor>/);
 for(const view of ['ledger','statement','spending','feed','workspace']){
  const render=views.render(view,s,{lang},context.details);
  assert.match(render,/PO-DEMO/);assert.doesNotMatch(render,/<details/);
 }
}
console.log('M149 EN/AR statement presentation and supplier selection passed');
