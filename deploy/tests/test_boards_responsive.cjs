'use strict';

// Pass an authenticated Playwright page for a local staff account with the native left menu hidden.
// The test expects a fresh context with default Boards preferences. It makes no business edits.
const assert = require('node:assert/strict');

module.exports = async function checkBoards(page, baseURL) {
    const url = new URL('custom/chinaplanetoperations/tasks/boards.php', baseURL);
    assert.ok(['localhost', '127.0.0.1', '[::1]'].includes(url.hostname));
    const toggle = page.locator('#cb-sidebar-toggle');
    const drawer = page.locator('.cb-sidebar-host');
    const backdrop = page.locator('.cb-sidebar-backdrop');
    const canvas = page.locator('#cp-boards');
    const widths = [320, 375, 395, 430, 560, 600, 768, 780, 781, 1024, 1280];

    async function layout(width, rtl, docked) {
        await page.waitForFunction(() => {
            const header = document.querySelector('#id-top');
            const main = document.querySelector('#cp-boards');
            return Math.abs(main.getBoundingClientRect().top - header.getBoundingClientRect().bottom) <= 1;
        });
        const box = await canvas.boundingBox();
        const reserve = docked ? (await drawer.boundingBox()).width : 0;
        assert.ok(Math.abs(box.width + reserve - width) <= 1, 'Wrong canvas width at ' + width);
        assert.ok(Math.abs(box.x - (rtl ? 0 : reserve)) <= 1, 'Wrong inline offset at ' + width);
        const overflow = await page.evaluate(() => [
            'html', '#cp-boards', '#cb-content', '.cb-workspace-filters', '.cpo-readiness-bar'
        ].filter(selector => {
            const el = document.querySelector(selector);
            return el && el.scrollWidth > el.clientWidth + 1;
        }));
        assert.deepEqual(overflow, [], 'Horizontal overflow at ' + width + ' in ' + overflow.join(', '));
    }

    for (const lang of ['en_US', 'ar_SA']) {
        const rtl = lang === 'ar_SA';
        await page.setViewportSize({width:395, height:798});
        url.searchParams.set('lang', lang);
        await page.goto(url.href);
        await page.locator('body.cp-nav-ready[data-sidebar-layout=fallback] #cb-customer-search').waitFor();
        await page.evaluate(() => document.fonts.ready);
        assert.equal(await page.locator('body.cp-nav-rtl').count(), Number(rtl));

        for (const width of widths) {
            await page.setViewportSize({width, height:798});
            const mobile = width <= 780;
            await drawer.waitFor({state:mobile ? 'hidden' : 'visible'});
            await layout(width, rtl, !mobile);
            if (width === 395) {
                for (const method of ['outside', 'close', 'escape']) {
                    await toggle.click();
                    await backdrop.waitFor();
                    await layout(width, rtl, false);
                    const panel = await drawer.boundingBox();
                    assert.ok(panel.width < width && Math.abs(panel.x - (rtl ? width - panel.width : 0)) <= 1);
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'true');
                    if (method === 'outside') await page.mouse.click(rtl ? 12 : width - 12, panel.y + 30);
                    if (method === 'close') await drawer.locator('.cb-sidebar-close').click();
                    if (method === 'escape') await page.keyboard.press('Escape');
                    await backdrop.waitFor({state:'hidden'});
                    assert.equal(await toggle.getAttribute('aria-expanded'), 'false');
                    assert.equal(await toggle.evaluate(el => document.activeElement === el), true);
                    await layout(width, rtl, false);
                }
            }
            if (width === 780) {
                await toggle.click();
                await backdrop.waitFor();
            }
            if (width === 781 || width === 1280) {
                assert.equal(await backdrop.isVisible(), false);
                await toggle.click();
                await drawer.waitFor({state:'hidden'});
                await layout(width, rtl, false);
                await toggle.click();
                await drawer.waitFor();
                await layout(width, rtl, true);
            }
        }
        console.log(lang, widths.length, 'widths passed, including drawer dismissal and desktop collapse');
    }
};
