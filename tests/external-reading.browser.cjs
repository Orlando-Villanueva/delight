// Use the same disposable English account as reading-log-midnight.browser.cjs, with no past reading.
const assert = require('node:assert/strict');
const test = require('node:test');
const { openReadingLog } = require('./Support/reading-log-browser.cjs');

async function openChoices(context) {
    const page = await openReadingLog(context);
    await page.goto(new URL('/settings', page.url()).href);
    await page.locator('#reading a').click();
    await page.getByRole('heading', { name: 'What have you read?' }).waitFor();
    assert.equal(await page.getByRole('radio').count(), 0);
    return page;
}

async function reviewDraft(context) {
    const page = await openChoices(context);
    await page.getByRole('button', { name: /^The whole Bible/ }).click();
    await page.getByRole('button', { name: 'Review book totals' }).click();
    await page.getByLabel('Genesis · Total').fill('5');
    await page.getByRole('button', { name: 'Review totals' }).click();
    await page.getByRole('button', { name: 'Save totals' }).waitFor();
    return page;
}

for (const fromWelcome of [false, true]) {
    test(`review actions sit alongside long totals on desktop and below them on mobile (${fromWelcome ? 'Welcome' : 'Settings'})`, async context => {
        const page = await openReadingLog(context);
        await page.setViewportSize({ width: 1440, height: 800 });
        if (fromWelcome) {
            await page.goto(new URL('/external-reading?from=welcome', page.url()).href);
            await page.getByRole('link', { name: 'Back to welcome', exact: true }).waitFor();
        } else {
            await page.goto(new URL('/settings', page.url()).href);
            await page.locator('#reading a').click();
        }
        await page.getByRole('button', { name: /^The whole Bible/ }).click();
        await page.getByRole('button', { name: 'Review book totals' }).click();
        const genesis = page.getByLabel('Genesis · Total');
        await genesis.fill('5');

        const panel = page.getByRole('complementary', { name: 'Your changes' });
        const review = panel.getByRole('button', { name: 'Review totals', exact: true });
        const save = panel.getByRole('button', { name: 'Save totals' });
        const edit = panel.getByRole('button', { name: 'Keep editing' });
        const footer = page.locator('main footer').filter({ has: page.getByRole('button', { name: 'Save totals', includeHidden: true }) });

        await review.click();
        await save.waitFor();
        assert.equal(await footer.isVisible(), false);
        const lastRow = page.getByRole('listitem').filter({ hasText: 'Revelation' });
        await lastRow.scrollIntoViewIfNeeded();
        const rowBox = await lastRow.boundingBox();
        const panelBox = await panel.boundingBox();
        const saveBox = await save.boundingBox();
        assert.ok(rowBox && panelBox && rowBox.x + rowBox.width <= panelBox.x, 'actions do not cover the totals');
        assert.ok(saveBox && saveBox.y >= 0 && saveBox.y + saveBox.height <= 800, 'save stays in view while scrolling');

        await edit.click();
        assert.equal(await genesis.inputValue(), '5');
        await review.click();

        await page.setViewportSize({ width: 393, height: 852 });
        const mobileSave = footer.getByRole('button', { name: 'Save totals' });
        await mobileSave.waitFor();
        assert.equal(await panel.isVisible(), false);
        assert.equal(await page.getByRole('button', { name: 'Save totals' }).count(), 1);
        await footer.getByRole('button', { name: 'Keep editing' }).click();
        assert.equal(await genesis.inputValue(), '5');
    });
}

function warnsBeforeUnload(page) {
    return page.evaluate(() => !window.dispatchEvent(new Event('beforeunload', { cancelable: true })));
}

test('chapter picker toggles, clears and reviews a reverse range for Genesis', async context => {
    const page = await openChoices(context);
    await page.getByRole('button', { name: /^Books and chapters/ }).click();
    assert.equal(await page.getByLabel('Genesis · Total').inputValue(), '0');
    await page.getByRole('searchbox', { name: 'Find a book' }).fill('Genesis');
    await page.getByText('Partial chapters', { exact: true }).click();
    const picker = page.getByRole('group', { name: 'Genesis · Partial chapters' });
    const pick = name => picker.getByRole('button', { name, exact: true }).click();
    const selected = () => picker.locator('button[aria-pressed=true]').allTextContents();

    await pick('9');
    assert.deepEqual(await selected(), ['9']);
    await pick('9');
    assert.deepEqual(await selected(), []);
    await pick('1');
    await pick('Clear');
    assert.deepEqual(await selected(), []);
    await pick('Select a range');
    await pick('6');
    await pick('3');
    assert.deepEqual(await selected(), ['3', '4', '5', '6']);

    await page.getByRole('button', { name: 'Review totals' }).click();
    const genesis = page.getByRole('listitem').filter({ hasText: 'Genesis' });
    assert.equal(await genesis.locator('p').innerText(), 'Partial chapters · 3, 4, 5, 6');
});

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
    await page.waitForURL('**/books');
    await page.getByRole('heading', { name: 'Books', exact: true }).waitFor();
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

// Use a fresh onboarding account with the default 66-book collection.
test('changing the collection from Welcome preserves a draft until the server confirms the change', async context => {
    const page = await openReadingLog(context);
    const editor = new URL('/external-reading?from=welcome', page.url());
    const settings = new URL('/settings', editor);
    await page.goto(editor.href);
    await page.getByRole('button', { name: /^Books and chapters/ }).click();
    const genesis = page.getByLabel('Genesis · Total');
    await genesis.fill('5');
    await page.getByRole('button', { name: 'Use the whole Bible shortcut' }).click();

    const replies = [{ status: 503 }, { status: 200, json: { include_deuterocanonical: false } }];
    let requests = 0;
    let realRequest;
    await page.route('**/settings', async route => {
        if (route.request().method() !== 'PATCH') return route.continue();
        const reply = replies[requests++];
        if (reply) return route.fulfill(reply);
        realRequest = route.request();
        return route.continue();
    });

    const change = page.getByRole('button', { name: 'Change books' });
    const include = page.getByRole('checkbox', { name: 'Include deuterocanonical books' });
    const save = page.getByRole('button', { name: 'Save collection' });
    const openCollection = async () => {
        await change.click();
        assert.equal(await include.isChecked(), false);
        await include.check();
    };
    const confirm = async accept => {
        let message;
        page.once('dialog', dialog => {
            message = dialog.message();
            return accept ? dialog.accept() : dialog.dismiss();
        });
        await save.click();
        assert.match(message ?? '', /discard your unsaved reading edits/i);
    };

    await openCollection();
    await confirm(false);
    assert.equal(requests, 0);

    for (const { status } of replies) {
        const response = page.waitForResponse(result =>
            result.url() === settings.href && result.request().method() === 'PATCH' && result.status() === status);
        await confirm(true);
        await response;
        await page.getByRole('alert').waitFor();
        assert.ok(await save.isEnabled());
        assert.ok(await include.isChecked());

        await page.getByRole('button', { name: 'Cancel', exact: true }).click();
        await page.getByRole('button', { name: 'Choose individual books instead' }).click();
        assert.equal(await genesis.inputValue(), '5');
        await page.getByRole('button', { name: 'Use the whole Bible shortcut' }).click();
        await openCollection();
    }

    try {
        await confirm(true);
        await page.getByRole('heading', { name: 'What have you read?' }).waitFor();
        assert.equal(requests, 3);
        assert.deepEqual(realRequest.postDataJSON(), { include_deuterocanonical: true });
        assert.equal(page.url(), editor.href);
        assert.equal(await page.getByText('73 books selected', { exact: true }).count(), 1);
        await page.getByRole('button', { name: /^Books and chapters/ }).click();
        assert.equal(await genesis.inputValue(), '0');
    } finally {
        if (realRequest) {
            const restored = await page.request.patch(settings.href, {
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': realRequest.headers()['x-csrf-token'] },
                data: { include_deuterocanonical: false },
            });
            assert.equal((await restored.json()).include_deuterocanonical, false);
        }
    }
});
