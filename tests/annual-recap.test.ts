import assert from 'node:assert/strict';
import test from 'node:test';
import { recapCalendar, recapDate, recapPattern } from '../resources/js/annual-recap.ts';

test('pads calendar weeks and keeps future activity out of monthly totals', () => {
    const calendar = recapCalendar(2026, '2026-01-06', {
        '2025-12-31': 1,
        '2026-01-02': 2,
        '2026-01-03': 3,
        '2026-01-04': 5,
        '2026-01-05': 6,
        '2026-01-06': 9,
        '2026-01-07': 4,
    }, 'en');

    assert.equal(calendar.days.length, calendar.weeks * 7);
    assert.equal(calendar.days[0].date, '2025-12-28');
    assert.equal(calendar.days.at(-1)?.date, '2027-01-02');
    assert.deepEqual(calendar.days.slice(3, 11).map(day => day.state), [
        'outside', 'none', 'one', 'two', 'two', 'three', 'four', 'future',
    ]);
    assert.equal(calendar.months[0].days, 5);
});

test('selects a reading pattern only when the activity supports it', () => {
    const through = '2026-06-30';
    const activity = Object.fromEntries(['01', '02', '03', '04', '05', '06'].map(month => [`2026-${month}-01`, 1]));
    assert.match(recapPattern(recapCalendar(2026, through, activity, 'en'), through, false, 'en'), /every month so far/);

    const standout = { '2026-01-01': 1, '2026-02-01': 1, '2026-02-02': 1, '2026-02-03': 1, '2026-02-04': 1 };
    assert.equal(recapPattern(recapCalendar(2026, through, standout, 'en'), through, false, 'en'), '');
    const fifthDay = { ...standout, '2026-02-05': 1 };
    assert.equal(recapPattern(recapCalendar(2026, through, fifthDay, 'en'), through, false, 'en'), 'February was your most active month · 5 reading days');
});

test('formats a stored calendar date without shifting to the previous day', () => {
    assert.equal(recapDate('2026-01-01', 'en-CA', {
        month: 'long', day: 'numeric', timeZone: 'America/Los_Angeles',
    }), 'January 1');
});
