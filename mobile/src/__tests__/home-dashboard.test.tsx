import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, renderHook, screen, waitFor } from '@testing-library/react-native';
import { AppState } from 'react-native';

import HomeScreen from '@/app/(tabs)/home';
import { useHomeReading } from '@/hooks/use-home-reading';
import { useAuthenticatedApi } from '@/auth/auth-context';

const mockRequest = jest.fn();
const mockNavigate = jest.fn();
let mockAppStateListener: ((state: 'active' | 'background') => void) | undefined;
let mockQueryClient: QueryClient | undefined;

jest.mock('@/components/home-landscape', () => ({ HomeLandscape: () => null }));
jest.mock('@/auth/auth-context', () => ({ useAuthenticatedApi: jest.fn() }));
jest.mock('expo-router', () => ({ useRouter: () => ({ navigate: mockNavigate }) }));
jest.mock('react-native/Libraries/Components/RefreshControl/RefreshControl', () => {
  const { View } = jest.requireActual('react-native');

  return {
    __esModule: true,
    default: (props: object) => <View {...props} />,
  };
});
jest.spyOn(AppState, 'addEventListener').mockImplementation((_event, listener) => {
  mockAppStateListener = listener as (state: 'active' | 'background') => void;

  return { remove: jest.fn() };
});

const john = { book_id: 43, book_name: 'John', chapter: 1 };
const home = {
  first: true, date: '2026-08-10', next_day_at: 1786420800000, timezone: 'Factory', starter: john,
  suggestions: [], revision: 'initial', plan: null,
};

function bootstrap(overrides: Record<string, unknown> = {}) {
  return {
    data: {
      user: { id: 1, name: 'Reader', email: 'reader@example.com' },
      today: '2026-08-10',
      yesterday: '2026-08-09',
      home,
      books: [],
      recent_book_ids: [],
      has_read_today: false,
      current_streak: 0,
      longest_streak: 0,
      this_week_days: 0,
      this_month_days: 0,
      activity: [
        ...Array.from({ length: 4 }, (_, index) => ({ date: `2026-07-${String(index + 28).padStart(2, '0')}`, count: 0 })),
        ...Array.from({ length: 10 }, (_, index) => ({ date: `2026-08-${String(index + 1).padStart(2, '0')}`, count: 0 })),
      ],
      ...overrides,
    },
  };
}

async function renderHome() {
  const queryClient = new QueryClient({
    defaultOptions: { mutations: { gcTime: 0 }, queries: { gcTime: 0, retry: false } },
  });
  mockQueryClient = queryClient;

  return render(
    <QueryClientProvider client={queryClient}>
      <HomeScreen />
    </QueryClientProvider>,
  );
}

describe('native Home dashboard', () => {

  beforeEach(() => {
    mockRequest.mockReset();
    mockNavigate.mockReset();
    mockAppStateListener = undefined;
    jest.mocked(useAuthenticatedApi).mockReturnValue(mockRequest);
  });

  afterEach(async () => {
    await mockQueryClient?.cancelQueries();
    mockQueryClient?.clear();
  });

  it('shows an accessible loading state before bootstrap data arrives', async () => {
    let resolveRequest: ((value: ReturnType<typeof bootstrap>) => void) | undefined;
    mockRequest.mockReturnValue(new Promise((resolve) => {
      resolveRequest = resolve;
    }));

    await renderHome();

    expect(screen.getByText('Loading your reading dashboard…')).toBeOnTheScreen();
    await act(async () => {
      resolveRequest?.(bootstrap());
    });
    await screen.findByText('John 1');
  });

  it('renders an encouraging empty dashboard from the bootstrap response', async () => {
    mockRequest.mockResolvedValue(bootstrap());

    await renderHome();

    expect(await screen.findByText('John 1')).toBeOnTheScreen();
    expect(screen.queryByText('Reading rhythm')).toBeNull();
    expect(screen.getByText('Monday, August 10')).toBeOnTheScreen();
    expect(mockRequest).toHaveBeenCalledWith('/api/v1/bootstrap');
    await fireEvent.press(screen.getByRole('button', { name: 'Log something else' }));
    expect(mockNavigate).toHaveBeenCalledWith('/(tabs)/log');
    await fireEvent.press(screen.getByRole('button', { name: 'Explore plans' }));
    expect(mockNavigate).toHaveBeenCalledWith('/(tabs)/plans');
  });

  it('checks off only once and shows the refreshed next chapter after confirmation', async () => {
    mockRequest.mockResolvedValueOnce(bootstrap()).mockResolvedValueOnce({ first: true })
      .mockResolvedValueOnce(bootstrap({
        home: { ...home, starter: null, first: false, revision: 'next', suggestions: [{ ...john, chapter: 2 }] },
      }));
    await renderHome();
    const mark = await screen.findByRole('button', { name: 'Mark John 1 as read' });
    await fireEvent.press(mark);
    await fireEvent.press(mark);
    expect(await screen.findByTestId('transient-notice')).toHaveTextContent(/Your first reading is logged!/);
    expect(screen.getByText('John 2')).toBeOnTheScreen();
    expect(screen.getByRole('header', { name: 'Keep reading?' })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'Dismiss notification' }));
    await waitFor(() => expect(screen.queryByTestId('transient-notice')).toBeNull());
    expect(screen.getByRole('button', { name: 'Mark John 2 as read' })).toBeOnTheScreen();
    expect(mockRequest).toHaveBeenCalledTimes(3);
    expect(mockRequest).toHaveBeenNthCalledWith(2, '/api/v1/home/reading', {
      method: 'POST', body: { action: 'independent', book_id: 43, chapter: 1, revision: 'initial' },
    });
  });

  it('replaces the toast for consecutive confirmed readings without inline feedback', async () => {
    const reading = { ...home, starter: null, first: false, suggestions: [{ ...john, chapter: 2 }] };
    mockRequest.mockResolvedValueOnce(bootstrap({ home: reading }))
      .mockResolvedValueOnce({ first: false })
      .mockResolvedValueOnce(bootstrap({
        home: { ...reading, revision: 'second', suggestions: [{ ...john, chapter: 3 }] },
        has_read_today: true,
      }))
      .mockResolvedValueOnce({ first: false })
      .mockResolvedValueOnce(bootstrap({
        home: { ...reading, revision: 'third', suggestions: [{ ...john, chapter: 4 }] },
        has_read_today: true,
      }));
    await renderHome();
    await fireEvent.press(await screen.findByRole('button', { name: 'Mark John 2 as read' }));
    expect(await screen.findByTestId('transient-notice')).toHaveTextContent(/John 2 · Reading logged/);
    expect(screen.getByText('Today')).toBeOnTheScreen();
    expect(screen.queryByText('✓ Reading logged today')).toBeNull();
    await fireEvent.press(await screen.findByRole('button', { name: 'Mark John 3 as read' }));
    await waitFor(() => expect(screen.getByTestId('transient-notice')).toHaveTextContent(/John 3 · Reading logged/));
    expect(screen.queryByText('John 2 · Reading logged.')).toBeNull();
    expect(screen.queryByText('John 4')).toBeOnTheScreen();
    expect(mockRequest).toHaveBeenCalledTimes(5);
  });

  it('confirms a first save even if the refresh fails and keeps stale actions disabled', async () => {
    mockRequest.mockResolvedValueOnce(bootstrap()).mockResolvedValueOnce({ first: true })
      .mockRejectedValueOnce(new Error('offline'));
    await renderHome();
    await fireEvent.press(await screen.findByRole('button', { name: 'Mark John 1 as read' }));
    expect(await screen.findByText('Your first reading is logged!')).toBeOnTheScreen();
    expect(screen.getByText('We couldn’t refresh your dashboard')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Mark John 1 as read' })).toBeDisabled();
  });

  it('confirms the localized passage even when it leaves Home after refresh', async () => {
    const french = { ...home, locale: 'fr', starter: null, first: false };
    mockRequest.mockResolvedValueOnce(bootstrap({
      books: [{ id: 43, name: 'John' }],
      home: { ...french, suggestions: [{ ...john, book_name: 'Jean', chapter: 2 }] },
    })).mockResolvedValueOnce({ first: false }).mockResolvedValueOnce(bootstrap({
      books: [{ id: 43, name: 'John' }], home: { ...french, revision: 'next' },
    }));
    await renderHome();
    await fireEvent.press(await screen.findByRole('button', { name: 'Marquer Jean 2 comme lu' }));
    expect(await screen.findByTestId('transient-notice')).toHaveTextContent(/Jean 2 · Lecture enregistrée/);
  });

  it('reconciles an interrupted save without retrying or reporting success', async () => {
    mockRequest.mockResolvedValueOnce(bootstrap()).mockRejectedValueOnce(new Error('offline'))
      .mockResolvedValueOnce(bootstrap());
    await renderHome();
    await fireEvent.press(await screen.findByRole('button', { name: 'Mark John 1 as read' }));
    expect(await screen.findByText(/Couldn’t confirm/)).toBeOnTheScreen();
    expect(mockRequest).toHaveBeenCalledTimes(3);
    expect(mockRequest).toHaveBeenLastCalledWith('/api/v1/bootstrap');
    expect(screen.queryByTestId('transient-notice')).toBeNull();
  });

  it('keeps rhythm and accessible local dates below reading actions', async () => {
    mockRequest.mockResolvedValue(bootstrap({
      home: { ...home, first: false, starter: null, last: 'John 1' },
      has_read_today: true, current_streak: 4, longest_streak: 11,
      activity: [{ date: '2026-08-09', count: 0 }, { date: '2026-08-10', count: 2 }],
    }));
    await renderHome();
    expect(await screen.findByText('Reading rhythm')).toBeOnTheScreen();
    expect(screen.getByText('4 days')).toBeOnTheScreen();
    expect(screen.getByText('11 days')).toBeOnTheScreen();
    expect(screen.getByLabelText('Sunday, August 9: No reading')).toBeOnTheScreen();
    expect(screen.getByLabelText('Monday, August 10: Read. Today')).toHaveStyle({ borderWidth: 2 });
    expect(screen.getByTestId('home-today-read-check')).toBeOnTheScreen();
    expect(screen.getByText('Today')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Log a reading' })).toBeOnTheScreen();
  });

  it('labels today without a success check when no reading is logged', async () => {
    mockRequest.mockResolvedValue(bootstrap({
      home: { ...home, first: false, starter: null, last: 'John 1' },
      activity: [{ date: '2026-08-09', count: 1 }, { date: '2026-08-10', count: 0 }],
    }));
    await renderHome();
    expect(await screen.findByText('Today')).toBeOnTheScreen();
    expect(screen.getByLabelText('Monday, August 10: No reading. Today')).toHaveStyle({ borderWidth: 2 });
    expect(screen.queryByTestId('home-today-read-check')).toBeNull();
  });

  it('offers a recoverable error state', async () => {
    mockRequest.mockRejectedValue(new Error('Network error'));

    await renderHome();

    expect(await screen.findByText('Your dashboard could not be loaded')).toBeOnTheScreen();
    mockRequest.mockResolvedValue(bootstrap());
    await fireEvent.press(screen.getByRole('button', { name: 'Retry loading dashboard' }));

    await waitFor(() => expect(screen.getByText('John 1')).toBeOnTheScreen());
  });

  it('keeps the cached dashboard visible when a refresh fails', async () => {
    mockRequest
      .mockResolvedValueOnce(bootstrap({ home: { ...home, first: false, starter: null, suggestions: [john] }, current_streak: 4 }))
      .mockRejectedValueOnce(new Error('Network error'));

    await renderHome();

    expect(await screen.findByText('4 days')).toBeOnTheScreen();
    await fireEvent(screen.getByTestId('home-refresh-control'), 'refresh');

    expect(await screen.findByText('We couldn’t refresh your dashboard')).toBeOnTheScreen();
    expect(screen.getByText('4 days')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'Mark John 1 as read' })).toBeDisabled();
    expect(screen.queryByText('Your dashboard could not be loaded')).not.toBeOnTheScreen();
    await waitFor(() => expect(screen.getByTestId('home-refresh-control')).toHaveProp('refreshing', false));
  });

  it('checks for day rollover while open, defers during a save and stops after unmount', async () => {
    jest.useFakeTimers({ now: home.next_day_at - 90000 });
    try {
      const client = new QueryClient();
      mockQueryClient = client;
      const reading = { ...home, returning: false, last: null, recent_book_ids: [] };
      client.setQueryData(['bootstrap'], { home: reading });
      const refresh = jest.fn(async () => {});
      let finishSave!: () => void;
      mockRequest.mockReturnValueOnce(new Promise(resolve => {
        finishSave = () => resolve({ first: true });
      }));
      const { result, unmount } = await renderHook(() => useHomeReading(reading, refresh), {
        wrapper: ({ children }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>,
      });
      const tick = () => act(async () => { await jest.advanceTimersByTimeAsync(60000); });

      await tick();
      expect(refresh).not.toHaveBeenCalled();
      await act(async () => result.current.save({ action: 'independent', book_id: 43, chapter: 1 }));
      await tick();
      expect(mockRequest).toHaveBeenCalledTimes(1);
      expect(refresh).not.toHaveBeenCalled();
      await act(async () => finishSave());
      await tick();
      expect(refresh).toHaveBeenCalledTimes(1);
      await unmount();
      await tick();
      expect(refresh).toHaveBeenCalledTimes(1);
    } finally {
      jest.useRealTimers();
    }
  });

  it('refreshes on pull-to-refresh and app foregrounding', async () => {
    let resolvePullToRefresh: ((value: ReturnType<typeof bootstrap>) => void) | undefined;
    let resolveForegroundRefresh: ((value: ReturnType<typeof bootstrap>) => void) | undefined;
    mockRequest
      .mockResolvedValueOnce(bootstrap())
      .mockImplementationOnce(
        () => new Promise((resolve) => {
          resolvePullToRefresh = resolve;
        }),
      )
      .mockImplementationOnce(
        () => new Promise((resolve) => {
          resolveForegroundRefresh = resolve;
        }),
      );
    await renderHome();

    await screen.findByText('John 1');
    await fireEvent(screen.getByTestId('home-refresh-control'), 'refresh');
    await waitFor(() => {
      expect(mockRequest).toHaveBeenCalledTimes(2);
      expect(screen.getByTestId('home-refresh-control')).toHaveProp('refreshing', true);
    });
    await act(async () => {
      resolvePullToRefresh?.(bootstrap());
    });
    await waitFor(() => expect(screen.getByTestId('home-refresh-control')).toHaveProp('refreshing', false));

    await act(async () => {
      mockAppStateListener?.('active');
    });
    await waitFor(() => {
      expect(mockRequest).toHaveBeenCalledTimes(3);
      expect(screen.getByTestId('home-refresh-control')).toHaveProp('refreshing', true);
    });
    await act(async () => {
      resolveForegroundRefresh?.(bootstrap());
    });
    await waitFor(() => expect(screen.getByTestId('home-refresh-control')).toHaveProp('refreshing', false));
  });

});
