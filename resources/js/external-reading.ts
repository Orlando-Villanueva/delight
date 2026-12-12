export type Section = { name: string; start: number; end: number; total: number; chapters: number[] };

export function parseChapters(input: string, section: Section): number[] | null {
    if (!input.trim()) return [];
    const chapters = new Set<number>();
    for (const segment of input.split(',')) {
        const match = segment.trim().match(/^(\d+)(?:\s*[-–]\s*(\d+))?$/);
        if (!match) return null;
        const start = Number(match[1]);
        const end = Number(match[2] ?? match[1]);
        if (start < section.start || end > section.end || start > end) return null;
        for (let chapter = start; chapter <= end; chapter++) chapters.add(chapter);
    }
    return [...chapters].sort((a, b) => a - b);
}

export const externalCopy = {
    en: {
        welcome: 'Back to welcome', skip: 'Skip for now', changeBooks: 'Change books in Settings',
        confirmBooks: (count: number, extended: boolean) => `Use ${count} books, ${extended ? 'including' : 'excluding'} the Deuterocanonical books.`,
        help: 'Enter only reading you haven’t logged in Delight. These undated totals count toward lifetime progress and completion badges. They won’t change your history, streak or annual recap.',
        extended: 'Esther and Daniel have extra chapters in this collection. Enter totals for both ranges to count the whole book.',
        shortcut: 'Whole Bible shortcut', custom: 'Custom',
        effect: (count: number) => `Raise each of your ${count} included books to at least this total. Higher totals and partial chapters stay as entered. You can adjust each total before saving.`,
        apply: 'Apply to books', applied: 'Totals updated below. Review before saving.',
        totals: 'Book totals', total: 'Total', partial: 'Partial chapters', search: 'Find a book', empty: 'No matching books',
        hint: 'Count all complete readings outside Delight, including the shortcut. Enter 0 to remove a total. For another partial reading, enter chapters like 1–10, 23, 139. Each chapter counts once.',
        review: 'Review totals', confirm: 'Review reading outside Delight', save: 'Save totals', edit: 'Keep editing', cancel: 'Back to dashboard',
        warning: 'These values replace your saved totals for the included books. Earned badges remain even if you lower a total.',
        invalid: 'Check the chapter numbers. For a complete range, increase the total and clear the chapters.',
        error: 'Couldn’t confirm the save. Your entries are still here. Please retry.',
        none: 'No external readings for the included books.', removed: 'Removed',
    },
    fr: {
        welcome: 'Retour à l’accueil', skip: 'Passer cette étape', changeBooks: 'Modifier les livres dans les paramètres',
        confirmBooks: (count: number, extended: boolean) => `Utiliser ${count} livres, ${extended ? 'avec' : 'sans'} les livres deutérocanoniques.`,
        help: 'Saisissez uniquement les lectures absentes du journal Delight. Ces totaux sans date comptent pour votre progression et vos badges. Ils ne changent ni votre historique, ni votre série, ni votre bilan annuel.',
        extended: 'Esther et Daniel ont des chapitres supplémentaires dans cette collection. Remplissez les deux plages pour compter le livre entier.',
        shortcut: 'Raccourci pour la Bible entière', custom: 'Autre',
        effect: (count: number) => `Portez le total de chacun des ${count} livres inclus à ce minimum. Les totaux supérieurs et les chapitres partiels sont conservés. Vous pourrez ajuster chaque total avant de sauvegarder.`,
        apply: 'Appliquer aux livres', applied: 'Totaux mis à jour ci-dessous. Vérifiez-les avant de sauvegarder.',
        totals: 'Totaux par livre', total: 'Total', partial: 'Chapitres partiels', search: 'Rechercher un livre', empty: 'Aucun livre trouvé',
        hint: 'Comptez toutes les lectures complètes hors de Delight, y compris le raccourci. Saisissez 0 pour effacer un total. Pour une lecture partielle supplémentaire, indiquez les chapitres (1–10, 23, 139). Chaque chapitre compte une fois.',
        review: 'Vérifier les totaux', confirm: 'Vérifier les lectures hors de Delight', save: 'Enregistrer les totaux', edit: 'Modifier', cancel: 'Retour au tableau de bord',
        warning: 'Ces valeurs remplacent les totaux des livres inclus. Les badges acquis restent même si vous réduisez un total.',
        invalid: 'Vérifiez les chapitres. Pour une plage complète, augmentez le total et effacez les chapitres.',
        error: 'Enregistrement non confirmé. Vos saisies sont conservées. Veuillez réessayer.',
        none: 'Aucune lecture externe pour les livres inclus.', removed: 'Supprimé',
    },
};
