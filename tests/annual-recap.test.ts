import assert from 'node:assert/strict';
import test from 'node:test';
import { recapCalendar, recapCalendarExportGrid, recapDate, recapPattern } from '../resources/js/annual-recap.ts';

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


test('batches export squares by intensity and keeps their week and weekday positions', () => {
    const calendar = recapCalendar(2026, '2026-01-06', {
        '2025-12-31': 9,
        '2026-01-01': 1,
        '2026-01-02': 3,
        '2026-01-03': 6,
        '2026-01-04': 9,
        '2026-01-05': 1,
        '2026-01-07': 9,
    }, 'en');
    // Use 10px cells with 3px gaps so expected positions are easy to read.
    const { paths, viewBox } = recapCalendarExportGrid(calendar, calendar.weeks * 13 - 3);

    assert.equal(viewBox, `0 0 ${calendar.weeks * 13 - 3} 88`);
    assert.deepEqual(paths.map(({ state, fill, stroke }) => [state, fill, stroke]), [
        ['one', 'var(--recap-one)', undefined],
        ['two', 'var(--recap-two)', undefined],
        ['three', 'var(--recap-three)', undefined],
        ['four', 'var(--recap-four)', undefined],
        ['none', 'var(--recap-empty)', undefined],
        ['future', 'none', 'var(--recap-empty)'],
    ]);
    const byState = Object.fromEntries(paths.map(({ state, d }) => [state, d]));
    assert.equal(byState.one, 'M0.000 52.000h10.000v10.000h-10.000zM13.000 13.000h10.000v10.000h-10.000z');
    assert.match(byState.two, /^M0\.000 65\.000h10\.000/);
    assert.match(byState.three, /^M0\.000 78\.000h10\.000/);
    assert.equal(byState.four, 'M13.000 0.000h10.000v10.000h-10.000z');
    assert.match(byState.future, /^M13\.500 39\.500h9\.000v9\.000/);
    assert.equal(paths.map(({ d }) => d).join('').match(/M/g)?.length, 365);
});
