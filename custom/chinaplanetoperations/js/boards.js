(function () {
'use strict';
const cfg=JSON.parse(document.getElementById('cb-config').textContent), root=document.getElementById('cb-content'), search=document.getElementById('cb-search'), status=document.getElementById('cb-status'), dialog=document.getElementById('cb-dialog'), cardDialog=document.getElementById('cb-card-dialog');
function fitCanvas(){const header=document.getElementById('id-top');const top=header?Math.max(0,header.getBoundingClientRect().bottom):0;document.documentElement.style.setProperty('--cb-canvas-top',top+'px');}fitCanvas();window.addEventListener('resize',fitCanvas);if(window.ResizeObserver&&document.getElementById('id-top'))new ResizeObserver(fitCanvas).observe(document.getElementById('id-top'));
const themeKey='cpo-boards-theme:'+cfg.entity+':'+cfg.user;let theme='light';try{theme=localStorage.getItem(themeKey)||theme;}catch(e){}function applyTheme(){document.getElementById('cp-boards').classList.toggle('cb-theme-dark',theme==='dark');dialog.classList.toggle('cb-dialog-dark',theme==='dark');cardDialog.classList.toggle('cb-dialog-dark',theme==='dark');}applyTheme();document.getElementById('cb-theme').onclick=()=>{theme=theme==='dark'?'light':'dark';try{localStorage.setItem(themeKey,theme);}catch(e){}applyTheme();};
const densityKey='cpo-boards-density:'+cfg.entity+':'+cfg.user;let density='comfortable';try{const saved=localStorage.getItem(densityKey);if(['compact','comfortable'].includes(saved))density=saved;}catch(e){}
function applyDensity(){document.getElementById('cp-boards').dataset.density=density;}
function boardsLabel(key,fallback){return typeof cfg.labels?.[key]==='string'&&cfg.labels[key]?cfg.labels[key]:fallback;}
function densityPicker(){const label=el('label','cb-density'),select=el('select');label.append(el('span','',boardsLabel('density',wsText('الكثافة','Density'))),select);select.id='cb-density';select.setAttribute('aria-label',boardsLabel('displayDensity',wsText('كثافة العرض','Display density')));for(const value of ['compact','comfortable']){const option=el('option','',value==='compact'?boardsLabel('compact',wsText('مضغوط','Compact')):boardsLabel('comfortable',wsText('مريح','Comfortable')));option.value=value;option.selected=value===density;select.append(option);}select.addEventListener('change',()=>{density=select.value==='compact'?'compact':'comfortable';try{localStorage.setItem(densityKey,density);}catch(e){}applyDensity();});return label;}
let liveSync=null,boardSounds=null,loadSequence=0,writesInFlight=0; let state=null, gallery=null, busy=false, archiveGallery=false, sharedMode=false, filters={member:'',due:'',label:'',status:''}, activeFocus=null;
const words={'Active tasks':'المهام النشطة','Archived tasks':'المهام المؤرشفة','All boards':'كل اللوحات','Assigned tasks from your boards. Open the original board to move a card.':'المهام المسندة إليك من لوحات العمل. افتح اللوحة الأصلية لتحريك البطاقة.','Shared cards':'بطاقات مشتركة','Other tasks':'مهام أخرى','No assigned tasks match these filters':'لا توجد مهام مسندة تطابق التصفية','Color':'لون','Image':'صورة','Background color':'لون الخلفية','Background image':'صورة الخلفية','Choose a background image.':'اختر صورة للخلفية.','Unable to upload image.':'تعذر رفع الصورة.','JPG, PNG or WebP · up to 5 MB':'JPG أو PNG أو WebP · بحد أقصى 5 ميجابايت','Cards':'البطاقات','My Work':'مهامي','Personal columns':'قوائمي الشخصية','Boards':'اللوحات','Create board':'إنشاء لوحة','Title':'العنوان','Background':'الخلفية','Team':'الفريق','Save':'حفظ','Cancel':'إلغاء','Add another list':'إضافة قائمة','Add card':'إضافة بطاقة','Enter a title or paste a link':'أدخل عنوانًا أو رابطًا','Private':'خاصة','Share':'مشاركة','Board menu':'قائمة اللوحة','List actions':'خيارات القائمة','Card actions':'خيارات البطاقة','Rename':'تغيير الاسم','Copy list':'نسخ القائمة','Move list':'نقل القائمة','Archive list':'أرشفة القائمة','Restore':'استعادة','Archive':'الأرشيف','Archived boards':'اللوحات المؤرشفة','Active boards':'اللوحات النشطة','Sort list':'ترتيب القائمة','Move left':'تحريك لليسار','Move right':'تحريك لليمين','Move card':'نقل البطاقة','Copy card':'نسخ البطاقة','Quick edit':'تعديل سريع','Copy link':'نسخ الرابط','Card access':'صلاحية البطاقة','Member':'العضو','Role':'الدور','manager':'مدير اللوحة','editor':'محرر','viewer':'مشاهد','remove':'إزالة الوصول','No boards yet':'لا توجد لوحات بعد','No matching results':'لا توجد نتائج مطابقة','Shared with me':'مشترك معي','No shared cards':'لا توجد بطاقات مشتركة','Settings':'الإعدادات','Description':'الوصف','Close board':'أرشفة اللوحة','Reopen board':'إعادة فتح اللوحة','Clear filters':'مسح التصفية','All members':'كل الأعضاء','All dates':'كل التواريخ','All labels':'كل التصنيفات','All states':'كل الحالات','Overdue':'متأخرة','Today':'اليوم','No date':'بدون موعد','Saved':'تم الحفظ','List':'القائمة','Position':'الترتيب','Destination board':'اللوحة المستهدفة','Board members':'أعضاء اللوحة','Individual card grants':'مشاركة بطاقات منفردة','Select a person':'اختر شخصًا','Favorites':'المفضلة','Your boards':'لوحات العمل','Done':'مكتملة','In progress':'قيد العمل','To do':'للتنفيذ','Watch and reminders':'المتابعة والتذكيرات','Comments, files, checklists and details':'التعليقات والملفات وقوائم التحقق والتفاصيل','Copies title, description, dates, labels, custom fields and checklists. Files stay on the original; list copies also include comments.':'يشمل النسخ العنوان والوصف والتواريخ والتصنيفات والحقول وقوائم التحقق. تبقى الملفات في الأصل؛ نسخ القائمة يشمل التعليقات أيضًا.','Lists organize work; business state is managed in card details.':'القوائم تنظّم العمل؛ حالة العمل تُدار داخل تفاصيل البطاقة.','Archived cards and lists':'البطاقات والقوائم المؤرشفة','List archived':'القائمة مؤرشفة','Read only':'للقراءة فقط','Card only sharing does not grant access to the board.':'مشاركة البطاقة لا تمنح صلاحية اللوحة.','Move':'نقل','todo':'للتنفيذ','in_progress':'قيد التنفيذ','waiting':'بانتظار رد','review':'للمراجعة','done':'مكتملة','cancelled':'ملغاة','title':'العنوان','due':'الموعد','newest':'الأحدث','oldest':'الأقدم','No cards':'لا توجد بطاقات','Rename board':'تغيير اسم اللوحة','Cannot save. Reload board to resolve a conflict; your draft is retained.':'تعذر الحفظ. أعد تحميل اللوحة لحل التعارض؛ مسودتك محفوظة.'};
const tr=s=>cfg.lang==='ar'?(words[s]||s):s;
function el(tag,cls,text){const n=document.createElement(tag);if(cls)n.className=cls;if(text!==undefined)n.textContent=text;return n;}
function button(text,fn,cls=''){const b=el('button',cls,tr(text));b.type='button';b.addEventListener('click',fn);return b;}
function localizedUrl(path){const url=new URL(path,location.href);if(cfg.lang==='ar')url.searchParams.set('lang','ar_SA');else if(new URL(location.href).searchParams.has('lang'))url.searchParams.set('lang','en_US');return url.pathname+url.search+url.hash;}
document.querySelectorAll('.cb-top a').forEach(a=>a.href=localizedUrl(a.getAttribute('href')));
function link(text,url,cls=''){const a=el('a',cls,tr(text));a.href=localizedUrl(url);return a;}
function note(text){status.textContent=tr(text);}
async function api(action,payload,query={},signal){if(payload){writesInFlight++;liveSync?.invalidate();}try{const options=payload?{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({token:cfg.token,action,payload:JSON.stringify(payload)})}:{cache:'no-store'};const url=payload?'boards_api.php':'boards_api.php?'+new URLSearchParams({action,token:cfg.token,board:cfg.board,q:search.value,archived:archiveGallery?1:0,customer:cfg.customer||0,general:cfg.mode==='general'?1:0,...query});if(signal)options.signal=signal;const response=await fetch(url,options);let data;try{data=await response.json();}catch(e){const error=new Error(response.status===403?'Access or session denied.':'Unable to load boards.');error.status=(response.status===200&&/text\/html/i.test(response.headers.get('Content-Type')||''))?401:response.status;throw error;}if(!response.ok||!data.ok){const error=new Error(data.error||'Unable to save.');error.status=response.status;throw error;}if(payload&&boardSounds){const cue=boardSounds.committed(action,payload,data.data||{});if(action==='create_board'&&cue)await boardSounds.settle();}else if(action==='workspace')boardSounds?.received(data.data);return data.data;}finally{if(payload)writesInFlight--;}}
async function readBoardsView(signal){
 let action,query={};
 if(cfg.mode==='deleted')action='deleted_boards';
 else if(sharedMode)action='shared';
 else if(cfg.mode==='my')action='mywork';
 else if(cfg.board)action='workspace';
 else if(cfg.mode==='suppliers'){
  action=cfg.supplier?'supplier_orders':'suppliers';
  const params=new URLSearchParams(location.search);
  query={supplier:cfg.supplier||0,page:params.get('page')||1,q:params.get('q')||''};
 }else if(cfg.workspaces&&cfg.mode!=='general')action=cfg.customer?'customer_projects':'customers';
 else action='gallery';
 return {action,data:await api(action,null,query,signal)};
}
function renderBoardsView({action,data}){
 state=action==='mywork'||action==='workspace'?data:null;
 gallery=state||action==='shared'?null:data;
 switch(action){
  case 'workspace':renderBoard();break;
  case 'mywork':if(data.mode==='summary')renderSummary();else renderBoard();break;
  case 'shared':renderShared(data.tasks);break;
  case 'suppliers':
  case 'supplier_orders':renderSupplierWorkspaces();break;
  case 'customers':
  case 'customer_projects':renderCustomerSpaces();break;
  case 'deleted_boards':renderDeletedBoards();break;
  default:renderGallery();
 }
}
async function load(){
 const sequence=++loadSequence;
 liveSync?.invalidate();
 root.setAttribute('aria-busy','true');
 if(!root.childElementCount)root.append(el('p','cb-empty',wsText('جارٍ تحميل اللوحات…','Loading boards…')));
 try{
  const snapshot=await readBoardsView();
  if(sequence!==loadSequence)return false;
  renderBoardsView(snapshot);
  liveSync?.seed(snapshot);
  if(state?.board)boardSounds?.seed(state);
  else boardSounds?.disconnected();
  return true;
 }catch(e){
  if(sequence!==loadSequence)return;
  state=gallery=null;
  note(e.message);
  root.replaceChildren(el('p','cb-empty',e.message),button(wsText('إعادة محاولة التحميل','Retry loading'),()=>load(),'cb-ws-link'),link('Boards','boards.php'));
  return false;
 }finally{
  if(sequence===loadSequence){
   root.setAttribute('aria-busy','false');
   updateWorkspaceTabs();
  }
 }
}
async function save(action,d={},reload=true){
 if(busy)throw new Error(wsText('جارٍ الحفظ، يرجى الانتظار…','Saving, please wait…'));
 busy=true;liveSync?.invalidate();root.dataset.saving='true';
 note(wsText('جارٍ الحفظ، يرجى الانتظار…','Saving, please wait…'));
 try{
  let result;
  if(state?.personal){
   if(action!=='move_card')throw new Error('Use card details to edit this task.');
   const ids=state.cards.filter(c=>Number(c.fk_list)===Number(d.list)&&Number(c.fk_task)!==Number(d.task));
   const before=ids[Number(d.position)]?.fk_task||0;
   const response=await fetch('personal_action.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({token:cfg.token,action:'move',task_id:d.task,version:state.board.version,payload:JSON.stringify({column:Number(d.list),before})})});
   result=await response.json();if(!response.ok||!result.ok)throw new Error(result.message||wsText('تعذر تأكيد الحفظ','Unable to confirm save'));
  }else result=await api(action,Object.assign({board:cfg.board,version:state?.board.version},d));
  if(reload){
   note(wsText('تم الحفظ؛ جارٍ تحديث العرض…','Saved; refreshing view…'));
   if(!await load()){note(wsText('تم الحفظ لكن تعذر تحديث العرض؛ أعد تحميل اللوحة ولا تكرر الحفظ.','Saved, but the view could not refresh. Reload the board; do not repeat the save.'));return result;}
  }
  note('Saved');return result;
 }catch(error){
  note(wsText('تعذر تأكيد الحفظ: ','Unable to confirm save: ')+error.message);throw error;
 }finally{busy=false;delete root.dataset.saving;}
}
function run(fn){return async()=>{try{await fn();}catch(e){note(e.message);}};}
function formModal(title,fields,submit,help=''){activeFocus=document.activeElement;dialog.querySelector('h2').textContent=tr(title);const body=dialog.querySelector('.cb-dialog-body');body.replaceChildren();const f=el('form','cb-form');if(help)f.append(el('p','cb-hint',tr(help)));for(const spec of fields){const label=el('label','',tr(spec.label)),input=el(spec.options?'select':spec.type==='textarea'?'textarea':'input');input.name=spec.name;input.setAttribute('aria-label',tr(spec.label));if(spec.options){for(const o of spec.options){const opt=el('option','',tr(o.label));opt.value=o.value;if(String(o.value)===String(spec.value??''))opt.selected=true;input.append(opt);}}else{if(input.tagName==='INPUT')input.type=spec.type||'text';input.value=spec.value??'';if(input.type!=='color')input.maxLength=spec.max||255;}if(spec.required!==false)input.required=true;label.append(input);f.append(label);}const error=el('output','cb-error');error.setAttribute('role','alert');const footer=el('footer');const submitButton=el('button','cb-primary',tr('Save'));submitButton.type='submit';footer.append(submitButton,button('Cancel',()=>dialog.close()));f.append(error,footer);f.addEventListener('submit',async e=>{e.preventDefault();const originalLabel=submitButton.textContent;submitButton.disabled=true;submitButton.textContent=wsText('جارٍ الحفظ…','Saving…');try{await submit(Object.fromEntries(new FormData(f)));dialog.close();}catch(err){error.textContent=err.message;note(err.message);}finally{submitButton.disabled=false;submitButton.textContent=originalLabel;}});body.append(f);dialog.showModal();const input=f.querySelector('input,select,textarea');input?.focus();if(input?.select&&input.type!=='color')input.select();}
function menu(title,actions,extras=[]){activeFocus=document.activeElement;dialog.querySelector('h2').textContent=tr(title);const body=dialog.querySelector('.cb-dialog-body');body.replaceChildren(...extras);const list=el('div','cb-menu');for(const [title,fn] of actions)list.append(button(title,()=>{dialog.close();run(fn)();}));body.append(list);dialog.showModal();body.querySelector('button')?.focus();}
// List and card actions share an anchored, non-modal popover. Forms keep their modal behavior.
let activeListPopover=null;
function closeListPopover(restoreFocus=true){
 const current=activeListPopover;if(!current)return;activeListPopover=null;
 current.anchor.setAttribute('aria-expanded','false');current.anchor.removeAttribute('aria-controls');
 if(typeof current.node.hidePopover==='function'&&current.node.matches(':popover-open'))current.node.hidePopover();current.node.remove();
 if(restoreFocus&&current.anchor.isConnected)current.anchor.focus();
}
function listPopover(actions,anchor,heading='List actions',extras=[]){
 if(activeListPopover?.anchor===anchor){closeListPopover();return;}
 closeListPopover(false);
 const pop=el('div','cb-list-popover'+(theme==='dark'?' cb-popover-dark':''));
 pop.id=heading==='Card actions'?'cb-card-actions':heading==='Board menu'||heading==='My Work'?'cb-board-actions':'cb-list-actions';pop.dir=cfg.lang==='ar'?'rtl':'ltr';pop.setAttribute('popover','auto');pop.setAttribute('role','dialog');pop.setAttribute('aria-labelledby',pop.id+'-title');
 const header=el('header','cb-popover-head'),title=el('h2','',tr(heading));title.id=pop.id+'-title';
 const close=button('×',()=>closeListPopover(),'cb-popover-close');close.setAttribute('aria-label',cfg.lang==='ar'?'إغلاق':'Close');header.append(title,close);pop.append(header);for(const extra of extras)pop.append(extra);
 const items=el('div','cb-popover-items');items.setAttribute('role','menu');items.setAttribute('aria-label',tr(heading));
 for(const [name,fn] of actions){
  if((heading==='Card actions'?['Move card','Archive','Card access']:['Sort list','Move left','Background','Archive list','Close board','Reopen board']).includes(name)&&items.children.length){const separator=el('div','cb-popover-separator');separator.setAttribute('role','separator');items.append(separator);}
  const item=button(name,()=>{closeListPopover();run(fn)();},'cb-popover-item');item.setAttribute('role','menuitem');item.tabIndex=-1;if(['Archive list','Close board'].includes(name)||heading==='Card actions'&&name==='Archive')item.classList.add('cb-menu-danger');const paths={'Settings':'M3 3h10v10H3V3ZM5 6h6M5 10h6M6 4v4M10 8v4','Board members':'M5 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM1 14v-2a4 4 0 0 1 8 0v2M11 3a2 2 0 0 1 0 4M11 9a4 4 0 0 1 4 4','Rename board':'M2 11l8-8 3 3-8 8H2v-3ZM9 4l3 3','Close board':'M2 3h12v3H2V3ZM3 6v8h10V6M6 9h4','Reopen board':'M3 6a5 5 0 1 1 0 5M3 2v4h4','Add card':'M8 2v12M2 8h12','Quick edit':'M2 11l8-8 3 3-8 8H2v-3ZM9 4l3 3','Rename':'M2 11l8-8 3 3-8 8H2v-3ZM9 4l3 3','Copy list':'M5 5h9v9H5V5ZM2 11V2h9','Copy card':'M5 5h9v9H5V5ZM2 11V2h9','Move list':'M2 8h12M10 4l4 4-4 4','Move card':'M2 8h12M10 4l4 4-4 4','Archive list':'M2 3h12v3H2V3ZM3 6v8h10V6M6 9h4','Archive':'M2 3h12v3H2V3ZM3 6v8h10V6M6 9h4','Sort list':'M3 2v12M1 11l2 3 2-3M7 3h7M7 7h5M7 11h3','Move left':'M13 8H3M7 4L3 8l4 4','Move right':'M3 8h10M9 4l4 4-4 4','Copy link':'M6 10l4-4M6 5l2-2a3 3 0 0 1 4 4l-2 2M10 11l-2 2a3 3 0 0 1-4-4l2-2','Card access':'M4 7h8v7H4V7ZM5 7V4a3 3 0 0 1 6 0v3'};const svg=document.createElementNS('http://www.w3.org/2000/svg','svg'),path=document.createElementNS('http://www.w3.org/2000/svg','path');svg.setAttribute('viewBox','0 0 16 16');svg.setAttribute('aria-hidden','true');svg.classList.add('cb-menu-icon');path.setAttribute('d',paths[name]||'M3 2h10v12H3V2ZM5 6h6M5 9h6');svg.append(path);item.prepend(svg);items.append(item);
 }
 pop.append(items);document.body.append(pop);activeListPopover={node:pop,anchor};anchor.setAttribute('aria-expanded','true');anchor.setAttribute('aria-controls',pop.id);anchor.setAttribute('aria-haspopup','dialog');
 if(typeof pop.showPopover==='function')pop.showPopover();else pop.classList.add('cb-popover-fallback');
 const rect=anchor.getBoundingClientRect(),gap=8,viewport=window.visualViewport,width=viewport?.width||window.innerWidth,height=viewport?.height||window.innerHeight,offsetX=viewport?.offsetLeft||0,offsetY=viewport?.offsetTop||0;
 pop.style.maxWidth=Math.max(0,width-gap*2)+'px';
 const measured=pop.getBoundingClientRect(),left=Math.max(offsetX+gap,Math.min(rect.left,offsetX+width-measured.width-gap));
 const below=offsetY+height-rect.bottom-gap*2,above=rect.top-offsetY-gap*2,flip=below<160&&above>below;
 pop.style.left=left+'px';pop.style.maxHeight=Math.max(0,flip?above:below)+'px';
 pop.style.top=(flip?Math.max(offsetY+gap,rect.top-gap-Math.min(measured.height,above)):rect.bottom+gap)+'px';
 const buttons=Array.from(items.querySelectorAll('[role=menuitem]'));buttons[0]?.focus();
 pop.addEventListener('keydown',e=>{
  if(e.key==='Escape'){e.preventDefault();closeListPopover();return;}
  if(!['ArrowDown','ArrowUp','Home','End'].includes(e.key))return;e.preventDefault();
  const at=buttons.indexOf(document.activeElement),next=e.key==='Home'?0:e.key==='End'?buttons.length-1:e.key==='ArrowDown'?(at+1)%buttons.length:(at-1+buttons.length)%buttons.length;buttons[next]?.focus();
 });
 pop.addEventListener('toggle',e=>{if(e.newState==='closed'&&activeListPopover?.node===pop)closeListPopover(false);});
}
document.addEventListener('pointerdown',e=>{const current=activeListPopover;if(current&&!current.node.contains(e.target)&&!current.anchor.contains(e.target))closeListPopover(false);});
window.addEventListener('resize',()=>closeListPopover(false));
window.addEventListener('scroll',e=>{if(activeListPopover&&!activeListPopover.node.contains(e.target))closeListPopover(false);},true);
const titleField=(value='',name='title')=>({label:'Title',name,value});
const listOptions=()=>state.lists.filter(l=>!Number(l.archived)).map(l=>({value:l.rowid,label:l.title}));
function personOptions(){return [{value:'',label:state?.board?.staff_only_members?cfg.staffLabels.select:'Select a person'},...(state?.people||gallery.people||[]).map(u=>({value:u.rowid,label:[u.firstname,u.lastname].filter(Boolean).join(' ')||u.login}))];}
function backgroundInk(hex){if(!/^#[0-9a-f]{6}$/i.test(hex||''))return '#fff';const c=hex.slice(1).match(/../g).map(x=>parseInt(x,16)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return .2126*c[0]+.7152*c[1]+.0722*c[2]>.179?'#000':'#fff';}
function makeTileClickable(tile,destination){
 tile.classList.add('cb-clickable-tile');
 tile.addEventListener('click',e=>{
  if(e.defaultPrevented||e.target.closest('a,button,input,select,textarea,label,[role=button]')||window.getSelection()?.toString())return;
  destination.click();
 });
}
function boardGalleryTile(b,href,details,onStar){
 const tile=el('article','cb-board-tile');tile.style.setProperty('--board-bg',b.background||'#182b4e');tile.style.color=b.background_image?'#fff':backgroundInk(b.background||'#182b4e');
 if(b.background_image)tile.style.backgroundImage='linear-gradient(#0009,#000b),url("'+(b.background_url||'board_background.php?board='+Number(b.rowid)+'&v='+encodeURIComponent(b.background_image))+'")';
 const destination=link(b.title,href);tile.append(destination);makeTileClickable(tile,destination);if(cfg.completion&&b.completed)tile.append(el('span','cb-board-done',wsText('البورد مكتمل','Board Done')));for(const text of details)tile.append(el('small','',text));
 if(onStar){const star=button(Number(b.starred)?'★':'☆',run(onStar),'cb-star');star.setAttribute('aria-label',wsText(Number(b.starred)?'إزالة من المفضلة: ':'إضافة إلى المفضلة: ',Number(b.starred)?'Remove from favorites: ':'Add to favorites: ')+b.title);star.setAttribute('aria-pressed',String(Boolean(Number(b.starred))));tile.append(star);}return tile;
}
function renderGallery(){root.replaceChildren();const shell=el('div','cb-boards-home'),sidebar=el('aside','cb-boards-sidebar'),center=el('section','cb-boards-center');sidebar.setAttribute('aria-hidden','true');shell.append(sidebar,center);root.append(shell);const head=el('div','cb-page-head');head.append(el('h1','',tr('Boards')),button(archiveGallery?'Active boards':'Archived boards',run(async()=>{archiveGallery=!archiveGallery;await load();})));if(gallery.can_create&&!archiveGallery)head.append(button('Create board',()=>formModal('Create board',[titleField(),{label:'Background',name:'background',type:'color',value:'#0c66e4'},{label:'Team',name:'team',options:gallery.teams.map(t=>({value:t.rowid,label:t.nom}))}],async d=>{const r=await save('create_board',{...d,request:cfg.request},false);location.href=localizedUrl('boards.php?id='+r.id);}),'cb-primary'));if(cfg.boardDelete)head.append(link(wsText('البوردز المحذوفة','Deleted boards'),'boards.php?view=deleted','cb-ws-link'));center.append(head);const q=search.value.toLocaleLowerCase();const boards=gallery.boards.filter(b=>b.title.toLocaleLowerCase().includes(q));for(const starred of [true,false]){const group=boards.filter(b=>Boolean(Number(b.starred))===starred);if(!group.length)continue;center.append(el('h2','cb-section-title',tr(starred?'Favorites':'Your boards')));const grid=el('section','cb-gallery');for(const b of group){const tile=boardGalleryTile(b,'boards.php?id='+b.rowid,[tr('Private')+' · '+tr(b.role)],async()=>{await api('star',{board:b.rowid,starred:!Number(b.starred)});await load();});grid.append(tile);}center.append(grid);}if(!boards.length)center.append(el('p','cb-empty',tr(q?'No matching results':'No boards yet')));if(q.length>=2){const current=search.value;api('search').then(result=>{if(search.value!==current||state||sharedMode)return;const found=el('div','cb-search-results');found.append(el('h2','cb-section-title',tr('Cards')));const grid=el('section','cb-shared-grid');for(const t of result.tasks){const c=button(t.title,()=>openCard(t.rowid),'cb-card');c.prepend(priorityBand(t.priority));c.append(el('small','',t.ref));grid.append(c);}if(!result.tasks.length)grid.append(el('p','cb-empty',tr('No matching results')));found.append(grid);root.querySelector('.cb-search-results')?.remove();center.append(found);}).catch(e=>note(e.message));}}
const summaryFilters={board:'',due:'',priority:''};
const summaryViewKey='cpo-boards-mywork-view:'+cfg.entity+':'+cfg.user;
let summaryView='list';try{const saved=localStorage.getItem(summaryViewKey);if(['list','cards'].includes(saved))summaryView=saved;}catch(e){}
function renderSummary(){
 closeListPopover(false);root.replaceChildren();const wrap=el('section','cb-mywork-summary'),head=el('header','cb-summary-head');wrap.dataset.view=summaryView;head.append(el('h1','',tr('My Work')),button(state.archived?'Active tasks':'Archived tasks',()=>{archiveGallery=!archiveGallery;load();}));wrap.append(head,el('p','cb-hint',tr('Assigned tasks from your boards. Open the original board to move a card.')));
 const controls=el('div','cb-summary-filters');function choice(name,key,options){const s=el('select');s.setAttribute('aria-label',tr(name));const all=el('option','',tr(name));all.value='';s.append(all);for(const o of options){const v=el('option','',tr(o.label));v.value=o.value;s.append(v);}s.value=summaryFilters[key];s.onchange=()=>{summaryFilters[key]=s.value;renderSummary();};return s;}
 const boards=[...new Map(state.tasks.filter(t=>t.board).map(t=>[t.board.id,{value:t.board.id,label:t.board.title}])).values()];controls.append(choice('All boards','board',boards),choice('All dates','due',[{value:'overdue',label:'Overdue'},{value:'today',label:'Today'},{value:'none',label:'No date'}]),choice(wsText('كل الأولويات','All priorities'),'priority',['urgent','high','normal','low'].map(value=>({value,label:boardsLabel('priority_'+value,workspacePriority(value))}))),button('Clear filters',()=>{summaryFilters.board='';summaryFilters.due='';summaryFilters.priority='';search.value='';renderSummary();}));wrap.append(controls);
 const views=el('div','cb-summary-views');views.setAttribute('role','group');views.setAttribute('aria-label',wsText('طريقة عرض المهام','Task view'));
 for(const [value,label] of [['list',wsText('قائمة','List')],['cards',wsText('كروت','Cards')]]){
  const toggle=button(label,()=>{summaryView=value;wrap.dataset.view=value;for(const item of views.children)item.setAttribute('aria-pressed',String(item===toggle));try{localStorage.setItem(summaryViewKey,value);}catch(e){}},'cb-summary-view');
  toggle.setAttribute('aria-pressed',String(summaryView===value));views.append(toggle);
 }
 controls.append(views);
 const now=new Date(),today=new Date(now.getFullYear(),now.getMonth(),now.getDate()),query=search.value.trim().toLocaleLowerCase();const matching=state.tasks.filter(t=>{if(summaryFilters.priority&&(['urgent','high','normal','low'].includes(t.priority)?t.priority:'normal')!==summaryFilters.priority)return false;if(summaryFilters.board&&String(t.board?.id)!==summaryFilters.board)return false;if(query&&![t.title,t.ref,t.board?.title,t.list?.title,t.shipment?.label].filter(Boolean).join(' ').toLocaleLowerCase().includes(query))return false;const deadline=t.date_deadline?new Date(t.date_deadline.replace(' ','T')):null;if(summaryFilters.due==='none')return !deadline;if(summaryFilters.due==='today')return deadline&&deadline.toDateString()===today.toDateString();if(summaryFilters.due==='overdue')return deadline&&deadline<today&&t.status!=='done';return true;});
 const groups=new Map();for(const t of matching){const key=t.board?'board:'+t.board.id:t.location==='restricted'?'restricted':'unplaced';if(!groups.has(key))groups.set(key,{board:t.board,label:t.board?.title||tr(key==='restricted'?'Shared cards':'Other tasks'),tasks:[]});groups.get(key).tasks.push(t);}
 for(const group of groups.values()){const section=el('section','cb-summary-group'),heading=el('h2');if(group.board&&!state.archived)heading.append(link(group.label,'boards.php?id='+group.board.id));else heading.textContent=group.label;section.append(heading);for(const t of group.tasks){const row=el('article','cb-summary-row');row.dataset.task=t.id;const task=button(t.title,()=>openCard(t.id),'cb-summary-title'),details=el('div','cb-summary-details');task.dir='auto';const context=el('div','cb-summary-context');for(const [label,value] of [[boardsLabel('dashboardCustomer','Customer'),t.customer?.label],[boardsLabel('dashboardProject','Project'),t.project?.title||t.project?.label]]){const line=el('div','cb-summary-context-line'),name=el('bdi','',value||wsText('غير متاح','Not available'));name.dir='auto';line.append(el('span','cb-summary-context-label',label+':'),name);context.append(line);}details.append(context,el('bdi','',t.ref));if(t.list)details.append(el('bdi','',t.list.title));if(t.shipment){const a=link(t.shipment.label,'/custom/chinaplanetlogistics/card.php?id='+t.shipment.id);a.dir='auto';details.append(a);}const date=el('time','cb-summary-date',t.date_deadline?t.date_deadline.slice(0,10):tr('No date'));if(t.date_deadline)date.dateTime=t.date_deadline.replace(' ','T');row.append(priorityBand(t.priority),task,details,date,el('span','cb-summary-state',cfg.lang==='ar'?tr(t.status):({todo:'To do',in_progress:'In progress',waiting:'Waiting',review:'Review',done:'Done',cancelled:'Cancelled'}[t.status]||t.status)));section.append(row);}wrap.append(section);}
 if(!matching.length)wrap.append(el('p','cb-empty',tr('No assigned tasks match these filters')));root.append(wrap);
}

function renderShared(tasks){root.replaceChildren(el('h1','cb-page-head',tr('Shared with me')),el('p','cb-hint',tr('Card only sharing does not grant access to the board.')));const grid=el('section','cb-shared-grid');for(const t of tasks.filter(t=>(t.title+' '+t.ref).toLocaleLowerCase().includes(search.value.toLocaleLowerCase()))){const card=button(t.title,()=>openCard(t.rowid),'cb-card');card.prepend(priorityBand(t.priority));card.append(el('small','',t.ref));grid.append(card);}root.append(grid);if(!tasks.length)root.append(el('p','cb-empty',tr('No shared cards')));}
function inlineName(container,value,commit){const input=el('input','cb-inline-title');input.value=value;input.maxLength=255;input.setAttribute('aria-label',tr('Title'));const controls=el('span','cb-inline-controls');const saveButton=button('Save',run(async()=>{saveButton.disabled=true;try{if(!input.value.trim())throw new Error(tr('Title'));await commit(input.value);controls.remove();}finally{saveButton.disabled=false;}}),'cb-primary');controls.append(input,saveButton,button('Cancel',()=>renderBoard()));input.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();renderBoard();}if(e.key==='Enter'){e.preventDefault();saveButton.click();}});container.replaceChildren(controls);input.focus();input.select();}
function filterSelect(label,key,opts){const select=el('select','cb-filter');select.setAttribute('aria-label',tr(label));const all=el('option','',tr(label));all.value='';select.append(all);for(const o of opts){const opt=el('option','',tr(o.label));opt.value=o.value;opt.selected=String(filters[key])===String(o.value);select.append(opt);}select.addEventListener('change',()=>{filters[key]=select.value;renderBoard();});return select;}
function cardLabels(c){const items=[...(c.details.labels||[]),...(c.counters.labels||[]).map(l=>({name:(cfg.lang?.startsWith('ar')?l.label_ar:l.label_en)||l.label_en||l.code,color:l.color}))];return items.filter((l,i)=>items.findIndex(x=>x.name===l.name)===i);}
function matches(c){const q=search.value.toLocaleLowerCase();if(!(c.title+' '+c.ref+' '+cardLabels(c).map(l=>l.name).join(' ')).toLocaleLowerCase().includes(q))return false;if(filters.member&&String(c.fk_user_assign)!==filters.member)return false;if(filters.status&&c.status!==filters.status)return false;if(filters.label&&!cardLabels(c).some(l=>l.name===filters.label))return false;const day=(c.date_deadline||'').slice(0,10),today=new Date().toLocaleDateString('en-CA');if(filters.due==='none'&&day)return false;if(filters.due==='today'&&day!==today)return false;if(filters.due==='overdue'&&(!day||day>=today||c.status==='done'))return false;return true;}
function renderBoard(){closeListPopover(false);const b=state.board,editable=['manager','editor'].includes(b.role)&&b.can_edit&&!Number(b.archived),manager=b.role==='manager'&&b.can_edit&&!Number(b.archived);root.replaceChildren();const wrap=el('section','cb-workspace');if(b.background_image){wrap.classList.add('cb-image-background');wrap.style.backgroundImage='url("board_background.php?board='+Number(b.rowid)+'&v='+encodeURIComponent(b.background_image)+'")';}wrap.style.setProperty('--board-bg',b.background);const head=el('header','cb-board-head');head.append(link(tr('Boards'),cfg.workspaces?'boards.php?view=general':'boards.php'));if(b.supplier_context){
 const ctx=b.supplier_context;
 const bc=el('nav','cb-workspace-breadcrumb');
 bc.setAttribute('aria-label',wsText('مسار المورد والطلبية','Supplier and purchase order path'));
 bc.append(link(wsText('مساحات الموردين','Supplier workspaces'),'boards.php?view=suppliers'),el('span','',' / '),
  Number(ctx.workspace_enabled)?link(ctx.supplier_name,'boards.php?view=suppliers&supplier='+Number(ctx.supplier_id)):el('span','',ctx.supplier_name),el('span','',' / '+ctx.ref));
 wrap.prepend(bc);
 if(ctx.kind!=='project')head.append(link(wsText('طلبية الشراء','Purchase order'),'/fourn/commande/card.php?id='+Number(ctx.rowid),'cb-ws-link'));
 head.append(link(wsText('مشروع العميل','Customer project'),'/projet/card.php?id='+Number(ctx.project_id),'cb-ws-link'));
 if(b.supplier_account)head.append(link(wsText('كشف حساب الطلبية','Order statement'),supplierStatement(ctx),'cb-ws-link'));
}if(b.workspace_project){const bc=el('nav','cb-workspace-breadcrumb');bc.setAttribute('aria-label',cfg.lang==='ar'?'مسار العميل والمشروع':'Customer and project path');bc.append(link(cfg.lang==='ar'?'مساحات العملاء':'Customer workspaces','boards.php'),el('span','',' / '),link(b.workspace_project.customer_name||(cfg.lang==='ar'?'مشروعات العميل':'Customer projects'),'boards.php?customer='+b.workspace_project.fk_soc),el('span','',' / '+b.workspace_project.ref+' · '+b.workspace_project.title));wrap.prepend(bc);}const title=el('div','cb-title');title.append(manager?button(b.title,()=>inlineName(title,b.title,title=>save('rename_board',{title})),'cb-board-name'):el('h1','cb-board-name',tr(b.title)));head.append(title,el('span','cb-private',tr('Private')));if(cfg.accountStatements&&b.workspace_project)head.append(link(wsText('كشف حساب المشروع','Project statement'),'account.php?customer='+Number(b.workspace_project.fk_soc)+'&project='+Number(b.workspace_project.rowid),'cb-ws-link'));if(cfg.accountExpenses&&b.workspace_project)head.append(link(wsText('+ إضافة مصروف','+ Add expense'),'account.php?customer='+Number(b.workspace_project.fk_soc)+'&project='+Number(b.workspace_project.rowid)+'#expense','cb-ws-link'));const avatars=el('div','cb-avatars');for(const member of state.members){const name=[member.firstname,member.lastname].filter(Boolean).join(' ')||member.login;const a=el('span','cb-avatar',(name.slice(0,2)).toUpperCase());a.title=name+' · '+tr(member.role);avatars.append(a);}head.append(avatars);if(b.workspace_project&&cfg.supplierWorkspaces)head.append(button(wsText('الموردون','Suppliers'),()=>window.CPOSupplierLinks.open(cfg,{project_id:Number(b.workspace_project.rowid)}),'cb-ws-link'));if(manager)head.append(button('Share',()=>shareBoard(),'cb-share'));head.append(button('Board menu',boardMenu,'cb-menu-open'));wrap.append(head);if(b.supplier_context?.kind==='project')window.CPOSupplierLinks.board(cfg,Number(b.rowid),wrap,openCard);const toolbar=el('div','cb-toolbar');toolbar.append(filterSelect('All members','member',state.members.map(m=>({value:m.fk_user,label:[m.firstname,m.lastname].filter(Boolean).join(' ')||m.login}))),filterSelect('All dates','due',[{value:'overdue',label:'Overdue'},{value:'today',label:'Today'},{value:'none',label:'No date'}]),filterSelect('All labels','label',[...new Set(state.cards.flatMap(c=>cardLabels(c).map(l=>l.name)))].map(name=>({value:name,label:name}))),filterSelect('All states','status',['todo','in_progress','waiting','review','done'].map(s=>({value:s,label:s}))),button('Clear filters',()=>{filters={member:'',due:'',label:'',status:''};search.value='';renderBoard();}));wrap.append(toolbar);if(cfg.completion&&!state.personal){const done=Number(state.counts?.done_tasks||0),open=Number(state.counts?.open_tasks||0);wrap.append(el('p','cb-completion-summary',wsText('مهام مفتوحة: ','Open tasks: ')+open+' · '+wsText('مهام مكتملة: ','Done tasks: ')+done+' · '+(b.completed?wsText('البورد مكتمل','Board Done'):wsText('البورد مفتوح','Board open'))));if(b.completed&&open)wrap.append(el('p','cb-completion-warning',wsText('هذا البورد مكتمل لكن ما زالت به مهام مفتوحة: ','This board is Done but still has open tasks: ')+open));}if(cfg.completion&&!state.personal)wrap.append(el('p','cb-task-state-help',wsText('نقل البطاقة بين القوائم لا يغيّر حالة المهمة. استخدم إنهاء المهمة من خيارات البطاقة.','Moving a card between lists does not change task status. Use Mark task Done in Card actions.')));const lanes=el('div','cb-lanes');lanes.setAttribute('role','list');for(const list of state.lists.filter(l=>!Number(l.archived))){const lane=el('section','cb-list');lane.dataset.list=list.rowid;lane.setAttribute('aria-label',list.title);const lh=el('header','cb-list-head'),lc=el('div','cb-list-title');lc.append((manager||state.personal)?button(list.title,()=>inlineName(lc,list.title,title=>state.personal?personalRename(list,title):save('rename_list',{list:list.rowid,title}))):el('h2','',list.title));const cards=state.cards.filter(c=>Number(c.fk_list)===Number(list.rowid)&&matches(c));lh.append(lc,el('span','cb-count',String(cards.length)));if(editable){const more=button('⋯',e=>state.personal?personalListMenu(list,e.currentTarget):listMenu(list,e.currentTarget),'cb-ellipsis');more.setAttribute('aria-label',tr('List actions')+' · '+list.title);more.setAttribute('aria-haspopup','dialog');more.setAttribute('aria-expanded','false');lh.append(more);}lane.append(lh);const stack=el('div','cb-stack');for(const c of cards)stack.append(card(c,editable,manager));lane.append(stack);if(state.personal)lane.append(link('+ '+tr('Add card'),'new.php?column='+list.rowid,'cb-add-card'));if(editable&&b.can_create_card&&!state.personal)lane.append(button('+ '+tr('Add card'),()=>addCard(lane,list),'cb-add-card'));lanes.append(lane);if((manager||state.personal)&&window.cpBoardsLivePointer){const handle=el('button','cb-list-handle','⠿');handle.title=tr('Move');handle.type='button';handle.setAttribute('aria-label',wsText('نقل القائمة: ','Move list: ')+list.title);handle.addEventListener('click',e=>state.personal?personalListMenu(list,e.currentTarget):listMenu(list,e.currentTarget));lh.prepend(handle);window.cpBoardsLivePointer(lane,{handle:'.cb-list-handle',disabled:()=>busy,drop:(e,target)=>{const to=target?.closest('.cb-list');if(!to||to===lane)return;const ids=state.lists.filter(l=>!Number(l.archived)).map(l=>Number(l.rowid)),from=ids.indexOf(Number(list.rowid)),at=ids.indexOf(Number(to.dataset.list));ids.splice(from,1);ids.splice(at,0,Number(list.rowid));run(()=>state.personal?personalSaveColumns(ids.map(id=>personalColumnData().find(c=>c.id===id))):save('reorder_lists',{ids}))();}});}}if(manager||state.personal)lanes.append(button('+ '+tr('Add another list'),()=>formModal('Add another list',[titleField()],d=>state.personal?personalAdd(d.title):save('add_list',d)),'cb-add-list'));wrap.append(lanes,el('p','cb-board-note',tr(Number(b.archived)?'Reopen board':b.role==='viewer'?'Read only':'Lists organize work; business state is managed in card details.')));root.append(wrap);}
function card(c,editable,manager){const a=el('article','cb-card');a.dataset.task=c.fk_task;a.dataset.list=c.fk_list;a.addEventListener('dragstart',e=>e.preventDefault());if(c.cover_asset_id){const cover=el('img','cb-cover');cover.src='asset.php?action=preview&asset_id='+c.cover_asset_id;cover.alt='';cover.loading='lazy';a.append(cover);}else if(c.details.cover_color){const cover=el('div','cb-cover');cover.style.background=c.details.cover_color;a.append(cover);}if(c.status==='done')a.append(el('span','cb-task-done',wsText('مكتملة','Done')));else if(['todo','in_progress','waiting','review','cancelled'].includes(c.status))a.append(el('span','cb-task-state',wsText('حالة المهمة: ','Task status: ')+(cfg.lang==='ar'?tr(c.status):({todo:'To do',in_progress:'In progress',waiting:'Waiting',review:'Review',cancelled:'Cancelled'}[c.status]))));const labels=el('div','cb-labels');for(const l of cardLabels(c)){const badge=el('span','',l.name);badge.style.background=l.color;labels.append(badge);}a.prepend(priorityBand(c.priority));a.append(labels,button(c.title,()=>openCard(c.fk_task),'cb-card-title'));const references=el('div','cb-card-erp');for(const [key,en,ar] of [['customer','Customer','العميل'],['shipment','Shipment','الشحنة'],['project','Project','المشروع']]){if(!c.erp?.[key])continue;const row=el('div','cb-card-erp-row');row.append(el('span','cb-card-erp-label',cfg.lang==='ar'?ar:en));const value=el('bdi','',c.erp[key]);value.dir='auto';row.append(value);references.append(row);}if(references.childElementCount)a.append(references);const meta=el('footer','cb-card-meta');if(c.date_deadline)meta.append(el('span','cb-date',c.date_deadline.slice(0,10)));const ct=c.counters;for(const [key,icon] of [['comments','◌'],['checklist_total','☑']])if(Number(ct[key])>0)meta.append(el('span','',icon+' '+(key==='checklist_total'?Number(ct.checklist_done)+'/'+Number(ct[key]):ct[key])));if(Number(c.asset_count)>0)meta.append(el('span','','⌕ '+c.asset_count));meta.append(el('small','',c.ref));a.append(meta);if(editable&&(c.editable||state.personal)){const more=button('⋯',e=>cardMenu(c,manager,e.currentTarget),'cb-card-menu');more.setAttribute('aria-label',tr('Card actions')+' · '+c.title);more.setAttribute('aria-haspopup','dialog');more.setAttribute('aria-expanded','false');a.append(more);const handle=button('Move',()=>moveBoardCard(c),'cb-card-handle');handle.title=tr('Move');handle.setAttribute('aria-label',wsText('نقل البطاقة: ','Move card: ')+c.title);handle.setAttribute('aria-describedby','cb-live-move-help');a.append(handle);if(window.cpBoardsLivePointer)window.cpBoardsLivePointer(a,{handle:'.cb-card-handle',disabled:()=>busy,move:(e,target)=>{root.querySelectorAll('.cb-drop-target').forEach(n=>n.classList.remove('cb-drop-target'));target?.closest('.cb-list')?.classList.add('cb-drop-target');root.querySelectorAll('.cb-insert-before').forEach(n=>n.classList.remove('cb-insert-before'));const over=target?.closest('.cb-card');if(over&&over!==a)over.classList.add('cb-insert-before');},end:()=>root.querySelectorAll('.cb-drop-target,.cb-insert-before').forEach(n=>n.classList.remove('cb-drop-target','cb-insert-before')),drop:(e,target)=>{const lane=target?.closest('.cb-list');if(!lane)return;const over=target.closest('.cb-card');let position=state.cards.filter(x=>Number(x.fk_list)===Number(lane.dataset.list)&&Number(x.fk_task)!==Number(c.fk_task)).length;if(over&&over!==a)position=state.cards.filter(x=>Number(x.fk_list)===Number(lane.dataset.list)&&Number(x.fk_task)!==Number(c.fk_task)).findIndex(x=>Number(x.fk_task)===Number(over.dataset.task));run(()=>save('move_card',{task:c.fk_task,list:lane.dataset.list,position}))();}});}return a;}
function addCard(lane,list){if(lane.querySelector('.cb-add-form'))return;const f=el('form','cb-add-form'),title=el('textarea');title.placeholder=tr('Enter a title or paste a link');title.required=true;title.maxLength=255;title.setAttribute('aria-label',tr('Title'));const request=Array.from(crypto.getRandomValues(new Uint8Array(24)),x=>x.toString(16).padStart(2,'0')).join('');const error=el('output','cb-error'),foot=el('footer'),submit=el('button','cb-primary',tr('Add card'));submit.type='submit';foot.append(submit,button('Cancel',()=>f.remove()));f.append(title,error,foot);lane.append(f);title.focus();f.addEventListener('submit',async e=>{e.preventDefault();submit.disabled=true;try{await save('add_card',{list:list.rowid,title:title.value,request});}catch(err){error.textContent=err.message;}finally{submit.disabled=false;}});title.addEventListener('keydown',e=>{if(e.key==='Escape')f.remove();if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();f.requestSubmit();}});}
function shareBoard(){
 const staffOnly=state.board.staff_only_members,members=el('div','cb-member-list');
 for(const m of state.members){
  const name=[m.firstname,m.lastname].filter(Boolean).join(' ')||m.login;
  const row=el('p','',name+' · '+tr(m.role));
  if(staffOnly){const remove=button(cfg.staffLabels.remove,run(()=>save('share_board',{user:m.fk_user,role:'remove'})));remove.setAttribute('aria-label',cfg.staffLabels.remove+' · '+name);row.append(' ',remove);}
  members.append(row);
 }
 formModal('Board members',[{label:staffOnly?cfg.staffLabels.member:'Member',name:'user',options:personOptions()},{label:'Role',name:'role',options:['viewer','editor','manager','remove'].map(r=>({value:r,label:r}))}],d=>save('share_board',d),staffOnly?cfg.staffLabels.hint:'');
 dialog.querySelector('form').prepend(members);
}
function cardAccess(c){formModal('Card access',[{label:state.board.staff_only_members?cfg.staffLabels.member:'Member',name:'user',options:personOptions()},{label:'Role',name:'role',options:['viewer','editor','remove'].map(r=>({value:r,label:r}))}],d=>save('share_card',{...d,task:c.fk_task}),'Card only sharing does not grant access to the board.');const grants=el('div');for(const g of state.grants.filter(g=>Number(g.fk_task)===Number(c.fk_task))){const u=state.people.find(u=>Number(u.rowid)===Number(g.fk_user));grants.append(el('p','',(u?.login||g.fk_user)+' · '+tr(g.role)));}dialog.querySelector('form').prepend(grants);}
function listMenu(l,anchor){const actions=[['Sort list',()=>formModal('Sort list',[{label:'Sort list',name:'sort',options:['title','due','newest','oldest'].map(s=>({value:s,label:s}))}],d=>save('sort_list',{...d,list:l.rowid}))]];if(state.board.can_create_card)actions.unshift(['Add card',()=>addCard(root.querySelector('[data-list="'+l.rowid+'"]'),l)]);if(state.board.role==='manager')actions.push(['Rename',()=>formModal('Rename',[titleField(l.title)],d=>save('rename_list',{...d,list:l.rowid}))],['Copy list',()=>formModal('Copy list',[titleField(l.title+' copy')],d=>save('copy_list',{...d,list:l.rowid}),'Copies title, description, dates, labels, custom fields and checklists. Files stay on the original; list copies also include comments.')],['Move list',async()=>{const g=await api('gallery',null,{general:state.board.workspace_project?0:1});const dest=g.boards.filter(b=>Number(b.rowid)!==Number(cfg.board)&&b.role==='manager'&&Number(b.workspace_project?.rowid||0)===Number(state.board.workspace_project?.rowid||0));if(!dest.length)throw new Error('Create another board or request manager access first.');formModal('Move list',[{label:'Destination board',name:'destination',options:dest.map(b=>({value:b.rowid,label:b.title}))}],d=>save('move_list',{...d,list:l.rowid,destination_version:dest.find(b=>Number(b.rowid)===Number(d.destination)).version}));}],['Move left',()=>listStep(l,-1)],['Move right',()=>listStep(l,1)],['Archive list',()=>save('archive_list',{list:l.rowid})]);const order=['Add card','Copy list','Move list','Sort list','Rename','Move left','Move right','Archive list'];if(state.board.supplier_context){const i=actions.findIndex(a=>a[0]==='Move list');if(i>=0)actions.splice(i,1);}actions.sort((a,b)=>order.indexOf(a[0])-order.indexOf(b[0]));listPopover(actions,anchor);}
function listStep(l,delta){const ids=state.lists.filter(l=>!Number(l.archived)).map(l=>Number(l.rowid)),index=ids.indexOf(Number(l.rowid)),to=Math.min(ids.length-1,Math.max(0,index+delta));ids.splice(index,1);ids.splice(to,0,Number(l.rowid));return save('reorder_lists',{ids});}
function cardMenu(c,manager,anchor){if(state.personal){listPopover([['Comments, files, checklists and details',()=>openCard(c.fk_task)],['Move card',()=>formModal('Move card',[{label:'List',name:'list',value:c.fk_list,options:listOptions()},{label:'Position',name:'position',type:'number',value:0}],d=>save('move_card',{...d,task:c.fk_task}))]],anchor,'Card actions');return;}const actions=[['Comments, files, checklists and details',()=>openCard(c.fk_task)],['Quick edit',()=>formModal('Quick edit',[titleField(c.title)],d=>save('rename_card',{...d,task:c.fk_task,task_version:c.task_version}))],['Move card',()=>formModal('Move card',[{label:'List',name:'list',value:c.fk_list,options:listOptions()},{label:'Position',name:'position',type:'number',value:0}],d=>save('move_card',{...d,task:c.fk_task}))],['Copy card',()=>formModal('Copy card',[titleField(c.title+' copy'),{label:'List',name:'list',value:c.fk_list,options:listOptions()}],d=>save('copy_card',{...d,task:c.fk_task}),'Copies title, description, dates, labels, custom fields and checklists. Files stay on the original; list copies also include comments.')],['Archive',()=>save('archive_card',{task:c.fk_task})],['Copy link',async()=>{await navigator.clipboard.writeText(new URL('card.php?id='+c.fk_task,location.href).href);note('Saved');}]];if(c.can_complete)actions.unshift([c.status==='done'?wsText('إعادة فتح المهمة','Reopen task'):wsText('إنهاء المهمة','Mark task Done'),()=>save(c.status==='done'?'reopen_completed_card':'complete_card',{task:c.fk_task,task_version:c.task_version})]);if(manager)actions.push(['Card access',()=>cardAccess(c)]);listPopover(actions,anchor,'Card actions');}
async function personalSaveColumns(columns){const res=await fetch('personal_action.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({token:cfg.token,action:'columns',version:state.board.version,payload:JSON.stringify(columns)})});const result=await res.json();if(!res.ok||!result.ok)throw new Error(result.message);await load();}
function personalColumnData(){return state.personal_state.columns.map(c=>({id:Number(c.rowid),name:c.label_en,color:c.color}));}
function personalRename(list,title){const columns=personalColumnData();columns.find(c=>c.id===Number(list.rowid)).name=title;return personalSaveColumns(columns);}
function personalAdd(title){const columns=personalColumnData();columns.push({id:0,name:title,color:'#2563eb'});return personalSaveColumns(columns);}
function personalStep(list,delta){const columns=personalColumnData(),at=columns.findIndex(c=>c.id===Number(list.rowid)),to=Math.max(0,Math.min(columns.length-1,at+delta));columns.splice(to,0,...columns.splice(at,1));return personalSaveColumns(columns);}
function personalListMenu(list,anchor){listPopover([['Add card',()=>location.href='new.php?column='+list.rowid],['Rename',()=>formModal('Rename',[titleField(list.title)],d=>personalRename(list,d.title))],['Move left',()=>personalStep(list,-1)],['Move right',()=>personalStep(list,1)],['Background',()=>formModal('Background',[{label:'Background',name:'color',type:'color',value:list.color||'#2563eb'}],d=>{const cols=personalColumnData();cols.find(c=>c.id===Number(list.rowid)).color=d.color;return personalSaveColumns(cols);})],['Personal columns',personalColumns]],anchor);}
async function personalColumns(){
activeFocus=document.activeElement;dialog.querySelector('h2').textContent=tr('Personal columns');const body=dialog.querySelector('.cb-dialog-body');body.replaceChildren();const f=el('form','cb-form'),rows=el('div','cb-column-rows');
function row(c={}){const r=el('div','cb-column-row');r.dataset.id=c.rowid||0;const name=el('input');name.name='name';name.value=c.label_en||'';name.required=true;name.maxLength=70;name.setAttribute('aria-label',tr('Title'));const color=el('input');color.type='color';color.name='color';color.value=c.color||'#2563eb';color.setAttribute('aria-label',tr('Background'));r.append(name,color,button('↑',()=>{if(r.previousElementSibling)rows.insertBefore(r,r.previousElementSibling);}),button('↓',()=>{if(r.nextElementSibling)rows.insertBefore(r.nextElementSibling,r);}));rows.append(r);}
for(const c of state.personal_state.columns)row(c);const error=el('output','cb-error'),submit=el('button','cb-primary',tr('Save'));submit.type='submit';f.append(rows,button('+ '+tr('Add another list'),()=>row()),error,submit);body.append(f);dialog.showModal();rows.querySelector('input')?.focus();f.addEventListener('submit',async e=>{e.preventDefault();submit.disabled=true;try{const data=Array.from(rows.children,r=>({id:Number(r.dataset.id),name:r.querySelector('[name=name]').value,color:r.querySelector('[name=color]').value}));const res=await fetch('personal_action.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({token:cfg.token,action:'columns',version:state.board.version,payload:JSON.stringify(data)})});const result=await res.json();if(!res.ok||!result.ok)throw new Error(result.message);dialog.close();await load();}catch(err){error.textContent=err.message;}finally{submit.disabled=false;}});
}
function boardSettings(){
 const b=state.board;
 formModal('Settings',[{label:'Description',name:'description',type:'textarea',required:false,value:b.description,max:4000},{label:'Background',name:'background_mode',value:b.background_image?'image':'color',options:[{value:'color',label:'Color'},{value:'image',label:'Image'}]},{label:'Background color',name:'background',type:'color',value:b.background}],async d=>{
  const file=dialog.querySelector('[name=background_image]').files[0];
  if(d.background_mode==='image'&&file){
   if(busy)throw new Error('A save is already in progress.');busy=true;
   try{const data=new FormData();for(const [key,value] of Object.entries({...d,board:cfg.board,version:state.board.version,token:cfg.token}))data.append(key,value);data.append('background_image',file);const response=await fetch('board_background.php',{method:'POST',body:data});let out;try{out=await response.json();}catch(e){throw new Error(tr('Unable to upload image.'));}if(!response.ok||!out.ok)throw new Error(out.error||tr('Unable to upload image.'));await load();note('Saved');}finally{busy=false;}
  }else{if(d.background_mode==='image'&&!b.background_image)throw new Error(tr('Choose a background image.'));await save('settings',d);}
 });
 const f=dialog.querySelector('form'),footer=f.querySelector('footer'),label=el('label','',tr('Background image')),input=el('input');input.type='file';input.name='background_image';input.accept='image/jpeg,image/png,image/webp';label.append(input,el('small','cb-hint',tr('JPG, PNG or WebP · up to 5 MB')));f.insertBefore(label,footer);
 const preview=el('div','cb-background-preview');preview.style.background=b.background;if(b.background_image)preview.style.backgroundImage='url("board_background.php?board='+Number(b.rowid)+'&v='+encodeURIComponent(b.background_image)+'")';f.insertBefore(preview,footer);
 let objectUrl=null;const mode=f.querySelector('[name=background_mode]'),color=f.querySelector('[name=background]');const update=()=>{label.hidden=mode.value!=='image';color.closest('label').hidden=mode.value!=='color';preview.style.backgroundColor=color.value;preview.style.backgroundImage=mode.value==='image'?(objectUrl?'url("'+objectUrl+'")':b.background_image?'url("board_background.php?board='+Number(b.rowid)+'&v='+encodeURIComponent(b.background_image)+'")':'none'):'none';};
 mode.addEventListener('change',update);color.addEventListener('input',update);input.addEventListener('change',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);objectUrl=input.files[0]?URL.createObjectURL(input.files[0]):null;update();});dialog.addEventListener('close',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);},{once:true});update();
}
function boardMenu(e){const anchor=e.currentTarget;if(state.personal){listPopover([['Personal columns',personalColumns],['Add card',()=>location.href='new.php']],anchor,'My Work');return;}const manager=state.board.role==='manager'&&state.board.can_edit,actions=[['Archive',archiveMenu]];if(manager){if(Number(state.board.archived))actions.push(['Reopen board',()=>save('reopen_board')]);else actions.push(['Settings',boardSettings],['Board members',shareBoard],['Rename board',()=>formModal('Rename board',[titleField(state.board.title)],d=>save('rename_board',d))],['Close board',()=>save('close_board')]);}if(manager&&cfg.completion&&!Number(state.board.archived))actions.unshift([state.board.completed?wsText('إعادة فتح البورد','Reopen completed board'):wsText('إنهاء البورد','Mark board Done'),()=>formModal(state.board.completed?wsText('إعادة فتح البورد','Reopen completed board'):wsText('إنهاء البورد','Mark board Done'),[],()=>save(state.board.completed?'reopen_completed_board':'complete_board'),wsText('تُحفظ حالة البورد فقط. المشروع ومهامه لا تتغير. المهام المفتوحة: ','Only the board status changes. The project and tasks stay unchanged. Open tasks: ')+Number(state.counts?.open_tasks||0))]);if(manager&&state.board.workspace_project&&!Number(state.board.archived))actions.push([wsText('نشر البورد للعميل','Publish board to customer'),()=>location.href=localizedUrl('board_publication.php?id='+Number(state.board.rowid))]);if(manager&&cfg.boardDelete)actions.push([wsText('حذف البورد فقط','Delete board only'),deleteBoardOnly]);const p=el('p','cb-hint',state.board.description||tr('Private'));listPopover(actions,anchor,'Board menu',[p]);}
function archiveMenu(){const extras=el('div','cb-archive');for(const l of state.lists.filter(l=>Number(l.archived))){const r=el('div','cb-archive-row');r.append(el('strong','',l.title),el('small','',tr('List archived')));if(state.board.role==='manager'&&!Number(state.board.archived))r.append(button('Restore',run(()=>save('restore_list',{list:l.rowid}))));extras.append(r);}for(const c of state.archived_cards){const r=el('div','cb-archive-row');r.append(button(c.title,()=>{dialog.close();openCard(c.fk_task);}));if(c.editable&&!c.date_archived&&['manager','editor'].includes(state.board.role)&&!Number(state.board.archived))r.append(button('Restore',run(()=>save('restore_card',{task:c.fk_task}))));extras.append(r);}menu('Archived cards and lists',[],[extras]);}
let cardLoadTimer;
function loadCardFrame(id){
 clearTimeout(cardLoadTimer);
 const old=cardDialog.querySelector('iframe'),frame=el('iframe'),feedback=cardDialog.querySelector('.cb-card-feedback');
 frame.title=old.title;frame.hidden=true;
 feedback.replaceChildren(el('p','',wsText('جارٍ تحميل تفاصيل البطاقة…','Loading card details…')));
 feedback.hidden=false;frame.setAttribute('aria-busy','true');
 function failed(){
  if(!cardDialog.open||cardDialog.querySelector('iframe')!==frame)return;
  clearTimeout(cardLoadTimer);feedback.replaceChildren(el('p','',wsText('تعذر تحميل تفاصيل البطاقة. تحقق من الاتصال أو صلاحية الوصول.','Unable to load card details. Check the connection or access.')),button(wsText('إعادة المحاولة','Retry'),()=>loadCardFrame(id),'cb-primary'));
  frame.setAttribute('aria-busy','false');
 }
 frame.addEventListener('load',()=>{
  if(!cardDialog.open||cardDialog.querySelector('iframe')!==frame)return;
  try{if(!frame.contentDocument?.body?.classList.contains('cpo-task-embed')){failed();return;}}catch(e){failed();return;}
  clearTimeout(cardLoadTimer);feedback.hidden=true;frame.hidden=false;frame.setAttribute('aria-busy','false');
 });
 frame.addEventListener('error',failed);
 frame.src=localizedUrl('card.php?id='+id+'&embed=1&theme='+theme);
 old.replaceWith(frame);cardLoadTimer=setTimeout(failed,15000);
}
function openCard(id){activeFocus=document.activeElement;cardDialog.showModal();loadCardFrame(id);cardDialog.querySelector('button').focus();}
document.querySelector('[data-dialog-close]').onclick=()=>dialog.close();dialog.addEventListener('close',()=>activeFocus?.isConnected&&activeFocus.focus());document.querySelector('[data-card-close]').onclick=()=>cardDialog.close();cardDialog.addEventListener('close',()=>{clearTimeout(cardLoadTimer);cardDialog.querySelector('iframe').src='about:blank';load().then(()=>activeFocus?.isConnected&&activeFocus.focus());});window.addEventListener('message',e=>{if(e.origin===location.origin&&e.source===cardDialog.querySelector('iframe').contentWindow&&e.data?.type==='cpo-task-changed')load();if(e.origin===location.origin&&e.source===cardDialog.querySelector('iframe').contentWindow&&e.data?.type==='cpo-task-moved'&&Number.isSafeInteger(e.data.board)&&e.data.board>0)location.href=localizedUrl('boards.php?id='+e.data.board);});search.addEventListener('input',()=>{if(state?.mode==='summary')renderSummary();else if(state)renderBoard();else if(gallery&&!sharedMode){if(cfg.workspaces&&cfg.mode!=='general'&&!cfg.board)load();else renderGallery();}else load();});document.getElementById('cb-shared').onclick=()=>{sharedMode=true;cfg.mode='boards';cfg.board=0;load();};
function wsText(ar,en){return cfg.lang==='ar'?ar:en;}
function deleteBoardOnly(){
 const board=Number(cfg.board),version=Number(state.board.version);
 formModal(wsText('حذف البورد فقط','Delete board only'),[],async()=>{await api('delete_board',{board,version});location.href=localizedUrl('boards.php?view=deleted');},wsText('سيُزال البورد من العرض، ويمكن استعادته من البوردز المحذوفة. مشروع Dolibarr ومهامه الأصلية لن تتغير. القوائم والبطاقات والمرفقات محفوظة للاستعادة.','The board will be removed from view and can be restored from Deleted boards. Its original Dolibarr project and tasks stay unchanged. Lists, cards and attachments are retained for recovery.'));
 const submit=dialog.querySelector('button[type="submit"]');submit.textContent=wsText('حذف البورد فقط','Delete board only');submit.classList.add('cb-confirm-board-delete');
}
function renderDeletedBoards(){
 root.replaceChildren();const shell=el('div','cb-boards-home'),side=el('aside','cb-boards-sidebar'),center=el('section','cb-boards-center');side.setAttribute('aria-hidden','true');shell.append(side,center);root.append(shell);
 const head=el('header','cb-page-head');head.append(el('h1','',wsText('البوردز المحذوفة','Deleted boards')),link(wsText('البوردز العامة','General boards'),'boards.php?view=general','cb-ws-link'));center.append(head,el('p','cb-hint',wsText('إزالة البورد لا تحذف المشروع أو مهامه في Dolibarr. الاستعادة تعيد نفس البورد والقوائم والبطاقات.','Removing a board does not delete its Dolibarr project or tasks. Restore brings back the same board, lists and cards.')));
 const grid=el('section','cb-gallery');for(const b of gallery.boards){const tile=el('article','cb-board-tile');tile.style.setProperty('--board-bg',b.background||'#182b4e');tile.append(el('h2','',b.title),button(wsText('استعادة البورد','Restore board'),run(async()=>{await api('restore_deleted_board',{board:Number(b.rowid),version:Number(b.version)});await load();}),'cb-workspace-create'));grid.append(tile);}center.append(grid);if(!gallery.boards.length)center.append(el('p','cb-empty',wsText('لا توجد بوردز محذوفة متاحة للاستعادة.','No deleted boards are available to restore.')));
}
function projectDeadline(p){const value=p.deadline||{},wrap=el('div','cb-project-deadline');if(!value.date){wrap.append(el('small','',wsText('بدون موعد نهائي','No deadline')));return wrap;}const date=el('time','',wsText('الموعد: ','Deadline: ')+value.display);date.setAttribute('datetime',value.date);wrap.append(date);const names={urgent:wsText('الموعد: عاجل','Deadline: Urgent'),overdue:wsText('الموعد: متأخر','Deadline: Overdue'),completed:wsText('المشروع مكتمل','Project completed')};if(names[value.indicator])wrap.append(el('span','cb-ws-priority cb-deadline-'+value.indicator,names[value.indicator]));return wrap;}
function priorityBand(value){const priority=['urgent','high','normal','low'].includes(value)?value:'normal';return el('span','cb-priority-band cb-priority-'+priority,boardsLabel('priority',wsText('الأولوية','Priority'))+': '+boardsLabel('priority_'+priority,workspacePriority(priority)));}
function workspacePriority(value){const names={urgent:['عاجل','Urgent'],high:['مرتفع','High'],normal:['عادي','Normal'],low:['منخفض','Low']};const p=names[value]||names.normal;return wsText(p[0],p[1]);}
function workspaceView(){
 if(!cfg.workspaceView){const params=new URLSearchParams(location.search);cfg.workspaceView={priority:['urgent','high','normal','low'].includes(params.get('ws_priority'))?params.get('ws_priority'):'',favorites:params.get('ws_favorites')==='1',sort:['manual','name','priority','projects'].includes(params.get('ws_sort'))?params.get('ws_sort'):'manual'};}return cfg.workspaceView;
}
function workspaceViewChanged(){
 const view=workspaceView(),url=new URL(location.href);for(const key of ['ws_priority','ws_favorites','ws_sort'])url.searchParams.delete(key);
 if(view.priority)url.searchParams.set('ws_priority',view.priority);if(view.favorites)url.searchParams.set('ws_favorites','1');if(view.sort!=='manual')url.searchParams.set('ws_sort',view.sort);
 history.replaceState(null,'',url);renderWorkspaceBoardGallery();
}
function workspaceCustomers(){
 const view=workspaceView(),rows=gallery.customers.filter(c=>(!view.priority||c.priority===view.priority)&&(!view.favorites||Number(c.starred)));
 if(view.sort==='name')rows.sort((a,b)=>a.nom.localeCompare(b.nom,cfg.lang));
 if(view.sort==='priority'){const rank={urgent:0,high:1,normal:2,low:3};rows.sort((a,b)=>rank[a.priority]-rank[b.priority]||a.nom.localeCompare(b.nom,cfg.lang));}
 if(view.sort==='projects')rows.sort((a,b)=>Number(b.projects)-Number(a.projects)||a.nom.localeCompare(b.nom,cfg.lang));return rows;
}
async function workspaceMove(c,delta){
 const group=workspaceCustomers().filter(r=>Boolean(Number(r.starred))===Boolean(Number(c.starred))),index=group.findIndex(r=>Number(r.rowid)===Number(c.rowid)),to=index+delta;
 if(index<0||to<0||to>=group.length)return;group.splice(to,0,...group.splice(index,1));await api('workspace_reorder',{ids:group.map(r=>Number(r.rowid))});workspaceView().sort='manual';await load();root.querySelector('[data-workspace-menu="'+Number(c.rowid)+'"]')?.focus();
}
function workspaceCustomerMenu(c,anchor){
 const actions=[];if(c.can_manage_priority)actions.push([wsText('تغيير الأولوية المشتركة','Change shared priority'),()=>formModal(wsText('أولوية العميل · مشتركة للفريق','Customer priority · shared with team'),[{label:wsText('الأولوية','Priority'),name:'priority',value:c.priority,options:['urgent','high','normal','low'].map(value=>({value,label:workspacePriority(value)}))}],async d=>{await api('workspace_priority',{customer:Number(c.rowid),priority:d.priority,version:Number(c.priority_version)});await load();},wsText('هذا التصنيف يظهر لجميع أعضاء الفريق المخولين برؤية العميل.','This priority is visible to all team members authorized to see this customer.'))]);
 if(workspaceView().sort==='manual'){const group=workspaceCustomers().filter(r=>Boolean(Number(r.starred))===Boolean(Number(c.starred))),index=group.findIndex(r=>Number(r.rowid)===Number(c.rowid));if(index>0)actions.push([wsText('تحريك لأعلى','Move earlier'),()=>workspaceMove(c,-1)]);if(index<group.length-1)actions.push([wsText('تحريك لأسفل','Move later'),()=>workspaceMove(c,1)]);}
 if(c.can_disable_workspace)actions.push([wsText('تعطيل مساحة العميل للفريق','Disable customer workspace for team'),()=>workspaceDisable(c)]);
 if(!actions.length)actions.push([wsText('استخدم الترتيب اليدوي لإعادة الترتيب','Choose manual order to rearrange'),()=>{workspaceView().sort='manual';workspaceViewChanged();}]);listPopover(actions,anchor,wsText('خيارات مساحة العميل','Customer workspace actions'));
}
function workspaceDisable(c){
 formModal(wsText('تعطيل مساحة العميل للفريق','Disable customer workspace for team'),[],async()=>{await api('disable_customer_workspace',{customer:Number(c.rowid)});await load();},wsText('ستختفي مساحة هذا العميل من قائمة الفريق. تبقى المشروعات والبوردات والمهام والصلاحيات والألوان والمفضلة محفوظة؛ روابط البوردات الحالية تظل متاحة للمخولين. يمكنك إعادتها من «تفعيل مساحة لعميل».','This hides the customer container from the team gallery. Projects, boards, tasks, permissions, appearance and favorites stay unchanged; existing board links remain accessible to authorized users. Restore it using Enable customer workspace.'));
 dialog.querySelector('button[type="submit"]').textContent=wsText('تعطيل المساحة','Disable workspace');
}
function workspaceFilter(label,options,value,onChange){const wrap=el('label','cb-ws-filter'),select=el('select','cb-filter');wrap.append(el('span','',label));select.setAttribute('aria-label',label);for(const item of options){const option=el('option','',item.label);option.value=item.value;option.selected=item.value===value;select.append(option);}select.onchange=()=>onChange(select.value);wrap.append(select);return wrap;}
/* M116 cash card summaries — independently finance-authorized, no totals in board payload. */
let accountSummaryQueue=[],accountSummaryScheduled=false;
function accountCardSummary(card,customer,project=0){
 if(!cfg.accountStatements)return;
 const node=el('div','cb-board-counts');card.append(node);accountSummaryQueue.push({node,scope:{customer:Number(customer),project:Number(project)}});
 if(!accountSummaryScheduled){accountSummaryScheduled=true;queueMicrotask(flushAccountCardSummaries);}
}
async function flushAccountCardSummaries(){
 const items=accountSummaryQueue;accountSummaryQueue=[];accountSummaryScheduled=false;
 const money=v=>{let n=BigInt(v),neg=n<0n;if(neg)n=-n;return(neg?'−':'')+(n/100n).toLocaleString('en-US')+'.'+String(n%100n).padStart(2,'0');};
 const bidi=text=>{const n=el('bdi','',text);n.dir='ltr';return n;};
 for(let at=0;at<items.length;at+=20){const batch=items.slice(at,at+20).filter(x=>x.node.isConnected);if(!batch.length)continue;
  try{const response=await fetch('account_summary.php?'+new URLSearchParams({scopes:batch.map(x=>[x.scope.customer,x.scope.project,0].join(':')).join(',')}),{cache:'no-store'});if(!response.ok)throw Error('Unavailable');const data=await response.json();if(!data.ok||!Array.isArray(data.summaries)||data.summaries.length!==batch.length)throw Error('Unavailable');
   batch.forEach((item,i)=>{const r=data.summaries[i];if(!item.node.isConnected)return;if(!r.available||r.scope.customer!==item.scope.customer||r.scope.project!==item.scope.project){item.node.remove();return;}const v=r.totals;
    const balance=el('strong','',wsText('الرصيد: ','Balance: ')),due=el('div','',wsText('المطلوب لتغطية المصروفات: ','Due: '));balance.append(bidi(money(v.balance_minor)+' '+v.base_currency));due.append(bidi(money(v.due_minor)+' '+v.base_currency));item.node.replaceChildren(balance,due);
    const positions=Object.entries(v.currencies);if(positions.length){const originals=el('small','',wsText('العملات الأصلية: ','Original currencies: '));positions.forEach(([cur,pos],j)=>{if(j)originals.append(el('span','',' · '));originals.append(bidi(cur),el('span','',wsText(' رصيد ',' balance ')),bidi(money(pos.balance_minor)),el('span','',wsText(' / مطلوب ',' / due ')),bidi(money(pos.due_minor)));});item.node.append(originals);}
   });
  }catch{batch.forEach(x=>x.node.remove());}
 }
}
/* End M116 cash card summaries */
const workspaceGalleryViewKey='cpo-boards-workspace-view:'+cfg.entity+':'+cfg.user;
let customerWorkspaceQuery='';
let workspaceGalleryView='cards';try{const saved=localStorage.getItem(workspaceGalleryViewKey);if(['list','cards'].includes(saved))workspaceGalleryView=saved;}catch(e){}
function showCustomerRecords(customer){
 const id=Number(customer.rowid);
 if(!cfg.customerRecords||!Number.isSafeInteger(id)||id<=0)return;
 const pages=[
  ['الطلبات','Orders','orders.php'],
  ['الفواتير','Invoices','invoices.php'],
  ['عروض الأسعار','Quotations','quotations.php'],
  ['المستندات','Documents','documents.php'],
  ['التقارير','Reports','operation_reports.php'],
  ['المشروعات','Projects','projects.php'],
  ['الشحنات','Shipments','../chinaplanetlogistics/list.php']
 ];
 if(cfg.shippingOrders)pages.push(['طلبات الشحن','Shipping orders','../chinaplanetoperations/operations/shipping_orders.php']);
 const list=el('div','cb-menu');
 for(const [ar,en,path] of pages){
  list.append(link(wsText(ar,en),'../../chinaplanetcustomercenter/'+path+'?socid='+id,'cb-ws-link'));
 }
 menu(customer.nom,[],[list]);
 list.querySelector('a').focus();
}
function addCustomerRecords(actions){
 if(!cfg.customerRecords)return;
 const customer=cfg.recordsOnly||gallery.customer;
 if(customer){
  const label=wsText('الطلبات والمستندات','Orders & documents');
  if(cfg.recordsOnly)actions.append(link(wsText('كل العملاء','All customers'),'boards.php','cb-ws-link'));
  actions.append(button(cfg.recordsOnly?label+' · '+customer.nom:label,()=>showCustomerRecords(customer),'cb-ws-link'));
 }else if(cfg.withoutWorkspace?.length){
  const title=wsText('عملاء بدون لوحات','Without boards');
  const options=cfg.withoutWorkspace.map(c=>[c.nom,()=>showCustomerRecords(c)]);
  actions.append(button(title+' ('+options.length+')',()=>menu(title,options),'cb-ws-link'));
 }
}
function renderWorkspaceBoardGallery(){
 closeListPopover(false);root.replaceChildren();const shell=el('div','cb-boards-home cb-workspace-gallery'),side=el('aside','cb-boards-sidebar'),center=el('section','cb-boards-center');shell.dataset.galleryView=cfg.customer?'cards':workspaceGalleryView;side.setAttribute('aria-hidden','true');shell.append(side,center);root.append(shell);
 const head=el('header','cb-page-head'),heading=el('div'),actions=el('div','cb-ws-actions');heading.append(el('h1','',cfg.customer?gallery.customer.nom:wsText('مساحات العملاء','Customer workspaces')));head.append(heading,actions);center.append(head);
 if(cfg.customer){const a=gallery.appearance;if(a){head.classList.add('cb-workspace-appearance-cover');head.style.backgroundColor=a.background;head.style.color=a.background_image?'#fff':backgroundInk(a.background);if(a.background_image)head.style.backgroundImage='linear-gradient(#0009,#000b),url("'+appearanceImageUrl(cfg.customer,a.background_image)+'")';}if(gallery.can_manage_appearance)actions.append(button(wsText('مظهر مساحة العميل','Workspace appearance'),workspaceAppearance,'cb-ws-link'));actions.append(link(wsText('كل العملاء','All customers'),'boards.php','cb-ws-link'));if(cfg.accountStatements)actions.append(link(wsText('كشف حساب العميل','Customer statement'),'account.php?customer='+Number(cfg.customer),'cb-ws-link'));if(cfg.accountExpenses)actions.append(link(wsText('+ إضافة مصروف','+ Add expense'),'account.php?customer='+Number(cfg.customer)+'#expense','cb-ws-link'));if(gallery.can_create_project)actions.append(link(wsText('مشروع جديد','New project'),'/projet/card.php?action=create&socid='+Number(cfg.customer),'cb-ws-link'));}
 else if(gallery.can_create){actions.append(button(wsText('تفعيل لوحة عميل','Enable workspace'),run(wsEnable),'cb-primary'));if(gallery.can_create_customer)actions.append(link(wsText('عميل جديد','New customer'),'/societe/card.php?action=create&type=c','cb-ws-link'));}
 addCustomerRecords(actions);
 if(cfg.customer)center.append(el('p','cb-hint',cfg.customer?wsText('كل مشروع بورد؛ داخله القوائم والمهام.','Each project has a board containing its lists and tasks.'):wsText('مساحات العملاء تجمع المشروعات. المفضلة والترتيب شخصيان؛ الأولوية مشتركة للفريق.','Customer workspaces group projects. Favorites and order are personal; priority is shared with the team.')));
 const view=workspaceView(),filters=el('div','cb-workspace-filters');
 if(!cfg.customer){
  const label=el('label','cb-ws-filter cb-customer-name-filter',wsText('اسم العميل','Customer name')),input=el('input');
  input.type='search';input.id='cb-customer-search';input.placeholder=wsText('ابحث باسم العميل','Search by customer name');input.value=customerWorkspaceQuery;
  input.addEventListener('input',()=>{customerWorkspaceQuery=input.value;const start=input.selectionStart,end=input.selectionEnd;renderWorkspaceBoardGallery();const next=root.querySelector('#cb-customer-search');next.focus();next.setSelectionRange(start,end);});
  label.append(input);filters.append(label);
 }
 if(!cfg.customer)filters.append(workspaceFilter(wsText('الأولوية','Priority'),[{value:'',label:wsText('كل الأولويات','All priorities')},...['urgent','high','normal','low'].map(value=>({value,label:workspacePriority(value)}))],view.priority,value=>{view.priority=value;workspaceViewChanged();}),workspaceFilter(wsText('الترتيب','Order'),[{value:'manual',label:wsText('ترتيبي اليدوي','My manual order')},{value:'name',label:wsText('اسم العميل','Customer name')},{value:'priority',label:wsText('الأولوية أولًا','Priority first')},{value:'projects',label:wsText('عدد المشروعات','Project count')}],view.sort,value=>{view.sort=value;workspaceViewChanged();}));
 filters.append(workspaceFilter(wsText('العرض','Show'),[{value:'all',label:wsText('الكل','All')},{value:'favorites',label:wsText('المفضلة فقط','Favorites only')}],view.favorites?'favorites':'all',value=>{view.favorites=value==='favorites';workspaceViewChanged();}));center.append(filters);
 if(!cfg.customer){
  const layouts=el('div','cb-summary-views cb-gallery-views');layouts.setAttribute('role','group');layouts.setAttribute('aria-label',wsText('طريقة عرض مساحات العملاء','Customer workspace view'));
  for(const [value,label] of [['list',wsText('قائمة','List')],['cards',wsText('كروت','Cards')]]){
   const toggle=button(label,()=>{workspaceGalleryView=value;shell.dataset.galleryView=value;for(const item of layouts.children)item.setAttribute('aria-pressed',String(item===toggle));try{localStorage.setItem(workspaceGalleryViewKey,value);}catch(e){}},'cb-summary-view');
   toggle.setAttribute('aria-pressed',String(workspaceGalleryView===value));layouts.append(toggle);
  }
  filters.append(layouts);
 }
 let total=0;
 if(!cfg.customer){const query=customerWorkspaceQuery.trim().toLocaleLowerCase(),rows=workspaceCustomers().filter(c=>c.nom.toLocaleLowerCase().includes(query));for(const starred of [true,false]){const group=rows.filter(c=>Boolean(Number(c.starred))===starred);if(!group.length)continue;center.append(el('h2','cb-section-title',wsText(starred?'المفضلة':'مساحاتك',starred?'Favorites':'Your workspaces')));const grid=el('section','cb-gallery');for(const c of group){const b={rowid:c.rowid,title:c.nom,background:c.background,background_image:c.background_image,background_url:appearanceImageUrl(c.rowid,c.background_image),starred:c.starred};const tile=boardGalleryTile(b,'boards.php?customer='+Number(c.rowid),[wsText('مشروعات: ','Projects: ')+c.projects+' · '+wsText('بوردز متاحة: ','Available boards: ')+c.boards,wsText('مهام مفتوحة: ','Open tasks: ')+c.open_tasks],async()=>{await api('workspace_star',{customer:Number(c.rowid),starred:!Number(c.starred)});await load();root.querySelector('[data-workspace-star="'+Number(c.rowid)+'"]')?.focus();});tile.classList.add('cb-workspace-tile');tile.querySelector('.cb-star').dataset.workspaceStar=c.rowid;if(cfg.completion)tile.append(el('small','cb-board-counts',wsText('بوردز مفتوحة: ','Open boards: ')+c.open_boards+' · '+wsText('مكتملة: ','Done: ')+c.done_boards));accountCardSummary(tile,c.rowid);tile.append(priorityBand(c.priority));const menu=button('⋯',e=>workspaceCustomerMenu(c,e.currentTarget),'cb-workspace-menu');menu.dataset.workspaceMenu=c.rowid;menu.setAttribute('aria-label',wsText('خيارات مساحة العميل: ','Customer workspace actions: ')+c.nom);menu.setAttribute('aria-haspopup','dialog');tile.append(menu);grid.append(tile);total++;}center.append(grid);}}
 else{const q=search.value.trim().toLocaleLowerCase(),rows=gallery.projects.filter(p=>(p.ref+' '+p.title+' '+(p.board?.title||'')).toLocaleLowerCase().includes(q)&&(!view.favorites||Number(p.board?.starred)));for(const starred of [true,false]){const group=rows.filter(p=>Boolean(Number(p.board?.starred))===starred);if(!group.length)continue;center.append(el('h2','cb-section-title',wsText(starred?'المفضلة':'مشروعات العميل',starred?'Favorites':'Customer projects')));const grid=el('section','cb-gallery');for(const p of group){if(p.board){const b={...p.board,title:p.board.title||p.title};const tile=boardGalleryTile(b,'boards.php?id='+Number(p.board.rowid),[p.ref+(b.title!==p.title?' · '+p.title:''),wsText('مهام مفتوحة: ','Open tasks: ')+p.open_tasks],async()=>{await api('star',{board:Number(p.board.rowid),starred:!Number(p.board.starred)});await load();});accountCardSummary(tile,cfg.customer,p.rowid);tile.append(projectDeadline(p));if(cfg.completion)tile.append(el('small','cb-board-counts',wsText('مكتملة: ','Done tasks: ')+p.done_tasks+' · '+(p.board.completed?wsText('البورد مكتمل','Board Done'):wsText('البورد مفتوح','Board open'))));grid.append(tile);}else{const tile=el('article','cb-board-tile cb-workspace-tile');tile.style.setProperty('--board-bg','#182b4e');tile.append(el('h2','',p.title),el('small','',p.ref),el('small','',wsText('لا يوجد بورد متاح لك لهذا المشروع.','No board is available to you for this project.')));accountCardSummary(tile,cfg.customer,p.rowid);tile.append(projectDeadline(p));if(p.removed_board)tile.append(button(wsText('استعادة البورد','Restore board'),run(async()=>{await api('restore_deleted_board',{board:Number(p.removed_board.rowid),version:Number(p.removed_board.version)});await load();}),'cb-workspace-create'));else if(gallery.can_create)tile.append(button(wsText('إنشاء بورد المشروع','Create project board'),()=>wsCreateBoard(p),'cb-workspace-create'));grid.append(tile);}total++;}center.append(grid);}}
 if(!total)center.append(el('p','cb-empty',search.value.trim()||(!cfg.customer&&customerWorkspaceQuery.trim())||view.priority||view.favorites?wsText('لا توجد نتائج بهذه التصفية. جرّب تغيير البحث أو المرشحات.','No results for these filters. Try changing the search or filters.'):cfg.customer?wsText('لا توجد مشروعات متاحة لهذا العميل بعد.','No projects are available for this customer yet.'):wsText('ابدأ بتفعيل مساحة لأحد العملاء من الزر أعلاه.','Start by enabling a customer workspace above.')));
 if(cfg.customer)center.append(el('p','cb-ws-note',wsText('يمكن أيضًا تفعيل مساحة العميل من «المزيد» عند إنشاء العميل. حذف البورد لا يعني حذف مشروع Dolibarr أو مهامه.','You can also enable a customer workspace under More when creating the customer. Removing a board does not remove its Dolibarr project or tasks.')));
}
function appearanceImageUrl(customer,hash){return 'workspace_background.php?customer='+Number(customer)+'&v='+encodeURIComponent(hash);}
function workspaceAppearance(){
 const a=gallery.appearance;
 formModal(wsText('مظهر مساحة العميل','Workspace appearance'),[{label:'Background',name:'background_mode',value:a.background_image?'image':'color',options:[{value:'color',label:'Color'},{value:'image',label:'Image'}]},{label:'Background color',name:'background',type:'color',value:a.background}],async d=>{
  const data=new FormData();for(const [key,value] of Object.entries({...d,customer:cfg.customer,version:a.appearance_version,token:cfg.token}))data.append(key,value);const file=dialog.querySelector('[name=background_image]').files[0];if(file)data.append('background_image',file);
  const response=await fetch('workspace_background.php',{method:'POST',body:data});let result;try{result=await response.json();}catch(e){throw new Error(tr('Unable to upload image.'));}if(!response.ok||!result.ok)throw new Error(result.error||tr('Unable to upload image.'));await load();note('Saved');
 },wsText('يظهر اللون أو الصورة هنا وعلى كارت العميل لجميع أعضاء الفريق المخولين.','The color or image appears here and on the customer card for authorized team members.'));
 const form=dialog.querySelector('form'),footer=form.querySelector('footer'),label=el('label','',tr('Background image')),input=el('input');input.type='file';input.name='background_image';input.accept='image/jpeg,image/png,image/webp';label.append(input,el('small','cb-hint',tr('JPG, PNG or WebP · up to 5 MB')));form.insertBefore(label,footer);
 const preview=el('div','cb-background-preview');form.insertBefore(preview,footer);let objectUrl=null;const mode=form.querySelector('[name=background_mode]'),color=form.querySelector('[name=background]');const update=()=>{label.hidden=mode.value!=='image';color.closest('label').hidden=mode.value!=='color';preview.style.backgroundColor=color.value;preview.style.backgroundImage=mode.value==='image'?(objectUrl?'url("'+objectUrl+'")':a.background_image?'url("'+appearanceImageUrl(cfg.customer,a.background_image)+'")':'none'):'none';};mode.onchange=update;color.oninput=update;input.onchange=()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);objectUrl=input.files[0]?URL.createObjectURL(input.files[0]):null;update();};dialog.addEventListener('close',()=>{if(objectUrl)URL.revokeObjectURL(objectUrl);},{once:true});update();
}

function wsRequest(){return Array.from(crypto.getRandomValues(new Uint8Array(24)),x=>x.toString(16).padStart(2,'0')).join('');}
function wsCreateBoard(p){const request=wsRequest();formModal(wsText('إنشاء بورد المشروع','Create project board'),[{label:'Team',name:'team',options:(gallery.teams||[]).map(t=>({value:t.rowid,label:t.nom}))}],async d=>{const r=await save('create_board',{...d,title:p.ref+' · '+p.title,background:'#182b4e',project:p.rowid,request},false);location.href=localizedUrl('boards.php?id='+r.id);},wsText('بورد واحد لهذا المشروع، مع القوائم والمهام الحالية.','One board for this project, using existing lists and tasks.'));}
function wsEnableSupplier(){
 const label=(key,fallback)=>cfg.supplierPickerLabels?.[key]||fallback;
 formModal(wsText('تفعيل مساحة مورد','Enable Supplier Workspace'),[],async data=>{
  if(!Number(data.supplier))throw new Error(label('choose','Choose a supplier from the list.'));
  await api('enable_supplier_workspace',data);
  location.href=localizedUrl('boards.php?view=suppliers&supplier='+Number(data.supplier));
 },wsText('اختر موردًا مسجّلًا في Dolibarr لتفعيل مساحته.','Select a registered Dolibarr supplier to enable its workspace.'));
 const form=dialog.querySelector('form'),footer=form.querySelector('footer'),submit=footer.querySelector('[type=submit]');
 form.classList.add('cb-supplier-form');form.dir=cfg.lang==='ar'?'rtl':'ltr';
 submit.textContent=wsText('تفعيل المساحة','Enable workspace');submit.disabled=true;
 const picker=el('div','cb-supplier-picker'),searchLabel=el('label','',label('search','Search suppliers')),input=el('input'),value=el('input');
 input.id='cb-supplier-query';input.type='search';input.maxLength=100;input.autocomplete='off';input.placeholder=label('hint','Type a supplier name or browse the list');
 searchLabel.htmlFor=input.id;input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-expanded','true');input.setAttribute('aria-controls','cb-supplier-options');
 value.type='hidden';value.name='supplier';
 const list=el('div','cb-supplier-options'),message=el('output','cb-hint'),selection=el('p','cb-supplier-selection');
 list.id='cb-supplier-options';list.setAttribute('role','listbox');list.setAttribute('aria-label',label('search','Search suppliers'));
 message.setAttribute('role','status');message.setAttribute('aria-live','polite');selection.hidden=true;
 const more=el('button','cb-supplier-more',label('more','Load more suppliers'));more.type='button';more.hidden=true;
 const searchHead=el('div','cb-supplier-search-head');searchHead.append(searchLabel);
 if(gallery.can_create_supplier){
  const query=new URLSearchParams({action:'create',type:'f',backtopage:'/custom/chinaplanetoperations/tasks/boards.php?view=suppliers'});
  searchHead.append(link(wsText('مورد جديد','New supplier'),'/societe/card.php?'+query,'cb-supplier-create'));
 }
 picker.append(searchHead,input,list,message,more,selection,value);footer.before(picker);
 let page=0,sequence=0,timer,controller,active=-1,rows=[],loading=false,failedPage=1;
 function highlight(index){
  active=index;const options=Array.from(list.children);
  options.forEach((option,i)=>option.classList.toggle('cb-supplier-active',i===active));
  if(options[active]){input.setAttribute('aria-activedescendant',options[active].id);options[active].scrollIntoView({block:'nearest'});}
  else input.removeAttribute('aria-activedescendant');
 }
 function choose(index){
  if(loading||!rows[index])return;
  value.value=String(rows[index].rowid);selection.textContent=label('selected','Selected supplier')+': '+rows[index].nom;selection.hidden=false;
  Array.from(list.children).forEach((option,i)=>option.setAttribute('aria-selected',String(i===index)));
  form.querySelector('.cb-error').textContent='';submit.disabled=false;highlight(index);input.focus();
 }
 async function loadPage(next){
  clearTimeout(timer);controller?.abort();controller=new AbortController();const request=++sequence;
  loading=true;failedPage=next;submit.disabled=true;more.disabled=true;list.setAttribute('aria-busy','true');message.textContent=label('loading','Loading suppliers…');form.querySelector('.cb-error').textContent='';
  if(next===1){rows=[];list.replaceChildren();list.scrollTop=0;value.value='';selection.hidden=true;highlight(-1);more.hidden=true;}
  try{
   const result=await api('supplier_options',null,{q:input.value,page:next},controller.signal);
   if(request!==sequence||!form.isConnected)return;
   for(const row of result.suppliers){
    const index=rows.length;rows.push(row);
    const option=el('button','cb-supplier-option');option.type='button';option.id='cb-supplier-option-'+index;option.tabIndex=-1;option.setAttribute('role','option');option.setAttribute('aria-selected','false');
    const name=el('span','',row.nom);name.dir='auto';option.append(name);option.addEventListener('click',()=>choose(index));list.append(option);
   }
   page=next;more.hidden=!result.has_more;more.textContent=label('more','Load more suppliers');more.onclick=()=>loadPage(page+1);
   message.textContent=rows.length?String(rows.length)+' '+label('shown','suppliers shown'):label('empty','No matching suppliers available to enable. Try another name.');
  }catch(error){
   if(request!==sequence||!form.isConnected)return;
   if(error.name!=='AbortError'){form.querySelector('.cb-error').textContent=error.message;message.textContent='';more.hidden=false;more.textContent=label('retry','Retry loading suppliers');more.onclick=()=>loadPage(failedPage);}
  }finally{
   if(request===sequence&&form.isConnected){loading=false;list.setAttribute('aria-busy','false');more.disabled=false;submit.disabled=!value.value;}
  }
 }
 input.addEventListener('input',()=>{clearTimeout(timer);sequence++;controller?.abort();loading=true;submit.disabled=true;value.value='';selection.hidden=true;list.replaceChildren();rows=[];highlight(-1);more.hidden=true;message.textContent=label('loading','Loading suppliers…');timer=setTimeout(()=>loadPage(1),250);});
 input.addEventListener('keydown',event=>{
  if(event.isComposing)return;
  if(event.key==='ArrowDown'||event.key==='ArrowUp'){event.preventDefault();if(rows.length&&!loading)highlight(event.key==='ArrowDown'?Math.min(active+1,rows.length-1):Math.max(active-1,0));}
  else if(event.key==='Enter'){event.preventDefault();if(active>=0)choose(active);}
 });
 dialog.addEventListener('close',()=>{sequence++;clearTimeout(timer);controller?.abort();},{once:true});
 input.focus();loadPage(1);
}
async function wsEnable(kind='customer'){
 if(kind==='supplier')return wsEnableSupplier();
 const supplier=kind==='supplier',optionsAction=kind+'_options';
 const title=supplier?wsText('تفعيل مساحة مورد','Enable Supplier Workspace'):wsText('تفعيل مساحة لعميل','Enable customer workspace');
 const entity=supplier?wsText('المورد','Supplier'):wsText('العميل','Customer');
 const placeholder=supplier?wsText('اختر المورد','Select a supplier'):wsText('اختر العميل','Select a customer');
 const searchLabel=supplier?wsText('ابحث عن المورد','Search suppliers'):wsText('ابحث عن العميل','Search customers');
 const searchHint=supplier?wsText('ابحث عن اسم المورد','Search supplier name'):wsText('ابحث عن اسم العميل','Search customer name');
 const help=supplier
  ? wsText('اختر موردًا مسجّلًا في Dolibarr لتفعيل مساحته.','Select a registered Dolibarr supplier to enable its workspace.')
  : wsText('مساحة داخلية تجمع مشروعات العميل. يمكنك إعادة تفعيل مساحة معطلة مع الاحتفاظ ببورداتها وإعداداتها. لا تمنح العميل دخولًا أو صلاحيات.','An internal container for customer projects. Re-enable a disabled workspace to restore its existing boards and settings. This grants no customer login or access.');
 const options=await api(optionsAction,null,supplier?{q:''}:{});
 const choices=rows=>[{value:'',label:placeholder},...rows.map(row=>({value:row.rowid,label:row.nom}))];
 formModal(title,[{label:entity,name:kind,options:choices(options[kind+'s'])}],async data=>{
  await api('enable_'+kind+'_workspace',data);
  const base=supplier?'boards.php?view=suppliers&supplier=':'boards.php?customer=';
  location.href=localizedUrl(base+Number(data[kind]));
 },help);
 const form=dialog.querySelector('form'),select=form.querySelector('[name='+kind+']'),submit=form.querySelector('[type=submit]');
 const label=el('label'),input=el('input');input.type='search';input.maxLength=100;
 input.setAttribute('aria-label',searchLabel);input.placeholder=searchHint;
 label.append(el('span','',searchLabel),input);form.prepend(label);
 if(supplier){
  submit.textContent=wsText('تفعيل المساحة','Enable workspace');
  if(gallery.can_create_supplier)form.querySelector('footer').append(link(wsText('مورد جديد','New supplier'),'/societe/card.php?action=create&type=f','cb-ws-link'));
 }
 let timer,sequence=0;
 input.addEventListener('input',()=>{
  clearTimeout(timer);const request=++sequence;submit.disabled=true;
  timer=setTimeout(async()=>{
   try{
    const result=await api(optionsAction,null,{q:input.value});
    if(request!==sequence||!form.isConnected)return;
    const selected=select.value;
    select.replaceChildren();
    for(const choice of choices(result[kind+'s'])){
     const option=el('option','',choice.label);option.value=choice.value;select.append(option);
    }
    if(Array.from(select.options).some(option=>option.value===selected))select.value=selected;
    form.querySelector('.cb-error').textContent='';
   }catch(e){
    if(request===sequence&&form.isConnected)form.querySelector('.cb-error').textContent=e.message;
   }finally{
    if(request===sequence&&form.isConnected)submit.disabled=false;
   }
  },250);
 });
 dialog.addEventListener('close',()=>{sequence++;clearTimeout(timer);},{once:true});input.focus();
}

function renderCustomerSpaces(){
 if(gallery.enhanced)return renderWorkspaceBoardGallery();
 closeListPopover(false);root.replaceChildren();const wrap=el('section','cb-customer-spaces'),head=el('header','cb-ws-heading'),title=el('div');
 title.append(el('h1','',cfg.customer?gallery.customer.nom:wsText('مساحات العملاء','Customer workspaces')),el('p','cb-hint',wsText('العميل يجمع المشروعات؛ العمل اليومي داخل بورد كل مشروع.','Customers group projects; daily work lives inside each project board.')));head.append(title);const actions=el('div','cb-ws-actions');actions.append(link(wsText('البوردز العامة','General boards'),'boards.php?view=general','cb-ws-link'));
 if(cfg.customer){actions.prepend(link(wsText('كل العملاء','All customers'),'boards.php','cb-ws-link'));if(cfg.accountStatements)actions.append(link(wsText('كشف حساب العميل','Customer statement'),'account.php?customer='+Number(cfg.customer),'cb-ws-link'));if(cfg.accountExpenses)actions.append(link(wsText('+ إضافة مصروف','+ Add expense'),'account.php?customer='+Number(cfg.customer)+'#expense','cb-ws-link'));if(gallery.can_create_project)actions.append(link(wsText('مشروع جديد','New project'),'/projet/card.php?action=create&socid='+Number(cfg.customer),'cb-ws-link'));}
 else if(gallery.can_create){actions.append(button(wsText('تفعيل لوحة عميل','Enable workspace'),run(wsEnable),'cb-primary'));if(gallery.can_create_customer)actions.append(link(wsText('عميل جديد','New customer'),'/societe/card.php?action=create&type=c','cb-ws-link'));}
 addCustomerRecords(actions);
 head.append(actions);wrap.append(head);const grid=el('div','cb-ws-grid');
 if(cfg.customer){const q=search.value.trim().toLocaleLowerCase();for(const p of gallery.projects.filter(p=>(p.title+' '+p.ref+' '+(p.board?.title||'')).toLocaleLowerCase().includes(q))){const card=el('article','cb-ws-project');accountCardSummary(card,cfg.customer,p.rowid);card.append(el('small','cb-ws-ref',p.ref),el('h2','',p.title));if(p.board){card.append(el('p','cb-hint',wsText('مهام مفتوحة: ','Open tasks: ')+p.open_tasks),link((Number(p.board.archived)?wsText('فتح البورد المؤرشف','Open archived board'):wsText('فتح بورد المشروع','Open project board'))+(p.board.title&&p.board.title!==p.title?' · '+p.board.title:''),'boards.php?id='+p.board.rowid,'cb-ws-open'));}else{card.append(el('p','cb-hint',wsText('لا يوجد بورد متاح لك لهذا المشروع.','No board is available to you for this project.')));if(gallery.can_create)card.append(button(wsText('إنشاء بورد المشروع','Create project board'),()=>wsCreateBoard(p),'cb-primary'));}grid.append(card);}}
 else for(const c of gallery.customers){const card=el('article','cb-ws-customer'),letter=el('span','cb-ws-initial',c.nom.slice(0,1)),name=link(c.nom,'boards.php?customer='+c.rowid,'cb-ws-name');makeTileClickable(card,name);accountCardSummary(card,c.rowid);card.append(letter,name,el('p','cb-hint',wsText('مشروعات: ','Projects: ')+c.projects+' · '+wsText('بوردز متاحة: ','Available boards: ')+c.boards),el('p','cb-hint',wsText('مهام مفتوحة: ','Open tasks: ')+c.open_tasks),link(wsText('فتح مساحة العميل','Open customer workspace'),'boards.php?customer='+c.rowid,'cb-ws-open'));grid.append(card);}
 if(!grid.childElementCount){let empty=search.value.trim()?wsText('لا توجد نتائج مطابقة. جرّب اسمًا أو مرجعًا آخر.','No matching results. Try another name or reference.'):cfg.customer?wsText('لا توجد مشروعات متاحة لهذا العميل بعد. أضف مشروعًا بصلاحياتك الحالية أو اطلب المساعدة من مسؤول النظام.','No projects are available for this customer yet. Add a project with your existing permissions or ask an administrator.'):gallery.can_create?wsText('ابدأ بتفعيل مساحة لأحد العملاء من زر «تفعيل مساحة لعميل». ستظهر مشروعاته هنا، ثم افتح بورد كل مشروع.','Start with Enable customer workspace. The customer’s projects will appear here; open each project board to organize its work.'):wsText('لا توجد مساحات عمل متاحة لك حاليًا. اطلب من مسؤول النظام مراجعة وصولك.','No customer workspaces are available to you yet. Ask an administrator to review your access.');grid.append(el('p','cb-empty',empty));}wrap.append(grid,el('p','cb-ws-note',wsText('يمكن تفعيل مساحة العميل أيضًا من الخيار «Customer board workspace / مساحة عمل للعميل» في بطاقة العميل. البوردز العامة تبقى متاحة من تبويبها.','Enable a workspace using the Customer board workspace option on the customer card. Existing general boards remain in their own view.')));root.append(wrap);
}
function supplierStatement(ctx){
 return 'supplier_account.php?'+new URLSearchParams({supplier:Number(ctx.supplier_id),customer:Number(ctx.customer_id),project:Number(ctx.project_id),order:Number(ctx.rowid)});
}
function renderSupplierWorkspaces(){
 const scope=gallery.supplier,params=new URLSearchParams(location.search),page=Math.max(1,Math.min(10000,Number(params.get('page'))||1));
 const base='boards.php?view=suppliers',here=base+(scope?'&supplier='+Number(scope.rowid):'');
 const q=(params.get('q')||'').slice(0,100);
 const shell=el('div','cb-boards-home cb-workspace-gallery'),side=el('aside','cb-boards-sidebar'),center=el('section','cb-boards-center');
 side.setAttribute('aria-hidden','true');shell.append(side,center);
 const head=el('header','cb-page-head'),actions=el('div','cb-ws-actions');
 head.append(el('h1','',scope?scope.nom:wsText('مساحات الموردين','Supplier workspaces')),actions);center.append(head);
 if(scope){
  actions.append(link(wsText('كل الموردين','All suppliers'),base,'cb-ws-link'));
  actions.append(link(wsText('سجل المورد','Supplier record'),'/societe/card.php?socid='+Number(scope.rowid),'cb-ws-link'));
  if(gallery.can_account)actions.append(link(wsText('كشف حساب المورد','Supplier statement'),'supplier_account.php?supplier='+Number(scope.rowid),'cb-ws-link'));
 }else{
  if(gallery.can_enable)actions.append(button(wsText('تفعيل مساحة مورد','Enable Supplier Workspace'),run(()=>wsEnable('supplier')),'cb-primary'));
  if(gallery.can_create_supplier)actions.append(link(wsText('مورد جديد','New supplier'),'/societe/card.php?action=create&type=f','cb-ws-link'));
 }
 const controls=el('div','cb-workspace-filters');
 if(!scope){
  const form=el('form','cb-ws-filter'),label=el('label','',wsText('اسم المورد','Supplier name')),input=el('input','cb-filter');
  label.htmlFor='cb-supplier-search';input.id=label.htmlFor;input.type='search';input.maxLength=100;input.value=q;
  const submit=el('button','cb-ws-link',wsText('بحث','Search'));submit.type='submit';
  form.append(label,input,submit);form.onsubmit=e=>{e.preventDefault();location.href=localizedUrl(base+'&q='+encodeURIComponent(input.value.trim()));};controls.append(form);
 }
 const key=workspaceGalleryViewKey+':suppliers';let layout='cards';try{if(localStorage.getItem(key)==='list')layout='list';}catch{}
 shell.dataset.galleryView=layout;
 const layouts=el('div','cb-summary-views cb-gallery-views');layouts.setAttribute('role','group');layouts.setAttribute('aria-label',wsText('طريقة العرض','Workspace view'));
 for(const [value,label] of [['cards',wsText('كروت','Cards')],['list',wsText('قائمة','List')]]){
  const toggle=button(label,()=>{shell.dataset.galleryView=value;for(const item of layouts.children)item.setAttribute('aria-pressed',String(item===toggle));try{localStorage.setItem(key,value);}catch{}},'cb-summary-view');
  toggle.setAttribute('aria-pressed',String(layout===value));layouts.append(toggle);
 }
 controls.append(layouts);center.append(controls);
 if(scope){
  center.append(el('h2','',cfg.supplierLinksLabels.Projects));
  const projects=el('section','cb-gallery');
  for(const project of gallery.projects||[]){
   const tile=el('article','cb-board-tile cb-workspace-tile');tile.style.setProperty('--board-bg','#182b4e');
   tile.append(link(project.title,'boards.php?id='+Number(project.board_id),'cb-ws-name'),el('small','',project.ref));projects.append(tile);
  }
  center.append(projects,el('h2','',cfg.supplierLinksLabels.Orders));
 }
 const rows=scope?gallery.orders:gallery.suppliers,grid=el('section','cb-gallery');
 for(const row of rows.slice(0,50)){
  const tile=el('article','cb-board-tile cb-workspace-tile');tile.style.setProperty('--board-bg','#182b4e');
  if(!scope)tile.append(link(row.nom,base+'&supplier='+Number(row.rowid),'cb-ws-name'));
  else{
   const native='/fourn/commande/card.php?id='+Number(row.rowid),board=Number(row.board_id);
   tile.append(link(row.ref,board&&!Number(row.board_deleted)?'boards.php?id='+board:native,'cb-ws-name'),
    el('small','',row.project_title+' · '+row.project_ref),el('small','',row.customer_name));
   if(Number(row.board_context_changed))tile.append(el('small','',wsText('تغيّر ربط الطلبية. راجع المسؤول.','The order link changed. Contact an administrator.')));
   else if(Number(row.board_deleted))tile.append(link(wsText('البوردز المحذوفة','Deleted boards'),'boards.php?view=deleted','cb-ws-link'));
   else if(!board&&gallery.can_create&&Number(row.can_create_board)){
    tile.append(button(wsText('إنشاء بورد الطلبية','Create order board'),()=>{
     const request=wsRequest();
     formModal(wsText('إنشاء بورد الطلبية','Create order board'),
      [titleField(row.ref),{label:'Team',name:'team',options:gallery.teams.map(t=>({value:t.rowid,label:t.nom}))}],
      async d=>{const result=await api('create_board',{...d,supplier_order:Number(row.rowid),request});location.href=localizedUrl('boards.php?id='+Number(result.id));});
    },'cb-workspace-create'));
   }else if(!board)tile.append(el('small','',wsText('لا توجد لوحة لهذه الطلبية','No board for this order')));
  }
  grid.append(tile);
 }
 center.append(grid);
 if(!rows.length)center.append(el('p','cb-empty',scope?wsText('لا توجد طلبيات مرتبطة بمشاريع متاحة لك.','No orders linked to projects you can access.'):(q?wsText('لا توجد مساحة مورد مطابقة.','No matching supplier workspace.'):wsText('لا توجد مساحات موردين مفعّلة.','No supplier workspaces are enabled.'))));
 if(page>1||rows.length>50){
  const nav=el('nav','cb-ws-actions');nav.setAttribute('aria-label',wsText('صفحات النتائج','Result pages'));
  const at=n=>here+'&page='+n+(q?'&q='+encodeURIComponent(q):'');
  if(page>1)nav.append(link(wsText('السابق','Previous'),at(page-1),'cb-ws-link'));
  if(rows.length>50&&page<10000)nav.append(link(wsText('التالي','Next'),at(page+1),'cb-ws-link'));
  center.append(nav);
 }
 root.replaceChildren(shell);
}
function updateWorkspaceTabs(){
 const active=cfg.mode==='suppliers'||state?.board?.supplier_context?'suppliers':cfg.customer||state?.board?.workspace_project||(!cfg.board&&cfg.mode==='boards'&&!sharedMode)?'customers':'general';
 if(window.CPWorkspace){
  const customer=cfg.recordsOnly?.rowid||gallery?.customer?.rowid||state?.board?.workspace_project?.fk_soc;
  CPWorkspace.setCustomer(sharedMode?0:customer);
  CPWorkspace.setCurrent(sharedMode?'shared':cfg.mode==='my'?'my':active);
 }
 for(const a of document.querySelectorAll('.cb-ws-tabs [data-area]')){if(a.dataset.area===active)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current');}
}
if(cfg.workspaces||cfg.supplierWorkspaces){
 const nav=el('nav','cb-ws-tabs');nav.setAttribute('aria-label',wsText('مساحات العمل','Workspaces'));
 function area(key,title,url){const a=link(title,url);a.dataset.area=key;nav.append(a);}
 if(cfg.workspaces)area('customers',wsText('مساحات العملاء','Customer workspaces'),'boards.php');
 if(cfg.supplierWorkspaces)area('suppliers',wsText('مساحات الموردين','Supplier workspaces'),'boards.php?view=suppliers');
 area('general',wsText('البوردز العامة','General boards'),'boards.php?view=general');document.querySelector('.cb-top').after(nav);
}
function setupBoardSounds(){
 if(!window.CPBoardsSounds)return null;
 const player=CPBoardsSounds.createPlayer(window),tools=el('div','cb-sound-tools'),toggle=button('',async()=>{toggle.disabled=true;try{if(!await controller.toggle())note(wsText('تعذر تشغيل الصوت. اضغط تشغيل مرة أخرى وتحقق من إعدادات المتصفح.','Audio could not start. Try Enable sound again and check browser audio settings.'));}finally{toggle.disabled=false;draw();}},'cb-sound-toggle');
 const preferences=button(wsText('إعدادات الصوت','Sound settings'),settings,'cb-sound-settings');preferences.setAttribute('aria-haspopup','dialog');tools.append(toggle,preferences);document.querySelector('.cb-top').append(tools);
 const controller=CPBoardsSounds.createController({key:'cpo-boards-sounds:v1:'+cfg.entity+':'+cfg.user,storage:{getItem:k=>localStorage.getItem(k),setItem:(k,v)=>localStorage.setItem(k,v)},unlock:player.unlock,play:player.play,onChange:draw});
 function draw(){const p=controller.settings(),on=!p.muted&&p.ready;toggle.replaceChildren(soundIcon(on),el('span','',on?wsText('الصوت يعمل','Sound on'):!p.muted?wsText('تشغيل الصوت','Enable sound'):wsText('الصوت مكتوم','Sound off')));toggle.setAttribute('aria-pressed',String(on));toggle.setAttribute('aria-label',on?wsText('كتم أصوات التنبيه','Mute notification sounds'):wsText('تشغيل أصوات التنبيه','Enable notification sounds'));}
 function soundIcon(on){const svg=document.createElementNS('http://www.w3.org/2000/svg','svg'),path=document.createElementNS('http://www.w3.org/2000/svg','path');svg.setAttribute('viewBox','0 0 24 24');svg.setAttribute('aria-hidden','true');path.setAttribute('d',on?'M11 5 6 9H3v6h3l5 4V5Zm4 3c2 2 2 6 0 8m3-11c4 4 4 10 0 14':'M11 5 6 9H3v6h3l5 4V5Zm4 4 6 6m0-6-6 6');svg.append(path);return svg;}
 function settings(){
  const p=controller.settings(),toneNames={chime:wsText('رنين','Chime'),soft:wsText('ناعم','Soft'),ping:wsText('تنبيه قصير','Ping'),bell:wsText('جرس','Bell')},choices=CPBoardsSounds.tones.map(value=>({value,label:toneNames[value]}));
  const fields=[{label:wsText('النغمة الافتراضية','Default tone'),name:'tone',value:p.tone,options:choices}];
  if(cfg.board)fields.push({label:wsText('نغمة هذا البورد','This board tone'),name:'boardTone',value:p.boards[String(cfg.board)]||'inherit',options:[{value:'inherit',label:wsText('استخدام الافتراضية','Use default')},{value:'silent',label:wsText('هذا البورد صامت','Silent board')},...choices]});
  formModal(wsText('أصوات التنبيه','Notification sounds'),fields,d=>{controller.configure({tone:d.tone});if(cfg.board)controller.setBoardTone(cfg.board,d.boardTone==='inherit'?null:d.boardTone);if(!controller.settings().persisted)note(wsText('تعذر حفظ إعدادات الصوت؛ تعمل اختياراتك لهذه الصفحة فقط.','Sound settings could not be stored; choices work for this page only.'));},wsText('إعداداتك على هذا المتصفح فقط. الصوت بعد نجاح التغيير؛ فتح الصفحة واستعادة الاتصال لا يصدران تنبيهًا.','Your settings on this browser only. Sounds follow successful changes; opening a page or reconnecting stays silent.'));
  const form=dialog.querySelector('form'),footer=form.querySelector('footer'),preview=el('div','cb-sound-preview'),feedback=el('output','cb-sound-feedback');feedback.setAttribute('role','status');form.classList.add('cb-sound-form');
  function testTone(value){if(value==='silent'){feedback.textContent=wsText('هذا البورد صامت.','This board is silent.');return;}controller.preview(value==='inherit'?form.elements.tone.value:value).then(ok=>{feedback.textContent=ok?wsText('تم تشغيل النغمة التجريبية.','Preview started.'):wsText('تعذر تشغيل الصوت. اسمح بالصوت من إعدادات المتصفح ثم جرّب مرة أخرى.','Audio could not start. Allow browser audio and try again.');});}
  preview.append(button(wsText('تجربة الافتراضية','Test default'),()=>testTone(form.elements.tone.value)));
  if(cfg.board)preview.append(button(wsText('تجربة نغمة البورد','Test board tone'),()=>testTone(form.elements.boardTone.value)));
  form.insertBefore(preview,footer);form.insertBefore(feedback,footer);
  if(!p.persisted)form.insertBefore(el('p','cb-hint',wsText('التخزين غير متاح؛ تعمل اختياراتك لهذه الصفحة فقط.','Storage is unavailable; choices work for this page only.')),footer);
 }
 draw();return controller;
}
function moveBoardCard(c){formModal('Move card',[{label:'List',name:'list',value:c.fk_list,options:listOptions()},{label:'Position',name:'position',type:'number',value:0}],d=>save('move_card',{...d,task:c.fk_task}));}
function setupBoardsLive(){
 const monitor=el('aside','cb-live-monitor'),label=el('strong','',wsText('تحديث البورد','Board updates')),phase=el('span'),time=el('small');
 monitor.setAttribute('aria-label',wsText('حالة تحديث الشاشة','Screen update status'));phase.setAttribute('role','status');time.setAttribute('aria-hidden','true');monitor.append(label,phase,time);document.querySelector('.cb-top').after(monitor);
 const help=el('p','cb-live-move-help',wsText('اسحب من زر النقل فقط؛ بقية البطاقة للتمرير. انقر زر النقل أو اضغط Enter للنقل بالكيبورد. Esc يلغي السحب.','Drag only from Move; the rest of the card scrolls normally. Click Move or press Enter for keyboard movement. Escape cancels dragging.'));help.id='cb-live-move-help';document.getElementById('cp-boards').append(help);
 const interval=cfg.board?2000:5000;
 let dragging=false,lastScroll=0;
 function blocked(){const a=document.activeElement;return busy||writesInFlight>0||root.getAttribute('aria-busy')==='true'||dialog.open||cardDialog.open||Boolean(activeListPopover)||dragging||Date.now()-lastScroll<250||Boolean(a&&a.matches('input,textarea,select,[contenteditable="true"]'));}
 function apply(snapshot){
  const lanes=root.querySelector('.cb-lanes'),scroll={x:window.scrollX,y:window.scrollY,left:lanes?.scrollLeft||0,top:lanes?.scrollTop||0},a=document.activeElement;
  const listScroll=[...root.querySelectorAll('.cb-list')].map(n=>({id:n.dataset.list,top:n.scrollTop,left:n.scrollLeft}));
  const task=a?.closest('.cb-card')?.dataset.task,kind=a?.matches('.cb-card-title')?'.cb-card-title':a?.matches('.cb-card-handle')?'.cb-card-handle':a?.matches('.cb-card-menu')?'.cb-card-menu':null;
  if(snapshot.action==='workspace')boardSounds?.observe(snapshot.data);
  renderBoardsView(snapshot);
  updateWorkspaceTabs();
  const next=root.querySelector('.cb-lanes');if(next){next.scrollLeft=scroll.left;next.scrollTop=scroll.top;}for(const p of listScroll){const n=root.querySelector('.cb-list[data-list="'+Number(p.id)+'"]');if(n){n.scrollTop=p.top;n.scrollLeft=p.left;}}if(task&&kind)root.querySelector('.cb-card[data-task="'+Number(task)+'"] '+kind)?.focus({preventScroll:true});window.scrollTo(scroll.x,scroll.y);
 }
 const sync=CPBoardsLive.createSync({interval,read:readBoardsView,blocked,visible:()=>!document.hidden,
  apply,revoke:()=>{closeListPopover(false);if(cardDialog.open)cardDialog.close();if(dialog.open)dialog.close();state=gallery=null;root.replaceChildren(el('p','cb-empty',wsText('انتهت الجلسة أو صلاحية الوصول. سجّل الدخول وأعد فتح الصفحة.','Session or access ended. Sign in and reopen this page.')));},
  status:(value,stats)=>{if(value==='offline'||value==='denied')boardSounds?.disconnected();const words={live:wsText('متصل','Connected'),waiting:wsText('التحديث ينتظر انتهاء التحرير أو السحب','Update waiting for editing or dragging to finish'),offline:wsText('الاتصال منقطع؛ ستتم إعادة المحاولة','Connection interrupted; retrying'),denied:wsText('توقّف التحديث لحماية صلاحيات الوصول','Updates stopped to protect access')};phase.textContent=words[value]||value;time.textContent=new Date().toLocaleTimeString(cfg.lang==='ar'?'ar-EG':'en-GB');monitor.dataset.phase=value;monitor.dataset.checks=stats.checks;monitor.dataset.applied=stats.applied;monitor.dataset.lastAppliedAt=stats.lastAppliedAt||'';monitor.dataset.roundTripMs=stats.lastRoundTripMs??'';}
 });
 window.addEventListener('scroll',()=>{lastScroll=Date.now();},{capture:true,passive:true});document.addEventListener('cp-boards-live-drag',e=>{dragging=e.detail.active;if(!dragging)sync.flush();});
 dialog.addEventListener('close',()=>sync.flush());cardDialog.addEventListener('close',()=>sync.flush());document.addEventListener('focusout',()=>setTimeout(()=>sync.flush(),0));
 window.addEventListener('online',()=>sync.wake());document.addEventListener('visibilitychange',()=>{if(!document.hidden)sync.wake();});window.addEventListener('pagehide',()=>sync.stop());
 // The initial load starts polling after seeding the first response.
 window.addEventListener('pageshow',event=>{if(event.persisted){sync.start();sync.wake();}});return sync;
}


function installBoardsSidebar(){
 const main=document.getElementById('cp-boards'),top=document.querySelector('.cb-top');
 let host=document.getElementById('id-left');if(!host){host=el('aside');host.id='cb-sidebar-fallback';document.body.prepend(host);}
 host.classList.add('cb-sidebar-host');document.body.classList.add('cpo-board-sidebar');document.body.dataset.sidebarLayout=document.getElementById('id-right')?'native':'fallback';
 const panel=el('section','cb-sidebar-panel');panel.id='cb-sidebar';panel.dir=cfg.lang==='ar'?'rtl':'ltr';
 const heading=el('header','cb-sidebar-heading'),close=button(boardsLabel('sidebarClose',wsText('إغلاق القائمة','Close menu')),()=>setOpen(false,true),'cb-sidebar-close');
 heading.append(el('strong','',tr('Boards')),close);
 const global=el('nav','cb-sidebar-global'),actions=el('nav','cb-sidebar-actions'),related=el('section','cb-sidebar-related'),settings=el('section','cb-sidebar-settings'),preferences=el('nav','cb-sidebar-preferences');global.setAttribute('aria-label',boardsLabel('sidebarNavigation',wsText('التنقل بين اللوحات','Boards navigation')));actions.setAttribute('aria-label',boardsLabel('sidebarActions',wsText('إجراءات الصفحة','Page actions')));preferences.setAttribute('aria-label',tr('Settings'));related.append(el('h2','cb-sidebar-section-title',boardsLabel('sidebarActions',wsText('إجراءات الصفحة','Page actions'))),actions);settings.append(el('h2','cb-sidebar-section-title',tr('Settings')),preferences);panel.append(heading,global,related,settings);host.prepend(panel);
 const toggle=button(boardsLabel('sidebarMenu',wsText('قائمة اللوحات','Boards menu')),()=>setOpen(!opened,true),'cb-sidebar-toggle');toggle.id='cb-sidebar-toggle';toggle.setAttribute('aria-controls','cb-sidebar');top.prepend(toggle);
 const backdrop=button(boardsLabel('sidebarClose',wsText('إغلاق القائمة','Close menu')),()=>setOpen(false,true),'cb-sidebar-backdrop');backdrop.tabIndex=-1;document.body.append(backdrop);
 const small=window.matchMedia('(max-width:780px)');let opened=false,lastView=null;
 function setOpen(value,focus){opened=small.matches&&value;document.body.classList.toggle('cb-sidebar-open',opened);toggle.setAttribute('aria-expanded',String(!small.matches||opened));host.inert=small.matches&&!opened;if(host.inert)host.setAttribute('aria-hidden','true');else host.removeAttribute('aria-hidden');if(focus){if(opened)close.focus();else toggle.focus();}}
 function sync(){
  for(const node of top.querySelectorAll(':scope > a,:scope > #cb-shared'))global.append(node);
  for(const node of top.querySelectorAll(':scope > #cb-theme,:scope > .cb-density,:scope > .cb-sound-tools'))preferences.append(node);
  const brand=global.querySelector('.cb-brand'),tabs=document.querySelector('.cb-ws-tabs');if(brand)brand.textContent=tr('Boards');if(tabs&&tabs.parentNode!==global)global.insertBefore(tabs,brand?.nextSibling||global.firstChild);
  if(root.firstElementChild!==lastView){lastView=root.firstElementChild;actions.replaceChildren(...root.querySelectorAll('.cb-page-head > a,.cb-page-head > button,.cb-ws-actions > a,.cb-ws-actions > button,.cb-board-head > a,.cb-board-head > button,.cb-summary-head > a,.cb-summary-head > button'));
   if(window.CPWorkspace)for(const control of actions.children){
    const href=control.getAttribute('href')||'';
    const glyph=href.includes('account.php')?'wallet':href.includes('view=')?'columns':href.includes('action=create')?'plus':control.classList.contains('cb-primary')?'plus-circle':'chevron-circle-'+(cfg.lang==='ar'?'left':'right');
    CPWorkspace.decorate(control,'action',glyph);
   }
   // Move Customer/Project statement link from Page actions into Finance & accounts group in sidebar.
   const financeBody=panel.querySelector('.cp-nav-finance');
   if(financeBody){
    for(const oldLink of financeBody.querySelectorAll('a[data-moved-statement="1"]'))oldLink.remove();
    for(const stmtLink of [...actions.querySelectorAll('a[href*="account.php?customer="]:not([href*="#expense"])')]){
     stmtLink.dataset.movedStatement='1';
     financeBody.append(stmtLink);
    }
   }
  }
 }
 const observer=new MutationObserver(sync);observer.observe(root,{childList:true,subtree:true});observer.observe(top,{childList:true});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'&&opened&&!e.defaultPrevented&&!dialog.open&&!cardDialog.open&&!activeListPopover){e.preventDefault();setOpen(false,true);}});
 panel.addEventListener('click',e=>{if(small.matches&&e.target.closest('a'))setOpen(false,false);});small.addEventListener('change',()=>setOpen(false,false));setOpen(false,false);sync();
 if(window.CPWorkspace){
  CPWorkspace.mount(panel,heading,toggle,close,settings,global);
  const themeButton=document.getElementById('cb-theme');
  themeButton.textContent=wsText('تبديل المظهر','Switch theme');
  CPWorkspace.decorate(themeButton,'theme','adjust');
  panel.addEventListener('click',e=>{
   if(small.matches && e.target.closest('#cb-shared,.cb-sidebar-actions button'))setOpen(false,false);
  });
 }
}

applyDensity();document.querySelector('.cb-top').append(densityPicker());
CPBoardsLive.installPointer(window);boardSounds=setupBoardSounds();liveSync=setupBoardsLive();installBoardsSidebar();load().then(()=>{if(liveSync)liveSync.start();});if(cfg.board)api('visit',{board:cfg.board}).catch(()=>{});
})();
