/* One staff menu. Only links approved by the server are available to render. */
(() => {
 'use strict';
 const data = document.getElementById('cp-workspace-menu');
 if (!data) return;
 const config = JSON.parse(data.textContent);
 const {rtl, links, page} = config;
 const t = (en, ar) => rtl ? ar : en;
 const small = matchMedia('(max-width:780px)');
 const storageKey = 'cp-nav:'+config.entity+':'+config.user;
 const labels = {
  work: t('Workspace','مساحة العمل'),
  shipping: t('Shipping & logistics','الشحن واللوجستيات'),
  tools: t('Resources','أدوات العمل'),
  finance: t('Finance & accounts','المالية والحسابات'),
  people: t('People & payroll','الموظفون والرواتب'),
  company: t('Company','إدارة الشركة')
 };
 const node = (tag, cls, text) => {
  const n=document.createElement(tag);
  n.className=cls;
  if (text != null) n.textContent=text;
  return n;
 };
 function icon(name) {
  const i=node('span','cp-nav-icon fas fa-'+name);
  i.setAttribute('aria-hidden','true');
  return i;
 }
 function mark(control, name) {
  const label=control.getAttribute('aria-label') || control.textContent.trim();
  control.title=label;
  control.setAttribute('aria-label',label);
  control.replaceChildren(icon(name));
 }
 function decorate(control, key, glyph) {
  control.classList.add('cp-nav-link');
  control.dataset.navKey=key;
  if (!control.querySelector('.cp-nav-icon')) control.prepend(icon(glyph));
 }
 function group(section) {
  const nav=node('nav','cp-nav-group cp-nav-'+section);
  nav.setAttribute('aria-label',labels[section]);
  nav.append(node('h2','cp-nav-caption',labels[section]));
  return nav;
 }
 function item(model) {
  const a=node('a','',model.label);
  decorate(a,model.key,model.icon);
  const url=new URL(model.url,location.href);
  if (rtl) url.searchParams.set('lang','ar_SA');
  else if (new URL(location.href).searchParams.has('lang')) url.searchParams.set('lang','en_US');
  if (model.scope) a.dataset.navScope=model.scope;
  if (page===model.key) a.setAttribute('aria-current','page');
  a.href=url.pathname+url.search;
  return a;
 }
 function setCustomer(id) {
  const customer=Number(id);
  for (const a of document.querySelectorAll('.cp-nav-panel [data-nav-scope]')) {
   const url=new URL(a.href);
   if (Number.isSafeInteger(customer) && customer>0) url.searchParams.set(a.dataset.navScope,customer);
   else url.searchParams.delete(a.dataset.navScope);
   a.href=url.pathname+url.search;
  }
 }
 function setCurrent(key) {
  for (const a of document.querySelectorAll('.cp-nav-panel [data-nav-key]')) {
   if (a.dataset.navKey===key) a.setAttribute('aria-current','page');
   else a.removeAttribute('aria-current');
  }
 }
 function desktop(toggle) {
  let hidden=false;
  try { hidden=localStorage.getItem(storageKey)==='closed'; } catch {}
  const render=()=>{
   document.body.classList.toggle('cp-nav-collapsed',!small.matches && hidden);
   if (!small.matches) {
    toggle.setAttribute('aria-expanded',String(!hidden));
    toggle.title=hidden?t('Show menu','إظهار القائمة'):t('Hide menu','إخفاء القائمة');
   } else toggle.title=toggle.getAttribute('aria-label');
  };
  toggle.addEventListener('click',()=>{
   if (small.matches) return;
   hidden=!hidden;
   try { localStorage.setItem(storageKey,hidden?'closed':'open'); } catch {}
   render();
  });
  small.addEventListener('change',render);
  render();
 }
 function mount(panel,heading,toggle,close,anchor,boardsNav) {
  if (!panel || panel.classList.contains('cp-nav-panel')) return;
  const body=document.body;
  panel.classList.add('cp-nav-panel');
  panel.dir=rtl?'rtl':'ltr';
  panel.setAttribute('aria-label',t('China Planet navigation','قائمة كوكب الصين'));
  const brand=node('a','cp-nav-brand');
  brand.href=item(links.find(l=>l.key==='customers') || links[0]).href;
  const name=node('span','cp-nav-name');
  name.append(node('strong','',t('China Planet','كوكب الصين')),node('small','',t('Operations workspace','مساحة عمل الفريق')));
  brand.append(icon('globe-asia'),name);
  mark(close,'times');
  heading.classList.add('cp-nav-heading');
  heading.replaceChildren(brand,close);
  const work=group('work');
  if (boardsNav) {
   // Keep the original event handlers and state of the Boards shortcuts.
   const existing=boardsNav.querySelector('.cb-ws-tabs');
   const shared=boardsNav.querySelector('#cb-shared');
   for (const model of links.filter(l=>l.section==='work')) {
    const a=existing?.querySelector('[data-area="'+model.key+'"]') || item(model);
    decorate(a,model.key,model.icon);
    if (a.hasAttribute('data-area')) a.replaceChildren(icon(model.icon),document.createTextNode(model.label));
    work.append(a);
    if (model.key==='my' && shared) {
     decorate(shared,'shared','user-friends');
     work.append(shared);
    }
   }
   boardsNav.replaceWith(work);
  } else {
   for (const model of links.filter(l=>l.section==='work')) work.append(item(model));
   heading.after(work);
  }
  let afterWork=work;
  for (const section of ['finance','shipping','people','company','tools']) {
   const groupLinks=links.filter(l=>l.section===section);
   if (!groupLinks.length) continue;
   const nav=group(section);
   nav.append(...groupLinks.map(item));
   if(section==='tools') {panel.insertBefore(nav,anchor);continue;}
   const fold=node('details','cp-nav-fold');
   const summary=node('summary','');
   const glyph={finance:'wallet',shipping:'ship',people:'user-tie',company:'building'}[section];
   summary.append(icon(glyph),document.createTextNode(labels[section]),icon(rtl?'chevron-left':'chevron-right'));
   nav.querySelector('h2').remove();
   fold.append(summary,nav);
   const current=groupLinks.some(l=>l.key===page);
   fold.open=current || (section==='finance' && page==='boards' && !new URL(location.href).searchParams.has('customer'));
   afterWork.after(fold);
   afterWork=fold;
  }
  body.classList.add('cp-nav-ready');
  body.classList.toggle('cp-nav-rtl',rtl);
  toggle.classList.add('cp-nav-toggle');
  mark(toggle,'bars');
  desktop(toggle);
  setCustomer(config.customer);
 }
 function staffPage() {
  const native=document.querySelector(page==='inbox'?'.cpo-task-inbox':'[data-cpad-mobile-nav]');
  if (!native) return;
  const panel=node('aside','cp-nav-staff');
  panel.id='cp-staff-menu';
  const heading=node('header',''),close=node('button','cp-nav-close',t('Close menu','إغلاق القائمة'));
  const bar=node('div','cp-nav-bar'),toggle=node('button','',t('Menu','القائمة'));
  const shade=node('button','cp-nav-shade');
  for (const b of [toggle,close,shade]) b.type='button';
  shade.tabIndex=-1;
  shade.setAttribute('aria-label',close.textContent);
  toggle.setAttribute('aria-controls',panel.id);
  bar.dir=rtl?'rtl':'ltr';
  bar.append(toggle,node('strong','',links.find(l=>l.key===page)?.label || t('Boards','اللوحات')));
  if (config.customer>0 && links.some(l=>l.key==='customers')) {
   const back=item(links.find(l=>l.key==='customers'));
   const url=new URL(back.href);
   url.searchParams.set('customer',config.customer);
   back.href=url.pathname+url.search;
   back.removeAttribute('aria-current');
   back.className='cp-nav-return';
   back.replaceChildren(icon(rtl?'arrow-right':'arrow-left'),document.createTextNode(t('Customer board','لوحة العميل')));
   bar.append(back);
  }
  panel.append(heading);
  // Dolibarr can omit #id-right when the native left menu is disabled.
  // Reserve the sidebar once on the actual page column.
  if (!native.closest('#id-right')) native.closest('.fiche')?.classList.add('cp-staff-content');
  const title=document.querySelector('#cp-books .mb-heading');
  if (title) title.prepend(toggle);
  else native.before(bar);
  document.body.append(panel,shade);
  let open=false;
  function drawer(value,focus=false) {
   open=small.matches && value;
   document.body.classList.toggle('cp-nav-drawer',open);
   panel.inert=small.matches && !open;
   toggle.setAttribute('aria-expanded',String(open||!small.matches));
   if (focus) (open?close:toggle).focus();
  }
  toggle.onclick=()=>{if(small.matches) drawer(!open,true);};
  close.onclick=shade.onclick=()=>drawer(false,true);
  document.addEventListener('keydown',e=>{if(open && e.key==='Escape') drawer(false,true);});
  small.addEventListener('change',()=>drawer(false));
  drawer(false);
  const header=document.getElementById('id-top');
  const size=()=>document.body.style.setProperty('--cp-staff-top',Math.max(0,header?.getBoundingClientRect().bottom||0)+'px');
  size();
  if (header && window.ResizeObserver) new ResizeObserver(size).observe(header);
  window.addEventListener('resize',size);
  mount(panel,heading,toggle,close,null);
  document.body.classList.add('cp-staff-layout');
 }
 window.CPWorkspace={mount,setCustomer,setCurrent,decorate};
 if (page!=='account' && page!=='boards') document.addEventListener('DOMContentLoaded',staffPage,{once:true});
})();
