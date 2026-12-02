// Run with the same local Playwright setup as reading-log-testament.browser.cjs.
const assert = require('node:assert/strict');
const test = require('node:test');
const { openReadingLog } = require('./Support/reading-log-browser.cjs');

test('keeps reading fields visible and lets the page scroll while editing on mobile', async (testContext) => {
    const page = await openReadingLog(testContext);

    const main = page.locator('main');
    await page.locator('#start_chapter').waitFor();
    assert.equal(await main.evaluate((element) => getComputedStyle(element).overflowY), 'visible');
    await page.setViewportSize({ width: 393, height: 659 });

    for (const [fieldId, height] of [['start_chapter', 370], ['end_chapter', 370], ['notes_text', 330]]) {
        if (fieldId === 'notes_text') {
            await page.getByRole('button', { name: /Add a note/ }).tap();
        } else {
            await page.locator(`#${fieldId}`).tap();
        }
        // The keyboard changes usable space without leaving the form.
        await page.setViewportSize({ width: 393, height });
        await page.waitForFunction((id) => {
            const field = document.getElementById(id);
            const bounds = field.getBoundingClientRect();
            const navTop = document.getElementById('reader-mobile-navigation').getBoundingClientRect().top;
            return document.activeElement === field && bounds.top >= 0 && bounds.bottom <= navTop;
        }, fieldId);
        assert.equal(await page.locator(`#${fieldId}`).inputValue(), '');
    }

    // Scrolling away from the note should neither clip the form nor pull focus back into view.
    const note = page.locator('#notes_text');
    await note.evaluate((element) => {
        element.blur();
        element.focus({ preventScroll: true });
        element.closest('main').dispatchEvent(new Event('touchmove', { bubbles: true }));
        window.scrollTo({ top: 0, behavior: 'instant' });
        window.visualViewport?.dispatchEvent(new Event('scroll'));
    });
    assert.equal(await page.evaluate(() => window.scrollY), 0);
    assert.equal(await note.evaluate((element) => document.activeElement === element), true);

    const save = page.locator('form:has(#notes_text) button[type="submit"]');
    await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
    const mobileNav = page.locator('#reader-mobile-navigation');
    assert.ok((await save.boundingBox()).y + (await save.boundingBox()).height <= (await mobileNav.boundingBox()).y);
    assert.equal(await main.evaluate((element) => element.scrollTop), 0);

    await page.setViewportSize({ width: 1280, height: 800 });
    assert.equal(await main.evaluate((element) => getComputedStyle(element).overflowY), 'auto');
});
