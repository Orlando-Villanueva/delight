// Use the same disposable English account as reading-log-midnight.browser.cjs, with no past reading.
const assert = require('node:assert/strict');
const test = require('node:test');
const { openReadingLog } = require('./Support/reading-log-browser.cjs');

async function reviewDraft(context) {
    const page = await openReadingLog(context);
    await page.goto(new URL('/settings', page.url()).href);
    await page.locator('#reading a').click();
    await page.getByRole('button', { name: 'Review book totals' }).click();
    await page.getByLabel('Genesis · Total').fill('5');
    await page.getByRole('button', { name: 'Review totals' }).click();
    await page.getByRole('button', { name: 'Save totals' }).waitFor();
    return page;
}

function warnsBeforeUnload(page) {
    return page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })));
}

test('expired and failed saves keep the draft, warn on departure and allow retry', async context => {
    const page = await reviewDraft(context);
    const save = page.getByRole('button', { name: 'Save totals' });
    for (const status of [401, 419, 'redirect', 503, 204]) {
        // Model the final response after fetch follows a login redirect.
        await page.evaluate(result => {
            const original = window.fetch;
            window.fetch = (url, options) => {
                if (options?.method !== 'PUT') return original(url, options);
                window.fetch = original;
                const response = new Response(null, { status: result === 'redirect' ? 200 : result });
                Object.defineProperty(response, 'redirected', { value: result === 'redirect' });
                return Promise.resolve(response);
            };
        }, status);
        await save.click();
        if (status === 204) break;
        assert.ok(await save.isEnabled());
        const error = await page.getByRole('alert').innerText();
        assert.match(error, status === 503 ? /retry/i : /session expired/i);
        assert.match(await page.locator('main').innerText(), /Total · 5/);
        assert.ok(await warnsBeforeUnload(page));
    }
    await page.waitForURL('**/dashboard#book-progress');
});

test('leaving during a pending save warns and ignores a late success after unmount', async context => {
    const page = await reviewDraft(context);
    const pending = page.waitForRequest(request => request.method() === 'PUT');
    let reply;
    await page.route('**/external-reading', route => { reply = route; });
    await page.getByRole('button', { name: 'Save totals' }).click();
    await pending;
    assert.ok(await warnsBeforeUnload(page));

    const settings = page.locator('main header a');
    const warnings = [];
    page.on('dialog', dialog => {
        warnings.push(dialog.message());
        return warnings.length === 1 ? dialog.dismiss() : dialog.accept();
    });
    await settings.click();
    assert.equal(warnings.length, 1);
    assert.equal(new URL(page.url()).pathname, '/external-reading');
    await settings.click();
    await page.locator('#reading').waitFor();
    assert.equal(warnings.length, 2);
    const response = page.waitForResponse(r => r.request().method() === 'PUT');
    await reply.fulfill({ status: 204 });
    await response;
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.equal(new URL(page.url()).pathname, '/settings');
});
