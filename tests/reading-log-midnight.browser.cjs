// Run with the same local Playwright setup as reading-log-testament.browser.cjs.
const assert = require('node:assert/strict');
const test = require('node:test');
const { openReadingLog } = require('./Support/reading-log-browser.cjs');

function nextDay(original) {
    const next = new Date(original + 'T00:00:00Z');
    next.setUTCDate(next.getUTCDate() + 1);
    return next.toISOString().slice(0, 10);
}

test('Space confirms the checked date across midnight even without a click', async (testContext) => {
    const page = await openReadingLog(testContext);
    const today = page.locator('#today');
    const original = await today.inputValue();
    const tomorrow = nextDay(original);

    // Model browsers that do not synthesize a click on an already checked radio.
    await today.evaluate(input => input.addEventListener('click', event => event.stopImmediatePropagation(), { capture: true }));
    await today.press('Space');

    await page.locator('a[href$="/dashboard"]:visible').first().click();
    await page.waitForURL('**/dashboard');
    await page.route('**/logs/create', async (route) => {
        const response = await route.fetch();
        const data = await response.json();
        data.props.config.dates = { today: tomorrow, yesterday: original };
        data.props.config.values.date_read = tomorrow;
        await route.fulfill({ response, json: data });
    });
    await page.locator('a[href$="/logs/create"]:visible').first().click();
    assert.equal(await today.inputValue(), tomorrow);
    assert.equal(await page.locator('#yesterday').isChecked(), true);
});

test('a midnight validation response moves the checked date to Yesterday and lets the reader switch back', async (testContext) => {
    const page = await openReadingLog(testContext);
    const original = await page.locator('#today').inputValue();
    const today = nextDay(original);
    const submitted = [];

    await page.route('**/logs', async (route) => {
        submitted.push(route.request().postDataJSON().date_read);
        await route.fulfill({
            status: 422,
            json: {
                errors: { start_chapter: ['Invalid chapter'] },
                form: { dates: { today, yesterday: original }, values: { date_read: submitted.at(-1) } },
            },
        });
    });

    await page.locator('#book_id').selectOption('1');
    await page.locator('#start_chapter').fill('1000');
    const submit = page.locator('form:has(#book_id) button[type=submit]');
    await submit.click();
    await page.locator('#start_chapter-error').waitFor();
    assert.equal(await page.locator('#yesterday').isChecked(), true);

    await page.locator('#start_chapter').fill('3');
    await submit.click();
    await page.locator('label[for=today]').click();
    await Promise.all([page.waitForResponse('**/logs'), submit.click()]);
    assert.deepEqual(submitted, [original, original, today]);
});
