/* Manual operational account: server owns all calculations, scope and posting. */
(()=>{'use strict';const boot=JSON.parse(document.getElementById('account-config').textContent),s=boot.statement,c=boot.config,root=document.getElementById('cpo-account');const ar=c.lang==='ar',t=(en,arabic)=>ar?arabic:en;const h=v=>String(v??'').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));const money=v=>{let n=BigInt(v||0),neg=n<0n;if(neg)n=-n;return(neg?'−':'')+(n/100n).toLocaleString('en-US')+'.'+String(n%100n).padStart(2,'0')};let pending=null;const storageKey=`cpo-account-command:${c.entity}:${c.user}:${c.customer}`;try{pending=JSON.parse(sessionStorage.getItem(storageKey))}catch{}let busy=false;
function message(v){document.getElementById('account-message').textContent=v;const status=document.querySelector('#finance-review-status');if(status)status.textContent=v;}
const query=new URLSearchParams({customer:c.customer,project:c.project||0,task:c.task||0});const title=c.task?t('Card account','حساب البطاقة'):c.project?t('Project statement','كشف المشروع'):t('Customer board ledger','دفتر حركات العميل');
function financeState(r){const state=c.finance_link?.states?.[r.id];return ({
 approved:t('Approved for statement','معتمد للكشف'),pending:t('Pending finance review','بانتظار المراجعة المالية'),
 recheck:t('Evidence needs recheck','الإثبات يحتاج مراجعة'),excluded:t('Excluded from publication','مستبعد من النشر')
})[state]||t('Review status unavailable','حالة المراجعة غير متاحة');}
function supplierOrderOptions(project,currency,selected=0,allow=true){
 const orders=(c.options?.supplier_orders||[]).filter(o=>Number(o.project)===Number(project)&&o.currency===currency);
 const unavailable=selected&&!orders.some(o=>Number(o.rowid)===Number(selected));
 return '<option value="0">'+h(t('Not a supplier payment','ليس دفعة لمورد'))+'</option>'
  +(unavailable?'<option selected disabled value="'+Number(selected)+'">'+h(t('Linked order unavailable — review','الطلبية المرتبطة غير متاحة — راجع الربط'))+'</option>':'')
  +(allow?orders.map(o=>'<option value="'+Number(o.rowid)+'"'+(Number(o.rowid)===Number(selected)?' selected':'')+'>'+h(o.ref+' · '+o.supplier)+'</option>').join(''):'');
}
function supplierOrderLabel(l){
 const order=(c.options?.supplier_orders||[]).find(o=>Number(o.rowid)===Number(l.supplier_order));
 return order?order.ref+' · '+order.supplier:(l.supplier_order?t('Linked supplier order','طلبية مورد مرتبطة'):'');
}
function allocationLabel(l){
 const project=(c.options?.projects||[]).find(p=>Number(p.rowid)===Number(l.project));
 const task=(c.options?.tasks||[]).find(p=>Number(p.rowid)===Number(l.task)&&Number(p.project)===Number(l.project));
 return (l.project?(project?project.ref+' · '+project.title:t('Project','مشروع')+' #'+Number(l.project)):t('Customer unallocated','غير مخصص للعميل'))+(l.task?' / '+(task?task.label:t('Card','بطاقة')+' #'+Number(l.task)):'');
}
function voucher(r){
 if(c.print || !s.permissions.export || r.partial || r.status!=='posted' || r.reversed || r.reversal_of)return '';
 const p=r.payload;
 const name=p.kind==='refund'?t('Refund','رد مبلغ'):p.direction==='received'?t('Receipt','سند قبض'):t('Payment','سند صرف');
 const doc={customer:true,company:c.companyName,account:s.customer.nom,day:p.date,title:name+' #'+r.id,
  label:[p.description,p.reference].filter(Boolean).join(' · '),amount:money(r.scoped_original_minor)+' '+p.currency};
 return '<button type="button" data-voucher="'+h(JSON.stringify(doc))+'">'+t('Print voucher','طباعة السند')+' A4</button>';
}
function details(r){const p=r.payload;return `<div class="account-entry"><header><h3>${h(p.description)}</h3><strong>${p.direction==='received'?'+':'−'}${money(r.scoped_base_minor)} USD</strong></header><p>${h(p.date)} · ${h(p.reference||'—')} ${p.kind==='refund'?' · '+t('Customer refund','رد مبلغ للعميل'):''} ${r.reversal_of?' · '+t('Reversal of','عكس القيد')+' #'+r.reversal_of:''}${r.reversed?' · '+t('Reversed','تم عكسه'):''}</p>${!c.print&&c.finance_link?.url?`<p class="account-finance-state">${h(financeState(r))}</p>`:``}<section class="account-record-detail" aria-label="${t('Details','التفاصيل')}"><dl><dt>${t('Scoped original','المبلغ المخصص')}</dt><dd>${money(r.scoped_original_minor)} ${h(p.currency)}</dd><dt>${r.partial?t('Visible allocation amount','المبلغ المخصص الظاهر'):t('Source original amount','أصل العملية')}</dt><dd>${h(p.amount)} ${h(p.currency)}</dd><dt>${t('Locked FX','سعر الصرف المثبت')}</dt><dd>1 ${h(p.currency)} = ${h(p.rate)} USD</dd><dt>${t('Rate date / source','تاريخ ومصدر السعر')}</dt><dd>${h(p.rate_date)} · ${h(p.rate_source)}</dd><dt>${t('Rounding adjustment (cents)','فرق التقريب بالسنت')}</dt><dd>${h(r.rounding_minor)}</dd><dt>${t('Statement running balance USD','الرصيد الجاري للكشف بالدولار')}</dt><dd>${money(r.running_minor||0)}</dd>${s.columns.map(col=>`<dt>${h(col.label)}</dt><dd>${h(p.custom?.[col.rowid]||'—')}</dd>`).join('')}</dl></section><section class="account-allocation-list"><h4>${t('Allocations','التخصيصات')}</h4>${r.allocations.map(l=>`<div class="account-allocation-line"><span>${h(allocationLabel(l))}${l.supplier_order?`<small class="account-supplier-label">${h(t('Supplier payment','دفعة مورد')+' · '+supplierOrderLabel(l))}</small>`:''}</span><bdi>${money(l.original_minor)} ${h(p.currency)}${p.currency!=='USD'?' / '+money(l.base_minor)+' USD':''}</bdi></div>`).join('')}</section>${!c.print&&!r.reversal_of&&!r.partial&&!r.allocations.some(l=>l.supplier_restricted)?`<div class="account-actions">${voucher(r)}${s.permissions.reallocate&&!r.reversed?`<button data-reallocate="${r.id}">${t('Reallocate','إعادة التخصيص')}</button>`:''}${s.permissions.post&&c.finance_link?.url&&!r.reversed?`<button data-review-finance="${r.id}">${c.finance_link.reviewed[r.id]===r.version?t('Finance review','مراجعة المالية'):t('Review for Finance','مراجعة للنشر في المالية')}</button>`:''}${s.permissions.post?`${r.reversed?'':`<button data-correct="${r.id}">${t('Edit / Correct','تعديل / تصحيح')}</button>`}<button data-cancel-entry="${r.id}">${r.reversed?t('Cancel legacy reversal pair','إلغاء القيد وعكسه السابق'):t('Cancel entry','إلغاء القيد')}</button>`:''}</div>`:''}${r.partial?`<small>${t('Partial allocation view. Review the complete customer statement to change this entry.','عرض تخصيص جزئي. افتح كشف العميل الكامل لتعديل القيد.')}</small>`:''}</div>`;}
const unpaidTotals={};if(Array.isArray(s.invoices)&&!s.invoices_unavailable){for(const inv of s.invoices){const rem=Number(inv.remaining||0);if(rem>0){const cur=inv.currency||'USD';unpaidTotals[cur]=(unpaidTotals[cur]||0)+rem;}}}
const unpaidFmt=new Intl.NumberFormat('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const unpaidText=Object.keys(unpaidTotals).length?Object.entries(unpaidTotals).map(([cur,v])=>`${unpaidFmt.format(v)} ${h(cur)}`).join(' · '):'0.00 USD';
const unpaidCard=!Array.isArray(s.invoices)||s.invoices_unavailable?'':`<div class="account-unpaid-card"><span>${t('Unpaid invoices','فواتير مستحقة')}</span><strong class="unpaid" style="color:#b7791f">${unpaidText}</strong></div>`;
root.innerHTML=`<header class="account-top"><a href="boards.php">◉ China Planet · ${t('Boards','البوردز')}</a><span>${t('Internal finance · Manual ledger','مالية داخلية · سجل يدوي')}</span></header><nav class="account-path"><a href="account.php?customer=${c.customer}">${h(s.customer.nom)}</a>${c.project?' / '+t('Project','مشروع')+' #'+c.project:''}${c.task?' / '+t('Card','بطاقة')+' #'+c.task:''}</nav><section class="account-heading"><h1>${title}</h1><p>${h(s.customer.nom)} · ${s.order_balances?t('Confirmed orders and posted cash movements','الطلبيات المؤكدة والحركات النقدية المرحّلة'):t('Posted cash movements only · Base USD','حركات الأموال المرحلة فقط · العملة الأساسية USD')}</p></section><div class="account-note">${t('Customer paid minus paid for customer = cash balance. Drafts do not affect balances.','دفع العميل ناقص المدفوع عنه يساوي الرصيد النقدي. المسودات لا تؤثر في الرصيد.')}</div><section class="account-totals"><div><span>${t('Cash balance','الرصيد النقدي')}</span><strong>${money(s.balance_minor)} USD</strong></div><div><span>${t('Received','المستلم')}</span><strong class="received">${money(s.received_minor)} USD</strong></div><div><span>${t('Paid for customer','المدفوع عن العميل')}</span><strong class="spent">${money(s.spent_minor)} USD</strong></div>${unpaidCard}${!c.project?`<div><span>${t('Unallocated funds','الأموال غير المخصصة')}</span><strong>${money(s.unallocated_minor)} USD</strong></div>`:''}</section><p class="account-original">${t('Net original-currency movements','صافي الحركات بالعملة الأصلية')}: ${Object.entries(s.original_balances).map(([cur,v])=>money(v)+' '+h(cur)).join(' · ')||'—'}</p><div class="account-actions screen-only">${!c.print&&s.permissions.edit?`<button id="add-record">${t('Other entries & splits','حركات أخرى وتقسيم المبالغ')}</button><button id="add-column">+ ${t('Text column','عمود نصي')}</button>`:''}${!c.print&&s.permissions.export?`<a class="account-button" href="account.php?${query}&format=xlsx">Excel XLSX</a><a class="account-button" href="account.php?${query}&format=print">${t('Print / Save PDF','طباعة / حفظ PDF')}</a>`:''}${!c.print&&c.finance_link?.url?`<a class="account-button" href="${h(c.finance_link.url)}">${t('Review transactions','مراجعة الحركات')}</a>`:''}${!c.print&&pending?`<button id="retry-save">${t('Retry previous save','إعادة محاولة الحفظ السابق')}</button>`:''}${c.print?`<button onclick="window.print()">${t('Print / Save PDF','طباعة / حفظ PDF')}</button>`:''}</div><div id="account-view-controls" class="screen-only"></div><div id="account-presentation"></div>${!c.print?`<section class="account-drafts screen-only"><h2>${t('Drafts — excluded from balances','المسودات — خارج الرصيد')}</h2>${s.drafts.map(r=>`<article id="draft-${Number(r.id)}"><b>${h(r.payload.description)}</b><span>${h(r.payload.amount)} ${h(r.payload.currency)}</span>${!r.partial&&s.permissions.edit?`<button data-edit="${r.id}">${t('Edit draft','تعديل المسودة')}</button>`:''}${!r.partial&&s.permissions.post?`<button data-post="${r.id}">${t('Post','ترحيل')}</button><button data-cancel-entry="${r.id}">${t('Cancel draft','إلغاء المسودة')}</button>`:''}</article>`).join('')||`<p>${t('No drafts.','لا توجد مسودات.')}</p>`}</section>`:''}<footer class="account-note">${!c.print?`<a href="account.php?${query}&audit=1">${t('Audit history','سجل المراجعة')}</a><br>`:''}${t('Positive = customer funds held; negative = funds to replenish. FX is USD per original unit, half-up per entry to cents. Historical rates stay fixed. Allocation changes move attribution without moving cash.','الموجب أموال متاحة للعميل والسالب أموال تحتاج للتغطية. سعر الصرف دولار لكل وحدة من العملة الأصلية مع التقريب للسنت. السعر التاريخي ثابت وإعادة التخصيص لا تحرك النقد.')}</footer>`;

const views=CPOAccountPresentations;let selected=s.rows[0]?.id||0,mode=views.normalize(c.view);const viewKey=`cpo-account-view:${c.entity}:${c.user}`;
if(!new URLSearchParams(location.search).has('view'))try{mode=views.normalize(localStorage.getItem(viewKey)||mode);}catch{}
function renderPresentation(){document.getElementById('account-presentation').innerHTML=views.render(c.print?'statement':mode,s,{lang:c.lang,selected},details);}
if(!c.print){const names=[['ledger','Ledger','الجدول'],['statement','Statement','الكشف'],['spending','Spending groups','مجموعات المدفوعات'],['feed','Activity feed','تسلسل الحركات'],['workspace','Workspace','مساحة المراجعة']];document.getElementById('account-view-controls').innerHTML=`<label>${t('Display','طريقة العرض')}<select id="account-view">${names.map(([v,en,arabic])=>`<option value="${v}">${t(en,arabic)}</option>`).join('')}</select></label>`;const select=document.getElementById('account-view');select.value=mode;select.onchange=()=>{mode=views.normalize(select.value);try{localStorage.setItem(viewKey,mode);}catch{}const url=new URL(location.href);url.searchParams.set('view',mode);history.replaceState(null,'',url);renderPresentation();};}
const summary=s.cash_summary;if(summary){const div=document.createElement('div');div.className='account-shortfall';div.innerHTML=`<strong>${h(c.order_labels?.Shortfall || t('Due · funding needed','المطلوب لتغطية المصروفات'))}: ${money(summary.due_minor)} USD</strong><small>${t('Separate original-currency positions','أرصدة العملات الأصلية منفصلة')}: ${Object.entries(summary.currencies).map(([cur,pos])=>`${h(cur)}: ${t('balance','رصيد')} ${money(pos.balance_minor)} · ${t('shortfall','فرق التغطية')} ${money(pos.due_minor)}`).join(' / ')||'—'}</small>`;root.querySelector('.account-totals').after(div);}
// The server computes each balance once. This block never recalculates the ledger.
function installOrderBalances(section, labels) {
    if (!section || !labels || (section.state==='ready' && !section.orders.length && s.invoices?.length)) return;
    const node = (tag, cls, text) => {
        const item = document.createElement(tag);
        if (cls) item.className = cls;
        if (text !== undefined) item.textContent = text;
        return item;
    };
    const link = (path, id, ref) => {
        const item = node(c.print ? 'span' : 'a', '', ref || '#' + id);
        if (!c.print) item.href = c.dol_root + path + (path.includes('/facture/') ? '?facid=' : '?id=') + Number(id);
        item.dir = 'auto';
        return item;
    };
    const panel = node('section', 'order-balances');
    const heading = node('h2', '', labels.Title);
    heading.id = 'customer-order-balances';
    panel.setAttribute('aria-labelledby', heading.id);
    panel.append(heading);
    const cash = node('h2', 'account-cash-title', labels.Cash);
    root.querySelector('.account-heading').after(panel, cash);
    if (section.state !== 'ready' || !section.orders.length) {
        panel.append(node('p', 'order-muted', section.state === 'ready' ? labels.Empty : labels.Unavailable));
        return;
    }
    panel.append(node('p', 'order-muted', labels.Rule));
    for (const order of section.orders) {
        const row = node('article', 'order-position');
        const grid = node('div', 'order-numbers');
        const orderRef = node('div', 'order-ref');
        orderRef.append(node('span', '', labels.Order), link('/commande/card.php', order.id, order.ref));
        grid.append(orderRef);
        const amount = v => {
            const value = node('bdi', '', v === null ? '—' : money(v) + ' ' + order.currency);
            value.dir = 'ltr';
            return value;
        };
        for (const [label, value] of [[labels.Total,order.total_minor],[labels.Paid,order.paid_minor],[labels.Remaining,order.remaining_minor]]) {
            const cell = node('div', 'order-figure');
            cell.append(node('span', '', label));
            if (label === labels.Remaining && order.review) cell.append(node('strong', 'order-review', labels.Review));
            else cell.append(amount(value));
            grid.append(cell);
        }
        row.append(grid);
        if (order.review) {
            const key = {payment:'Payment',invoice:'Invoice',allocation:'Allocation',amount:'Amount'}[order.review];
            row.append(node('p', 'order-muted', labels[key] || labels.Review));
        } else if (order.credit_minor !== '0') {
            const credit = node('p', 'order-credit', labels.Credit + ' ');
            credit.append(amount(order.credit_minor));
            row.append(credit);
        }
        if (order.payments.length) {
            const list = node('details', 'order-payments');
            list.open = !!c.print;
            list.append(node('summary', '', labels.Payments + ' (' + order.payments.length + ')'));
            for (const p of order.payments) {
                const part = node('div', 'order-payment');
                part.append(node('bdi', '', p.date), link('/compta/facture/card.php',p.invoice_id,p.invoice),
                    link('/compta/paiement/card.php',p.id,p.ref), amount(p.minor));
                list.append(part);
            }
            row.append(list);
        }
        panel.append(row);
    }
    const note = root.querySelector('.account-shortfall');
    if (note) {
        const original = root.querySelector('.account-original');
        const currencies = Object.keys(s.cash_summary.currencies);
        // USD is already shown above. For FX keep each original position exactly once.
        original?.remove();
        if (currencies.length === 0 || (currencies.length === 1 && currencies[0] === 'USD')) {
            note.querySelector('small').remove();
        }
        if (s.cash_summary.due_minor === '0') note.querySelector('strong').remove();
        else note.append(node('small', '', labels.Note));
        if (!note.childElementCount) note.remove();
    }
}
installOrderBalances(s.order_balances, c.order_labels);
renderPresentation();

const dialog=document.createElement('dialog');dialog.id='account-editor';root.append(dialog);
const financeToastKey=storageKey+':finance-result';
try{const result=sessionStorage.getItem(financeToastKey);if(result){sessionStorage.removeItem(financeToastKey);message(result==='published'?t('Movement approved for statement.','تم اعتماد الحركة للكشف.'):t('Movement withdrawn from statement.','تم سحب الحركة من الكشف.'));}}catch{}
function uuid(){return crypto.randomUUID?crypto.randomUUID():Array.from(crypto.getRandomValues(new Uint8Array(24)),v=>v.toString(16).padStart(2,'0')).join('');}
async function send(action,data,request=uuid()){
 if(busy)return;if(pending&&request!==pending.request){message(t('Retry the previous save before starting another command.','أعد محاولة الحفظ السابق قبل تنفيذ أمر جديد.'));return;}busy=true;const command={action,data,request};pending=command;try{sessionStorage.setItem(storageKey,JSON.stringify(command))}catch{}root.querySelectorAll('button').forEach(b=>b.disabled=true);message(t('Saving…','جارٍ الحفظ…'));
 try{const response=await fetch(c.api,{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({customer:c.customer,token:c.token,action,payload:JSON.stringify(data),request})});const result=await response.json();if(!response.ok||!result.ok){if(response.status===409||response.status===422||response.status===403){pending=null;sessionStorage.removeItem(storageKey);}throw Error(result.error||'Save failed');}pending=null;sessionStorage.removeItem(storageKey);
 if(action==='save'&&!data.id&&data.direction==='spent'&&Number(result.data?.id)>0){
  history.replaceState(history.state,'',location.pathname+location.search+'#draft-'+Number(result.data.id));
 }
 if(['publish_finance','withdraw_finance'].includes(action)){if(location.hash.startsWith('#review-'))history.replaceState(history.state,'',location.pathname+location.search);try{sessionStorage.setItem(financeToastKey,action==='publish_finance'?'published':'withdrawn')}catch{}}
 location.reload();}catch(e){message(e.message+(pending?' '+t('If the connection failed, retry the previous save before adding another record.','عند تعذر الاتصال أعد محاولة الحفظ السابق قبل إضافة قيد آخر.'):''));
root.querySelectorAll('button').forEach(b=>b.disabled=false);if(pending&&dialog.open&&dialog.querySelector('#finance-review'))dialog.close();if(pending&&!document.getElementById('retry-save')){const b=document.createElement('button');b.id='retry-save';b.textContent=t('Retry previous save','إعادة محاولة الحفظ السابق');b.onclick=()=>send(pending.action,pending.data,pending.request);root.prepend(b);}}finally{busy=false;}
}
function current(id){return [...s.rows,...s.drafts].find(r=>r.id===Number(id));}
const projectOptions=id=>`<option value="0">${t('Customer unallocated','غير مخصص')}</option>`+c.options.projects.map(p=>`<option value="${p.rowid}" ${Number(id)===Number(p.rowid)?'selected':''}>${h(p.ref+' · '+p.title)}</option>`).join('');
function taskOptions(project,id){return `<option value="0">${t('Project only','المشروع فقط')}</option>`+c.options.tasks.filter(x=>x.project===Number(project)).map(x=>`<option value="${x.rowid}" ${Number(id)===x.rowid?'selected':''}>${h(x.label)}</option>`).join('');}
function addLine(line={project:c.project||0,task:c.task||0,amount:''}){const row=document.createElement('div');row.className='allocation-line';row.innerHTML=`<label>${t('Original amount','المبلغ الأصلي')}<input name="line-amount" inputmode="decimal" required value="${h(line.amount??(BigInt(line.original_minor||0)/100n).toString()+'.'+String(BigInt(line.original_minor||0)%100n).padStart(2,'0'))}"></label><label>${t('Project','المشروع')}<select name="line-project">${projectOptions(line.project)}</select></label><label>${t('Card','البطاقة')}<select name="line-task">${taskOptions(line.project,line.task)}</select></label><button type="button" aria-label="${t('Remove allocation','حذف التخصيص')}">×</button>`;row.querySelector('button').onclick=()=>row.remove();row.querySelector('[name=line-project]').onchange=e=>row.querySelector('[name=line-task]').innerHTML=taskOptions(e.target.value,0);if(c.options?.can_link_supplier){
  const label=document.createElement('label');label.className='wide account-supplier-field';
  label.textContent=t('Paid to supplier order (optional)','دفعة لطلبية مورد (اختياري)');
  const select=document.createElement('select');select.name='line-supplier-order';label.append(select);row.append(label);
  const form=dialog.querySelector('form');
  const refresh=(selected=0)=>{
   const allowed=form.elements.direction.value==='spent';
   label.hidden=!allowed;select.disabled=!allowed;
   select.innerHTML=supplierOrderOptions(row.querySelector('[name=line-project]').value,form.elements.currency.value,allowed?selected:0,allowed);
  };
  refresh(Number(line.supplier_order)||0);
  row.querySelector('[name=line-project]').addEventListener('change',()=>refresh());
  row.refreshSupplierOrder=()=>refresh(Number(select.value)||0);
 }
 dialog.querySelector('#account-lines').append(row);}
function quickExpense(){
 if(c.print||!s.permissions.edit||busy||dialog.open)return;
 if(pending){message(t('Retry the previous save first.','أعد محاولة الحفظ السابق أولاً.'));return;}
 const project=Number(c.project)||0,task=Number(c.task)||0;
 dialog.setAttribute('aria-labelledby','expense-title');
 dialog.addEventListener('close',()=>dialog.removeAttribute('aria-labelledby'),{once:true});
 dialog.innerHTML=`<form id="board-expense">
  <header><h2 id="expense-title">${t('Add expense','إضافة مصروف')}</h2>
   <button type="button" data-close aria-label="${t('Close','إغلاق')}">×</button></header>
  <strong><bdi>${h(s.customer.nom)}</bdi></strong>
  <div class="account-fields">
   <label>${t('Amount','المبلغ')}<input name="amount" dir="ltr" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required autofocus></label>
   <label>${t('Currency','العملة')}<select name="currency">${s.currencies.map(code=>`<option ${code==='USD'?'selected':''}>${h(code)}</option>`).join('')}</select></label>
   <label class="wide">${t('Expense description','بيان المصروف')}<input name="description" maxlength="255" required></label>
   <label>${t('Date','التاريخ')}<input name="date" type="date" value="${h(c.today)}" required></label>
   <label>${t('Project','المشروع')}<select name="project" ${project?'disabled':''}>${projectOptions(project)}</select></label>
   ${c.options?.can_link_supplier?`<label class="wide" data-supplier-order>${t('Paid to supplier order (optional)','دفعة لطلبية مورد (اختياري)')}<select name="supplier_order"></select></label>`:''}
   <label class="wide" data-card>${t('Card','البطاقة')}<select name="task" ${task?'disabled':''}></select></label>
   <label data-fx hidden><span></span><input name="rate" dir="ltr" inputmode="decimal" required></label>
   <label data-fx hidden>${t('Rate date','تاريخ سعر الصرف')}<input name="rate_date" type="date" required value="${h(c.today)}"></label>
   <label class="wide" data-fx hidden>${t('Rate source','مصدر سعر الصرف')}<input name="rate_source" maxlength="120" required></label>
   <label class="wide">${t('Reference or shipment number (optional)','المرجع أو رقم الشحنة (اختياري)')}<input name="reference" maxlength="120"></label>
  </div>
  <p>${t('The balance changes only after posting. No bank transfer.','يتغيّر الرصيد بعد الترحيل فقط. لا يتم تحويل أي أموال.')}</p>
  <div role="status" aria-live="polite"></div>
  <div class="account-actions"><button type="button" data-close>${t('Cancel','إلغاء')}</button>
   <button type="submit" class="primary">${t('Save draft','حفظ المسودة')}</button></div>
 </form>`;
 const f=dialog.querySelector('form'),fields=f.elements;
 for(const b of f.querySelectorAll('[data-close]'))b.onclick=()=>dialog.close();
 function cards(){
  fields.task.innerHTML=taskOptions(fields.project.value,task);
  f.querySelector('[data-card]').hidden=fields.task.options.length<2;
 }
 function rates(){
  const code=fields.currency.value,usd=code==='USD';
  for(const label of f.querySelectorAll('[data-fx]')){
   label.hidden=usd;label.querySelector('input').disabled=usd;
  }
  f.querySelector('[data-fx] span').textContent=t('USD per 1 ','دولار لكل 1 ')+code;
  fields.rate.value='';fields.rate_source.value='';
 }
 function supplierOrders(){
  if(!fields.supplier_order)return;
  const previous=Number(fields.supplier_order.value)||0;
  fields.supplier_order.innerHTML=supplierOrderOptions(fields.project.value,fields.currency.value,previous);
 }
 fields.project.onchange=()=>{cards();supplierOrders();};fields.currency.onchange=()=>{rates();supplierOrders();};
 fields.date.onchange=()=>{if(fields.currency.value==='USD')fields.rate_date.value=fields.date.value;};
 cards();rates();supplierOrders();
 if(Number(fields.project.value)!==project||Number(fields.task.value)!==task){
  message(t('This project or card is unavailable. Reload the board.','المشروع أو البطاقة غير متاح. أعد تحميل اللوحة.'));return;
 }
 f.onsubmit=async event=>{
  event.preventDefault();
  const amount=fields.amount.value,currency=fields.currency.value,usd=currency==='USD',date=fields.date.value;
  const status=f.querySelector('[role=status]');
  status.textContent=t('Saving…','جارٍ الحفظ…');
  await send('save',{id:0,version:0,direction:'spent',amount,currency,date,description:fields.description.value,
   rate:usd?'1':fields.rate.value,rate_date:usd?date:fields.rate_date.value,rate_source:usd?'USD':fields.rate_source.value,
   reference:fields.reference.value,custom:{},allocations:[{project:Number(fields.project.value),task:Number(fields.task.value),amount,...(Number(fields.supplier_order?.value)>0?{supplier_order:Number(fields.supplier_order.value)}:{})}]});
  if(pending)dialog.close();
  else status.textContent=document.getElementById('account-message').textContent;
 };
 dialog.showModal();
}
function edit(id=0,mode='save',direction='received'){
 if(pending){message(t('Retry the previous save first.','أعد محاولة الحفظ السابق أولاً.'));return;}
 const r=current(id),p=r?.payload||{date:c.today||new Date().toISOString().slice(0,10),direction,description:'',amount:'',currency:'USD',rate:'1',rate_date:c.today||new Date().toISOString().slice(0,10),rate_source:'Manual',reference:'',custom:{}};
 dialog.innerHTML=`<form id="account-form"><header><h2>${mode==='reallocate'?t('Reallocate posted amount','إعادة تخصيص المبلغ المرحل'):mode==='correct'?t('Correct posted entry','تصحيح القيد المرحل'):id?t('Edit draft','تعديل المسودة'):direction==='spent'?t('Customer expense · draft','مصروف لحساب العميل · مسودة'):t('Customer receipt · draft','قبض من العميل · مسودة')}</h2><button type="button" id="close-editor" aria-label="${t('Close','إغلاق')}">×</button></header><fieldset ${mode==='reallocate'?'disabled':''}><div class="account-fields"><label>${t('Date','التاريخ')}<input name="date" type="date" required value="${h(p.date)}"></label><label>${t('Direction','نوع الحركة')}<select name="direction"><option value="received">${t('Received (+)','مستلم (+)')}</option><option value="spent">${t('Expense for customer (−)','مصروف على حساب العميل (−)')}</option><option value="refund">${t('Customer refund (−)','رد مبلغ للعميل (−)')}</option></select></label><label class="wide">${t('Description','البيان')}<input name="description" maxlength="255" required value="${h(p.description)}"></label><label>${t('Original amount','المبلغ الأصلي')}<input name="amount" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required value="${h(p.amount)}"></label><label>${t('Original currency','العملة الأصلية')}<select name="currency">${s.currencies.map(cur=>`<option ${cur===p.currency?'selected':''}>${h(cur)}</option>`).join('')}</select></label><label><span id="account-rate-label">USD per 1 ${h(p.currency)}</span><input name="rate" inputmode="decimal" required value="${h(p.rate)}" ${p.currency==='USD'?'readonly':''}></label><label>${t('Rate date','تاريخ السعر')}<input name="rate_date" type="date" required value="${h(p.rate_date)}"></label><label>${t('Rate source','مصدر السعر')}<input name="rate_source" required maxlength="120" value="${h(p.rate_source)}"></label><label>${t('Reference','المرجع')}<input name="reference" maxlength="120" value="${h(p.reference)}"></label>${s.columns.map(col=>`<label>${h(col.label)}<input name="custom-${col.rowid}" maxlength="500" value="${h(p.custom?.[col.rowid]||'')}"></label>`).join('')}</div></fieldset><h3>${t('Allocate the original amount once','تخصيص المبلغ الأصلي مرة واحدة')}</h3><p>${t('Split across projects/cards or leave customer funds unallocated. Line amounts must exactly equal the original amount.','وزع على المشروعات والبطاقات أو اترك أموال العميل غير مخصصة. مجموع السطور يجب أن يساوي أصل العملية.')}</p><div id="account-lines"></div><button type="button" id="add-allocation">+ ${t('Allocation line','سطر تخصيص')}</button>${['reallocate','correct'].includes(mode)?`<label>${t('Reason','السبب')}<input name="reason" required maxlength="500"></label>`:''}<div class="account-actions"><button type="button" id="cancel-editor">${t('Cancel','إلغاء')}</button><button class="primary" type="submit">${mode==='reallocate'?t('Save allocation','حفظ التخصيص'):mode==='correct'?t('Save correction','حفظ التصحيح'):t('Save draft','حفظ المسودة')}</button></div></form>`;
 const f=dialog.querySelector('form');f.elements.direction.value=p.kind==='refund'?'refund':p.direction;const close=()=>dialog.close();dialog.querySelector('#close-editor').onclick=close;dialog.querySelector('#cancel-editor').onclick=close;dialog.querySelector('#add-allocation').onclick=()=>addLine({project:c.project||0,task:0,amount:''});(r?.allocations||[{project:c.project||0,task:c.task||0,amount:p.amount}]).forEach(addLine);
 const refreshSupplierOrders=()=>dialog.querySelectorAll('.allocation-line').forEach(row=>row.refreshSupplierOrder?.());
 f.elements.direction.addEventListener('change',refreshSupplierOrders);
 f.elements.currency.onchange=()=>{refreshSupplierOrders();const cur=f.elements.currency.value;f.elements.rate.value=cur==='USD'?'1':'';f.elements.rate.readOnly=cur==='USD';dialog.querySelector('#account-rate-label').textContent='USD per 1 '+cur;};f.elements.amount.oninput=()=>{const lines=dialog.querySelectorAll('[name=line-amount]');if(lines.length===1)lines[0].value=f.elements.amount.value;};
 f.onsubmit=e=>{e.preventDefault();const allocations=[...dialog.querySelectorAll('.allocation-line')].map(l=>({amount:l.querySelector('[name=line-amount]').value,project:Number(l.querySelector('[name=line-project]').value),task:Number(l.querySelector('[name=line-task]').value),...(Number(l.querySelector('[name=line-supplier-order]')?.value)>0?{supplier_order:Number(l.querySelector('[name=line-supplier-order]').value)}:{})}));let data={id:r?.id||0,version:r?.version||0,allocations};if(mode!=='save')data.reason=f.elements.reason.value;if(mode!=='reallocate'){for(const k of ['date','direction','description','amount','currency','rate','rate_date','rate_source','reference'])data[k]=f.elements[k].value;if(data.direction==='refund'){data.direction='spent';data.kind='refund';}data.custom={};s.columns.forEach(col=>data.custom[col.rowid]=f.elements['custom-'+col.rowid].value);}send(mode,data);};dialog.showModal();
}
function reviewFinance(r) {
 if(pending){message(t('Retry the previous save first.','أعد محاولة الحفظ السابق أولاً.'));return;}
 const reviewed=c.finance_link.reviewed[r.id]===r.version, receipt=r.payload.direction==='received';
 const lookup=receipt&&c.finance_link.payment_lookup;
 dialog.innerHTML=`<form id="finance-review"><h2>${t('Review movement for customer statement','مراجعة الحركة لكشف العميل')}</h2>
 <p><strong>${h(s.customer.nom)} · ${h(r.payload.amount)} ${h(r.payload.currency)}</strong> · ${h(r.payload.date)}</p>
 <p>${h(financeState(r))}</p>
 ${!c.finance_link.customer_enabled?`<p>${t('Customer publication is disabled in settings. Approval does not enable it.','النشر للعميل معطل في الإعدادات؛ الاعتماد لا يفعّله.')}</p>`:''}
 <label>${t('Evidence source','مصدر الإثبات')}<select name="kind"><option value="">${t('No evidence — keep pending','بدون إثبات — تظل معلقة')}</option>
 ${lookup?`<option value="payment">${t('Existing customer payment','دفعة عميل مسجلة')}</option>`:''}
 <option value="proof">${t('Independently verified evidence','إثبات مستقل تمت مراجعته')}</option></select></label>
 <div id="finance-payment" hidden><label>${t('Matching recorded payment','الدفعة المسجلة المطابقة')}<select name="payment"><option value="">${t('Select a payment','اختر دفعة')}</option></select></label><p id="finance-candidates-note" role="status"></p></div>
 <div id="finance-proof" hidden><label>${t('Unique evidence reference (without prefix)','مرجع الإثبات الفريد (بدون بادئة)')}<input name="proof" maxlength="121" autocomplete="off"></label><label class="finance-attestation"><input type="checkbox" name="attest"> ${t('I reviewed independent evidence and checked for an existing payment.','راجعت إثباتاً مستقلاً وتحققت من عدم وجود دفعة مسجلة.')}</label></div>
 <label>${t('Review reason','سبب المراجعة')}<input name="reason" maxlength="500"></label>
 <p id="finance-review-status" role="status" aria-live="polite"></p>
 <div class="account-actions"><button type="button" id="finance-back">${reviewed?t('Close','إغلاق'):t('Close / keep pending','إغلاق / إبقاء الحركة معلقة')}</button><button class="primary" type="submit" value="publish_finance" disabled>${t('Approve for statement','اعتماد للكشف')}</button>
 ${reviewed?`<button type="submit" value="withdraw_finance">${t('Withdraw from statement','سحب من الكشف')}</button>`:''}</div></form>`;
 const form=dialog.querySelector('form'), fields=form.elements, approve=form.querySelector('[value=publish_finance]');
 const note=form.querySelector('#finance-candidates-note');
 let loaded=false;
 const refresh=()=>{
  const kind=fields.kind.value;
  form.querySelector('#finance-payment').hidden=kind!=='payment';
  form.querySelector('#finance-proof').hidden=kind!=='proof';
  approve.disabled=!(fields.reason.value.trim()&&(kind==='payment'?fields.payment.value:kind==='proof'&&fields.attest.checked&&/^[A-Za-z0-9][A-Za-z0-9._/-]{2,120}$/.test(fields.proof.value.trim())));
 };
 fields.kind.onchange=async()=>{
  refresh();
  if(fields.kind.value!=='payment'||loaded)return;
  note.textContent=t('Checking matching payments…','جارٍ البحث عن الدفعات المطابقة…');
  try{
   const params=new URLSearchParams({customer:c.customer,project:c.project||0,task:c.task||0,finance_candidates:r.id});
   const response=await fetch('account.php?'+params,{cache:'no-store'}), result=await response.json();
   if(!response.ok||!result.ok)throw Error();
   if(!form.isConnected)return;
   for(const payment of result.payments){const o=document.createElement('option');o.value=String(payment.id);o.textContent=payment.ref+' (#'+payment.id+')';fields.payment.append(o);}
   loaded=true;note.textContent=result.payments.length?'':t('No matching recorded payment. Keep pending unless independent evidence exists.','لا توجد دفعة مسجلة مطابقة. أبقِ الحركة معلقة ما لم يتوفر إثبات مستقل.');
  }catch{note.textContent=t('Payment lookup unavailable. Select the source again to retry.','تعذر البحث عن الدفعات. أعد اختيار المصدر للمحاولة.');}
  refresh();
 };
 form.addEventListener('input',refresh);
 form.querySelector('#finance-back').onclick=()=>dialog.close();
 form.onsubmit=event=>{
  event.preventDefault();
  const action=event.submitter?.value||'publish_finance';
  if(!fields.reason.value.trim()){message(t('Enter the review reason.','أدخل سبب المراجعة.'));fields.reason.focus();return;}
  if(action==='publish_finance'&&approve.disabled)return;
  const source=fields.kind.value==='payment'?'payment:'+fields.payment.value:fields.kind.value==='proof'?'proof:'+fields.proof.value.trim():'';
  send(action,{id:r.id,version:r.version,source,reason:fields.reason.value.trim()}).finally(()=>{if(form.isConnected&&!pending)refresh();});
 };
 dialog.showModal();
}
function confirmAction(action,r){
 if(!r)return;
 const posting=action==='post',paired=Boolean(r.reversed);
 const title=posting?t('Post this draft?','ترحيل هذه المسودة؟'):paired?t('Cancel both entries as a recording mistake?','إلغاء القيد وعكسه السابق كخطأ تسجيل؟'):t('Cancel this entry as a recording mistake?','إلغاء القيد كخطأ تسجيل؟');
 const note=posting?'':paired?t('The original and its reversal will be removed from statement totals.','سيُستبعد القيد الأصلي وعكسه من إجماليات الكشف.'):t('This entry will be removed from statements and totals.','سيُستبعد القيد من الكشوف والإجماليات.');
 dialog.innerHTML=`<form><h2>${title}</h2><p>${h(r.payload.description)} · ${h(r.payload.amount)} ${h(r.payload.currency)}</p>
 ${note?`<p>${note}</p><label>${t('Reason','السبب')}<input name="reason" required maxlength="500"></label>`:''}
 <div class="account-actions"><button type="button">${t('Go back','رجوع')}</button><button class="primary" type="submit">${posting?t('Post','ترحيل'):t('Confirm cancellation','تأكيد الإلغاء')}</button></div></form>`;
 dialog.querySelector('button[type=button]').onclick=()=>dialog.close();
 dialog.querySelector('form').onsubmit=e=>{
  e.preventDefault();
  const data={id:r.id,version:r.version};
  if(!posting){data.reason=e.target.elements.reason.value;if(paired)data.cancel_pair=true;}
  send(action,data);
 };
 dialog.showModal();
}
root.querySelector('#add-record')?.addEventListener('click',()=>edit());root.querySelector('#retry-save')?.addEventListener('click',()=>send(pending.action,pending.data,pending.request));root.addEventListener('click',e=>{const b=e.target.closest('button');if(!b)return;if(b.dataset.edit)edit(b.dataset.edit);if(b.dataset.reallocate)edit(b.dataset.reallocate,'reallocate');if(b.dataset.post)confirmAction('post',current(b.dataset.post));if(b.dataset.reviewFinance)reviewFinance(current(b.dataset.reviewFinance));if(b.dataset.correct)edit(b.dataset.correct,'correct');if(b.dataset.cancelEntry)confirmAction('cancel',current(b.dataset.cancelEntry));if(b.dataset.inspect){selected=Number(b.dataset.inspect);renderPresentation();}});
root.querySelector('#add-column')?.addEventListener('click',()=>{dialog.innerHTML=`<form><h2>${t('Add a text column','إضافة عمود نصي')}</h2><label>${t('Column name','اسم العمود')}<input name="label" required maxlength="60"></label><div class="account-actions"><button type="button">${t('Cancel','إلغاء')}</button><button type="submit" class="primary">${t('Add column','إضافة العمود')}</button></div></form>`;dialog.querySelector('button[type=button]').onclick=()=>dialog.close();dialog.querySelector('form').onsubmit=e=>{e.preventDefault();send('column',{label:e.target.elements.label.value});};dialog.showModal();});

/* M125 UI shell: move existing controls; financial rendering and commands above remain unchanged. */
function installAccountShell(){
 const make=(tag,cls,text)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;};
 const control=(text,fn,cls='')=>{const b=make('button',cls,text);b.type='button';b.addEventListener('click',fn);return b;};
 const route=(text,href)=>{const a=make('a','account-context-link',text);a.href=href;return a;};
 if(s.invoices_unavailable){
  const warning=make('p','account-sales',t('Invoice balances unavailable. Refresh before using this statement.','تعذّر تحميل أرصدة الفواتير. أعد التحميل قبل اعتماد الكشف.'));
  warning.setAttribute('role','alert');
  root.querySelector('.account-heading').after(warning);
 }else if(s.invoices?.length){
  const sales=make('section','account-sales');
  const fmt=new Intl.NumberFormat('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  const items=s.invoices;
   sales.append(make('h2','',t('Customer invoices','فواتير العميل')));
   const scroll=make('div','account-table-scroll'),table=make('table','account-table');
   scroll.tabIndex=0;
   const header=table.createTHead().insertRow();
   const columns=[t('Invoice','الفاتورة'),t('Total','القيمة'),t('Settled','المسدد'),t('Balance due','المتبقي على العميل')];
   const paymentColumn=items.some(item=>item.canPay);
   if(paymentColumn)columns.push(t('Invoice payment','سداد الفاتورة'));
   for(const label of columns)header.append(make('th','',label));
   const body=table.createTBody();
   for(const item of items){
    const row=body.insertRow(),url='/compta/facture/card.php?facid=';
    row.insertCell().append(c.print?make('span','',item.ref):route(item.ref,c.dol_root+url+Number(item.id)));
    for(const key of ['total','paid','remaining']){
     const cell=row.insertCell();
     if(item[key]===null){cell.textContent='—';continue;}
     const amt=make('bdi','',fmt.format(item[key])+' '+item.currency);
     amt.dir='ltr';cell.append(amt);
    }
    if(paymentColumn){
     const cell=row.insertCell();
     if(item.canPay)cell.append(route(t('Record payment','تسجيل دفعة'),c.dol_root+'/compta/paiement.php?action=create&facid='+Number(item.id)));
     else cell.textContent='—';
    }
    for(const [i,cell] of Array.from(row.cells).entries())cell.dataset.label=columns[i];
   }
   scroll.append(table);sales.append(scroll);

  if(s.invoices?.some(item=>item.canPay))sales.append(make('p','',t('For invoice payments use Record payment once. Do not enter the same receipt again in cash movements.','لسداد فاتورة اختر تسجيل دفعة مرة واحدة. لا تكرر نفس القبض في الحركات النقدية.')));
  sales.append(make('p','',t('Orders, invoices and cash are separate views.','الطلبيات والفواتير والحركات النقدية لا تُجمع معًا.')));
  root.querySelector('.account-heading').after(sales);
 }
 if(c.print)return;
 root.classList.add('account-ui');document.body.classList.add('cpo-account-ui');
 const sidebar=make('aside','account-sidebar');sidebar.id='account-sidebar';sidebar.dir=ar?'rtl':'ltr';sidebar.setAttribute('aria-label',t('Accounting navigation','تنقل الحسابات'));
 const sidebarHead=make('header','account-sidebar-heading'),close=control(t('Close menu','إغلاق القائمة'),()=>setOpen(false,true),'account-sidebar-close');
 sidebarHead.append(make('strong','',t('Accounts','الحسابات')),close);
 const navigation=make('nav','account-sidebar-links');navigation.setAttribute('aria-label',t('Related boards and records','اللوحات والسجلات المرتبطة'));
 const top=root.querySelector('.account-top'),boards=top.querySelector('a');boards.textContent=t('Boards','اللوحات');navigation.append(boards,route(t('Customer board','بورد العميل')+' · '+s.customer.nom,'boards.php?customer='+Number(c.customer)));
 if(c.project){const p=c.options.projects.find(p=>Number(p.rowid)===Number(c.project));navigation.append(route(p?(p.ref+' · '+p.title):t('Project','المشروع')+' #'+c.project,'/projet/card.php?id='+Number(c.project)));}
 if(c.task){const item=c.options.tasks.find(item=>Number(item.rowid)===Number(c.task));navigation.append(route(item?.label||t('Card','البطاقة')+' #'+c.task,'card.php?id='+Number(c.task)));}
 const viewGroup=make('section','account-sidebar-group'),viewNav=make('nav','account-view-links'),select=document.getElementById('account-view');viewNav.setAttribute('aria-label',t('Account views','عروض الحساب'));viewGroup.append(make('h2','',t('Account views','عروض الحساب')),viewNav);
 for(const option of select.options){const b=control(option.text,()=>{select.value=option.value;select.dispatchEvent(new Event('change',{bubbles:true}));if(small.matches)setOpen(false,true);});b.dataset.accountView=option.value;viewNav.append(b);}
 function syncView(){for(const b of viewNav.children)b.setAttribute('aria-pressed',String(b.dataset.accountView===select.value));}
 select.addEventListener('change',syncView);syncView();
 const actionsGroup=make('section','account-sidebar-group'),actions=root.querySelector('.account-actions.screen-only');actionsGroup.append(make('h2','',t('Page actions','إجراءات الصفحة')),actions);
 const footer=root.querySelector('footer.account-note'),audit=footer?.querySelector('a');if(audit)actions.append(audit);
 const settings=make('section','account-sidebar-group account-sidebar-settings'),themeKey=`cpo-boards-theme:${c.entity}:${c.user}`;let theme='light';try{theme=localStorage.getItem(themeKey)||theme;}catch{}
 const themeControl=control('',()=>{theme=theme==='light'?'dark':'light';try{localStorage.setItem(themeKey,theme);}catch{}applyTheme();});
 function applyTheme(){root.dataset.theme=theme==='light'?'light':'dark';themeControl.textContent=theme==='light'?t('Dark appearance','المظهر الداكن'):t('Light appearance','المظهر الفاتح');}
 applyTheme();settings.append(make('h2','',t('Settings','الإعدادات')),themeControl);sidebar.append(sidebarHead,navigation,actionsGroup,viewGroup,settings);
 const workspace=make('div','account-main'),bar=make('header','account-shell-header'),toggle=control(t('Accounts menu','قائمة الحسابات'),()=>setOpen(!opened,true),'account-sidebar-toggle');toggle.id='account-sidebar-toggle';toggle.setAttribute('aria-controls',sidebar.id);
 const path=root.querySelector('.account-path');path.setAttribute('aria-label',t('Customer, project and card','العميل والمشروع والبطاقة'));bar.append(toggle,path);
 const heading=root.querySelector('.account-heading'),summary=make('section','account-summary');summary.setAttribute('aria-label',t('Account summary','ملخص الحساب'));summary.append(root.querySelector('.account-totals'));
 const shortfall=root.querySelector('.account-shortfall'),original=root.querySelector('.account-original');if(shortfall)summary.append(shortfall);if(original)summary.append(original);
 // Isolate mixed-direction currency/amount text without parsing or changing any financial value.
 for(const area of [summary]){const walker=document.createTreeWalker(area,NodeFilter.SHOW_TEXT),nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);for(const text of nodes){const parts=String(text.textContent).split(/([−+-]?\d[\d,]*(?:\.\d+)?(?:\s+[A-Z]{3})?|[A-Z]{3})/g);if(parts.length<2)continue;const fragment=document.createDocumentFragment();parts.forEach((part,i)=>{if(i%2){const bidi=make('bdi','',part);bidi.dir='ltr';fragment.append(bidi);}else fragment.append(document.createTextNode(part));});text.replaceWith(fragment);}}
 const help=make('details','account-reading-help');help.append(make('summary','',t('How to read this statement','كيفية قراءة كشف الحساب')));const note=root.querySelector('div.account-note');if(note)help.append(note);if(footer)help.append(footer);
 workspace.append(bar,heading);
 const shortcuts=make('div','account-actions screen-only board-shortcuts');
 if(s.permissions.edit){
  const add=control(t('+ Add expense','+ إضافة مصروف'),quickExpense,'primary');add.id='add-expense';shortcuts.append(add);
 }
 const links=c.customer_tools||{};
 if(links.receive)shortcuts.append(route(t('Receive payment','استلام دفعة'),links.receive));
 if(links.statement)shortcuts.append(route(t('Full customer statement','كشف حساب العميل الكامل'),links.statement));
 if(links.fx||links.funds){
  const more=make('details','board-finance-tools');
  more.append(make('summary','',t('More finance tools','أدوات مالية أخرى')));
  if(links.funds)more.append(route(t('Deposits and reconciliation','العربون ومطابقة الدفعات'),links.funds));
  for(const [tool,en,arabic] of [['fx','Currency conversion','تحويل عملة'],['commitment','New commitment','إضافة التزام'],['settlement','Settle a commitment','تسوية التزام'],['opening','Opening balance or adjustment','رصيد افتتاحي أو تسوية']]){
   if(links[tool])more.append(route(t(en,arabic),links[tool]));
  }
  navigation.append(more);
 }
 if(shortcuts.childElementCount)workspace.append(shortcuts);
 const orderPanel=root.querySelector('.order-balances');
 if(orderPanel)workspace.append(orderPanel);
 const sales=root.querySelector('.account-sales');
 if(sales)workspace.append(sales);
 if(orderPanel)workspace.append(root.querySelector('.account-cash-title'));
 workspace.append(summary,root.querySelector('#account-view-controls'),root.querySelector('#account-presentation'));const drafts=root.querySelector('.account-drafts');if(drafts)workspace.append(drafts);workspace.append(help);
 if(s.permissions.edit){
  const quick=make('div','account-quick');
  quick.append(control(t('Receive from customer','قبض من العميل'),()=>edit(0,'save','received'),'account-receive'),
   control(t('Pay for customer','صرف لحساب العميل'),()=>edit(0,'save','spent'),'account-pay'));
  heading.append(quick);
 }
 if(!c.task && c.options.projects?.length){
  const chooser=make('label','account-project-filter',t('Project account','حساب المشروع'));
  const selectProject=make('select','');
  selectProject.append(new Option(t('All projects','كل المشروعات'),'0'));
  for(const p of c.options.projects)selectProject.append(new Option(p.ref+' · '+p.title,String(p.rowid)));
  selectProject.value=String(c.project||0);
  selectProject.addEventListener('change',()=>{
   const url=new URL(location.href);
   url.searchParams.set('project',selectProject.value);
   url.searchParams.delete('movement');
   location.assign(url.href);
  });
  chooser.append(selectProject);
  heading.append(chooser);
 }
 const backdrop=control(t('Close menu','إغلاق القائمة'),()=>setOpen(false,true),'account-sidebar-backdrop');backdrop.tabIndex=-1;
 // Keep sidebar controls inside root so the incumbent busy/error handling still owns every action.
 root.prepend(sidebar,workspace,backdrop);top.remove();
 const small=window.matchMedia('(max-width:780px)');let opened=false;
 function setOpen(value,focus){opened=small.matches&&value;root.classList.toggle('account-sidebar-open',opened);toggle.setAttribute('aria-expanded',String(opened));sidebar.inert=small.matches&&!opened;if(sidebar.inert)sidebar.setAttribute('aria-hidden','true');else sidebar.removeAttribute('aria-hidden');if(focus){if(opened)close.focus();else toggle.focus();}}
 sidebar.addEventListener('keydown',e=>{if(e.key==='Escape'&&opened&&!dialog.open){e.preventDefault();setOpen(false,true);}});document.addEventListener('keydown',e=>{if(e.key==='Escape'&&opened&&!dialog.open&&!e.defaultPrevented){e.preventDefault();setOpen(false,true);}});
 small.addEventListener('change',()=>setOpen(false,false));setOpen(false,false);
 if(window.CPWorkspace){
  boards.remove();
  CPWorkspace.mount(sidebar,sidebarHead,toggle,close,settings);
  for(const link of navigation.children)CPWorkspace.decorate(link,'context','arrow-circle-'+(ar?'right':'left'));
  for(const control of actions.querySelectorAll('a,button')){
   const href=control.getAttribute('href')||'';
   const glyph=control.id==='add-record'?'plus':control.id==='add-column'?'columns':href.includes('xlsx')?'file-excel':href.includes('print')?'print':href.includes('audit')?'history':'wallet';
   CPWorkspace.decorate(control,'action',glyph);
  }
  for(const control of viewNav.children)CPWorkspace.decorate(control,'view',({ledger:'table',statement:'file-invoice',spending:'tags',feed:'stream',workspace:'columns'})[control.dataset.accountView]||'list');
  sidebar.addEventListener('click',e=>{if(small.matches&&e.target.closest('.account-actions button'))setOpen(false,false);});
 }
 function fit(){const header=document.getElementById('id-top');root.style.setProperty('--account-top',Math.max(0,header?.getBoundingClientRect().bottom||0)+'px');}
 fit();window.addEventListener('resize',fit);if(window.ResizeObserver&&document.getElementById('id-top'))new ResizeObserver(fit).observe(document.getElementById('id-top'));
}
installAccountShell();
if(!location.hash && !c.print && s.permissions.edit && ['received','spent'].includes(c.movement)){
 const url=new URL(location.href);
 url.searchParams.delete('movement');
 history.replaceState(history.state,'',url);
 edit(0,'save',c.movement);
}
if(!c.print && /^#draft-[0-9]+$/.test(location.hash)){
 const draft=document.getElementById(location.hash.slice(1));
 history.replaceState(history.state,'',location.pathname+location.search);
 if(draft){
  draft.tabIndex=-1;draft.focus();draft.scrollIntoView({block:'center'});
  message(t('Draft saved. Balance unchanged.','تم حفظ المسودة. الرصيد لم يتغيّر.'));
 }
}
if(!c.print && location.hash==='#expense'){
 history.replaceState(history.state,'',location.pathname+location.search);
 quickExpense();
}
const requestedReview=location.hash.match(/^#review-([1-9][0-9]*)$/);
if(requestedReview&&!c.print&&s.permissions.post&&c.finance_link?.url&&!pending){
 const r=current(Number(requestedReview[1]));
 if(r&&r.status==='posted'&&!r.partial&&!r.reversed&&!r.reversal_of)reviewFinance(r);
}
})();
