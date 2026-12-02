// Run with the same local Playwright setup as reading-log-testament.browser.cjs.
const assert = require('node:assert/strict');
const test = require('node:test');
const { webkit, devices } = require('playwright');

test('keeps the focused chapter or note visible when the keyboard reduces the available space', async () => {
    const { DELIGHT_TEST_URL, DELIGHT_TEST_EMAIL, DELIGHT_TEST_PASSWORD } = process.env;
    assert.ok(DELIGHT_TEST_URL && DELIGHT_TEST_EMAIL && DELIGHT_TEST_PASSWORD, 'Set the URL and disposable QA credentials.');
    const readingUrl = new URL('/logs/create', DELIGHT_TEST_URL);
    const browser = await webkit.launch();

    try {
        const page = await browser.newPage({ ...devices['iPhone 15'], locale: 'en' });
        page.setDefaultTimeout(5000);
        await page.goto(readingUrl.href);
        assert.equal(new URL(page.url()).origin, readingUrl.origin);
        await page.locator('#email').fill(DELIGHT_TEST_EMAIL);
        await page.locator('#login-password').fill(DELIGHT_TEST_PASSWORD);
        await page.locator('form').filter({ has: page.locator('#login-password') }).locator('button[type=submit]').click();
        await page.waitForURL(readingUrl.href);
        const readerBundle = page.locator('script[type="module"][src*="/build/assets/reader-"]');
        await readerBundle.waitFor({ state: 'attached' });
        assert.equal(await readerBundle.evaluate((script) => new URL(script.src).origin), readingUrl.origin);

        for (const resizeViewport of [true, false]) {
            for (const fieldId of ['start_chapter', 'end_chapter', 'notes_text']) {
                await page.setViewportSize({ width: 393, height: 659 });
                await page.goto(readingUrl.href);
                if (fieldId === 'notes_text') await page.getByRole('button', { name: /Add a note/ }).tap();
                const field = page.locator(`#${fieldId}`);
                await field.tap();

                if (resizeViewport) {
                    await page.setViewportSize({ width: 393, height: 370 });
                } else {
                    // Change the layout without a visual viewport resize event.
                    await page.locator('main[scroll-region]').evaluate((region) => { region.style.maxHeight = '260px'; });
                }

                await page.waitForFunction((id) => {
                    const input = document.getElementById(id);
                    const nav = document.querySelector('nav.fixed');
                    const region = input.closest('main[scroll-region]').getBoundingClientRect();
                    const bounds = input.getBoundingClientRect();
                    const visibleBottom = Math.min(region.bottom, nav.getBoundingClientRect().top);
                    return document.activeElement === input && bounds.top >= region.top && bounds.bottom <= visibleBottom;
                }, fieldId);
                assert.equal(await field.inputValue(), '');
            }
        }
    } finally {
        await browser.close();
    }
});
