import type { HomeReading } from '@/api/home';

export type BootstrapActivity = {
  date: string;
  count: number;
};

export type BootstrapBook = {
  id: number;
  name: string;
  chapters: number;
  testament: string;
};

export type BootstrapData = {
  home?: HomeReading;
  user: {
    id: number;
    name: string;
    email: string;
    avatar_url?: string | null;
  };
  today: string;
  yesterday: string;
  books: BootstrapBook[];
  recent_book_ids: number[];
  has_read_today: boolean;
  streak_state?: 'inactive' | 'active' | 'warning';
  current_streak: number;
  longest_streak: number;
  this_week_days: number;
  this_month_days: number;
  activity: BootstrapActivity[];
};

type BootstrapResponse = {
  data: BootstrapData;
};

export type HomeDashboardData = Pick<
  BootstrapData,
  | 'today'
  | 'has_read_today'
  | 'streak_state'
  | 'current_streak'
  | 'longest_streak'
  | 'activity'
>;

export function mapBootstrapResponse(response: BootstrapResponse): BootstrapData {
  return response.data;
}

export async function fetchBootstrap(
  request: <T>(path: string) => Promise<T>,
): Promise<BootstrapData> {
  return mapBootstrapResponse(await request<BootstrapResponse>('/api/v1/bootstrap'));
}
