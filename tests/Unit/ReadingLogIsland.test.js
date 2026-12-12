import test from 'node:test';
import { reactive } from 'vue';
import { createNoticeTimer } from '../../resources/js/components/transient-notice-timer.ts';
import assert from 'node:assert/strict';
import { consumeReadingLogOutcome, createReadingLogSession, initializeReadingLogForm, submitReadingLog } from '../../resources/js/components/reading-log-session.ts';

const draft = () => ({ values: { book_id: '43', start_chapter: '3', end_chapter: '1', date_read: '2026-10-14', notes_text: 'Private draft' }, collection: 'new', notesOpen: true });
const success = () => ({ message: 'John 1 recorded', reading: { passage_text: 'John 1', date_read: '2026-10-14' }, form: { values: { book_id: '', start_chapter: '', end_chapter: '', date_read: '2026-10-14', notes_text: '' }, dates: { today: '2026-10-14', yesterday: '2026-10-13' }, books: [], recent_books: [] }, celebration: { earned: [], progress: [], record: null, reading: { passage: 'John 1', date: 'Oct 14, 2026' } } });
const response = (status, data) => ({ status, ok: status >= 200 && status < 300, json: async () => data });
const options = (fetcher) => ({ url: '/logs', csrfToken: 'test-csrf', fetcher });

test('coalesces concurrent saves and resets only on confirmed success', async () => {
    const session = createReadingLogSession(draft());
    let resolve;
    let calls = 0;
    let notified = 0;
    const opts = { ...options(async (url, request) => {
        calls++;
        assert.equal(url, '/logs');
        assert.equal(request.headers.Accept, 'application/json');
        assert.equal(request.headers['X-CSRF-TOKEN'], 'test-csrf');
        assert.equal(request.credentials, 'same-origin');
        assert.deepEqual(JSON.parse(request.body), draft().values);
        return new Promise((done) => { resolve = done; });
    }), onSaved: () => notified++ };
    const first = submitReadingLog(session, session.snapshot.values, opts);
    const second = submitReadingLog(session, session.snapshot.values, opts);
    assert.equal(first, second);
    assert.equal(calls, 1);
    assert.equal(session.snapshot.values.notes_text, 'Private draft');
    resolve(response(200, success()));
    assert.equal((await first).kind, 'success');
    assert.equal(session.snapshot.values.notes_text, '');
    assert.equal(session.snapshot.notesOpen, false);
    assert.deepEqual(session.dateContext, success().form.dates);
    assert.equal(session.pending, null);
    assert.equal(notified, 1);
});

test('retains the draft and field errors after server validation', async () => {
    const session = createReadingLogSession(draft());
    const errors = { start_chapter: ['Invalid chapter range for the selected book.'] };
    const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(422, { errors })));
    assert.equal(outcome.kind, 'validation');
    assert.deepEqual(outcome.errors, errors);
    assert.deepEqual(outcome.errorScopes, {});
    assert.deepEqual(session.snapshot, draft());
    assert.equal(session.uncertain, false);
});

for (const [label, fetcher] of [
    ['lost response', async () => { throw new TypeError('Network failure'); }],
    ['server error', async () => response(500, {})],
    ['malformed success', async () => response(200, {})],
    ['missing reading data', async () => response(200, { ...success(), reading: undefined })],
    ['missing celebration data', async () => response(200, { ...success(), celebration: undefined })],
]) {
    test(`requires an explicit decision before retrying an uncertain ${label}`, async () => {
        const session = createReadingLogSession(draft());
        let attempts = 0;
        const opts = options(async (...args) => { attempts++; return fetcher(...args); });
        assert.equal((await submitReadingLog(session, session.snapshot.values, opts)).kind, 'uncertain');
        assert.equal(session.uncertain, true);
        assert.deepEqual(session.snapshot, draft());
        await submitReadingLog(session, session.snapshot.values, opts);
        assert.equal(attempts, 1);
        session.uncertain = false;
        await submitReadingLog(session, session.snapshot.values, opts);
        assert.equal(attempts, 2);
    });
}

for (const status of [401, 419, 403, 429]) {
    test(`keeps values after HTTP ${status}`, async () => {
        const session = createReadingLogSession(draft());
        const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(status, {})));
        assert.equal(outcome.kind, [401, 419].includes(status) ? 'session' : 'failure');
        assert.deepEqual(session.snapshot, draft());
    });
}

test('starts with a clean draft when returning to a new reading page', () => {
    const initial = { ...draft(), values: { ...draft().values, notes_text: '' } };
    const first = createReadingLogSession(initial);
    first.snapshot.values.notes_text = 'Discard this draft';
    const returned = createReadingLogSession(initial);
    assert.equal(returned.snapshot.values.notes_text, '');
    assert.equal(returned.pending, null);
    assert.equal(returned.outcome, null);
});

test('keeps independently mounted reading pages separate', () => {
    const first = createReadingLogSession(draft());
    const second = createReadingLogSession(draft());
    first.snapshot.values.notes_text = 'First page only';
    assert.equal(second.snapshot.values.notes_text, 'Private draft');
});

function noticeClock() {
    let time = 0;
    let sequence = 0;
    const tasks = new Map();
    let expired = 0;
    const timer = createNoticeTimer(() => expired++, 7000, {
        now: () => time,
        setTimer: (callback, delay) => { const id = ++sequence; tasks.set(id, { callback, at: time + delay }); return id; },
        clearTimer: (id) => tasks.delete(id),
    });
    return { timer, expired: () => expired, tick(ms) {
        const target = time + ms;
        while (true) {
            const next = [...tasks].sort((a, b) => a[1].at - b[1].at)[0];
            if (!next || next[1].at > target) break;
            time = next[1].at;
            tasks.delete(next[0]);
            next[1].callback();
        }
        time = target;
    } };
}

test('dismisses a notice after seven seconds and cancels timers on cleanup', () => {
    const clock = noticeClock();
    clock.timer.restart();
    clock.tick(6999);
    assert.equal(clock.expired(), 0);
    clock.tick(1);
    assert.equal(clock.expired(), 1);
    clock.timer.restart();
    clock.timer.stop();
    clock.tick(10000);
    assert.equal(clock.expired(), 1);
});

test('pauses independently for pointer, keyboard focus and the background tab', () => {
    const clock = noticeClock();
    clock.timer.restart();
    clock.tick(2000);
    clock.timer.pause('pointer');
    clock.timer.pause('focus');
    clock.tick(20000);
    clock.timer.resume('pointer');
    clock.tick(20000);
    assert.equal(clock.expired(), 0);
    clock.timer.pause('background');
    clock.timer.resume('focus');
    clock.tick(20000);
    assert.equal(clock.expired(), 0);
    clock.timer.resume('background');
    clock.tick(4999);
    assert.equal(clock.expired(), 0);
    clock.tick(1);
    assert.equal(clock.expired(), 1);
});

test('waits for a celebration to close before starting the notice countdown', () => {
    const clock = noticeClock();
    clock.timer.pause('celebration');
    clock.timer.restart();
    clock.tick(60000);
    assert.equal(clock.expired(), 0);
    clock.timer.resume('celebration');
    clock.tick(7000);
    assert.equal(clock.expired(), 1);
});

test('restarts the dismissal window when a newer confirmation replaces the message', () => {
    const clock = noticeClock();
    clock.timer.restart();
    clock.tick(6000);
    clock.timer.restart();
    clock.tick(6999);
    assert.equal(clock.expired(), 0);
    clock.tick(1);
    assert.equal(clock.expired(), 1);
});

test('preserves shared error scope metadata alongside the existing field error contract', async () => {
    const session = createReadingLogSession(draft());
    const errors = { start_chapter: ['Invalid chapter range for the selected book.'] };
    const error_scopes = { start_chapter: 'chapter_range' };
    const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(422, { errors, error_scopes })));
    assert.equal(outcome.kind, 'validation');
    assert.deepEqual(outcome.errors, errors);
    assert.deepEqual(outcome.errorScopes, error_scopes);
    assert.deepEqual(session.snapshot, draft());
});

test('applies refreshed date choices without replacing the rest of a validation draft', async () => {
    const session = createReadingLogSession(draft());
    const data = {
        errors: { start_chapter: ['Invalid chapter range for the selected book.'] }, error_scopes: {},
        form: { dates: { today: '2026-10-15', yesterday: '2026-10-14' }, values: { date_read: '2026-10-14' } },
    };

    const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(422, data)));

    assert.deepEqual(session.dateContext, data.form.dates);
    assert.deepEqual(session.snapshot, draft());
});

test('keeps refreshed validation dates through outcome consumption and remount with stale config', async () => {
    const session = createReadingLogSession({
        ...draft(),
        values: { ...draft().values, date_read: '2026-10-13' },
    });
    const staleConfig = { dates: { today: '2026-10-13', yesterday: '2026-10-12' } };
    const responseData = {
        errors: { start_chapter: ['Invalid chapter range for the selected book.'] },
        form: { dates: { today: '2026-10-14', yesterday: '2026-10-13' }, values: { date_read: '2026-10-13' } },
    };

    const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(422, responseData)));
    assert.equal(outcome.kind, 'validation');
    assert.equal(consumeReadingLogOutcome(session).kind, 'validation');
    assert.equal(consumeReadingLogOutcome(session), null);

    const remounted = initializeReadingLogForm(session, staleConfig);

    assert.deepEqual(remounted.dates, responseData.form.dates);
    assert.equal(remounted.values.date_read, '2026-10-13');
    assert.equal(remounted.values.notes_text, 'Private draft');
    assert.equal(remounted.values.start_chapter, '3');
});

test('does not let an unconsumed validation outcome roll a newer remount calendar backward', async () => {
    const session = createReadingLogSession({
        ...draft(),
        values: { ...draft().values, date_read: '2026-10-14' },
    });
    const serverDates = { today: '2026-10-14', yesterday: '2026-10-13' };
    const responseData = {
        errors: { start_chapter: ['Invalid chapter range for the selected book.'] },
        form: { dates: serverDates, values: { date_read: '2026-10-13' } },
    };
    const outcome = await submitReadingLog(session, session.snapshot.values, options(async () => response(422, responseData)));
    assert.equal(outcome.kind, 'validation');

    const latestDates = { today: '2026-10-15', yesterday: '2026-10-14' };
    const mounted = initializeReadingLogForm(session, { dates: latestDates });
    const consumed = consumeReadingLogOutcome(session);
    assert.equal(consumed.kind, 'validation');
    const applied = initializeReadingLogForm(session, {
        dates: mounted.dates,
    });

    assert.deepEqual(mounted.dates, latestDates);
    assert.deepEqual(applied.dates, latestDates);
    assert.equal(applied.values.date_read, '2026-10-15');
    assert.equal(applied.values.notes_text, 'Private draft');
    assert.equal(applied.values.start_chapter, '3');
});

test('a successful save clears the explicit date for a fresh form the next day', async () => {
    const session = createReadingLogSession(draft());
    session.dateExplicitlySelected = true;

    await submitReadingLog(session, session.snapshot.values, options(async () => response(200, success())));
    assert.equal(consumeReadingLogOutcome(session).kind, 'success');
    const applied = initializeReadingLogForm(session, {
        dates: { today: '2026-10-15', yesterday: '2026-10-14' },
    });

    assert.deepEqual(applied.dates, { today: '2026-10-15', yesterday: '2026-10-14' });
    assert.equal(applied.values.date_read, '2026-10-15');
});

test('uses newer fetched date context over an older session calendar', () => {
    const session = createReadingLogSession({
        ...draft(),
        values: { ...draft().values, date_read: '2026-10-14' },
    });
    session.dateContext = { today: '2026-10-14', yesterday: '2026-10-13' };

    const initialized = initializeReadingLogForm(session, {
        dates: { today: '2026-10-15', yesterday: '2026-10-14' },
    });

    assert.deepEqual(initialized.dates, { today: '2026-10-15', yesterday: '2026-10-14' });
    assert.equal(initialized.values.date_read, '2026-10-14');
    assert.deepEqual(session.dateContext, initialized.dates);
});

test('makes settled validation, session and failure outcomes available once after settling', async () => {
    const cases = [
        ['validation', response(422, { errors: { date_read: ['Choose a current date.'] } })],
        ['session', response(419, {})],
        ['failure', response(403, {})],
    ];

    for (const [kind, result] of cases) {

        const session = createReadingLogSession(draft());
        let resolve;
        const pending = submitReadingLog(session, session.snapshot.values, options(() => new Promise((done) => { resolve = done; })));

        resolve(result);
        assert.equal((await pending).kind, kind);
        assert.equal(session.outcome.kind, kind);
        assert.equal(consumeReadingLogOutcome(session).kind, kind);
        assert.equal(consumeReadingLogOutcome(session), null);
        assert.deepEqual(session.snapshot.values, draft().values);
    }
});

test('continues a pending request after settling and consumes its result once', async () => {
    const session = createReadingLogSession(draft());
    let resolve;
    const pending = submitReadingLog(session, session.snapshot.values, options(() => new Promise((done) => { resolve = done; })));

    assert.notEqual(session.pending, null);

    resolve(response(500, {}));
    assert.equal((await pending).kind, 'uncertain');
    assert.equal(consumeReadingLogOutcome(session).kind, 'uncertain');
    assert.equal(consumeReadingLogOutcome(session), null);
    assert.deepEqual(session.snapshot.values, draft().values);
});


test('accepts newer reactive date choices while applying an older settled response', () => {
    const session = createReadingLogSession(draft());
    session.dateContext = { today: '2026-10-14', yesterday: '2026-10-13' };
    const currentDates = reactive({ today: '2026-10-15', yesterday: '2026-10-14' });
    const initialized = initializeReadingLogForm(session, { dates: currentDates });
    assert.deepEqual(initialized.dates, { today: '2026-10-15', yesterday: '2026-10-14' });
    assert.equal(initialized.values.date_read, '2026-10-14');
});
