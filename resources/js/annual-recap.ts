export interface RecapData {
    days: number;
    chapters: number;
    completions: number;
    streak: { days: number; start: string | null; end: string | null };
    books: { id: number; name: string; chapters: number }[];
    activity: Record<string, number>;
}

export const recapCopy = (fr: boolean) => fr ? {
    title: 'Votre année dans la Parole',
    shareTitle: ['Votre année', 'dans la Parole'],
    kicker: 'Bilan de lecture Delight',
    days: 'Jours actifs',
    chapters: 'Chapitres',
    completions: 'Livres terminés',
    streak: 'Meilleure série',
    books: 'Livres les plus lus',
    activity: 'Activité quotidienne',
    calendarDetails: 'Voir les jours de lecture par mois',
    through: 'Données au',
    future: 'Les jours à venir sont indiqués par un contour.',
    emptyTitle: 'Votre année commence par une lecture',
    emptyText: (year: number) => `Vous n’avez pas consigné de lecture en ${year}.`,
    archive: 'Voir le bilan 2025',
    shareReady: 'Votre carte à partager sera prête le 1er janvier.',
    share: 'Partager le bilan',
    sharePreview: 'Aperçu du bilan à partager',
    imageAlt: 'Carte de votre bilan de lecture',
    save: 'Enregistrer l’image',
    preparing: 'Préparation de l’image…',
    retry: 'Réessayer',
    imageError: 'Impossible de préparer l’image. Veuillez réessayer.',
    shareError: 'Le partage a échoué. Vous pouvez enregistrer l’image.',
    read: 'Lire aujourd’hui',
    caption: 'Mon année dans la Parole avec Delight.',
    daysText: (count: string, singular: boolean) => `${count} jour${singular ? '' : 's'} de lecture`,
    streakText: (count: string, singular: boolean) => `${count} jour${singular ? '' : 's'}`,
    allMonths: (final: boolean) => final ? 'Vous avez lu chaque mois de l’année.' : 'Vous avez lu chaque mois jusqu’à présent.',
    topMonth: (month: string) => `${month[0].toUpperCase()}${month.slice(1)}, votre mois le plus actif`,
} : {
    title: 'Your year in the Word',
    shareTitle: ['Your year', 'in the Word'],
    kicker: 'Delight reading recap',
    days: 'Active days',
    chapters: 'Chapters logged',
    completions: 'Book completions',
    streak: 'Longest streak',
    books: 'Top books',
    activity: 'Daily activity',
    calendarDetails: 'See reading days by month',
    through: 'Through',
    future: 'Upcoming days are outlined.',
    emptyTitle: 'Your year starts with a reading',
    emptyText: (year: number) => `You haven’t logged any reading in ${year}.`,
    archive: 'View 2025 recap',
    shareReady: 'Your share card will be ready January 1.',
    share: 'Share recap',
    sharePreview: 'Recap share preview',
    imageAlt: 'Your annual reading recap card',
    save: 'Save image',
    preparing: 'Preparing your image…',
    retry: 'Try again',
    imageError: 'Could not prepare your image. Please try again.',
    shareError: 'Could not share your image. You can still save it.',
    read: 'Read today',
    caption: 'My year in the Word with Delight.',
    daysText: (count: string, singular: boolean) => `${count} reading day${singular ? '' : 's'}`,
    streakText: (count: string, singular: boolean) => `${count} day${singular ? '' : 's'}`,
    allMonths: (final: boolean) => final ? 'You logged reading in all 12 months.' : 'You’ve logged reading in every month so far.',
    topMonth: (month: string) => `${month} was your most active month`,
};

export function recapCalendar(year: number, through: string, activity: Record<string, number>, locale: string) {
    const first = new Date(Date.UTC(year, 0, 1));
    const cursor = new Date(first);
    cursor.setUTCDate(1 - first.getUTCDay());
    const last = new Date(Date.UTC(year, 11, 31));
    const lastCell = new Date(last);
    lastCell.setUTCDate(last.getUTCDate() + 6 - last.getUTCDay());
    const days: { date: string; count: number; state: string }[] = [];
    const months: { month: number; week: number; short: string; name: string; days: number }[] = [];
    const short = new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' });
    const long = new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' });

    while (cursor <= lastCell) {
        const date = cursor.toISOString().slice(0, 10);
        const count = activity[date] ?? 0;
        const state = cursor.getUTCFullYear() !== year ? 'outside' : date > through ? 'future'
            : count > 8 ? 'four' : count > 5 ? 'three' : count > 2 ? 'two' : count > 0 ? 'one' : 'none';
        const month = cursor.getUTCMonth();
        if (cursor.getUTCFullYear() === year) {
            if (cursor.getUTCDate() === 1) {
                months.push({ month, week: Math.floor(days.length / 7) + 1, short: short.format(cursor), name: long.format(cursor), days: 0 });
            }
            if (count > 0 && date <= through) months[month].days++;
        }
        days.push({ date, count, state });
        cursor.setUTCDate(cursor.getUTCDate() + 1);
    }

    return { days, months, weeks: days.length / 7 };
}

export function recapPattern(calendar: ReturnType<typeof recapCalendar>, through: string, final: boolean, locale: string) {
    const copy = recapCopy(locale.startsWith('fr'));
    const elapsed = calendar.months.slice(0, Number(through.slice(5, 7)));
    if (elapsed.length >= 6 && elapsed.every((month) => month.days > 0)) return copy.allMonths(final);
    const ranked = elapsed.filter((month) => month.days > 0).sort((a, b) => b.days - a.days);
    const [first, second] = ranked;
    const total = ranked.reduce((sum, month) => sum + month.days, 0);
    if (first && second && first.days >= 5 && first.days >= second.days + 2 && first.days * 4 >= total) {
        return `${copy.topMonth(first.name)} · ${copy.daysText(first.days.toLocaleString(locale), false)}`;
    }
    return '';
}

export function recapDate(value: string, locale: string, options: Intl.DateTimeFormatOptions) {
    return new Intl.DateTimeFormat(locale, { ...options, timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`));
}

export function recapStreakDates(streak: RecapData['streak'], locale: string) {
    if (!streak.start || !streak.end) return '';
    const format = new Intl.DateTimeFormat(locale, { month: 'short', day: 'numeric', timeZone: 'UTC' });
    return format.formatRange(new Date(`${streak.start}T00:00:00Z`), new Date(`${streak.end}T00:00:00Z`));
}
