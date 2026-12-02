// Run: node --test tests/reading-log-testament.browser.cjs
// Requires Playwright with WebKit installed.
// Set DELIGHT_TEST_URL, DELIGHT_TEST_EMAIL, and DELIGHT_TEST_PASSWORD for an
// English QA account on a local Delight instance. Build assets with npm run build
// and serve this checkout with the Vite dev server off.
// If Playwright is installed separately, set NODE_PATH to its node_modules.
const assert = require('node:assert/strict');
const test = require('node:test');
const { webkit, devices } = require('playwright');

test('selects either Testament when a pointer press would otherwise blur the menu', async () => {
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
        assert.equal(await readerBundle.count(), 1, 'Serve the built reader assets with the Vite dev server off.');
        assert.equal(await readerBundle.evaluate((script) => new URL(script.src).origin), readingUrl.origin);

        const trigger = page.locator('#testament-button');
        const menu = page.locator('#testament-dropdown');
        const books = page.locator('#book_id');
        const outline = (button) => button.evaluate((element) => getComputedStyle(element).outlineStyle);
        assert.equal(await trigger.innerText(), 'Old Testament');

        for (const [testament, available, excluded] of [
            ['New Testament', 'John', 'Genesis'],
            ['Old Testament', 'Genesis', 'John'],
        ]) {
            await trigger.tap();
            const option = menu.getByRole('button', { name: testament, exact: true });
            assert.equal(await outline(menu.locator(':focus')), 'none');

            // The iPhone profile doesn't always reproduce the focus change.
            // Model Safari's default blur between mouse down and click.
            await option.evaluate((button) => {
                const press = new MouseEvent('mousedown', { bubbles: true, cancelable: true, button: 0 });
                if (button.dispatchEvent(press)) {
                    button.dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: null }));
                }
            });

            assert.equal(await menu.isVisible(), true, 'The menu must still be open when the click arrives.');
            await option.tap();
            assert.equal(await trigger.innerText(), testament);
            assert.equal(await trigger.evaluate((button) => document.activeElement === button), true);
            assert.equal(await outline(trigger), 'none');
            assert.equal(await books.getByText(available, { exact: true }).count(), 1);
            assert.equal(await books.getByText(excluded, { exact: true }).count(), 0);
        }

        await trigger.press('ArrowDown');
        assert.equal(await outline(menu.locator(':focus')), 'solid');
        await page.keyboard.press('Escape');
        assert.equal(await trigger.evaluate((button) => document.activeElement === button), true);
        assert.equal(await outline(trigger), 'solid');
    } finally {
        await browser.close();
    }
});
