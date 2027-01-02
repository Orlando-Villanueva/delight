const assert = require('node:assert/strict');
const { webkit, devices } = require('playwright');

async function openReadingLog(testContext) {
    const { DELIGHT_TEST_URL, DELIGHT_TEST_EMAIL, DELIGHT_TEST_PASSWORD } = process.env;
    assert.ok(DELIGHT_TEST_URL && DELIGHT_TEST_EMAIL && DELIGHT_TEST_PASSWORD, 'Set the URL and disposable QA credentials.');
    const readingUrl = new URL('/logs/create', DELIGHT_TEST_URL);
    const browser = await webkit.launch();

    testContext.after(() => browser.close());

    // Requests in these tests must not bypass Playwright routes through the PWA worker.
    const page = await browser.newPage({ ...devices['iPhone 15'], locale: 'en', serviceWorkers: 'block' });
    page.setDefaultTimeout(5000);
    await page.goto(readingUrl.href);
    assert.equal(new URL(page.url()).origin, readingUrl.origin);
    await page.locator('#email').fill(DELIGHT_TEST_EMAIL);
    await page.locator('#login-password').fill(DELIGHT_TEST_PASSWORD);
    await page.locator('form').filter({ has: page.locator('#login-password') }).locator('button[type=submit]').click();
    await page.waitForURL(readingUrl.href);
    const viteOrigin = process.env.DELIGHT_TEST_VITE_ORIGIN;
    const readerBundle = page.locator(viteOrigin
        ? 'script[type="module"][src$="/resources/js/reader.ts"]'
        : 'script[type="module"][src*="/build/assets/reader-"]');
    await readerBundle.waitFor({ state: 'attached' });
    assert.equal(await readerBundle.evaluate((script) => new URL(script.src).origin), viteOrigin || readingUrl.origin);

    return page;
}

module.exports = { openReadingLog };
