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
        await update(data.props ?? data);
        await route.fulfill({ response, json: data });
    });
    await page.locator('a[href$="/dashboard"]:visible').first().click();
    await page.waitForURL('**/dashboard');
    return page;
}

test('Home uses the house outline on mobile and desktop navigation', async context => {
    const page = await openHome(context, () => {});
    const path = 'M3 10l9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM9 21v-6h6v6';
    for (const nav of ['#reader-mobile-navigation', '#reader-sidebar-navigation']) {
        const home = page.locator(`${nav} a[href$="/dashboard"]`);
        assert.equal(await home.locator('svg path').getAttribute('d'), path);
        assert.equal(await home.getAttribute('aria-current'), 'page');
    }
    await page.locator('#reader-mobile-navigation a[href$="/logs"]').click();
    await page.waitForURL('**/logs');
    for (const nav of ['#reader-mobile-navigation', '#reader-sidebar-navigation']) {
        const home = page.locator(`${nav} a[href$="/dashboard"]`);
        assert.equal(await home.locator('svg path').getAttribute('d'), path);
        assert.equal(await home.getAttribute('aria-current'), null);
    }
});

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
    const notice = page.locator('[data-transient-notice]').filter({ hasText: /John 2 logged for/ });
    assert.ok(await notice.isVisible());
    await page.getByRole('button', { name: 'Mark John 3 as read' }).click({ trial: true });
    tomorrow = true;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await page.getByRole('heading', { name: 'Continue reading', exact: true }).waitFor();
    await notice.waitFor({ state: 'hidden' });
});

test('Home shows one transient save notice without moving the reading card', async context => {
    let saved = false;
    let finishRefresh;
    const pendingRefresh = new Promise(resolve => { finishRefresh = resolve; });
    const page = await openHome(context, async data => {
        if (saved) await pendingRefresh;
        Object.assign(data.home, {
            first: false, returning: false, plan: null, starter: null,
            suggestions: [{ book_id: 43, book_name: 'John', chapter: saved ? 3 : 2 }],
        });
    });
    let finishSave;
    const pendingSave = new Promise(resolve => { finishSave = resolve; });
    await page.route('**/dashboard/reading', async route => {
        await pendingSave;
        saved = true;
        return route.fulfill({ json: { first: false, celebration: null } });
    });
    const save = page.getByRole('button', { name: 'Mark John 2 as read' });
    const card = page.locator('section').filter({ has: page.getByRole('heading', { name: /Continue reading|Keep reading/ }) });
    await save.waitFor();
    const start = await card.boundingBox();
    const request = page.waitForRequest('**/dashboard/reading');
    await save.click();
    await request;
    try {
        assert.ok(await save.isDisabled());
        assert.equal((await card.boundingBox()).y, start.y);
        assert.equal(await page.locator('[data-transient-notice]').count(), 0);
    } finally { finishSave(); }
    try {
        const toast = page.locator('[data-transient-notice]');
        await toast.waitFor();
        assert.ok(await save.isDisabled());
        assert.equal((await card.boundingBox()).y, start.y);
        assert.equal(await card.locator('xpath=ancestor::*[@aria-busy="true"]').count(), 1);
    } finally { finishRefresh(); }
    await page.getByRole('heading', { name: 'Keep reading?' }).waitFor();
    const toast = page.locator('[data-transient-notice]');
    await toast.waitFor();
    assert.equal(await toast.count(), 1);
    assert.match(await toast.innerText(), /John 2 logged for .+\./);
    assert.equal(await page.locator('main').getByText(/John 2 logged for/).count(), 0);
    assert.equal((await card.boundingBox()).y, start.y);
    await page.getByRole('button', { name: 'Mark John 3 as read' }).click({ trial: true });
    await toast.waitFor({ state: 'hidden', timeout: 10000 });
    assert.equal((await card.boundingBox()).y, start.y);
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

test('Home keeps an eligible recap invitation above reading actions', async context => {
    let eligible = true;
    const page = await openHome(context, data => {
        Object.assign(data.home, {
            first: false, returning: false, plan: null, starter: null,
            suggestions: [{ book_id: 43, book_name: 'John', chapter: 2 }],
        });
        Object.assign(data.recap, {
            show: eligible, year: 2026, isFinal: true, url: '/recap/2026', dismissUrl: '/recap/dismiss',
        });
    });
    const invitation = page.locator('section[aria-labelledby="dashboard-recap-title"]');
    const reading = page.getByRole('button', { name: 'Mark John 2 as read' });
    await invitation.waitFor();
    assert.ok(await invitation.evaluate(node => node.previousElementSibling?.tagName === 'HEADER'));
    assert.ok(await reading.evaluate(node => Boolean(document.querySelector('section[aria-labelledby="dashboard-recap-title"]').compareDocumentPosition(node) & Node.DOCUMENT_POSITION_FOLLOWING)));
    assert.equal(await invitation.getByRole('link', { name: 'View recap' }).getAttribute('href'), '/recap/2026');
    assert.ok(await invitation.getByRole('button', { name: 'Dismiss recap invitation' }).isVisible());
    for (const width of [390, 1024, 1440]) {
        await page.setViewportSize({ width, height: 844 });
        const heading = await page.locator('#home-title').boundingBox();
        const recap = await invitation.boundingBox();
        const action = await reading.boundingBox();
        assert.ok(recap.y >= heading.y + heading.height && action.y >= recap.y + recap.height);
    }
    eligible = false;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await invitation.waitFor({ state: 'hidden' });
    assert.ok(await reading.isVisible());
});

test('Home presents all available recent readings in server order with a History link', async context => {
    let count = 4;
    const readings = Array.from({ length: 10 }, (_, index) => ({
        id: 10 - index, passageText: `Genesis ${10 - index}`, dateRead: '2027-01-02', timeAgo: `${index + 1} minutes ago`,
    }));
    const page = await openHome(context, data => {
        data.home.first = false;
        data.recentActivity = readings.slice(0, count);
    });
    const recent = page.locator('section').filter({ has: page.getByRole('heading', { name: 'Recent readings', exact: true }) });
    const passages = recent.locator('li strong');
    await recent.waitFor();
    assert.deepEqual(await passages.allTextContents(), readings.slice(0, 4).map(reading => reading.passageText));
    const history = recent.getByRole('link', { name: 'View History →' });
    assert.match(await history.getAttribute('href'), /\/logs$/);
    assert.equal(await page.getByRole('link', { name: 'View History →' }).count(), 1);
    count = 10;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await passages.nth(9).waitFor();
    assert.deepEqual(await passages.allTextContents(), readings.map(reading => reading.passageText));
    await page.getByText('Dashboard updated.', { exact: true }).waitFor({ state: 'attached' });
    count = 0;
    await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
    await recent.waitFor({ state: 'hidden' });
    assert.match(await page.getByRole('link', { name: 'View History →' }).getAttribute('href'), /\/logs$/);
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
        const toast = page.locator('[data-transient-notice]');
        await toast.waitFor();
        assert.match(await toast.innerText(), action.action === 'apply' ? /Reading progress applied to your plan\./ : new RegExp(`Genesis ${action.chapter} logged for .+\\.`));
        assert.equal(await page.locator('main').getByText(/logged for|Reading progress applied to your plan/).count(), 0);
        await toast.getByRole('button', { name: 'Dismiss notification' }).click();
        await toast.waitFor({ state: 'hidden' });
    });
}
