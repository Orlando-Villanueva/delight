import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { router } from 'expo-router';
import { act, cleanup, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { type PropsWithChildren } from 'react';
import { Alert, AppState, Keyboard, Platform, Text } from 'react-native';

import { ApiError } from '@/api/api-error';
import type { Plan } from '@/api/plans';
import TabsLayout from '@/app/(tabs)/_layout';
import Plans from '@/app/(tabs)/plans';
import PlansLayout from '@/app/(tabs)/plans/_layout';
import Catalog from '@/app/(tabs)/plans/catalog';
import Details from '@/app/(tabs)/plans/details';
import { useAuthenticatedApi } from '@/auth/auth-context';
import { themeTokens } from '@/theme/tokens';
import * as theme from '@/theme/use-theme';

jest.mock('@/auth/auth-context', () => ({
  useAuth: () => ({ status: 'authenticated' }),
  useAuthenticatedApi: jest.fn(),
}));
jest.mock('@/components/account-menu', () => ({ AccountMenu: () => null }));

const plan: Plan = {
  slug: 'genesis',
  name: 'Genesis',
  description: 'Read the beginning.',
  days_count: 2,
  start_days: [{ day: 1, label: 'Genesis 1' }, { day: 4, label: 'Genesis 2' }],
  subscription: null,
};
const active: Plan = {
  ...plan,
  start_days: [],
  subscription: {
    id: 3, active: true, day: 4, complete: false, tracked_days: 1, completed_days: 0, progress: 0,
    reading: { chapters: [{ key: '1-2', book_name: 'Genesis', chapter: 2, completed: false, logged_today: false }] },
  },
};

const request = jest.fn();
const post = jest.fn();
let client: QueryClient;
let plans: Plan[];

function Wrapper({ children }: PropsWithChildren) {
  return <QueryClientProvider client={client}>{children}</QueryClientProvider>;
}

async function openTab() {
  await renderRouter({
    '(tabs)/_layout': TabsLayout,
    '(tabs)/home': () => <Text>Dashboard</Text>,
    '(tabs)/log': () => <Text>Log form</Text>,
    '(tabs)/history': () => <Text>Past readings</Text>,
    '(tabs)/plans/_layout': PlansLayout,
    '(tabs)/plans/index': Plans,
    '(tabs)/plans/catalog': Catalog,
    '(tabs)/plans/details': Details,
  }, { initialUrl: '/home', wrapper: Wrapper });
  await fireEvent.press(await screen.findByLabelText('Plans tab'));
}

beforeEach(() => {
  client = new QueryClient({ defaultOptions: { queries: { retry: false }, mutations: { retry: false } } });
  plans = [plan];
  post.mockReset();
  request.mockReset().mockImplementation(async (path, options) => {
    if (options) return post(path, options);
    return { data: { revision: 'current', date: '2026-06-01', plans } };
  });
  jest.mocked(useAuthenticatedApi).mockReturnValue(request);
});

afterEach(async () => {
  await cleanup();
  client.clear();
  jest.restoreAllMocks();
});

it('keeps progress until leave is confirmed and returns to the catalog after success', async () => {
  plans = [active];
  const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
  await openTab();
  const leave = await screen.findByRole('button', { name: 'Leave plan' });
  await fireEvent.press(leave);
  const [title, message, buttons, options] = alert.mock.calls[0];
  expect(title).toBe('Leave this plan?');
  expect(message).toBe('Your plan progress will be removed. Reading history will remain.');
  expect(options?.cancelable).toBe(true);
  expect(buttons?.[0]).toMatchObject({ text: 'Keep plan', style: 'cancel' });
  await act(async () => { buttons?.[0].onPress?.(); });
  await fireEvent.press(leave);
  await act(async () => { alert.mock.calls[1][3]?.onDismiss?.(); });
  expect(post).not.toHaveBeenCalled();
  expect(screen.getByText('Day 4')).toBeOnTheScreen();

  post.mockImplementation(() => { plans = [plan]; });
  await fireEvent.press(leave);
  expect(alert.mock.calls[2][2]?.[1].text).toBe('Leave plan');
  await act(async () => { alert.mock.calls[2][2]?.[1].onPress?.(); });
  expect(await screen.findByText('Choose a reading plan')).toBeOnTheScreen();
  expect(screen.queryByText('Leave plan')).toBeNull();
  expect(post).toHaveBeenCalledTimes(1);
  expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'leave', revision: 'current' },
  });
});

it('keeps the plan available for a manual retry when leaving fails in French', async () => {
  jest.spyOn(Intl.DateTimeFormat.prototype, 'resolvedOptions').mockReturnValue({
    ...Intl.DateTimeFormat().resolvedOptions(), locale: 'fr-CA',
  });
  plans = [active];
  post.mockRejectedValueOnce(new Error('offline'));
  const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
  await openTab();
  await fireEvent.press(await screen.findByText('Quitter le plan'));
  expect(alert.mock.calls[0][0]).toBe('Quitter ce plan ?');
  expect(alert.mock.calls[0][2]?.[0].text).toBe('Garder le plan');
  await act(async () => { alert.mock.calls[0][2]?.[1].onPress?.(); });
  expect(await screen.findByRole('alert')).toHaveTextContent(/Impossible de confirmer/);
  expect(screen.getByText('Day 4')).toBeOnTheScreen();
  expect(post).toHaveBeenCalledTimes(1);
  await fireEvent.press(screen.getByText('Quitter le plan'));
  post.mockImplementationOnce(() => { plans = [plan]; });
  await act(async () => { alert.mock.calls[1][2]?.[1].onPress?.(); });
  expect(await screen.findByText('Vous avez quitté le plan.')).toBeOnTheScreen();
  expect(screen.queryByText(/Impossible de confirmer/)).toBeNull();
});

it('opens the catalog, supports Back, and starts at a selected day in Today', async () => {
  await openTab();
  await fireEvent.press(await screen.findByText('Genesis'));
  expect(await screen.findByLabelText('Choose starting day, Day 1, Genesis 1')).toBeOnTheScreen();
  await act(async () => router.back());
  await fireEvent.press(await screen.findByText('Genesis'));
  await waitFor(() => expect(screen.getByText('Start plan')).toBeEnabled());
  await openChooser();
  await fireEvent.press(await screen.findByRole('radio', { name: 'Day 4, Genesis 2' }));
  await fireEvent.press(screen.getByText('Use day 4'));
  expect(screen.getByLabelText('Choose starting day, Day 4, Genesis 2')).toBeOnTheScreen();
  expect(post).not.toHaveBeenCalled();
  post.mockImplementation(() => { plans = [active]; });
  await fireEvent.press(screen.getByText('Start plan'));
  expect(await screen.findByRole('checkbox', { name: 'Genesis 2', checked: false })).toBeOnTheScreen();
  expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'start', start_day: 4, revision: 'current' },
  });
});

it('opens Today, prevents duplicate taps and reconciles a stale completion without replaying', async () => {
  plans = [active];
  await openTab();
  let rejectSave!: (error: Error) => void;
  post.mockImplementation(() => new Promise((_, reject) => { rejectSave = reject; }));
  const mark = await screen.findByRole('checkbox', { name: 'Genesis 2', checked: false });
  await fireEvent.press(mark);
  await fireEvent.press(mark);
  await waitFor(() => expect(post).toHaveBeenCalledTimes(1));
  expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { revision: 'current', action: 'log', day: 4, chapter_key: '1-2' },
  });
  plans = [{ ...active, subscription: { ...active.subscription!, complete: true, completed_days: 1, progress: 100 } }];
  rejectSave(new ApiError('Conflict', 'http', 409));
  expect(await screen.findByText('Plan complete')).toBeOnTheScreen();
  expect(screen.getByText(/Your plan changed/)).toBeOnTheScreen();
  expect(screen.queryByTestId('transient-notice')).toBeNull();
  expect(post).toHaveBeenCalledTimes(1);
});

it('returns directly from the active catalog row to Today without writing or stacking screens', async () => {
  plans = [active];
  await openTab();
  await fireEvent.press(await screen.findByText('Browse plans'));
  expect(await screen.findByText(/· Active/)).toBeOnTheScreen();
  const row = screen.getByRole('button', { name: /Genesis/ });
  expect(row).toHaveProp('accessibilityHint', 'Return to Today');
  await fireEvent.press(row);
  expect(await screen.findByRole('checkbox', { name: 'Genesis 2' })).toBeOnTheScreen();
  expect(screen.getByText('Day 4')).toBeOnTheScreen();
  await act(async () => router.back());
  expect(await screen.findByText('Dashboard')).toBeOnTheScreen();
  expect(post).not.toHaveBeenCalled();
});

it('asks before switching and resumes the paused subscription', async () => {
  plans = [active, { ...active, slug: 'other', name: 'Other', subscription: { ...active.subscription!, active: false } }];
  const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
  await openTab();
  await fireEvent.press(await screen.findByText('Browse plans'));
  await fireEvent.press(await screen.findByText('Other'));
  await waitFor(() => expect(screen.getByText('Resume plan')).toBeEnabled());
  await fireEvent.press(screen.getByText('Resume plan'));
  expect(post).not.toHaveBeenCalled();
  expect(alert.mock.calls[0][1]).toContain('pauses Genesis');
  await act(async () => { alert.mock.calls[0][2]?.[1].onPress?.(); });
  await waitFor(() => expect(post).toHaveBeenCalledWith('/api/v1/plans/other', {
    method: 'POST', body: { revision: 'current', action: 'resume' },
  }));
});

it('retries a failed catalog fetch and shows the empty state', async () => {
  plans = [];
  request.mockRejectedValueOnce(new Error('Offline'));
  await openTab();
  await fireEvent.press(await screen.findByText('Could not load plans. Retry'));
  expect(await screen.findByText(/No plans available/)).toBeOnTheScreen();
});

it('uses the refreshed progress after logging and leaves Home, Log and History reachable', async () => {
  plans = [active];
  await openTab();
  post.mockImplementation(() => {
    plans = [{ ...active, subscription: { ...active.subscription!, complete: true, progress: 100, completed_days: 1 } }];
  });
  await waitFor(() => expect(screen.getByRole('checkbox', { name: 'Genesis 2', checked: false })).toBeEnabled());
  await fireEvent.press(screen.getByRole('checkbox', { name: 'Genesis 2', checked: false }));
  expect(await screen.findByText('1 of 1 tracked days complete · 100%')).toBeOnTheScreen();
  expect(screen.queryByRole('checkbox', { name: 'Genesis 2', checked: false })).toBeNull();
  await fireEvent.press(screen.getByLabelText('Log a reading'));
  expect(await screen.findByText('Log form')).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Reading history tab'));
  expect(await screen.findByText('Past readings')).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Home tab'));
  expect(await screen.findByText('Dashboard')).toBeOnTheScreen();
});

async function openGenesisDetails() {
  await openTab();
  await fireEvent.press(await screen.findByText('Genesis'));
  await waitFor(() => expect(screen.getByText('Start plan')).toBeEnabled());
}

it.each(['success', 'failure'])('keeps pending start feedback through pull-to-refresh on %s', async (outcome) => {
  await openGenesisDetails();
  let finish!: () => void;
  post.mockImplementation(() => new Promise<void>((resolve, reject) => {
    finish = () => {
      if (outcome === 'failure') return reject(new Error('Offline'));
      plans = [active];
      resolve();
    };
  }));
  await fireEvent.press(screen.getByText('Start plan'));
  expect(await screen.findByText('Saving…')).toBeOnTheScreen();
  await act(async () => { screen.getByTestId('plans-scroll').props.refreshControl.props.onRefresh(); });
  await act(async () => finish());
  if (outcome === 'success') {
    expect(await screen.findByRole('checkbox', { name: 'Genesis 2', checked: false })).toBeOnTheScreen();
  } else {
    expect(await screen.findByText(/Could not confirm the change/)).toBeOnTheScreen();
    expect(screen.getByText('Start plan')).toBeEnabled();
  }
  expect(post).toHaveBeenCalledTimes(1);
});

it.each(['valid', 'removed', 'subscribed'])('reconciles a %s starting day on foreground refetch', async (scenario) => {
  const listeners = new Set<(state: 'background' | 'active') => void>();
  jest.spyOn(AppState, 'addEventListener').mockImplementation((event, listener) => {
    if (event === 'change') listeners.add(listener);
    return { remove: () => { listeners.delete(listener); } };
  });
  await openGenesisDetails();
  await openChooser();
  await fireEvent.press(await screen.findByRole('radio', { name: 'Day 4, Genesis 2' }));
  await fireEvent.press(screen.getByText('Use day 4'));
  expect(screen.getByLabelText('Choose starting day, Day 4, Genesis 2')).toBeOnTheScreen();
  expect(post).not.toHaveBeenCalled();

  await act(async () => { listeners.forEach((listener) => listener('background')); });
  const updated = scenario === 'subscribed' ? active : {
    ...plan, start_days: scenario === 'removed' ? [plan.start_days[0]] : plan.start_days,
  };
  request.mockResolvedValueOnce({ data: {
    date: '2026-06-02', revision: 'fresh', plans: [{ ...updated, description: 'Refreshed catalog' }],
  } });
  await act(async () => { listeners.forEach((listener) => listener('active')); });
  expect(await screen.findByText(/Refreshed catalog/)).toBeOnTheScreen();
  if (scenario === 'subscribed') {
    expect(screen.queryByLabelText('Search by day or passage')).toBeNull();
    expect(screen.getByText('Return to Today')).toBeOnTheScreen();
    return;
  }
  const expected = scenario === 'valid' ? 4 : 1;
  expect(screen.getByLabelText(new RegExp(`^Choose starting day, Day ${expected},`))).toBeOnTheScreen();
  await fireEvent.press(screen.getByText('Start plan'));
  await waitFor(() => expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'start', start_day: expected, revision: 'fresh' },
  }));
});

it.each(['light', 'dark'] as const)('shows the selected day and full passage in %s mode', async (mode) => {
  const colors = themeTokens[mode];
  jest.spyOn(theme, 'useTheme').mockReturnValue({ colors, mode });
  const passage = 'Psalms 50, 53, 60, 75; 2 Samuel 10; 1 Chronicles 19';
  plans = [{ ...plan, start_days: [plan.start_days[0], { day: 130, label: passage }] }];
  await openGenesisDetails();
  await openChooser();
  const first = await screen.findByRole('radio', { name: 'Day 1, Genesis 1', checked: true });
  const other = screen.getByRole('radio', { name: `Day 130, ${passage}`, checked: false });
  expect(first).toHaveStyle({ backgroundColor: colors.primarySubtle });
  expect(other).toHaveStyle({ backgroundColor: colors.surface });
  expect(screen.getByText(passage)).toHaveStyle({ color: colors.text });
  const dismiss = jest.spyOn(Keyboard, 'dismiss');
  await fireEvent.press(other);
  expect(dismiss).toHaveBeenCalled();
  expect(screen.getByRole('radio', { name: `Day 130, ${passage}`, checked: true })).toBeOnTheScreen();
  expect(screen.getByRole('radio', { name: 'Day 1, Genesis 1', checked: false })).toBeOnTheScreen();
  await fireEvent.press(screen.getByText('Use day 130'));
  expect(screen.getByLabelText(`Choose starting day, Day 130, ${passage}`)).toBeOnTheScreen();
  expect(screen.getByText('Start plan')).toBeEnabled();
  expect(post).not.toHaveBeenCalled();
});

it('filters starting days locally, clears without losing selection and picks a chapter inside a range', async () => {
  const passage = 'Isaiah 62–65; Psalms 5, 20–23; 1 Chronicles 19';
  plans = [{ ...plan, start_days: [
    plan.start_days[0],
    { day: 128, label: passage },
    { day: 129, label: 'Isaiah 66; Psalms 63' },
  ] }];
  await openGenesisDetails();
  const input = await openChooser();
  expect(input.props.autoFocus).toBeFalsy();
  request.mockClear();
  for (const query of ['128', 'Day 128', ' isaIAh   63 ', 'Psalms 22', '1 Chronicles 19']) {
    await fireEvent.changeText(input, query);
    expect(screen.getByLabelText(`Day 128, ${passage}`)).toBeOnTheScreen();
    expect(screen.queryByLabelText(/^Day 129,/)).toBeNull();
  }
  await fireEvent.changeText(input, 'ISAIAH');
  expect(screen.getAllByLabelText(/^Day 12/)).toHaveLength(2);
  await fireEvent.changeText(input, 'Isaiah 6');
  expect(screen.getByText(/No matching days/)).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Clear search'));
  expect(screen.getAllByLabelText(/^Day \d+,/)).toHaveLength(3);
  expect(screen.getByRole('radio', { name: 'Day 1, Genesis 1', checked: true })).toBeOnTheScreen();
  await fireEvent.changeText(input, 'Isaiah 63');
  await fireEvent.press(screen.getByLabelText(`Day 128, ${passage}`));
  expect(input.props.value).toBe('Isaiah 63');
  expect(screen.getByRole('radio', { checked: true })).toBeOnTheScreen();
  await fireEvent.changeText(input, 'Genesis');
  expect(screen.queryByRole('radio', { checked: true })).toBeNull();
  expect(screen.getByText('Use day 128')).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Clear search'));
  expect(screen.getByRole('radio', { name: `Day 128, ${passage}`, checked: true })).toBeOnTheScreen();
  await fireEvent.press(screen.getByText('Use day 128'));
  expect(request).not.toHaveBeenCalled();
  await act(async () => router.back());
  expect(await screen.findByText('Choose a reading plan')).toBeOnTheScreen();
});

it('confirms a filtered late day and only switches after explicit confirmation', async () => {
  const start_days = Array.from({ length: 365 }, (_, i) => ({
    day: i + 1, label: i === 211 ? 'Isaiah 62–65' : 'Other passage',
  }));
  plans = [active, { ...plan, slug: 'other', name: 'Other', days_count: 365, start_days }];
  const alert = jest.spyOn(Alert, 'alert').mockImplementation(() => {});
  await openTab();
  await fireEvent.press(await screen.findByText('Browse plans'));
  await fireEvent.press(await screen.findByText('Other'));
  await waitFor(() => expect(screen.getByText('Start plan')).toBeEnabled());
  const input = await openChooser();
  await fireEvent.changeText(input, 'Isaiah 63');
  await fireEvent.press(screen.getByRole('radio', { name: 'Day 212, Isaiah 62–65' }));
  await fireEvent.changeText(input, 'Day 217');
  expect(screen.getByRole('radio', { checked: false })).toHaveAccessibleName('Day 217, Other passage');
  await fireEvent.press(screen.getByText('Use day 212'));
  expect(screen.getByLabelText('Choose starting day, Day 212, Isaiah 62–65')).toBeOnTheScreen();
  expect(alert).not.toHaveBeenCalled();
  await fireEvent.press(screen.getByText('Start plan'));
  expect(post).not.toHaveBeenCalled();
  expect(alert.mock.calls[0][1]).toContain('pauses Genesis');
  await act(async () => { alert.mock.calls[0][2]?.[1].onPress?.(); });
  await waitFor(() => expect(post).toHaveBeenCalledWith('/api/v1/plans/other', {
    method: 'POST', body: { revision: 'current', action: 'start', start_day: 212 },
  }));
});

async function openChooser() {
  await fireEvent.press(screen.getByLabelText(/^Choose starting day,/));
  return screen.findByLabelText('Search by day or passage');
}

it('keeps the picker header and confirmation clear when Android dialog insets change', async () => {
  jest.replaceProperty(Platform, 'OS', 'android');
  await openGenesisDetails();
  await openChooser();

  const modal = screen.getByTestId('starting-day-modal');
  expect(modal).toHaveProp('statusBarTranslucent', true);
  expect(modal).toHaveProp('navigationBarTranslucent', true);

  // Simulate three-button navigation, then gesture navigation with a different status bar.
  for (const [top, bottom] of [[32, 48], [24, 16]]) {
    await fireEvent(screen.getByTestId('starting-day-safe-area'), 'insetsChange', {
      nativeEvent: { insets: { top, bottom, left: 0, right: 0 } },
    });
    const content = screen.getByTestId('starting-day-content');
    expect(content).toHaveStyle({ paddingTop: top + 8, paddingBottom: bottom + 12 });
    expect(content).toContainElement(screen.getByText('Starting day'));
    expect(content).toContainElement(screen.getByText('Cancel'));
    expect(content).toContainElement(screen.getByText('Use day 1'));
  }
});

it.each(['Cancel', 'Back'])('discards the draft and query on %s and reopens on the confirmed day', async (exit) => {
  await openGenesisDetails();
  await openChooser();
  await fireEvent.press(screen.getByRole('radio', { name: 'Day 4, Genesis 2' }));
  await fireEvent.press(screen.getByText('Use day 4'));
  const input = await openChooser();
  await fireEvent.changeText(input, 'Day 1');
  await fireEvent.press(screen.getByRole('radio', { name: 'Day 1, Genesis 1' }));
  expect(screen.getByText('Use day 1')).toBeOnTheScreen();
  if (exit === 'Back') await fireEvent(screen.getByTestId('starting-day-modal'), 'requestClose');
  else await fireEvent.press(screen.getByText('Cancel'));
  expect(screen.getByLabelText('Choose starting day, Day 4, Genesis 2')).toBeOnTheScreen();
  expect((await openChooser()).props.value).toBe('');
  expect(screen.getByRole('radio', { checked: true, name: 'Day 4, Genesis 2' })).toBeOnTheScreen();
  expect(post).not.toHaveBeenCalled();
});

it('keeps an available draft through refresh and discards it if the day disappears', async () => {
  await openGenesisDetails();
  const input = await openChooser();
  await fireEvent.changeText(input, 'Day 4');
  await fireEvent.press(screen.getByRole('radio', { name: 'Day 4, Genesis 2' }));

  async function refresh(startDays: Plan['start_days']) {
    await act(async () => {
      client.setQueryData(['plans'], {
        date: '2026-06-02', revision: 'fresh', plans: [{ ...plan, start_days: startDays }],
      });
    });
  }

  await refresh([plan.start_days[0], { day: 4, label: 'Genesis 2–3' }]);
  expect(await screen.findByRole('radio', { name: 'Day 4, Genesis 2–3', checked: true })).toBeOnTheScreen();
  await refresh([plan.start_days[0]]);
  expect(await screen.findByText(/No matching days/)).toBeOnTheScreen();
  await fireEvent.press(screen.getByText('Use day 1'));
  expect(screen.getByLabelText('Choose starting day, Day 1, Genesis 1')).toBeOnTheScreen();
  expect(post).not.toHaveBeenCalled();
});

it.each(['light', 'dark'] as const)('logs one passage then completes the remaining day once in %s mode', async (mode) => {
  jest.spyOn(theme, 'useTheme').mockReturnValue({ colors: themeTokens[mode], mode });
  const chapters = [4, 5, 6, 7].map((chapter) => ({
    key: `1-${chapter}`, book_name: 'Genesis', chapter, completed: false, logged_today: false,
  }));
  const sub = { ...active.subscription!, day: 2, tracked_days: 365, completed_days: 1, reading: { chapters } };
  plans = [{ ...active, subscription: sub }];
  await openTab();
  await waitFor(() => expect(screen.getByText('Complete day')).toBeEnabled());
  expect(screen.getByText('0 of 4 chapters complete')).toBeOnTheScreen();
  post.mockImplementationOnce(() => {
    plans = [{ ...active, subscription: {
      ...sub, reading: { chapters: [{ ...chapters[0], completed: true }, ...chapters.slice(1)] },
    } }];
  });
  await fireEvent.press(screen.getByRole('checkbox', { name: 'Genesis 4', checked: false }));
  const read = await screen.findByRole('checkbox', { name: 'Genesis 4', checked: true });
  expect(read).toBeDisabled();
  expect(screen.getByText('1 of 4 chapters complete')).toBeOnTheScreen();
  await fireEvent.press(read);
  expect(post).toHaveBeenCalledTimes(1);
  expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'log', day: 2, chapter_key: '1-4', revision: 'current' },
  });

  let finish!: () => void;
  post.mockImplementationOnce(() => new Promise<void>((resolve) => { finish = resolve; }));
  const complete = screen.getByRole('button', { name: 'Complete day' });
  await fireEvent.press(complete);
  await fireEvent.press(complete);
  expect(await screen.findByText('Saving…')).toBeOnTheScreen();
  expect(complete).toBeDisabled();
  const pending = screen.getByRole('checkbox', { name: 'Genesis 5' });
  expect(pending).toBeDisabled();
  await fireEvent.press(pending);
  await waitFor(() => expect(post).toHaveBeenCalledTimes(2));
  expect(post).toHaveBeenLastCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'log', day: 2, revision: 'current' },
  });
  plans = [{ ...active, subscription: { ...sub, day: 3, completed_days: 2, reading: {
    chapters: [{ ...chapters[0], key: '1-8', chapter: 8 }],
  } } }];
  await act(async () => finish());
  expect(await screen.findByText('Day 3')).toBeOnTheScreen();
  expect(screen.getByText(/2 of 365 tracked days complete/)).toBeOnTheScreen();
  expect(screen.getByText('0 of 1 chapter complete')).toBeOnTheScreen();
  expect(post).toHaveBeenCalledTimes(2);
});

it('keeps a matched reading available after a failed save and links it without a new log', async () => {
  const sub = active.subscription!;
  const chapter = { ...sub.reading!.chapters[0], logged_today: true };
  plans = [{ ...active, subscription: { ...sub, reading: { chapters: [chapter] } } }];
  await openTab();
  await waitFor(() => expect(screen.getByText('Complete day')).toBeEnabled());
  post.mockRejectedValueOnce(new Error('Offline'));
  await fireEvent.press(screen.getByText('Complete day'));
  expect(await screen.findByText(/Could not confirm/)).toBeOnTheScreen();
  expect(screen.getByRole('checkbox', { name: 'Genesis 2', checked: false })).toBeEnabled();
  expect(screen.getByText('Link today’s reading')).toBeOnTheScreen();
  expect(post).toHaveBeenCalledTimes(1);
  post.mockImplementationOnce(() => {
    plans = [{ ...active, subscription: { ...sub, complete: true, completed_days: 1 } }];
  });
  await fireEvent.press(screen.getByText('Apply matching readings from today'));
  expect(await screen.findByText('Plan complete')).toBeOnTheScreen();
  expect(post).toHaveBeenLastCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'apply', day: 4, revision: 'current' },
  });
  expect(screen.getByRole('checkbox', { name: 'Genesis 2', checked: true })).toBeDisabled();
  expect(screen.queryByText('Complete day')).toBeNull();
  expect(screen.queryByText('Apply matching readings from today')).toBeNull();
});

it('lets readers choose locally during a refresh but waits for the new revision to start', async () => {
  await openGenesisDetails();
  let release!: () => void;
  request.mockImplementationOnce(() => new Promise((resolve) => {
    release = () => resolve({ data: { date: '2026-06-02', revision: 'fresh', plans } });
  }));
  await act(async () => { screen.getByTestId('plans-scroll').props.refreshControl.props.onRefresh(); });
  await waitFor(() => expect(screen.getByText('Start plan')).toBeDisabled());
  await openChooser();
  await fireEvent.press(screen.getByRole('radio', { name: 'Day 4, Genesis 2' }));
  expect(screen.getByRole('radio', { checked: true })).toHaveAccessibleName('Day 4, Genesis 2');
  await fireEvent.press(screen.getByText('Use day 4'));
  await fireEvent.press(screen.getByText('Start plan'));
  expect(post).not.toHaveBeenCalled();
  await act(async () => release());
  await waitFor(() => expect(screen.getByText('Start plan')).toBeEnabled());
  await fireEvent.press(screen.getByText('Start plan'));
  await waitFor(() => expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'start', start_day: 4, revision: 'fresh' },
  }));
});

it('shows the pending chapter until reconciled, allows retry and replaces success notices', async () => {
  const sub = active.subscription!;
  const chapters = [2, 3, 4].map((chapter) => ({ ...sub.reading!.chapters[0], chapter, key: `1-${chapter}` }));
  plans = [{ ...active, subscription: { ...sub, reading: { chapters } } }];
  await openTab();
  await waitFor(() => expect(screen.getByText('Complete day')).toBeEnabled());

  for (const [attempt, chapter] of [2, 2, 3].entries()) {
    let finish!: () => void;
    post.mockImplementationOnce(() => new Promise<void>((resolve, reject) => {
      finish = () => {
        if (!attempt) return reject(new Error('Offline'));
        plans = [{ ...active, subscription: { ...sub, reading: {
          chapters: chapters.map((item) => ({ ...item, completed: item.chapter <= chapter })),
        } } }];
        resolve();
      };
    }));
    const row = screen.getByRole('checkbox', { name: `Genesis ${chapter}`, checked: false });
    await fireEvent.press(row);
    await fireEvent.press(row);
    const saving = await screen.findByRole('checkbox', {
      name: `Saving Genesis ${chapter}`, checked: false, busy: true,
    });
    expect(saving).toBeDisabled();
    expect(screen.getByText('Complete day')).toBeDisabled();
    expect(screen.queryByText('Progress saved')).toBeNull();
    expect(post).toHaveBeenCalledTimes(attempt + 1);
    await act(async () => finish());
    if (!attempt) {
      expect(await screen.findByText(/Could not confirm/)).toBeOnTheScreen();
      expect(screen.queryByTestId('transient-notice')).toBeNull();
      continue;
    }
    expect(await screen.findByTestId('transient-notice')).toHaveTextContent(/Progress saved/);
    expect(screen.getByRole('checkbox', { name: `Genesis ${chapter}`, checked: true })).toBeDisabled();
    expect(screen.queryByText(/Could not confirm/)).toBeNull();
  }

  await fireEvent.press(screen.getByLabelText('Dismiss notification'));
  await waitFor(() => expect(screen.queryByText('Progress saved')).toBeNull());
  await fireEvent.press(screen.getByText('Browse plans'));
  await act(async () => router.back());
  expect(await screen.findByText('2 of 3 chapters complete')).toBeOnTheScreen();
  expect(screen.queryByTestId('transient-notice')).toBeNull();
  expect(post).toHaveBeenCalledTimes(3);
});

it('waits for Plans reconciliation without blocking the next chapter on History', async () => {
  plans = [active];
  await openTab();
  await waitFor(() => expect(screen.getByText('Complete day')).toBeEnabled());
  let finishHistory!: () => void;
  const history = new Promise<void>((resolve) => { finishHistory = resolve; });
  const invalidate = client.invalidateQueries.bind(client);
  const invalidations = jest.spyOn(client, 'invalidateQueries').mockImplementation((filters) =>
    filters?.queryKey?.[0] === 'reading-history' ? history : invalidate(filters),
  );
  let finishRefresh!: () => void;
  post.mockImplementationOnce(() => {
    request.mockImplementationOnce(() => new Promise((resolve) => {
      finishRefresh = () => resolve({ data: { date: '2026-06-01', revision: 'new', plans: [{
        ...active, subscription: {
          ...active.subscription!, day: 5, reading: {
            chapters: [{ ...active.subscription!.reading!.chapters[0], key: '1-3', chapter: 3 }],
          },
        },
      }] } });
    }));
  });
  await fireEvent.press(screen.getByRole('checkbox', { name: 'Genesis 2' }));
  await waitFor(() => expect(finishRefresh).toBeDefined());
  expect(screen.getByRole('checkbox', { busy: true, checked: false })).toBeDisabled();
  expect(screen.queryByText('Progress saved')).toBeNull();
  await act(async () => finishRefresh());
  expect(await screen.findByText('Day 5')).toBeOnTheScreen();
  expect(invalidations).toHaveBeenCalledWith({ queryKey: ['reading-history'] });
  expect(screen.getByText('Complete day')).toBeEnabled();
  expect(screen.getByText('Progress saved')).toBeOnTheScreen();
  await act(async () => finishHistory());
  await fireEvent.press(screen.getByText('Browse plans'));
  await act(async () => router.back());
  expect(await screen.findByText('Browse plans')).toBeOnTheScreen();
  expect(screen.queryByText('Progress saved')).toBeNull();
});

it.each(['same', 'changed', 'failed', 'left', 'account', 'after'])(
  'handles a first tap around a warm Today refresh (%s)',
  async (scenario) => {
    plans = [active];
    const cached = { revision: 'current', date: '2026-06-01', plans };
    client.setQueryData(['plans'], cached);
    let release!: () => void;
    const entry = new Promise((resolve, reject) => {
      release = () => {
        if (scenario === 'failed') return reject(new Error('Offline'));
        resolve({ data: { ...cached, revision: scenario === 'changed' ? 'different' : 'current' } });
      };
    });
    request.mockImplementation((path, options) => options ? post(path, options) : entry);
    let finish!: () => void;
    post.mockImplementationOnce(() => new Promise<void>((resolve) => { finish = resolve; }));
    await openTab();
    const row = await screen.findByRole('checkbox', { name: 'Genesis 2', checked: false });
    if (scenario === 'after') {
      await act(async () => release());
      await waitFor(() => expect(client.isFetching()).toBe(0));
    }
    await fireEvent.press(row);
    if (scenario !== 'after') {
      expect(screen.getByText('Checking progress…')).toBeOnTheScreen();
      expect(row).toBeDisabled();
      expect(row).toHaveAccessibleName('Checking progress Genesis 2');
      await fireEvent.press(row);
      expect(post).not.toHaveBeenCalled();
      if (scenario === 'left') await fireEvent.press(screen.getByLabelText('Home tab'));
      if (scenario === 'account') {
        const replacement = { ...cached, revision: 'another-reader', plans: [{ ...active, name: 'New reader' }] };
        request.mockImplementation((path, options) => options ? post(path, options) : { data: replacement });
        await act(async () => {
          client.clear();
          client.setQueryData(['plans'], replacement);
        });
      }
      await act(async () => release());
    }
    if (scenario === 'left') {
      await fireEvent.press(await screen.findByLabelText('Plans tab'));
      expect(await screen.findByRole('checkbox', { checked: false })).toBeOnTheScreen();
    } else if (scenario === 'account') {
      expect(await screen.findByText('New reader')).toBeOnTheScreen();
    } else if (scenario === 'failed') {
      request.mockResolvedValue({ data: cached });
      await fireEvent.press(await screen.findByText('Could not load plans. Retry'));
      expect(await screen.findByRole('checkbox', { checked: false })).toBeEnabled();
    } else if (scenario === 'changed') {
      expect(await screen.findByText(/Your plan changed/)).toBeOnTheScreen();
    } else {
      expect(await screen.findByRole('checkbox', { name: 'Saving Genesis 2', busy: true })).toBeDisabled();
      expect(post).toHaveBeenCalledTimes(1);
      expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
        method: 'POST', body: { revision: 'current', action: 'log', day: 4, chapter_key: '1-2' },
      });
      expect(screen.queryByText('Progress saved')).toBeNull();
      request.mockResolvedValue({ data: { ...cached, revision: 'saved', plans: [{
        ...active, subscription: { ...active.subscription!, complete: true, completed_days: 1, progress: 100 },
      }] } });
      await act(async () => finish());
      expect(await screen.findByText('Progress saved')).toBeOnTheScreen();
      expect(screen.getByText('Plan complete')).toBeOnTheScreen();
      return;
    }
    expect(post).not.toHaveBeenCalled();
    expect(screen.queryByText('Progress saved')).toBeNull();
  },
);
