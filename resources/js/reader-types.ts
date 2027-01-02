export type SettingsValues = {
    preferred_locale: 'en' | 'fr';
    include_deuterocanonical: boolean;
    daily_reading_reminder_enabled: boolean;
    streak_warning_enabled: boolean;
    reading_timezone: string;
};

export type BrowserReminderConfig = {
    accountHasDevices: boolean;
    publicKey: string | null;
    subscriptionUrl: string;
    statusUrl: string;
    unsubscribeUrl: string;
    disconnectAllUrl: string;
};

export type SettingsProps = {
    values: SettingsValues;
    updateUrl: string;
    push: BrowserReminderConfig;
    readingTimezoneOptions: Record<string, string>;
};

export type ReaderUrls = {
    dashboard: string;
    books: string;
    externalReading: string;
    plans: string;
    log: string;
    history: string;
    settings: string;
    achievements: string;
    recap: string;
    feedback: string;
    updates: string;
    logout: string;
    admin: string | null;
};

export type ReaderProps = {
    locale: string;
    appName: string;
    logoUrl: string;
    readingTimezone: string;
    includeDeuterocanonical: boolean;
    user: { id: number; name: string; email: string; avatar: string | null };
    csrfToken: string;
    unreadCount: number;
    announcements: { id: number; title: string; url: string; date: string | null; dateLabel: string | null; isRead: boolean }[];
    urls: ReaderUrls;
};

export type ReaderPageProps = { reader: ReaderProps; status: string | null };
