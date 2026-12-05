export interface RecapData {
    days: number;
    chapters: number;
    completions: number;
    streak: { days: number; start: string | null; end: string | null };
    books: { id: number; name: string; chapters: number }[];
    activity: Record<string, number>;
}

export function recapCopy(fr: boolean) {
    const pick = <T>(english: T, french: T): T => fr ? french : english;

    return {
        title: pick('Your year in the Word', 'Votre année dans la Parole'),
        shareTitle: pick(['Your year', 'in the Word'], ['Votre année', 'dans la Parole']),
        kicker: pick('Delight reading recap', 'Bilan de lecture Delight'),
        days: pick('Active days', 'Jours actifs'),
        chapters: pick('Chapters logged', 'Chapitres'),
        completions: pick('Book completions', 'Livres terminés'),
        streak: pick('Longest streak', 'Meilleure série'),
        books: pick('Top books', 'Livres les plus lus'),
        activity: pick('Daily activity', 'Activité quotidienne'),
        calendarDetails: pick('See reading days by month', 'Voir les jours de lecture par mois'),
        through: pick('Through', 'Données au'),
        future: pick('Upcoming days are outlined.', 'Les jours à venir sont indiqués par un contour.'),
        emptyTitle: pick('Your year starts with a reading', 'Votre année commence par une lecture'),
        emptyText: (year: number) => pick(`You haven’t logged any reading in ${year}.`, `Vous n’avez pas consigné de lecture en ${year}.`),
        archive: pick('View 2025 recap', 'Voir le bilan 2025'),
        shareReady: pick('Your share card will be ready January 1.', 'Votre carte à partager sera prête le 1er janvier.'),
        share: pick('Share recap', 'Partager le bilan'),
        sharePreview: pick('Recap share preview', 'Aperçu du bilan à partager'),
        imageAlt: pick('Your annual reading recap card', 'Carte de votre bilan de lecture'),
        save: pick('Save image', 'Enregistrer l’image'),
        preparing: pick('Preparing your image…', 'Préparation de l’image…'),
        retry: pick('Try again', 'Réessayer'),
        imageError: pick('Could not prepare your image. Please try again.', 'Impossible de préparer l’image. Veuillez réessayer.'),
        shareError: pick('Could not share your image. You can still save it.', 'Le partage a échoué. Vous pouvez enregistrer l’image.'),
        read: pick('Read today', 'Lire aujourd’hui'),
        caption: pick('My year in the Word with Delight.', 'Mon année dans la Parole avec Delight.'),
        daysText: (count: string, singular: boolean) => pick(`${count} reading day${singular ? '' : 's'}`, `${count} jour${singular ? '' : 's'} de lecture`),
        streakText: (count: string, singular: boolean) => pick(`${count} day${singular ? '' : 's'}`, `${count} jour${singular ? '' : 's'}`),
        allMonths: (final: boolean) => final
            ? pick('You logged reading in all 12 months.', 'Vous avez lu chaque mois de l’année.')
            : pick('You’ve logged reading in every month so far.', 'Vous avez lu chaque mois jusqu’à présent.'),
        topMonth: (month: string) => pick(`${month} was your most active month`, `${month[0].toUpperCase()}${month.slice(1)}, votre mois le plus actif`),
    };
}

function recapDayState(inYear: boolean, future: boolean, count: number) {
    if (!inYear) return 'outside';
    if (future) return 'future';
    if (count > 8) return 'four';
    if (count > 5) return 'three';
    if (count > 2) return 'two';
    return count > 0 ? 'one' : 'none';
}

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
        const inYear = cursor.getUTCFullYear() === year;
        const future = date > through;
        const state = recapDayState(inYear, future, count);
        const month = cursor.getUTCMonth();
        if (inYear) {
            if (cursor.getUTCDate() === 1) {
                months.push({ month, week: Math.floor(days.length / 7) + 1, short: short.format(cursor), name: long.format(cursor), days: 0 });
            }
            if (count > 0 && !future) months[month].days++;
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
