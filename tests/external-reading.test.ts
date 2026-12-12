import assert from 'node:assert/strict';
import test from 'node:test';
import { applyWholeBibleMinimum, parseChapters } from '../resources/js/external-reading.ts';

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
