(() => {
'use strict';
const root=document.getElementById('cpfc');
if(!root)return;
let data=JSON.parse(document.getElementById('cpfc-data').textContent);
const ar=data.ar, t=(en,arabic)=>ar?arabic:en;
const esc=v=>String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const icon=name=>name?'<i class="fas fa-'+name+'" aria-hidden="true"></i>':'';
const nf=new Intl.NumberFormat('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
function money(value,cur) {
    return value==null?'—':'<bdi dir="ltr" class="fc-money">'+nf.format(Math.abs(value)<.005?0:value)+' <small>'+esc(cur)+'</small></bdi>';
}
const compact=matchMedia('(max-width: 960px)');
let menu=!compact.matches, query='', filter='', currency='', account='', expanded=0, days=7;
const labels={
    overview:['th-large',t('Overview','نظرة عامة')],bank:['university',t('Bank & cash accounts','البنوك والخزائن')],
    funds:['hand-holding-usd',t('Receive & allocate','استلام وتخصيص الأموال')],receipts:['receipt',t('Customer payments','سندات القبض')],
    entry:['exchange-alt',t('Expenses & adjustments','المصروفات والتسويات')],office:['building',t('Office expenses','مصروفات المكتب')],
    clients:['users',t('Customer accounts','خزائن العملاء')],suppliers:['industry',t('Supplier workspaces','مساحات الموردين')],
    bills:['file-invoice-dollar',t('Supplier invoices','فواتير الموردين')],boards:['columns',t('Projects & Boards','المشاريع واللوحات')],
    shipping:['ship',t('Shipments','الشحنات')],invoices:['file-invoice',t('Customer invoices','فواتير العملاء')],
    reports:['chart-bar',t('Financial reports','التقارير المالية')],statement:['list-alt',t('Orders & payments','الطلبيات والدفعات')],
    balance:['wallet',t('Account statement','كشف الحساب')],review:['check-double',t('Review transactions','مراجعة الحركات')],
    lines:['list-ul',t('All transactions','كل الحركات')],customers:['address-book',t('Customer Center','مركز العملاء')]
};
const section=()=>['clients','reports'].includes(location.hash.slice(1))?location.hash.slice(1):'overview';
function url(key,params={}) {
    if(!data.links[key])return '';
    const u=new URL(data.links[key],location.origin);
    if(u.origin!==location.origin)return '';
    if(key==='suppliers')u.searchParams.set('view','suppliers');
    if(key==='review')u.searchParams.set('view','board_cash');
    if(ar)u.searchParams.set('lang','ar_SA');
    for(const [k,v] of Object.entries(params))u.searchParams.set(k,v);
    return esc(u.pathname+u.search);
}
function link(key,params={},cls='',text='',glyph=null) {
    const dest=url(key,params);
    if(!dest)return '';
    return '<a class="'+cls+'" href="'+dest+'">'+icon(glyph??labels[key][0])+(text||labels[key][1])+'</a>';
}
function btn(id,label,glyph='',cls='') {
    return '<button type="button" data-do="'+id+'" class="'+cls+'">'+icon(glyph)+label+'</button>';
}
function navigation(){
    const item=key=>['overview','clients','reports'].includes(key)?
        '<a href="#'+key+'" '+(section()===key?'aria-current="page"':'')+'>'+icon(labels[key][0])+labels[key][1]+'</a>':link(key);
    const group=(label,keys)=>{
        const rows=keys.map(item).join('');
        return rows?'<h3>'+label+'</h3>'+rows:'';
    };
    return '<div class="fc-brand">'+icon('wallet')+'<strong>China Planet</strong>'+btn('menu',t('Close','إغلاق'),'times','fc-mobile')+'</div>'+
        group(t('Finance','المالية'),['overview','bank','funds','receipts','entry','office'])+
        group(t('Accounts','الحسابات'),['clients','invoices','suppliers','bills'])+
        group(t('Operations','العمليات'),['boards','shipping','customers','reports']);
}
const empty=text=>'<p class="fc-empty">'+text+'</p>';
const fail=()=>empty(t('Data unavailable.','تعذّر تحميل البيانات.')+' '+btn('refresh',t('Retry','إعادة المحاولة'),'sync-alt'));
const opt=(val,title,selected)=>'<option value="'+esc(val)+'"'+(selected?' selected':'')+'>'+esc(title)+'</option>';
const metric=(title,value,style,ico)=>'<div class="fc-card '+style+'"><span>'+icon(ico)+title+'</span><strong>'+value+'</strong></div>';
function activity(a){
    const end=Number(data.asof.slice(-2)), start=days===7?Math.max(1,end-6):1;
    const points=[];
    for(let i=start;i<=end;i++)points.push({day:i,...(a.days[i]||{in:0,out:0})});
    const max=Math.max(...points.flatMap(p=>[p.in,p.out]));
    const intro='<header><h2>'+t('Account activity','حركة الحساب')+'</h2>'+btn('days',days===7?t('Full month','الشهر كاملًا'):t('Last 7 days','آخر ٧ أيام'),'calendar-alt')+'</header>';
    if(!max)return intro+empty(t('No entries in this period.','لا توجد حركات في الفترة المحددة.'));
    const label=(p)=>p.day+' · '+t('In','وارد')+' '+nf.format(p.in)+' · '+t('Out','صادر')+' '+nf.format(p.out);
    const bars=points.map((p,i)=>'<button class="fc-day" type="button" data-day="'+esc(label(p))+'" aria-label="'+esc(label(p))+'">'+
        '<span><i style="height:'+100*p.in/max+'%"></i><i style="height:'+100*p.out/max+'%"></i></span><small>'+
        (points.length<13||i%5===0?p.day:'')+'</small></button>').join('');
    return intro+'<div class="fc-key"><span>'+t('In','وارد')+'</span><span>'+t('Out','صادر')+'</span><bdi>'+esc(a.currency)+'</bdi></div>'+
        '<div class="fc-bars" dir="ltr">'+bars+'</div><output id="fc-point">'+t('Day','يوم')+' '+esc(label(points[points.length-1]))+'</output>';
}
function treasury(){
    if(data.bank===null)return '';
    if(data.bank===false)return fail();
    if(!data.bank.length)return '<section class="fc-panel"><h2>'+labels.bank[1]+'</h2>'+empty(t('No open accounts.','لا توجد حسابات مفتوحة.'))+'</section>';
    const a=data.bank.find(x=>String(x.id)===account)||data.bank.find(x=>x.currency===data.currency)||data.bank[0];
    account=String(a.id);
    const amt=n=>money(n,a.currency);
    const select='<label>'+t('Treasury account','حساب الخزنة')+'<select id="fc-account">'+data.bank.map(x=>opt(x.id,x.name+' · '+x.currency,x.id===a.id)).join('')+'</select></label>';
    const lines=a.recent.map(line=>{
        const isIn=line.amount>=0, kind=isIn?t('Credit','وارد'):t('Debit','صادر');
        return '<a class="fc-transaction" href="'+url('line',{rowid:line.id,account:a.id})+'"><span class="fc-symbol '+(isIn?'in':'out')+'">'+
            icon(isIn?'arrow-down':'arrow-up')+'</span><span>'+kind+' <bdi>#'+line.id+'</bdi><small>'+esc(line.date)+'</small></span><strong class="'+
            (isIn?'in':'out')+'">'+amt(line.amount)+'</strong></a>';
    }).join('');
    return '<div class="fc-strip">'+select+'<span>'+t('Month to date, including transfers','من أول الشهر حتى التاريخ المحدد، شامل التحويلات')+'</span></div>'+
        '<section class="fc-metrics">'+metric(t('Account balance','رصيد الحساب'),amt(a.balance),'primary','wallet')+
        metric(t('Money in','إجمالي الوارد'),amt(a.in),'in','arrow-down')+metric(t('Money out','إجمالي الصادر'),amt(a.out),'out','arrow-up')+
        metric(t('Net movement','صافي الحركة'),amt(a.in-a.out),'net','exchange-alt')+'</section>'+
        '<div class="fc-split"><section class="fc-panel"><header><h2>'+t('Recent transactions','آخر الحركات')+'</h2>'+
        link('lines',{search_account:a.id},'','', 'list-ul')+'</header>'+(lines?'<div class="fc-ledger">'+lines+'</div>':empty(t('No entries yet.','لا توجد حركات بعد.')))+'</section>'+
        '<section class="fc-panel">'+activity(a)+'</section></div>';
}
function customerActions(c){
    const id={socid:c.id};
    return '<div class="fc-actions">'+link('balance',id)+link('statement',{customer:c.id})+(c.active?link('entry',id)+link('funds',id):'')+
        (data.workspaces.includes(c.id)?link('boards',{customer:c.id}):'')+link('review',id)+link('shipping',id)+link('invoices',id)+'</div>';
}
const fields=[
    ['available',t('Available','المتاح')],['obligations',t('Commitments','الالتزامات')],
    ['unpaid_invoices',t('Unpaid invoices','فواتير غير مدفوعة')],['overdue',t('Overdue invoices','فواتير متأخرة')],
    ['required_funding',t('Funding gap','فرق التغطية')],['supplier_remaining',t('Supplier commitments','التزامات الموردين')],
    ['future_services',t('Future services','خدمات متوقعة')]
];
function breakdown(values,code){
    return '<dl class="fc-breakdown">'+fields.map(([k,label])=>'<div><dt>'+label+'</dt><dd>'+money(values[k]??0,code)+'</dd></div>').join('')+'</dl>';
}
function customerRows(){
    const p=data.portfolio;
    const rows=p.customers.filter(c=>c.name.toLowerCase().includes(query.trim().toLowerCase())||String(c.id)===query.trim())
        .filter(c=>!currency||c.balances[currency])
        .map(c=>({c,entries:Object.entries(c.balances).filter(([code])=>!currency||code===currency)}))
        .filter(({entries})=>!filter||entries.some(([,v])=>filter==='late'?v.lateCount>0:v.required_funding>.005))
        .sort((a,b)=>Number(b.c.late>0)-Number(a.c.late>0)||a.c.name.localeCompare(b.c.name));
    const count=root.querySelector('#fc-count');
    if(count)count.textContent=String(rows.length);
    const preview=section()==='overview';
    const shown=preview?rows.slice(0,5):rows;
    const html=shown.map(({c,entries})=>{
        const values=k=>entries.map(([code,v])=>money(v[k]||0,code)).join('')||'—';
        const opened=c.id===expanded;
        return '<article class="fc-person"><div class="fc-summary"><button type="button" data-person="'+c.id+'" aria-expanded="'+opened+'">'+
            icon(opened?'chevron-up':'chevron-down')+'<bdi>'+esc(c.name)+'</bdi></button>'+
            '<div data-label="'+fields[0][1]+'">'+values('available')+'</div>'+
            '<div data-label="'+fields[3][1]+'" class="'+(c.late?'out':'')+'">'+values('overdue')+'</div>'+
            '<div data-label="'+fields[4][1]+'">'+values('required_funding')+'</div>'+
            link('balance',{socid:c.id},'fc-open',t('Statement','كشف الحساب'),'list-alt')+'</div>'+
            (opened?'<div class="fc-detail">'+customerActions(c)+entries.map(([code,v])=>breakdown(v,code)).join('')+
            '<p>'+t('Estimated funds in USD','الرصيد التقريبي بالدولار')+' '+money(c.usd,'USD')+'</p></div>':'')+'</article>';
    }).join('');
    return html?'<div class="fc-summary fc-head"><span>'+t('Customer','العميل')+'</span><span>'+fields[0][1]+'</span><span>'+fields[3][1]+'</span><span>'+fields[4][1]+'</span><span></span></div>'+html:empty(t('No customers match these filters.','لا يوجد عملاء بهذه الاختيارات.'));
}
function customerPanel(){
    if(!data.portfolio)return fail();
    const p=data.portfolio;
    const currencies=Object.keys(p.totals);
    if(!currencies.includes(currency))currency='';
    return '<section class="fc-panel fc-client-panel"><header><h2>'+labels.clients[1]+' <small id="fc-count" aria-live="polite"></small></h2>'+
        (section()==='overview'?'<a href="#clients">'+t('See all','عرض الكل')+' '+icon(ar?'arrow-left':'arrow-right')+'</a>':link('entry'))+'</header>'+
        '<div class="fc-search"><label>'+icon('search')+'<input type="search" id="fc-search" placeholder="'+t('Search by customer name or number','ابحث باسم العميل أو رقمه')+'" aria-label="'+t('Customer search','بحث العملاء')+'" value="'+esc(query)+'"></label>'+
        '<select aria-label="'+t('Currency','العملة')+'" id="fc-currency">'+opt('',t('All currencies','كل العملات'),!currency)+currencies.map(c=>opt(c,c,c===currency)).join('')+'</select>'+
        '<select aria-label="'+t('Status','الحالة')+'" id="fc-filter">'+opt('',t('All accounts','كل الحسابات'),!filter)+opt('late',t('Overdue invoices','فواتير متأخرة'),filter==='late')+opt('gap',t('Funding gap','فرق تغطية'),filter==='gap')+'</select></div>'+
        '<div id="fc-rows"></div><p class="fc-note">'+t('The funding gap covers commitments. Open Statement for the invoice balance.','فرق التغطية يخص الالتزامات. افتح كشف الحساب لمراجعة المتبقي على الفواتير.')+
        (data.links.statement?t(' For confirmed orders and posted cash movements, expand the customer and choose Orders &amp; payments.',' للطلبيات المؤكدة والحركات النقدية المُرحّلة، افتح تفاصيل العميل واختر «الطلبيات والدفعات».'):'')+'</p></section>';
}
function reports(){
    const p=data.portfolio;
    if(!p)return fail();
    const totals=Object.entries(p.totals);
    const count=key=>totals.reduce((n,[,v])=>n+(v[key]||0),0);
    const report=totals.map(([code,v])=>'<section class="fc-panel"><h2>'+esc(code)+'</h2>'+breakdown(v,code)+'</section>').join('');
    return '<div class="fc-metrics">'+metric(t('Customers','العملاء'),p.customers.length,'primary','users')+
        metric(t('Open invoices','الفواتير المفتوحة'),count('openCount'),'net','file-invoice')+
        metric(t('Late invoices','الفواتير المتأخرة'),count('lateCount'),'out','clock')+
        metric(t('Customers with overdue invoices','عملاء بفواتير متأخرة'),p.customers.filter(c=>c.late>0).length,'out','user-clock')+'</div>'+
        '<section class="fc-panel"><header><h2>'+t('Customer funds by currency','أموال العملاء حسب العملة')+'</h2>'+
        btn('print',t('Print report','طباعة التقرير'),'print')+'</header><p>'+t('Customers with a funding gap','عملاء لديهم فرق تغطية')+' '+
        p.customers.filter(c=>Object.values(c.balances).some(v=>v.required_funding>.005)).length+'</p><p>'+
        t('Estimated balance at current rates','الرصيد التقديري بالأسعار الحالية')+' '+(p.usd===null?t('Missing exchange rates','أسعار التحويل غير مكتملة'):money(p.usd,'USD'))+'</p></section>'+
        (report||empty(t('No customer transactions.','لا توجد حركات للعملاء.')))+
        (!Array.isArray(data.bank)||!data.bank.length?'':'<section class="fc-panel"><h2>'+labels.bank[1]+'</h2>'+
            data.bank.map(a=>'<a class="fc-transaction" href="'+url('lines',{search_account:a.id})+'"><bdi>'+esc(a.name)+'</bdi><strong>'+money(a.balance,a.currency)+'</strong></a>').join('')+'</section>');
}
function showMenu(){
    root.classList.toggle('fc-menu-open',menu);
    root.querySelector('#fc-side').hidden=!menu;
    root.querySelector('#fc-toggle').setAttribute('aria-expanded',String(menu));
    root.querySelector('#fc-body').inert=compact.matches&&menu;
}
function draw(){
    const saved=root.contains(document.activeElement)?document.activeElement:null;
    const old=saved?.id;
    const start=saved?.selectionStart,end=saved?.selectionEnd;
    const view=section();
    const langUrl=new URL(location.href);
    langUrl.searchParams.set('lang',ar?'en_US':'ar_SA');
    root.innerHTML='<aside id="fc-side" aria-label="'+t('Finance menu','قائمة المالية')+'">'+navigation()+'</aside>'+
        '<button type="button" class="fc-shade" data-do="menu" aria-label="'+t('Close','إغلاق')+'"></button>'+
        '<div id="fc-body"><div class="fc-top"><button id="fc-toggle" aria-controls="fc-side" data-do="menu" aria-label="'+t('Menu','القائمة')+'">'+icon('bars')+'</button>'+
        '<h1>'+(view==='overview'?t('Financial Center','المركز المالي'):labels[view][1])+'</h1>'+
        '<a href="'+esc(langUrl.pathname+langUrl.search+langUrl.hash)+'" class="fc-language">'+(ar?'EN':'عربي')+'</a>'+
        '<span id="fc-sync" role="status"></span>'+btn('refresh','<span class="fc-sr">'+t('Refresh','تحديث')+'</span>','sync-alt')+'</div>'+
        '<div class="fc-main"><div class="fc-toolbar"><label>'+t('As of','حتى تاريخ')+'<input id="fc-date" type="date" value="'+data.asof+'" max="'+data.today+'"></label>'+
        '<div class="fc-actions">'+(view==='overview'?
        link(data.links.funds?'funds':'receipts',{},'fc-positive',data.links.funds?t('Customer receipt','استلام دفعة'):labels.receipts[1],'arrow-down')+
        link('office',{},'fc-negative',t('Office expense','مصروف مكتب'),'plus')+link('entry',{},'fc-neutral',t('Customer entry','حركة عميل'),'exchange-alt'):'<a href="#overview">'+icon('th-large')+labels.overview[1]+'</a>')+
        '</div></div>'+(view==='reports'?reports():(view==='overview'?treasury():'')+customerPanel())+'</div></div>';
    showMenu();
    if(root.querySelector('#fc-rows'))root.querySelector('#fc-rows').innerHTML=customerRows();
    const current=old?document.getElementById(old):saved?.dataset.person?root.querySelector('[data-person="'+saved.dataset.person+'"]'):null;
    if(current){current.focus({preventScroll:true});if(start!=null)current.setSelectionRange(start,end);}
    status();
}
let refreshed=new Date(),pending=false,failures=0,timer;
function status(){
    const el=root.querySelector('#fc-sync');
    el.textContent=failures?t('Offline · retrying','انقطع الاتصال، نحاول مجددًا'):pending?t('Updating…','جارٍ التحديث…'):
        t('Updated ','آخر تحديث ')+refreshed.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'});
    el.classList.toggle('out',!!failures);
}
function schedule(){
    clearTimeout(timer);
    timer=setTimeout(()=>refresh(false),Math.min(300000,45000*2**failures));
}
async function refresh(manual){
    if(pending)return;
    if(!manual&&(document.hidden||document.activeElement?.id==='fc-date'))return schedule();
    const target=new URL(location.href);
    target.hash='';target.searchParams.set('format','snapshot');
    pending=true;status();
    const abort=new AbortController(),deadline=setTimeout(()=>abort.abort(),25000);
    try{
        const response=await fetch(target,{cache:'no-store',credentials:'same-origin',redirect:'manual',signal:abort.signal});
        if(response.type==='opaqueredirect'||[401,403].includes(response.status)||response.status===200&&!response.headers.get('content-type')?.includes('application/json')){
            clearTimeout(timer);location.reload();return;
        }
        if(!response.ok)throw Error('unavailable');
        const next=await response.json();
        if(next.actor!==data.actor||next.entity!==data.entity||next.ar!==data.ar){location.reload();return;}
        failures=0;refreshed=new Date();
        if(JSON.stringify(next)!==JSON.stringify(data)){data=next;draw();}
    }catch(e){failures++;}
    finally{clearTimeout(deadline);pending=false;status();schedule();}
}
root.addEventListener('click',e=>{
    const button=e.target.closest('button');
    if(!button){
        if(compact.matches&&e.target.closest('#fc-side a[aria-current]')){menu=false;showMenu();root.querySelector('#fc-toggle').focus();}
        return;
    }
    const action=button.dataset.do;
    if(action==='menu'){menu=!menu;showMenu();root.querySelector(menu&&compact.matches?'#fc-side button':'#fc-toggle').focus();}
    if(action==='days'){days=days===7?31:7;draw();root.querySelector('[data-do="days"]').focus({preventScroll:true});}
    if(action==='print')window.print();
    if(action==='refresh')refresh(true);
    if(button.dataset.person){
        const id=Number(button.dataset.person);
        expanded=id===expanded?0:id;
        root.querySelector('#fc-rows').innerHTML=customerRows();
        root.querySelector('[data-person="'+id+'"]').focus({preventScroll:true});
    }
});
function showDay(e){
    const el=e.target.closest('[data-day]');
    if(el)root.querySelector('#fc-point').textContent=t('Day ','يوم ')+el.dataset.day;
}
root.addEventListener('pointerover',showDay);
root.addEventListener('focusin',showDay);
root.addEventListener('input',e=>{
    if(e.target.id==='fc-search'){query=e.target.value;root.querySelector('#fc-rows').innerHTML=customerRows();}
});
root.addEventListener('change',e=>{
    const value=e.target.value;
    switch(e.target.id){
    case 'fc-filter': filter=value;break;
    case 'fc-currency':currency=value;break;
    case 'fc-account':account=value;break;
    case 'fc-date':{
        if(!e.target.validity.valid){e.target.reportValidity();return;}
        const u=new URL(location.href);
        if(!value||value===data.today)u.searchParams.delete('asof');else u.searchParams.set('asof',value);
        location.assign(u);return;
    }
    default:return;
    }
    draw();
});
document.addEventListener('keydown',e=>{
    if(e.key==='Escape'&&menu){menu=false;showMenu();root.querySelector('#fc-toggle').focus();}
    if(e.key==='Tab'&&menu&&compact.matches){
        const items=root.querySelectorAll('#fc-side button,#fc-side a'),first=items[0],last=items[items.length-1];
        if(document.activeElement===(e.shiftKey?first:last)){e.preventDefault();(e.shiftKey?last:first).focus();}
    }
});
compact.addEventListener('change',()=>{menu=!compact.matches;showMenu();});
window.addEventListener('hashchange',()=>{
    if(compact.matches)menu=false;
    draw();
    // Keep the finance toolbar below Dolibarr's sticky menu, including wrapped rows.
    window.scrollTo({top:0,behavior:'instant'});
});
window.addEventListener('online',()=>refresh(false));
window.addEventListener('pageshow',e=>{if(e.persisted)refresh(false);});
document.addEventListener('visibilitychange',()=>{if(!document.hidden&&Date.now()-refreshed>45000)refresh(false);});
draw();
schedule();
})();
