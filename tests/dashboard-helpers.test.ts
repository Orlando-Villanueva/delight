import assert from 'node:assert/strict';
import test from 'node:test';
import { currentBookProgress, loadDashboard, milestoneProgress, readingChart } from '../resources/js/dashboard-helpers.ts';
import type { BookProgress, DashboardGoal, DashboardProps } from '../resources/js/dashboard-types.ts';

function goal(key: string, current: number, target: number): DashboardGoal {
    return { key, contextKey: 'test', displayName: 'Test goal', description: '', icon: '', style: '', current, target, progressPercent: 0 };
}

function dashboardProps(): DashboardProps {
    return {
        readerContext: 'reader-context',
        home: { date: '2026-12-24', next_day_at: 1798156800000, timezone: 'UTC', revision: 'revision', first: false, returning: false, last: null, suggestions: [], starter: null, plan: null, recent_book_ids: [] },
        homeSaveUrl: '/dashboard/reading',
        hasReadToday: false,
        badgeBaseUrl: '/images/achievements',
        streak: {
            currentStreak: 0,
            longestStreak: 0,
            activity14DayCounts: [],
            currentStreakCounts: [],
            presentation: {
                state: 'inactive', classes: { showIcon: false }, message: '', tone: 'default',
                label: null, showCta: false, recordStatus: 'none', recordJustBroken: false,
            },
        },
        summary: { daysRead: 0, totalChapters: 0, bookCompletions: 0, averageChaptersPerDay: 0, elapsedDays: 0 },
        calendar: { monthName: 'January', days: [], thisMonthReadings: 0, thisMonthChapters: 0, daysPassedInMonth: 1 },
        bookProgress: {
            external_chapters: 0, bible_completions: 0, first_coverage_percent: 0, next_completion_progress_percent: 0,
            old_testament: { testament_completions: 0, next_completion_chapters: 0, next_completion_target: 929, processed_books: [], completed_books: 0, in_progress_books: 0, not_started_books: 39 },
            new_testament: { testament_completions: 0, next_completion_chapters: 0, next_completion_target: 260, processed_books: [], completed_books: 0, in_progress_books: 0, not_started_books: 27 },
            deuterocanonical: null,
        },
        recentActivity: [],
        milestone: { latest: null, milestone: null },
        recap: { show: false, year: 2026, endLabel: '', isFinal: false, url: '/recap/2026' },
        onboarding: { show: false, canRemind: true, dismissUrl: '/onboarding/dismiss', remindUrl: '/onboarding/remind', plansUrl: '/plans' },
    };
}

function response(body: unknown, options: { status?: number; redirected?: boolean } = {}): Response {
    const result = new Response(JSON.stringify(body), { status: options.status ?? 200 });
    if (options.redirected) Object.defineProperty(result, 'redirected', { value: true });
    return result;
}

test('readingChart keeps a stable zero scale and adds headroom for nonzero counts', () => {
    assert.deepEqual(readingChart([{ date: '2026-01-01', count: 0 }, { date: '2026-01-02', count: 0 }]), {
        max: 4,
        points: '20,48 280,48',
    });
    assert.equal(readingChart([{ date: '2026-01-01', count: 17 }]).max, 20);
    assert.deepEqual(readingChart([{ date: '2026-01-01', count: 2 }, { date: '2026-01-02', count: 6 }]), {
        max: 6,
        points: '20,33.333333333333336 280,4',
    });
});

test('milestoneProgress formats chapter, book, reading, and Bible completion units', () => {
    assert.equal(milestoneProgress(goal('book_completed', 50, 50)), '50 of 50 chapters');
    assert.equal(milestoneProgress(goal('bible_completion', 34, 1189)), '34 of 1189 chapters');
    assert.equal(milestoneProgress(goal('testament_completed', 1, 1)), '1 of 1 book');
    assert.equal(milestoneProgress(goal('first_reading', 1, 1)), '1 of 1 reading');
    assert.equal(milestoneProgress(goal('streak', 2, 7)), '2 of 7 days');
    assert.equal(milestoneProgress(goal('bible_progress', 42, 70)), '42% read · Goal 70%');
});

test('loadDashboard distinguishes expired sessions, HTTP failures, malformed responses, and retries', async () => {
    const controller = new AbortController();
    const sessionError = /Your session has expired/;
    const refreshError = /Your previous overview is still here/;
    const malformedError = /The Dashboard could not be updated\. Try again/;

    await assert.rejects(loadDashboard('/dashboard', controller.signal, async () => response({}, { status: 419 })), sessionError);
    await assert.rejects(loadDashboard('/dashboard', controller.signal, async () => response({}, { redirected: true })), sessionError);
    await assert.rejects(loadDashboard('/dashboard', controller.signal, async () => response({}, { status: 503 })), refreshError);
    await assert.rejects(loadDashboard('/dashboard', controller.signal, async () => response(null)), malformedError);
    await assert.rejects(loadDashboard('/dashboard', controller.signal, async () => response({ hasReadToday: false })), malformedError);

    await assert.rejects(loadDashboard('/dashboard', controller.signal,
        async () => response({ ...dashboardProps(), readerContext: undefined })), malformedError);

    let attempts = 0;
    const fetcher = async () => {
        attempts += 1;
        return attempts === 1 ? response({}, { status: 503 }) : response(dashboardProps());
    };

    await assert.rejects(loadDashboard('/dashboard', controller.signal, fetcher), refreshError);
    const retried = await loadDashboard('/dashboard', controller.signal, fetcher);

    assert.equal(attempts, 2);
    assert.equal(retried.hasReadToday, false);
});

test('network failures use localized dashboard copy', async () => {
    const messages = { expired: 'Session expirée', unable: 'Mise à jour impossible', tryAgain: 'Veuillez réessayer' };
    await assert.rejects(loadDashboard('/dashboard', new AbortController().signal, async () => { throw new TypeError('Failed to fetch'); }, messages), { message: 'Veuillez réessayer' });
    await assert.rejects(loadDashboard('/dashboard', new AbortController().signal, async () => response({}, { status: 419 }), messages), { message: 'Session expirée' });
});


test('malformed JSON uses localized dashboard recovery copy', async () => {
    const messages = { expired: 'Session expirée', unable: 'Échec', tryAgain: 'Veuillez réessayer' };
    await assert.rejects(loadDashboard('/dashboard', new AbortController().signal, async () => new Response('<html>'), messages), { message: messages.tryAgain });
});

test('Home and Books show progress toward the same next completion', () => {
    const jonah: BookProgress = {
        book_id: 32, name: 'Jonah', chapter_count: 4, chapters_read: 4, percentage: 100,
        status: 'completed', completed_count: 1, next_completion_chapters: 1,
        next_completion_missing_chapters: [2, 3, 4], next_completion_progress_percent: 25,
    };
    assert.deepEqual(currentBookProgress(jonah), { chapters: 1, percent: 25 });
    assert.deepEqual(currentBookProgress({ ...jonah, completed_count: 0, chapters_read: 3, percentage: 75 }),
        { chapters: 3, percent: 75 });
});
