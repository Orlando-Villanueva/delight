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
    let saved = false;
    let tomorrow = false;
    const page = await openHome(context, data => {
        data.home.first = false;
        data.home.returning = false;
        data.home.plan = null;
        data.home.starter = null;
        data.home.suggestions = [{ book_id: 43, book_name: 'John', chapter: saved ? 3 : 2 }];
        if (tomorrow) {
            const date = new Date(data.home.date);
            date.setUTCDate(date.getUTCDate() + 1);
            data.home.date = date.toISOString().slice(0, 10);
        }
    });
    await page.route('**/dashboard/reading', route => {
        saved = true;
        return route.fulfill({ json: { first: false, celebration: null } });
    });
    await page.getByRole('button', { name: 'Mark John 2 as read' }).click();
    await page.getByRole('heading', { name: 'Keep reading?' }).waitFor();
    const notice = page.getByText(/John 2 · Reading logged/);
    assert.ok(await notice.isVisible());
    await page.getByRole('button', { name: 'Mark John 3 as read' }).click({ trial: true });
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

const mark = chapter => ({ action: 'plan', book_id: 1, chapter });
const apply = { action: 'apply' };
for (const [scenario, states, title, action] of [
    ['partial', ['done', 'open'], 'Genesis 2', mark(2)],
    ['logged today', ['done', 'logged'], 'Already logged', apply],
    ['blocked', ['blocked'], 'Resume tomorrow', null],
    ['mixed', ['logged', 'blocked', 'open'], 'Genesis 3', mark(3)],
    ['mixed apply', ['logged', 'open'], 'Genesis 2', apply],
    ['complete', ['done', 'done'], 'Day 1 complete', null],
    ['single chapter', ['open'], 'Genesis 1', mark(1)],
    ['single chapter complete', ['done'], 'Day 1 complete', null],
]) {
    test('Home plan action when ' + scenario, async context => {
        const complete = states.every(state => state === 'done');
        const url = '/plans/canonical';
        const page = await openHome(context, data => {
            Object.assign(data.home, {
                first: false, starter: null, suggestions: [], revision: 'plan-revision',
                plan: {
                    name: 'Canonical', day: 1, slug: 'canonical', url, complete, next_day: complete ? 2 : null,
                    chapters: states.map((state, index) => ({
                        book_id: 1, book_name: 'Genesis', chapter: index + 1,
                        completed: state === 'done', logged_today: state === 'logged', credited_elsewhere: state === 'blocked',
                    })),
                },
            });
        });
        const card = page.locator('section').filter({ has: page.getByRole('progressbar', { name: 'Plan progress' }) });
        await card.getByRole('heading', { name: title, exact: true }).waitFor();
        const count = states.filter(state => state === 'done').length;
        const progress = count + ' of ' + states.length + (states.length === 1 ? ' chapter' : ' chapters');
        assert.equal(await card.getByRole('progressbar').getAttribute('aria-valuetext'), progress + ' complete');
        const passages = states.map((_, index) => `Genesis ${index + 1}`).join(', ');
        const visibleProgress = complete ? `${passages} · ${progress}` : progress + ' complete';
        assert.ok(await card.getByText(visibleProgress, { exact: true }).isVisible());
        if (!action) {
            assert.equal(await card.getByRole('button').count(), 0);
            const link = card.getByRole('link', { name: complete ? /Continue to Day 2/ : 'View plan' });
            assert.equal(await link.getAttribute('href'), url);
            return;
        }
        await page.route('**/dashboard/reading', route => route.fulfill({ json: { first: false, celebration: null } }));
        const request = page.waitForRequest('**/dashboard/reading');
        const name = action.action === 'apply' ? 'Apply to plan' : `Mark Genesis ${action.chapter} as read`;
        await card.getByRole('button', { name }).click();
        assert.deepEqual((await request).postDataJSON(), { ...action, revision: 'plan-revision' });
        await page.getByText('Dashboard updated.', { exact: true }).waitFor({ state: 'attached' });
    });
}
