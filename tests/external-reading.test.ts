import assert from 'node:assert/strict';
import test from 'node:test';
import { applyWholeBibleMinimum, parseChapters, summarizeReadingChanges } from '../resources/js/external-reading.ts';

const psalms = { name: 'Psalms', start: 1, end: 150, total: 0, chapters: [] };

test('partial reading accepts overlapping ranges and isolated chapters only once', () => {
    assert.deepEqual(parseChapters('139, 1–3, 2-5, 23, 1', psalms), [1, 2, 3, 4, 5, 23, 139]);
    assert.deepEqual(parseChapters(' ', psalms), []);
});

test('invalid or hidden chapters cannot silently disappear during review', () => {
    for (const input of ['1,', '2-1', '0', '1-151', '2.5', 'one']) {
        assert.equal(parseChapters(input, psalms), null);
    }
    assert.equal(parseChapters('12-13', { ...psalms, start: 13, end: 14 }), null);
});

test('changing a shortcut draft replaces its minimum without adding to manual or saved totals', () => {
    const rows = [
        { baseline: 0, total: 0, input: '1–3, 23' },
        { baseline: 5, total: 5, input: '' },
        { baseline: 8, total: 8, input: '' },
    ];
    applyWholeBibleMinimum(rows, 7);
    assert.deepEqual(rows.map(row => row.total), [7, 7, 8]);
    applyWholeBibleMinimum(rows, 2);
    applyWholeBibleMinimum(rows, 2);
    assert.deepEqual(rows.map(row => row.total), [2, 5, 8]);
    assert.equal(rows[0].input, '1–3, 23');
});


test('the summary counts each edited book once and only newly selected chapters', () => {
    const saved = { ...psalms, end: 12, total: 1, chapters: [4] };
    const extra = { ...saved, start: 13, end: 14, chapters: [] };
    const rows = [
        { key: 'daniel:1', section: saved, total: 1, input: '4, 5, 5' },
        { key: 'daniel:13', section: extra, total: 2, input: '13' },
        { key: 'psalms:1', section: psalms, total: 1, input: '' },
        { key: 'genesis:1', section: psalms, total: 0, input: '' },
    ];
    assert.deepEqual(summarizeReadingChanges(rows), { books: 2, chaptersAdded: 2 });
    assert.deepEqual(summarizeReadingChanges([{ ...rows[0], input: '' }]), { books: 1, chaptersAdded: 0 });
    assert.deepEqual(summarizeReadingChanges([{ ...rows[0], input: '15' }]), { books: 1, chaptersAdded: 0 });
});
