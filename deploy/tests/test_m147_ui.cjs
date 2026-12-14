const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const {chromium}=require('playwright');
const base=path.resolve(__dirname,'../..');
const output=process.env.M147_PREVIEW;
const cc='/custom/chinaplanetcustomercenter/';
const account={id:7,name:'Office 01',currency:'USD',balance:42850.75,in:30000,out:12500,
    days:{8:{in:5000,out:1200},9:{in:3200,out:900},10:{in:1500,out:3100},11:{in:6700,out:2500},12:{in:1700,out:1200},13:{in:8400,out:2000},14:{in:3500,out:1600}},
    recent:[3500,-1600,-2000,8400].map((amount,i)=>({amount,id:714-i,date:'2026-12-'+(14-Math.floor(i/2))}))};
const usd={available:30000,obligations:34000,required_funding:4000,overdue:500,lateCount:1,openCount:2};
const data={ar:false,asof:'2026-12-14',today:'2026-12-14',currency:'USD',workspaces:[1],
    bank:[account,{...account,id:9,currency:'RMB',balance:0,days:{},name:'Shanghai',recent:[],in:0,out:0}],
    portfolio:{totals:{USD:usd,RMB:{available:3500}},usd:null,customers:[
        {id:1,name:'Atlas Trading',late:1,balances:{USD:usd},usd:30000,active:true},
        {id:2,name:'عميل تجريبي للتجارة الدولية',late:0,balances:{RMB:{available:3500}},usd:null},
        {id:3,name:'<img src=x onerror=alert(1)>',late:0,balances:{},usd:0}
    ]},links:Object.fromEntries(['bank','expense','collect','office','suppliers','receipts','funds','boards','shipping','bills','customers','review','invoices','statement','balance','lines','line'].map(k=>[k,'/'+k+'.php']))};
function html(model){
    return '<!doctype html><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/htdocs/theme/common/fontawesome-5/css/all.min.css"><link rel="stylesheet" href="'+cc+'css/finance_center.css"><style>body{margin:0}</style><main id="cpfc" lang="'+(model.ar?'ar':'en')+'" dir="'+(model.ar?'rtl':'ltr')+'"></main><script id="cpfc-data" type="application/json">'+JSON.stringify(model).replace(/</g,'\\u003c')+'</script><script src="'+cc+'js/finance_center.js"></script>';
}
(async()=>{
    const browser=await chromium.launch({executablePath:process.env.CHROME_BIN});
    try{
        for(const ar of [true,false])for(const width of [1366,390,320]){
            const p=await browser.newPage({viewport:{width,height:920},hasTouch:width<960});
            let model={...data,ar,links:{...data.links,account:'/',invoice:'/invoice.php'}};const errors=[];
            p.on('pageerror',err=>errors.push(err.message));
            await p.route('**/*',async r=>{
                const u=new URL(r.request().url());
                if(u.origin!=='https://fixture.invalid')return r.abort();
                if(u.searchParams.get('format')==='snapshot')return r.fulfill({json:model});
                if(u.pathname==='/')return r.fulfill({contentType:'text/html',body:html(model)});
                if(!/^\/(custom|htdocs)\//.test(u.pathname))return r.abort();
                return r.fulfill({path:base+u.pathname});
            });
            await p.goto('https://fixture.invalid/');
            await p.evaluate(()=>document.fonts.ready);
            const fits=async()=>assert.equal(await p.evaluate(()=>document.documentElement.scrollWidth),width);
            await fits();
            assert.equal(await p.locator('.fc-day').count(),7);
            assert.equal(await p.locator('main img').count(),0);
            if(output&&width!==320)await p.screenshot({path:path.join(output,(ar?'ar':'en')+width+'.png')});
            await p.locator('[data-do=days]').click();
            assert.equal(await p.locator('.fc-day').count(),14);
            await p.selectOption('#fc-account','9');
            assert.equal(await p.locator('.fc-transaction').count(),0);
            assert.match(await p.locator('.fc-card.primary').innerText(),/RMB/);
            await p.locator('#fc-search').fill('Atlas');
            assert.equal(await p.locator('.fc-person').count(),1);
            // An overdue invoice can exist without a confirmed order or a posted Boards entry.
            const statement=p.locator('.fc-summary a.fc-open');
            const destination=new URL(await statement.getAttribute('href'),p.url());
            assert.equal(destination.pathname,'/','Statement stays in Financial Center');
            assert.equal(destination.searchParams.get('socid'),'1');
            assert.equal(destination.searchParams.get('view'),'account');
            assert.equal(destination.searchParams.has('customer'),false);
            await p.locator('[data-person]').click();
            assert.equal(await p.locator('.fc-detail a[href*="view=account"]:not([href*="#receive"])').count(),0);
            assert.equal(await p.locator('#fc-side a[href*="funds"],.fc-toolbar a[href*="funds"]').count(),0);
            assert.equal(await p.locator('.fc-detail a[href*="#receive"]').getAttribute('href'),destination.pathname+destination.search+'#receive');
            assert.equal(await p.locator('.fc-detail a:visible').count(),3);
            assert.equal(await p.locator('.fc-detail dt').count(),4);
            if(output&&width!==320)await p.screenshot({path:path.join(output,'daily-'+(ar?'ar':'en')+width+'.png'),fullPage:true});
            await p.locator('.fc-detail summary').click();
            assert.match(await p.locator('.fc-detail a[href*="balance.php"]').getAttribute('href'),/socid=1/);
            const expense=new URL(await p.locator('.fc-detail a[href*="#expense"]').getAttribute('href'),p.url());
            assert.equal(expense.searchParams.get('customer'),'1');
            assert.equal(expense.hash,'#expense');
            assert.equal(await p.locator('a[href*="financial.php"],a[href*="entry.php"]').count(),0);
            assert.match(await p.locator('.fc-detail a[href*="statement.php"]').getAttribute('href'),/customer=1/);
            assert.match(await p.locator('.fc-detail a[href*="boards"]').getAttribute('href'),/customer=1/);
            await fits();
            model={...model,bank:false,links:{...model.links,statement:null}};
            await p.locator('.fc-top [data-do=refresh]').click();
            await p.waitForSelector('.fc-empty [data-do=refresh]');
            assert.equal(await p.locator('#fc-search').inputValue(),'Atlas');
            assert.equal(await statement.getAttribute('href'),destination.pathname+destination.search);
            assert.equal(await p.locator('.fc-detail a[href*="statement.php"]').count(),0);
            await p.locator('#fc-search').fill('');
            await p.selectOption('#fc-filter','late');
            assert.equal(await p.locator('.fc-person').count(),1);
            await p.selectOption('#fc-currency','RMB');
            assert.equal(await p.locator('.fc-person').count(),0);
            // Dolibarr's sticky menu wraps to two rows on narrow displays.
            await p.evaluate(()=>{
                const bar=document.createElement('div');
                bar.id='id-top';
                bar.style.cssText='position:sticky;top:0;z-index:100;height:'+(innerWidth<960?105:53)+'px';
                document.body.prepend(bar);
            });
            if(width<960){
                await p.setViewportSize({width,height:568});
                await p.locator('#fc-toggle').click();await p.keyboard.press('Escape');
                assert(await p.locator('#fc-side').isHidden());
                await p.locator('#fc-toggle').click();
                assert(await p.locator('#fc-side').evaluate(side=>side.getBoundingClientRect().bottom<=innerHeight+1),
                    'Drawer extends beyond the viewport at '+width);
                await p.keyboard.press('Shift+Tab');
                assert(await p.locator('#fc-side a[href="#reports"]').evaluate(a=>
                    a===document.activeElement && a.getBoundingClientRect().bottom<=innerHeight+1),'Reports must be reachable');
            }
            const reports=p.locator('#fc-side a[href="#reports"]');
            if(width<960)await reports.tap({timeout:4000});
            else await reports.click();
            await p.waitForSelector('[data-do=print]');
            assert(await p.evaluate(()=>document.querySelector('#fc-toggle').getBoundingClientRect().top >=
                document.querySelector('#id-top').getBoundingClientRect().bottom),'ERP menu overlaps finance navigation at '+width);
            assert.equal(await p.locator('.fc-breakdown').count(),2);
            await fits();
            await p.goto('https://fixture.invalid/?all=1#clients');
            await p.locator('#fc-search').fill('2');
            assert.match(await statement.getAttribute('href'),/view=account&socid=2$/);
            const bill={id:17,ref:'INV-DIRECT',orders:[],project:'P-8',date:'2026-12-01',currency:'USD',total:50000,paid:30000,direct_paid:30000,applied_credit:0,remaining:20000};
            const linked={...bill,id:18,ref:'INV-002',orders:['ORD-001'],currency:'RMB'};
            model={...model,links:{...model.links,statement:'/statement.php'},portfolio:null,bank:null,
                account:{id:2,name:'Atlas <img>',active:true,totals:{USD:bill,RMB:linked},invoices:[bill,linked],
                orders:[{...linked,ref:'ORD-001'}],payments:[{ref:'PAY-1',document:bill.ref,invoice:17,date:'2026-12-09',amount:30000,currency:'USD'}],
                cash:[{ref:'E-1',date:'2026-12-13',currency:'USD',direction:'spent',amount:34000}]}};
            await statement.click();
            await p.waitForSelector('#fc-documents',{timeout:4000});
            assert.equal(await p.locator('.fc-book').count(),4);
            await p.locator('.fc-identity a[href="#receive"]').click();
            await p.locator('#fc-receive').waitFor();
            assert.equal(await p.locator('#fc-receive a[href*="collect.php"]').count(),2);
            assert.match(await p.locator('#fc-receive a[href*="collect.php"]').first().getAttribute('href'),/id=17/);
            assert.equal(await p.locator('#fc-receive form').count(),0);
            if(output)await p.screenshot({path:path.join(output,'receive-'+(ar?'ar':'en')+width+'.png'),fullPage:true});
            await fits();
            await p.locator('#fc-receive a[href="#statement"]').click();
            await p.locator('#fc-shortcuts summary').click();
            assert(await p.locator('#fc-shortcuts .fc-actions').isVisible());
            await fits();
            await p.locator('#fc-shortcuts summary').click();
            assert.equal(await p.locator('.fc-doc:not(.fc-doc-heading)').count(),5);
            assert.equal(await p.locator('main img').count(),0);
            const invoice=p.locator('[data-book=invoices] a').first();
            assert.match(await invoice.getAttribute('href'),/invoice.php\?.*id=17&socid=2/);
            assert.match(await p.locator('#fc-amounts .primary').innerText(),/20,000.00 USD/);
            assert.match(await p.locator('[data-book=orders]').innerText(),/INV-002/);
            assert.match(await p.locator('[data-book=payments]').innerText(),/INV-DIRECT/);
            assert.doesNotMatch(await p.locator('#fc-side a[aria-current]').getAttribute('href'),/socid|view=account/);
            await fits();
            if(output)await p.screenshot({path:path.join(output,'statement-'+(ar?'ar':'en')+width+'.png'),fullPage:true});
            await p.selectOption('#fc-unit','USD');
            assert.doesNotMatch(await p.locator('#fc-amounts').innerText(),/RMB/);
            await p.selectOption('#fc-kind','payments');
            assert.equal(await p.locator('.fc-book').count(),1);
            await p.locator('#fc-doc-query').fill('PAY');
            model={...model,account:{...model.account,orders:[],cash:null,payments:[{...model.account.payments[0],ref:'PAY-UPDATED'}]}};
            await p.locator('.fc-top [data-do=refresh]').click();
            await p.getByText('PAY-UPDATED',{exact:true}).waitFor({timeout:4000});
            assert.equal(await p.locator('#fc-doc-query').inputValue(),'PAY');
            await p.locator('#fc-doc-query').fill('');
            await p.selectOption('#fc-kind','');
            assert.equal(await p.locator('[data-book=cash]').count(),0);
            assert.equal(await p.locator('[data-book=invoices] a').count(),1);
            await fits();
            await p.locator('.fc-toolbar a').click();
            assert.equal(new URL(p.url()).hash,'#clients');
            model={...model,links:{},bank:null,portfolio:null,account:null};
            await p.goto('https://fixture.invalid/?denied=1');
            assert.equal(await p.locator('.fc-card,.fc-person,a[href*="bank"]').count(),0);
            assert.deepEqual(errors,[]);
            await p.close();
            console.log('M147 browser',ar?'ar':'en',width,'passed');
        }
    } finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1});
