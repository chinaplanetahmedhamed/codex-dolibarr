// Local browser only, synthetic PHP route. Intercept every request including saves.
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const path=require('node:path');
const fs=require('node:fs');
const root=path.resolve(__dirname,'../..');
const fixture=(lang,id)=>execFileSync(process.env.PHP||'php',[path.join(__dirname,'fixtures/m146_statement.php'),lang,id],{encoding:'utf8'});
const board=fs.readFileSync(path.join(root,'custom/chinaplanetoperations/js/boards.js'),'utf8');
assert.equal(board.match(/cfg\.accountExpenses/g).length,3);
assert.match(board,/workspace_project\.rowid\)\+'#expense'/);
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.CHROME_BIN||undefined});
 try{
  for(const lang of ['en','ar']){
   const pages=Object.fromEntries(['expense','default','unassigned'].map(id=>[id,fixture(lang,id)]));
   for(const width of [1366,390,320]){
    const page=await browser.newPage({viewport:{width,height:width>400?850:735}});
    const err=[],posts=[];
    page.setDefaultTimeout(3500);
    page.on('pageerror',e=>err.push(e.message));
    await page.route('**/*',route=>{
     const req=route.request(),url=new URL(req.url());
     if(url.origin!=='https://fixture.invalid')return route.abort();
     if(req.method()==='POST'){
      posts.push({url:url.pathname,form:new URLSearchParams(req.postData())});
      return route.fulfill({status:posts.length===1?422:200,json:posts.length===1?{ok:false,error:'Check amount'}:{ok:true,data:{id:3}}});
     }
     if(/^\/custom\/chinaplanetoperations\/(js\/customer_account(_presentations)?\.js|css\/customer_account\.css|assets\/fonts\/Cairo.ttf)$/.test(url.pathname))return route.fulfill({path:path.join(root,url.pathname)});
     const html=pages[url.searchParams.get('case')];
     if(html)return route.fulfill({contentType:'text/html; charset=utf-8',body:html});
     return route.abort();
    });
    const open=id=>page.goto('https://fixture.invalid/tasks/account.php?case='+id+'#expense');
    await open('default');
    assert.equal(await page.locator('#add-expense,dialog[open]').count(),0);
    await open('expense');
    assert.deepEqual(err,[]);
    const f=page.locator('#board-expense'),field=name=>f.locator('[name="'+name+'"]');
    await f.waitFor();
    assert.equal(new URL(page.url()).hash,'');
    assert.equal(await field('project').inputValue(),'31');
    assert.ok(await field('project').isDisabled());
    assert.equal(await f.locator('[data-fx]:visible').count(),0);
    assert.equal(await f.locator('[name=amount]').count(),1);
    assert.equal(await f.locator('[name=direction],[name=line-amount]').count(),0);
    assert.equal(await page.locator('.board-shortcuts a[href*="socid=7"]').count(),2);
    assert.equal(await page.locator('.board-finance-tools a[href*="projectid=31"]').count(),4);
    assert.equal(await page.locator('.board-shortcuts a[href*="managed_funds.php"]').count(),0);
    assert.equal(await page.locator('.board-shortcuts a[href*="socid=7"][href$="#receive"]').count(),1);
    assert.equal(await page.locator('dialog').evaluate(d=>d.scrollWidth<=d.clientWidth+1),true);
    if(process.env.M147_PREVIEW)await page.screenshot({path:path.join(process.env.M147_PREVIEW,'expense-'+lang+width+'.png')});
    await f.locator('button[data-close]').last().click();
    assert.equal(posts.length,0);
    await page.locator('#add-expense').click();
    await field('description').fill('Local freight');
    await field('amount').fill('45.50');
    await f.locator('button[type=submit]').click();
    await f.getByText('Check amount',{exact:false}).waitFor();
    const p=JSON.parse(posts[0].form.get('payload'));
    assert.equal(p.rate,'1');assert.equal(p.direction,'spent');assert.equal(p.currency,'USD');
    assert.deepEqual(p.allocations,[{amount:'45.50',project:31,task:0}]);
    await open('unassigned');
    assert.equal(await field('project').inputValue(),'0');
    await field('project').selectOption('32');
    await field('description').fill('شحن محلي');
    await field('amount').fill('100');
    await field('currency').selectOption('CNY');
    assert.equal(await field('rate').inputValue(),'');
    await f.locator('button[type=submit]').click();
    assert.equal(posts.length,1);
    await field('rate').fill('0.14');
    await field('rate_source').fill('Bank receipt');
    await Promise.all([page.waitForEvent('load'),f.locator('button[type=submit]').click()]);
    assert.equal(posts.length,2);
    await page.locator('#draft-3:focus').waitFor();
    assert.ok(await page.locator('#account-message').textContent());
    for(const {url,form} of posts){
     assert.equal(url,'/tasks/account_api.php');assert.equal(form.get('action'),'save');assert.equal(form.get('customer'),'7');
     assert.ok(form.get('request'));assert.ok(form.has('token'));
    }
    const data=JSON.parse(posts[1].form.get('payload'));
    assert.equal(data.currency,'CNY');assert.equal(data.rate,'0.14');
    assert.deepEqual(data.allocations,[{amount:'100',project:32,task:0}]);
    assert.equal(await page.locator('dialog[open]').count(),0);
    assert.deepEqual(err,[]);
    await page.close();
    console.log('Board draft, read-only, cancel, validation and scoped save',lang,width);
   }
  }
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
