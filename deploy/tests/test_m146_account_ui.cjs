// Node + Playwright. No connection to Dolibarr or the network. Run from the ERP repository.
const { chromium } = require('playwright');
const { execFileSync } = require('node:child_process');
const path = require('node:path');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const dir = path.resolve(__dirname, '../../custom/chinaplanetoperations');
const fixture = (...args) => execFileSync(process.env.PHP || 'php',
    [path.join(__dirname, 'fixtures/m146_statement.php'), ...args], { encoding: 'utf8' });
const cases = ['default', 'all', 'paid', 'next', 'review', 'denied', 'empty', 'error', 'print'];
const assets = new Set(['css/customer_account.css', 'js/customer_account.js',
    'js/customer_account_presentations.js', 'assets/fonts/Cairo.ttf']);

(async () => {
    const browser = await chromium.launch({executablePath:process.env.CHROME_BIN || undefined});
    let count = 0;
    try {
        for (const lang of ['ar','en']) {
            const ar = lang === 'ar';
            const pages = {};
            for (const id of cases) pages[id] = fixture(lang, id, id === 'print' ? 'print' : '');
            assert.doesNotMatch(fixture(lang, 'external'), /SO-0010|account-config/);
            assert.match(fixture(lang, 'noexport', 'xlsx'), /export access denied/);
            for (const width of [1366,390]) {
                const page = await browser.newPage({ viewport:{width,height:900} });
                const errors = [];
                page.on('pageerror', error => errors.push(error.message));
                await page.route('**/*', route => {
                    const url = new URL(route.request().url());
                    if (url.origin !== 'https://fixture.invalid') return route.abort();
                    const item = url.pathname.split('/custom/chinaplanetoperations/').pop();
                    if (assets.has(item)) return route.fulfill({path:path.join(dir,item)});
                    const id = url.searchParams.get('case');
                    if (!cases.includes(id)) return route.abort();
                    return route.fulfill({contentType:'text/html; charset=utf-8', body:pages[id]});
                });
                for (const id of cases) {
                    await page.goto('https://fixture.invalid/account.php?case='+id);
                    await page.evaluate(() => document.fonts.ready);
                    assert.deepEqual(errors,[]);
                    const panel = page.locator('.order-balances');
                    assert.equal(await panel.count(), id === 'denied' ? 0 : 1, id);
                    if (id === 'denied') {assert.doesNotMatch(pages[id], /SO-0010|PAY-71/);continue;}
                    const body = await panel.innerText();
                    if (['default','paid','all','print'].includes(id)) assert.match(body,/20,000\.00 USD/);
                    if (id === 'next') assert.match(body,/10,000\.00 USD/);
                    if (id === 'all') assert.match(body,/9,000\.25 CNY/);
                    if (id === 'review') {
                        assert.ok(body.includes(ar?'بحاجة إلى مراجعة':'Needs review'));
                        assert.doesNotMatch(body,/20,000\.00/);
                    }
                    if (id === 'error') assert.ok(body.includes(ar?'تعذّر':'could not be loaded'));
                    if (id === 'empty') assert.ok(body.includes(ar?'لا توجد':'No confirmed'));
                    if (id === 'default') {
                        const details = panel.locator('summary');
                        await details.click();
                        assert.ok(await panel.locator('.order-payment').isVisible());
                        assert.match(await panel.innerText(), /PAY-71/);
                        assert.equal(await panel.locator('.order-ref a').getAttribute('href'), '/commande/card.php?id=10');
                        if (process.env.CP_SHOTS) await page.screenshot({path:path.join(process.env.CP_SHOTS,lang+'-'+width+'.png')});
                        if (width===390) {
                            await page.locator('#account-sidebar-toggle').click();
                            await page.keyboard.press('Escape');
                            assert.equal(await page.locator('#account-sidebar-toggle').getAttribute('aria-expanded'),'false');
                        }
                    }
                    if (id === 'print') {
                        await page.emulateMedia({media:'print'});
                        assert.match(body,/PAY-71/);
                    }
                    assert.ok(await panel.evaluate(p=>p.scrollWidth<=p.clientWidth+1 && p.getBoundingClientRect().left>=-1
                        && p.getBoundingClientRect().right<=innerWidth+1),[id,lang,width].join(' '));
                    count++;
                }
                await page.close();
            }
        }
        console.log('Order balance UI passed for '+count+' visible panels and 4 hidden panels.');
    } finally {await browser.close();}
})().catch(err => {console.error(err); process.exitCode = 1;});
