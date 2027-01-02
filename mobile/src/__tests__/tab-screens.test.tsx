import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { router } from 'expo-router';
import { act, cleanup, fireEvent, renderRouter, screen, within } from 'expo-router/testing-library';
import type { PropsWithChildren } from 'react';
import { SafeAreaProvider } from 'react-native-safe-area-context';

import TabsLayout from '@/app/(tabs)/_layout';
import HistoryScreen from '@/app/(tabs)/history';
import HistoryLayout from '@/app/(tabs)/history/_layout';
import HomeScreen from '@/app/(tabs)/home';
import HomeLayout from '@/app/(tabs)/home/_layout';
import LogScreen from '@/app/(tabs)/log';
import LogLayout from '@/app/(tabs)/log/_layout';
import PlansScreen from '@/app/(tabs)/plans';
import PlansLayout from '@/app/(tabs)/plans/_layout';
import { useAuthenticatedApi } from '@/auth/auth-context';

jest.mock('@/auth/auth-context', () => ({
  useAuth: () => ({ status: 'authenticated' }),
  useAuthenticatedApi: jest.fn(),
}));
jest.mock('@/components/account-menu', () => ({ AccountMenu: () => null }));

const request = jest.fn();
let queryClient: QueryClient;

function bootstrap() {
  return {
    data: {
      user: { id: 1, name: 'Reader', email: 'reader@example.com' },
      today: '2026-08-10',
      yesterday: '2026-08-09',
      home: {
        date: '2026-08-10', timezone: 'America/Toronto', revision: 'current', first: true,
        starter: { book_id: 43, book_name: 'John', chapter: 1 }, suggestions: [], plan: null,
      },
      books: [{ id: 43, name: 'John', chapters: 21, testament: 'new' }],
      recent_book_ids: [43],
      has_read_today: false,
      current_streak: 0,
      longest_streak: 0,
      this_week_days: 0,
      this_month_days: 0,
      activity: [],
    },
  };
}

describe('mobile tab screens', () => {
  beforeEach(() => {
    request.mockReset();
    request.mockImplementation(async (path: string) => {
      if (path === '/api/v1/plans') return { data: { plans: [], revision: 'current', date: '2026-08-10' } };
      if (path.startsWith('/api/v1/reading-logs')) return { data: [], meta: { current_page: 1, last_page: 1 } };
      return bootstrap();
    });
    jest.mocked(useAuthenticatedApi).mockReturnValue(request);
  });

  afterEach(async () => {
    await queryClient?.cancelQueries();
    queryClient?.clear();
    await cleanup();
  });

  it('orders the destinations before the one-tap Log action and returns Home on Back', async () => {
    queryClient = new QueryClient({
      defaultOptions: {
        queries: { gcTime: 0, retry: false },
        mutations: { gcTime: 0, retry: false },
      },
    });

    function Wrapper({ children }: PropsWithChildren) {
      return (
        <SafeAreaProvider
          initialMetrics={{
            frame: { x: 0, y: 0, width: 320, height: 640 },
            insets: { top: 47, left: 0, right: 0, bottom: 34 },
          }}
        >
          <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
        </SafeAreaProvider>
      );
    }

    await renderRouter({
      '(tabs)/_layout': TabsLayout,
      '(tabs)/home/_layout': HomeLayout,
      '(tabs)/home/index': HomeScreen,
      '(tabs)/plans/_layout': PlansLayout,
      '(tabs)/plans/index': PlansScreen,
      '(tabs)/history/_layout': HistoryLayout,
      '(tabs)/history/index': HistoryScreen,
      '(tabs)/log/_layout': LogLayout,
      '(tabs)/log/index': LogScreen,
    }, { initialUrl: '/home', wrapper: Wrapper });

    expect(await screen.findByText('John 1')).toBeOnTheScreen();
    const labels = ['Home tab', 'Plans tab', 'Reading history tab', 'Log a reading'];
    const controls = screen.getAllByRole('button').map((button) => button.props.accessibilityLabel);
    expect(controls.filter((label) => labels.includes(label))).toEqual(labels);
    for (const [tab, title] of [
      ['Home tab', 'Home'],
      ['Plans tab', 'Plans'],
      ['Reading history tab', 'History'],
    ]) {
      const label = within(screen.getByLabelText(tab)).getByText(title);
      expect(label).toHaveStyle({ alignSelf: 'stretch' });
      expect(label.props.allowFontScaling).not.toBe(false);
    }
    await fireEvent.press(screen.getByRole('button', { name: 'Explore plans' }));
    expect(await screen.findByText(/No plans available/)).toBeOnTheScreen();
    await fireEvent.press(screen.getByLabelText('Reading history tab'));
    expect(await screen.findByText('Your history is waiting')).toBeOnTheScreen();
    await fireEvent.press(screen.getByLabelText('Home tab'));
    expect(await screen.findByText('John 1')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Log a reading' }));

    expect(await screen.findByText('When did you read?')).toBeOnTheScreen();
    expect(screen.getByLabelText('Log reading')).toBeOnTheScreen();
    expect(screen.getByLabelText('Log a reading').props.accessibilityState?.selected).toBeUndefined();
    await act(async () => router.back());
    expect(await screen.findByText('John 1')).toBeOnTheScreen();
  });
});
