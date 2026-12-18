// All browser network intercepted; PHP fixture uses only in-memory SQLite.
const {chromium}=require('playwright'),assert=require('node:assert/strict'),path=require('node:path'),fs=require('node:fs');
const {execFileSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const fixture=(lang,kind)=>execFileSync('php',[path.join(__dirname,'fixtures/m146_statement.php'),lang,kind],{encoding:'utf8'});
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN});
 try{
  for(const lang of ['en','ar'])for(const width of [1366,390]){
   const p=await browser.newPage({viewport:{width,height:900}}),errors=[];
   p.on('pageerror',e=>errors.push(e.message));
   let approved=false, attempts=0;
   const before=fixture(lang,'finance'), after=fixture(lang,'finance-approved');
   await p.route('**/*',r=>{
    const u=new URL(r.request().url());
    if(u.origin!=='https://fixture.invalid')return r.abort();
    if(u.pathname.endsWith('account_api.php')){
     attempts++;
     const data=new URLSearchParams(r.request().postData());
     const body=JSON.parse(data.get('payload'));
     assert.equal(data.get('action'),'publish_finance');
     assert.equal(body.id,4);
     assert.equal(body.source,'payment:80');
     if(attempts===1)return r.fulfill({status:422,json:{ok:false,error:'Invalid fixture reference'}});
     approved=true;return r.fulfill({json:{ok:true,data:{finance_reviewed:true}}});
    }
    if(u.searchParams.has('finance_candidates'))return r.fulfill({json:{ok:true,payments:[{id:80,ref:'QA-NATIVE'}]}});
    if(u.pathname.endsWith('account.php'))return r.fulfill({contentType:'text/html',body:approved?after:before});
    if(u.pathname.startsWith('/custom/'))return r.fulfill({path:root+u.pathname});
    return r.abort();
   });
   await p.goto('https://fixture.invalid/account.php#review-4');
   const f=p.locator('#finance-review'), button=f.locator('[value=publish_finance]');
   await f.waitFor();
   assert(await button.isDisabled());
   await f.locator('[name=reason]').fill('QA');
   assert(await button.isDisabled());
   await f.locator('[name=kind]').selectOption('proof');
   await f.locator('[name=proof]').fill('X');
   await f.locator('[name=attest]').check();
   assert(await button.isDisabled());
   await f.locator('[name=kind]').selectOption('payment');
   await f.locator('[name=payment]').selectOption('80');
   assert(await button.isEnabled());
   assert(await f.evaluate(e=>e.getBoundingClientRect().left>=0&&e.getBoundingClientRect().right<=innerWidth));
   await button.click();
   await f.locator('#finance-review-status').getByText('Invalid fixture reference',{exact:true}).waitFor();
   assert(!await p.locator('#retry-save').count());
   assert(await f.isVisible());
   await button.click();
   await p.waitForFunction(()=>!location.hash && document.getElementById('account-message')?.textContent.includes(document.documentElement.lang==='ar'?'تم اعتماد':'Movement approved'));
   assert.equal(attempts,2);
   assert.deepEqual(errors,[]);
   await p.close();
  }
  console.log('M150 Chrome receipt review passed AR/EN desktop/phone');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
