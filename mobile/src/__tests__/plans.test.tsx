import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { router } from 'expo-router';
import { act, cleanup, fireEvent, renderRouter, screen, waitFor } from 'expo-router/testing-library';
import { type PropsWithChildren } from 'react';
import { Alert, AppState, Text } from 'react-native';

import { ApiError } from '@/api/api-error';
import type { Plan } from '@/api/plans';
import TabsLayout from '@/app/(tabs)/_layout';
import Plans from '@/app/(tabs)/plans';
import PlansLayout from '@/app/(tabs)/plans/_layout';
import Catalog from '@/app/(tabs)/plans/catalog';
import Details from '@/app/(tabs)/plans/details';
import { useAuthenticatedApi } from '@/auth/auth-context';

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

it('opens the catalog, supports Back, and starts at a selected day in Today', async () => {
  await openTab();
  await fireEvent.press(await screen.findByText('Genesis'));
  expect(await screen.findByText('Choose starting day')).toBeOnTheScreen();
  await act(async () => router.back());
  await fireEvent.press(await screen.findByText('Genesis'));
  await waitFor(() => expect(screen.getByText('Choose starting day')).toBeEnabled());
  await fireEvent.press(screen.getByText('Choose starting day'));
  await fireEvent.press(await screen.findByText('Day 4 · Genesis 2'));
  post.mockImplementation(() => { plans = [active]; });
  await fireEvent.press(screen.getByText('Start plan'));
  expect(await screen.findByText('Mark Genesis 2 read')).toBeOnTheScreen();
  expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'start', start_day: 4, revision: 'current' },
  });
});

it('opens Today, prevents duplicate taps and reconciles a stale completion without replaying', async () => {
  plans = [active];
  await openTab();
  let rejectSave!: (error: Error) => void;
  post.mockImplementation(() => new Promise((_, reject) => { rejectSave = reject; }));
  const mark = await screen.findByText('Mark Genesis 2 read');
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
  expect(post).toHaveBeenCalledTimes(1);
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
  await waitFor(() => expect(screen.getByText('Mark Genesis 2 read')).toBeEnabled());
  await fireEvent.press(screen.getByText('Mark Genesis 2 read'));
  expect(await screen.findByText('1 of 1 tracked days complete · 100%')).toBeOnTheScreen();
  expect(screen.queryByText('Mark Genesis 2 read')).toBeNull();
  await fireEvent.press(screen.getByLabelText('Log a reading'));
  expect(await screen.findByText('Log form')).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Reading history tab'));
  expect(await screen.findByText('Past readings')).toBeOnTheScreen();
  await fireEvent.press(screen.getByLabelText('Home tab'));
  expect(await screen.findByText('Dashboard')).toBeOnTheScreen();
});

it.each(['valid', 'removed', 'subscribed'])('reconciles a %s starting day on foreground refetch', async (scenario) => {
  const listeners = new Set<(state: 'background' | 'active') => void>();
  jest.spyOn(AppState, 'addEventListener').mockImplementation((event, listener) => {
    if (event === 'change') listeners.add(listener);
    return { remove: () => { listeners.delete(listener); } };
  });
  await openTab();
  await fireEvent.press(await screen.findByText('Genesis'));
  await waitFor(() => expect(screen.getByText('Start plan')).toBeEnabled());
  await fireEvent.press(screen.getByText('Choose starting day'));
  await fireEvent.press(await screen.findByText('Day 4 · Genesis 2'));
  expect(await screen.findByText('Start on day 4 · Genesis 2')).toBeOnTheScreen();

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
    expect(screen.queryByText('Choose starting day')).toBeNull();
    expect(screen.getByText('Return to Today')).toBeOnTheScreen();
    return;
  }
  const expected = scenario === 'valid' ? 4 : 1;
  expect(screen.getByText(new RegExp(`Start on day ${expected} ·`))).toBeOnTheScreen();
  await fireEvent.press(screen.getByText('Start plan'));
  await waitFor(() => expect(post).toHaveBeenCalledWith('/api/v1/plans/genesis', {
    method: 'POST', body: { action: 'start', start_day: expected, revision: 'fresh' },
  }));
});
