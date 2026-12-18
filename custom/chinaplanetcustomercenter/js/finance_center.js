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
    funds:['hand-holding-usd',t('Deposits and reconciliation','العربون ومطابقة الدفعات')],receipts:['receipt',t('Customer payments','سندات القبض')],
    expense:['plus',t('Add expense','إضافة مصروف')],office:['building',t('Office expenses','مصروفات المكتب')],
    clients:['users',t('Customer accounts','حسابات العملاء')],suppliers:['industry',t('Supplier workspaces','مساحات الموردين')],
    bills:['file-invoice-dollar',t('Supplier invoices','فواتير الموردين')],boards:['columns',t('Projects & Boards','المشاريع واللوحات')],
    shipping:['ship',t('Shipments','الشحنات')],invoices:['file-invoice',t('Customer invoices','فواتير العملاء')],
    reports:['chart-bar',t('Financial reports','التقارير المالية')],statement:['list-alt',t('Boards ledger','دفتر حركات اللوحات')],
    account:['list-alt',t('Customer statement','كشف حساب العميل')],balance:['wallet',t('Funds ledger','حركات الرصيد')],review:['check-double',t('Review transactions','مراجعة الحركات')],
    lines:['list-ul',t('All transactions','كل الحركات')],customers:['address-book',t('Customer Center','مركز العملاء')]
};
const section=()=>inAccount()?'account':['clients','reports'].includes(location.hash.slice(1))?location.hash.slice(1):'overview';
function url(key,params={}) {
    if(!data.links[key])return '';
    const u=new URL(data.links[key],location.origin);
    if(u.origin!==location.origin)return '';
    if(key==='suppliers')u.searchParams.set('view','suppliers');
    if(key==='review')u.searchParams.set('view','board_cash');
    if(ar)u.searchParams.set('lang','ar_SA');
    for(const [k,v] of Object.entries(params))u.searchParams.set(k,v);
    if(key==='expense')u.hash='expense';
    return esc(u.pathname+u.search+u.hash);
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
        '<a href="'+home(key)+'" '+(section()===key||(inAccount()&&key==='clients')?'aria-current="page"':'')+'>'+icon(labels[key][0])+labels[key][1]+'</a>':link(key);
    const group=(label,keys)=>{
        const rows=keys.map(item).join('');
        return rows?'<h3>'+label+'</h3>'+rows:'';
    };
    return '<div class="fc-brand">'+icon('wallet')+'<strong>China Planet</strong>'+btn('menu',t('Close','إغلاق'),'times','fc-mobile')+'</div>'+
        group(t('Finance','المالية'),['overview','clients','bank','office'])+
        group(t('Accounts','الحسابات'),['receipts','invoices','suppliers','bills'])+
        group(t('Operations','العمليات'),['boards','shipping','reports']);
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
const inAccount=()=>data.account!=null;
const home=key=>(inAccount()?url('account'):'')+'#'+key;
let ledgerKind='', ledgerCurrency='', ledgerQuery='';
function openAccount(c,cls=''){
    const text=t('Statement','كشف الحساب');
    return data.links.account?link('account',{view:'account',socid:c.id},cls,text,'list-alt'):
        link('balance',{socid:c.id},cls,text,'list-alt');
}
function customerAccount(){
    if(!data.account)return '<div class="fc-toolbar"><a href="'+home('clients')+'">'+labels.clients[1]+'</a></div>'+fail();
    const c=data.account;
    if(location.hash==='#receive'&&canCollect(c))return receiptPanel(c);
    const kinds=accountKinds(c);
    if(!Object.hasOwn(kinds,ledgerKind))ledgerKind='';
    const codes=[...new Set(Object.keys(kinds).flatMap(k=>Array.isArray(c[k])?c[k].map(r=>r.currency):[]))].sort();
    if(!codes.includes(ledgerCurrency))ledgerCurrency='';
    return '<div class="fc-toolbar"><a href="'+home('clients')+'">'+icon(ar?'arrow-right':'arrow-left')+labels.clients[1]+'</a>'+
        '<span class="fc-current">'+t('Current balances','الأرصدة الحالية')+' · <bdi>'+esc(data.today)+'</bdi></span></div>'+
        '<section class="fc-panel fc-identity"><header><h2><bdi>'+esc(c.name)+'</bdi> <small>#'+c.id+'</small></h2></header>'+
        customerActions(c)+'</section><div id="fc-amounts">'+accountAmounts(c)+'</div>'+
        '<section class="fc-panel fc-register"><div class="fc-search"><label>'+icon('search')+
        '<input type="search" id="fc-doc-query" value="'+esc(ledgerQuery)+'" placeholder="'+t('Reference or project','المرجع أو المشروع')+
        '" aria-label="'+t('Search account','بحث في الحساب')+'"></label><select id="fc-kind" aria-label="'+t('Record type','نوع المستند')+'">'+
        opt('',t('All records','كل المستندات'),!ledgerKind)+Object.entries(kinds).map(([key,name])=>opt(key,name,key===ledgerKind)).join('')+
        '</select><select id="fc-unit" aria-label="'+t('Currency','العملة')+'">'+opt('',t('All currencies','كل العملات'),!ledgerCurrency)+
        codes.map(code=>opt(code,code,code===ledgerCurrency)).join('')+'</select></div>'+
        '<div id="fc-documents">'+accountDocuments(c)+'</div></section>';
}
function accountKinds(c){
    const kinds={invoices:t('Invoices','الفواتير')};
    if(c.orders!=null)kinds.orders=t('Confirmed orders','الطلبيات المؤكدة');
    kinds.payments=t('Payment allocations','توزيع الدفعات');
    if(c.cash!=null)kinds.cash=t('Posted Boards entries','حركات اللوحات المُرحّلة');
    return kinds;
}
function accountAmounts(c){
    const totals=Object.entries(c.totals).filter(([code])=>!ledgerCurrency||code===ledgerCurrency);
    const amount=key=>totals.map(([code,v])=>money(v[key],code)).join('');
    if(!totals.length)return empty(t('No invoices in this currency.','لا توجد فواتير بالعملة المحددة.'));
    return '<section class="fc-metrics">'+
        metric(t('Invoice balance due','المتبقي على الفواتير'),amount('remaining'),'primary','file-invoice-dollar')+
        metric(t('Total invoiced','إجمالي الفواتير'),amount('total'),'net','file-invoice')+
        metric(t('Direct payments','دفعات على الفواتير'),amount('direct_paid'),'in','receipt')+
        metric(t('Applied credit','الرصيد المطبّق'),amount('applied_credit'),'net','wallet')+
        '</section><p class="fc-note">'+t('Totals cover all invoices in the selected currency. Order balances and Boards entries are shown separately.',
        'الإجماليات لكل الفواتير بالعملة المحددة. أرصدة الطلبيات وحركات اللوحات معروضة بشكل منفصل.')+'</p>';
}
function accountDocuments(c){
    const kinds=accountKinds(c), keyword=ledgerQuery.trim().toLowerCase();
    const ref=v=>'<bdi>'+esc(v)+'</bdi>';
    const detail=(id,name)=>id&&c.active?link('invoice',{id,socid:c.id},'',ref(name),'file-invoice'):ref(name);
    const heading=t('Reference','المرجع'), total=t('Total','الإجمالي'),paid=t('Paid','المسدد'),due=t('Remaining','المتبقي'),
        amount=t('Amount','المبلغ'),date=t('Date','التاريخ');
    const cols={invoices:[heading,t('Order','الطلبية'),total,paid,due],orders:[heading,t('Invoice','الفاتورة'),total,paid,due],
        payments:[heading,date,t('Applied to','المستند'),amount],cash:[heading,date,t('Movement','الحركة'),amount,t('Finance review','المراجعة المالية')]};
    const byOrder=new Map();
    for(const inv of c.invoices)for(const key of inv.orders){
        if(!byOrder.has(key))byOrder.set(key,[]);
        byOrder.get(key).push(inv);
    }
    const small=s=>'<small>'+s+'</small>';
    const review=t('Needs review','يحتاج مراجعة');
    function cells(key,r,related){
        const sum=money(r.amount,r.currency);
        if(key==='payments')return [ref(r.ref),ref(r.date),detail(r.invoice,r.document)+(r.deposit?small(t('Deposit','دفعة مقدمة')):''),sum];
        if(key==='cash')return [ref(r.ref),ref(r.date),
            (r.direction==='received'?t('Received','وارد'):t('Paid for customer','مدفوع للعميل أو لحسابه'))+
            (r.reversal?small(t('Reversal','قيد عكسي')):r.reversed?small(t('Reversed','تم عكسه')):''),sum,
            ({approved:t('Approved for statement','معتمد للكشف'),pending:t('Pending review','بانتظار المراجعة'),recheck:t('Evidence needs recheck','الإثبات يحتاج مراجعة'),excluded:t('Excluded','مستبعد'),disabled:t('Review disabled','المراجعة معطلة')})[r.review_state]||t('Status unavailable','الحالة غير متاحة')].map((cell,i)=>i===4&&data.links.statement&&Number.isSafeInteger(r.entry_id)&&r.entry_id>0&&['pending','approved','recheck'].includes(r.review_state)?cell+' '+ '<a href="'+url('statement',{customer:c.id,view:'ledger'})+'#review-'+r.entry_id+'">'+t('Open entry','فتح الحركة')+'</a>':cell);
        const bill=key==='invoices';
        const first=bill?detail(r.id,r.ref)+small([r.date?.slice(0,10),r.project].filter(Boolean).map(ref).join(' · ')):
            ref(r.ref)+(r.review?small(review):'');
        const match=bill?(r.orders.map(ref).join(' · ')||(Array.isArray(c.orders)?t('No visible order','لا تظهر طلبية مرتبطة'):'—')):
            related.map(i=>detail(i.id,i.ref)).join(' ')||'—';
        const credit=Number(r.credit)>0?small(t('Credit','رصيد دائن')+' '+money(r.credit,r.currency)):'';
        const late=bill&&r.remaining>0&&r.due_date&&r.due_date!=='0000-00-00'&&r.due_date<data.today;
        return [first,match,money(r.total,r.currency),money(r.paid,r.currency)+(r.applied_credit>0?small(t('Includes credit','منها رصيد')+' '+money(r.applied_credit,r.currency)):''),
            '<strong class="'+(r.remaining>0?'out':r.remaining==null?'':'in')+'">'+money(r.remaining,r.currency)+'</strong>'+credit+
            (bill&&r.review?small(t('Closed · check settlement','مغلقة · راجع التسوية')):late?small(t('Overdue','متأخرة')+' · '+ref(r.due_date)):r.remaining!=null&&Number(r.remaining)===0?small(t('Paid','مسدد')):'')];
    }
    return Object.entries(kinds).filter(([key])=>!ledgerKind||key===ledgerKind).map(([key,name])=>{
        const head='<section class="fc-book" data-book="'+key+'"><h2>'+name;
        if(c[key]===false)return head+'</h2>'+fail()+'</section>';
        const rows=c[key].filter(r=>!ledgerCurrency||ledgerCurrency===r.currency).map(r=>{
            const related=key==='orders'?byOrder.get(r.ref)||[]:[];
            if(keyword&&![r.ref,r.project,r.document,...(r.orders||[]),...related.map(i=>i.ref)].some(v=>v&&String(v).toLowerCase().includes(keyword)))return '';
            return '<div class="fc-doc" role="row">'+cells(key,r,related).map((html,i)=>
                '<div role="cell"><span class="fc-cell-label" aria-hidden="true">'+cols[key][i]+'</span><div>'+html+'</div></div>').join('')+'</div>';
        }).filter(Boolean);
        const note=key==='payments'?t('Each row shows the portion of a payment applied to one document.','كل سطر يوضح الجزء المخصّص من الدفعة لمستند واحد.'):
            key==='cash'?t('Posted ledger entries include pending and approved movements. They do not increase invoice balances; customer publication is controlled separately.','يتضمن السجل الحركات المعلقة والمعتمدة. لا تزيد المتبقي على الفواتير؛ والنشر للعميل له إعداد مستقل.'):'';
        const blank=keyword||ledgerCurrency?t('No matching records.','لا توجد نتائج مطابقة.'):key==='orders'?t('No confirmed orders.','لا توجد طلبيات مؤكدة.'):t('No records.','لا توجد حركات.');
        return head+' <small>'+rows.length+'</small></h2>'+(note?'<p>'+note+'</p>':'')+(rows.length?
            '<div role="table" aria-label="'+name+'"><div role="row" class="fc-doc fc-doc-heading">'+cols[key].map(title=>'<div role="columnheader">'+title+'</div>').join('')+
            '</div>'+rows.join('')+'</div>':empty(blank))+'</section>';
    }).join('');
}
function canCollect(c){
    return !!(c.active&&data.links.account&&data.links.collect);
}
function receive(c){
    if(!canCollect(c))return '';
    const destination=inAccount()?'#receive':url('account',{view:'account',socid:c.id})+'#receive';
    return '<a class="fc-positive" href="'+destination+'">'+icon('arrow-down')+t('Receive payment','استلام دفعة')+'</a>';
}
function receiptPanel(c){
    const invoices=c.invoices.filter(x=>!x.review&&Number(x.remaining)>0&&Number(x.id)>0);
    const rows=invoices.map(x=>'<div class="fc-pay-row"><div><bdi>'+esc(x.ref)+'</bdi>'+
        (x.project?'<small><bdi>'+esc(x.project)+'</bdi></small>':'')+'</div>'+
        '<div><small>'+t('Remaining','المتبقي')+'</small>'+money(x.remaining,x.currency)+'</div>'+
        link('collect',{id:x.id},'',t('Open invoice','فتح الفاتورة'),'file-invoice')+'</div>').join('');
    return '<section class="fc-panel" id="fc-receive"><header><h2>'+t('Receive payment','استلام دفعة')+' · <bdi>'+esc(c.name)+'</bdi></h2>'+
        '<a href="#statement">'+t('Back to statement','العودة للكشف')+'</a></header>'+
        (rows?'<p>'+t('Open the invoice and choose Enter payment. Check existing payments first.','افتح الفاتورة وراجع الدفعات المسجلة، ثم اختر تسجيل دفعة.')+'</p>'+rows:
            empty(t('No open invoices with a balance to collect.','لا توجد فواتير مفتوحة بمبلغ متبقٍ للتحصيل.')))+
        (data.links.funds?'<div class="fc-actions">'+link('funds',{socid:c.id,view:'tools'},'',t('Deposits and reconciliation','العربون ومطابقة الدفعات'),'sliders-h')+'</div>':'')+
        '</section>';
}
function customerActions(c){
    const id={socid:c.id};
    const daily=receive(c)+(c.active?link('expense',{customer:c.id}):'')+
        (data.workspaces.includes(c.id)?link('boards',{customer:c.id},'',t('Customer board','لوحة العميل')):'');
    const more=link('statement',{customer:c.id})+(data.links.account?link('balance',id):'')+
        link('review',id)+link('shipping',id)+
        (c.active?link('funds',{...id,view:'tools'}):'');
    return '<div class="fc-actions fc-daily">'+daily+(more?'<details id="fc-shortcuts"><summary>'+t('More tools','أدوات إضافية')+
        '</summary><div class="fc-actions">'+more+'</div></details>':'')+'</div>';
}
const fields=[
    ['available',t('Available','المتاح')],['obligations',t('Commitments','الالتزامات')],
    ['unpaid_invoices',t('Unpaid invoices','فواتير غير مدفوعة')],['overdue',t('Overdue invoices','فواتير متأخرة')],
    ['required_funding',t('Funding gap','فرق التغطية')],['supplier_remaining',t('Supplier commitments','التزامات الموردين')],
    ['future_services',t('Future services','خدمات متوقعة')]
];
function breakdown(values,code,expanded=false){
    const rows=expanded?fields.filter(([k])=>!['available','overdue','required_funding'].includes(k)):fields;
    return '<dl class="fc-breakdown">'+rows.map(([k,label])=>'<div><dt>'+label+'</dt><dd>'+money(values[k]??0,code)+'</dd></div>').join('')+'</dl>';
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
            openAccount(c,'fc-open')+'</div>'+
            (opened?'<div class="fc-detail">'+customerActions(c)+entries.map(([code,v])=>breakdown(v,code,true)).join('')+
            (!currency&&entries.length>1&&c.usd!=null?'<p>'+t('Estimated funds in USD','الرصيد التقريبي بالدولار')+' '+money(c.usd,'USD')+'</p>':'')+'</div>':'')+'</article>';
    }).join('');
    return html?'<div class="fc-summary fc-head"><span>'+t('Customer','العميل')+'</span><span>'+fields[0][1]+'</span><span>'+fields[3][1]+'</span><span>'+fields[4][1]+'</span><span></span></div>'+html:empty(t('No customers match these filters.','لا يوجد عملاء بهذه الاختيارات.'));
}
function customerPanel(){
    if(!data.portfolio)return fail();
    const p=data.portfolio;
    const currencies=Object.keys(p.totals);
    if(!currencies.includes(currency))currency='';
    return '<section class="fc-panel fc-client-panel"><header><h2>'+labels.clients[1]+' <small id="fc-count" aria-live="polite"></small></h2>'+
        (section()==='overview'&&p.customers.length>5?'<a href="#clients">'+t('See all','عرض الكل')+' '+icon(ar?'arrow-left':'arrow-right')+'</a>':'')+'</header>'+
        '<div class="fc-search"><label>'+icon('search')+'<input type="search" id="fc-search" placeholder="'+t('Search by customer name or number','ابحث باسم العميل أو رقمه')+'" aria-label="'+t('Customer search','بحث العملاء')+'" value="'+esc(query)+'"></label>'+
        '<select aria-label="'+t('Currency','العملة')+'" id="fc-currency">'+opt('',t('All currencies','كل العملات'),!currency)+currencies.map(c=>opt(c,c,c===currency)).join('')+'</select>'+
        '<select aria-label="'+t('Status','الحالة')+'" id="fc-filter">'+opt('',t('All accounts','كل الحسابات'),!filter)+opt('late',t('Overdue invoices','فواتير متأخرة'),filter==='late')+opt('gap',t('Funding gap','فرق تغطية'),filter==='gap')+'</select></div>'+
        '<div id="fc-rows"></div><p class="fc-note">'+t('The funding gap covers commitments. Open Statement for the invoice balance.','فرق التغطية يخص الالتزامات. افتح كشف الحساب لمراجعة المتبقي على الفواتير.')+
        (data.links.account?t(' Orders and payments appear with their source documents.',' يعرض الكشف الطلبيات والدفعات مع المستندات المرتبطة بها.'):'')+'</p></section>';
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
    const actionsOpen=root.querySelector('#fc-shortcuts')?.open;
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
        '<div class="fc-main">'+(inAccount()?customerAccount():'<div class="fc-toolbar"><label>'+t('As of','حتى تاريخ')+'<input id="fc-date" type="date" value="'+data.asof+'" max="'+data.today+'"></label>'+
        '<div class="fc-actions">'+(view==='overview'?
        '<a href="#clients" class="fc-positive">'+icon('users')+labels.clients[1]+'</a>'+
        link('office',{},'fc-negative',t('Office expense','مصروف مكتب'),'plus'):'<a href="#overview">'+icon('th-large')+labels.overview[1]+'</a>')+
        '</div></div>'+(view==='reports'?reports():(view==='overview'?treasury():'')+customerPanel()))+'</div></div>';
    showMenu();
    if(root.querySelector('#fc-rows'))root.querySelector('#fc-rows').innerHTML=customerRows();
    if(actionsOpen&&root.querySelector('#fc-shortcuts'))root.querySelector('#fc-shortcuts').open=true;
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
    if(e.target.id==='fc-doc-query'){ledgerQuery=e.target.value;root.querySelector('#fc-documents').innerHTML=accountDocuments(data.account);}
    if(e.target.id==='fc-search'){query=e.target.value;root.querySelector('#fc-rows').innerHTML=customerRows();}
});
root.addEventListener('change',e=>{
    const value=e.target.value;
    switch(e.target.id){
    case 'fc-kind':ledgerKind=value;break;
    case 'fc-unit':ledgerCurrency=value;break;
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
