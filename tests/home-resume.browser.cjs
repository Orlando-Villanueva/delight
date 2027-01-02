// Run with the disposable English account used by reading-log-midnight.browser.cjs.
const assert = require('node:assert/strict');
const test = require('node:test');
const { openReadingLog } = require('./Support/reading-log-browser.cjs');

async function openHome(context, update) {
    const page = await openReadingLog(context);
    await page.route('**/dashboard', async route => {
        if (route.request().isNavigationRequest()) return route.continue();
        const response = await route.fetch();
        const data = await response.json();
        update(data.props ?? data);
        await route.fulfill({ response, json: data });
    });
    await page.locator('a[href$="/dashboard"]:visible').first().click();
    await page.waitForURL('**/dashboard');
    return page;
}

test('Home reloads the whole page on an account switch during resume', async context => {
    let switched = false;
    const page = await openHome(context, data => {
        if (switched) data.readerContext = 'different-session';
    });
    await page.locator('main h1').waitFor();
    switched = true;
    const reloaded = page.waitForRequest(request => request.isNavigationRequest() && request.url().endsWith('/dashboard'));
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await reloaded;
});

test('Home clears the saved passage and Keep reading when resuming on another date', async context => {
    let tomorrow = false;
    const page = await openHome(context, data => {
        data.home.first = false;
        data.home.plan = null;
        data.home.starter = null;
        data.home.suggestions = [{ book_id: 43, book_name: 'John', chapter: 2 }];
        if (tomorrow) {
            const date = new Date(data.home.date);
            date.setUTCDate(date.getUTCDate() + 1);
            data.home.date = date.toISOString().slice(0, 10);
        }
    });
    await page.route('**/dashboard/reading', route => route.fulfill({ json: { first: false, celebration: null } }));
    await page.getByRole('button', { name: 'Mark John 2 as read' }).click();
    await page.getByRole('heading', { name: 'Keep reading?' }).waitFor();
    const notice = page.getByText(/John 2 · Reading logged/);
    assert.ok(await notice.isVisible());
    tomorrow = true;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await page.getByRole('heading', { name: 'Continue reading', exact: true }).waitFor();
    assert.equal(await notice.count(), 0);
});

test('Home shows the current pass for a recently reread book', async context => {
    const page = await openHome(context, data => {
        data.home.first = false;
        data.home.recent_book_ids = [32];
        const jonah = data.bookProgress.old_testament.processed_books.find(book => book.book_id === 32);
        Object.assign(jonah, {
            chapters_read: 4, percentage: 100, completed_count: 1,
            next_completion_chapters: 1, next_completion_progress_percent: 25,
        });
    });
    const row = page.getByText('1/4 to next', { exact: true }).locator('..');
    await row.waitFor();
    assert.match(await row.innerText(), /Jonah/);
    assert.equal(await row.locator('[style*="width"]').evaluate(bar => bar.style.width), '25%');
});
