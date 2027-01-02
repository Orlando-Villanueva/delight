import { fireEvent, render, screen } from '@testing-library/react-native';

import type { HomeReading } from '@/api/home';
import { HomeReadingCards } from '@/components/home-reading-cards';

jest.mock('@/components/home-landscape', () => ({ HomeLandscape: () => null }));

const genesis = (chapter: number, completed = false, logged_today = false) => ({
  book_id: 1, book_name: 'Genesis', chapter, completed, logged_today, credited_elsewhere: false,
});
const base: HomeReading = {
  date: '2026-12-27', next_day_at: 1798434000000, timezone: 'America/Toronto', revision: '1', first: false, returning: false,
  last: null, suggestions: [], starter: null, plan: null, recent_book_ids: [],
};
const plan: NonNullable<HomeReading['plan']> = {
  name: 'Canonical', day: 1, slug: 'canonical',
  chapters: [genesis(1, true), genesis(2), genesis(3, false, true)], complete: false, next_day: 2,
};

async function show(home: HomeReading, busy = false, kept = false) {
  const onSave = jest.fn();
  const onLog = jest.fn();
  const onPlans = jest.fn();
  await render(<HomeReadingCards home={home} busy={busy} kept={kept} onSave={onSave} onLog={onLog} onPlans={onPlans} />);
  return { onSave, onLog, onPlans };
}

describe('Home reading cards', () => {
  it('offers the next unlogged plan chapter and applies same-day matches', async () => {
    const actions = await show({ ...base, plan });
    expect(screen.getByText('Genesis 2')).toBeOnTheScreen();
    expect(screen.getByText('1 of 3 chapters complete')).toBeOnTheScreen();
    expect(screen.getByText('Logged today · Genesis 3')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Mark Genesis 2 as read' }));
    await fireEvent.press(screen.getByRole('button', { name: 'Apply to plan' }));
    await fireEvent.press(screen.getByRole('button', { name: 'View plan' }));
    expect(actions.onSave).toHaveBeenNthCalledWith(1, { action: 'plan', book_id: 1, chapter: 2 });
    expect(actions.onSave).toHaveBeenNthCalledWith(2, { action: 'apply' });
    expect(actions.onPlans).toHaveBeenCalledTimes(1);
  });

  it.each([false, true])('uses singular chapter copy for a one-chapter day (complete=%s)', async (complete) => {
    await show({ ...base, plan: { ...plan, chapters: [genesis(1, complete)], complete } });
    expect(screen.getByText(complete ? 'Genesis 1 · 1 of 1 chapter' : '0 of 1 chapter complete')).toBeOnTheScreen();
    expect(screen.getByRole('progressbar')).toHaveAccessibilityValue({
      min: 0, max: 1, now: complete ? 1 : 0, text: `${complete ? 1 : 0} of 1 chapter complete`,
    });
  });

  it('prioritizes applying all remaining matches and never offers a duplicate checkoff', async () => {
    const actions = await show({ ...base, plan: {
      ...plan, chapters: [genesis(1, true), genesis(2, false, true), genesis(3, false, true)],
    } });
    expect(screen.getByText('Genesis 2, Genesis 3')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: /Mark .* as read/ })).toBeNull();
    const primary = screen.getAllByRole('button')[0];
    expect(primary).toHaveAccessibleName('Apply to plan');
    await fireEvent.press(primary);
    expect(actions.onSave).toHaveBeenCalledWith({ action: 'apply' });
  });

  it('explains a repeated passage and offers the next available chapter', async () => {
    const actions = await show({ ...base, plan: {
      ...plan, chapters: [{ ...genesis(1), credited_elsewhere: true }, genesis(2)],
    } });
    expect(screen.getByText(/Genesis 1 · Already counted/)).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'Mark Genesis 1 as read' })).toBeNull();
    await fireEvent.press(screen.getByRole('button', { name: 'Mark Genesis 2 as read' }));
    expect(actions.onSave).toHaveBeenCalledWith({ action: 'plan', book_id: 1, chapter: 2 });
  });

  it('shows a completed day and continues to the next day', async () => {
    const actions = await show({ ...base, plan: {
      ...plan, chapters: [genesis(1, true), genesis(2, true), genesis(3, true)], complete: true,
    } });
    expect(screen.getByText('Day 1 complete')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: /Mark .* as read/ })).not.toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Continue to Day 2 →' }));
    expect(actions.onPlans).toHaveBeenCalledTimes(1);
  });

  it('offers first-time guidance and independent recording or another passage', async () => {
    const actions = await show({ ...base, first: true, starter: { book_id: 43, book_name: 'John', chapter: 1 } });
    expect(screen.getByText('John 1')).toBeOnTheScreen();
    expect(screen.getByText(/favorite Bible app/)).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Mark John 1 as read' }));
    await fireEvent.press(screen.getByRole('button', { name: 'Log something else' }));
    expect(actions.onSave).toHaveBeenCalledWith({ action: 'independent', book_id: 43, chapter: 1 });
    expect(actions.onLog).toHaveBeenCalledTimes(1);
  });

  it('offers returning readers their suggestions and disables saves while busy', async () => {
    const actions = await show({ ...base, returning: true, suggestions: [
      { book_id: 43, book_name: 'John', chapter: 9 },
      { book_id: 19, book_name: 'Psalms', chapter: 25 },
    ] }, true);
    expect(screen.getByText('Pick up where you left off')).toBeOnTheScreen();
    expect(screen.getByText('Last read · John 8')).toBeOnTheScreen();
    const button = screen.getByRole('button', { name: 'Mark John 9 as read' });
    expect(button).toBeDisabled();
    await fireEvent.press(button);
    expect(actions.onSave).not.toHaveBeenCalled();
    await fireEvent.press(screen.getByRole('button', { name: 'Log something else' }));
    expect(actions.onLog).toHaveBeenCalledTimes(1);
  });

  it('shows a last-reading fallback with log and explore actions', async () => {
    const actions = await show({ ...base, last: 'Proverbs 3' }, false, true);
    expect(screen.getByText('Keep reading?')).toBeOnTheScreen();
    expect(screen.getByText('Last read · Proverbs 3')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Log a reading' }));
    await fireEvent.press(screen.getByRole('button', { name: 'Explore plans' }));
    expect(actions.onLog).toHaveBeenCalledTimes(1);
    expect(actions.onPlans).toHaveBeenCalledTimes(1);
  });
  it('localizes plan guidance and accessible actions in French', async () => {
    const actions = await show({ ...base, locale: 'fr', plan });
    expect(screen.getByText('1 chapitre sur 3 terminé')).toBeOnTheScreen();
    expect(screen.getByText('Lu aujourd’hui · Genesis 3')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Marquer Genesis 2 comme lu' }));
    await fireEvent.press(screen.getByRole('button', { name: 'Appliquer au plan' }));
    expect(actions.onSave).toHaveBeenNthCalledWith(1, { action: 'plan', book_id: 1, chapter: 2 });
    expect(actions.onSave).toHaveBeenNthCalledWith(2, { action: 'apply' });
  });

});
