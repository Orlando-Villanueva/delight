export type HomeChapter = { book_id: number; book_name: string; chapter: number };
export type HomePlan = {
    name: string; day: number; slug: string;
    chapters: (HomeChapter & { completed: boolean; logged_today: boolean; credited_elsewhere: boolean })[];
    complete: boolean; next_day: number | null; url: string;
};
export type HomeReading = {
    date: string; next_day_at: number; timezone: string; revision: string; first: boolean; returning: boolean;
    last: string | null; suggestions: HomeChapter[]; starter: HomeChapter | null;
    plan: HomePlan | null; recent_book_ids: number[];
};
export type HomeAction = { action: 'plan' | 'apply' | 'independent'; book_id?: number; chapter?: number };
