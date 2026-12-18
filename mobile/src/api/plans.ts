export type StartDay = { day: number; label: string };

export type Plan = {
  slug: string;
  name: string;
  description: string | null;
  days_count: number;
  start_days: StartDay[];
  subscription: {
    id: number;
    active: boolean;
    day: number;
    tracked_days: number;
    completed_days: number;
    progress: number;
    complete: boolean;
    reading: {
      chapters: {
        key: string;
        book_name: string;
        chapter: number;
        completed: boolean;
        logged_today: boolean;
      }[];
    } | null;
  } | null;
};

export type PlanState = { revision: string; date: string; plans: Plan[] };

export type PlanAction =
  | { action: 'start'; start_day: number }
  | { action: 'resume' | 'leave' }
  | { action: 'apply'; day: number }
  | { action: 'log'; day: number; chapter_key?: string };
