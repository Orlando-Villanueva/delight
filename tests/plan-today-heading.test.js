import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { compile, createSSRApp } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { readerCopy } from '../resources/js/reader-copy.ts';

const template = readFileSync(new URL('../resources/js/pages/PlanToday.vue', import.meta.url), 'utf8');
const heading = template.match(/<h2 id="reading-title"[^]*?<\/h2>/)[0];

for (const [locale, expected] of [['en', 'Day 352 Reading'], ['fr', 'Jour 352 Lecture']]) {
    test(`reading plan heading separates the day and reading label in ${locale}`, async () => {
        const html = await renderToString(createSSRApp({
            data: () => ({ copy: readerCopy(locale), state: { dayNumber: 352 } }),
            render: compile(heading),
        }));

        assert.equal(html.replace(/<[^>]+>/g, ''), expected);
        assert.match(html, /<span class="hidden sm:inline"> /);
    });
}
