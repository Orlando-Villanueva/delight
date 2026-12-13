export type Section = { name: string; start: number; end: number; total: number; chapters: number[] };

// Replacing a shortcut draft must preserve saved and manually edited totals only.
export function applyWholeBibleMinimum(rows: { baseline: number; total: number }[], minimum: number) {
    for (const row of rows) row.total = Math.max(row.baseline, minimum);
}

export function parseChapters(input: string, section: Section): number[] | null {
    if (!input.trim()) return [];
    const chapters = new Set<number>();
    for (const segment of input.split(',')) {
        const match = /^(\d+)(?:\s*[-–]\s*(\d+))?$/.exec(segment.trim());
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
        welcome: 'Back to welcome', skip: 'Skip for now', changeBooks: 'Change',
        collection: (extended: boolean) => extended ? 'Includes Deuterocanonical books' : 'Excludes Deuterocanonical books',
        confirmBooks: 'Use this collection for my past reading',
        help: 'Only include reading you haven’t logged in Delight. It counts toward lifetime progress and completion badges. Your streak and history stay the same.',
        question: 'How many times have you read the whole Bible?', custom: 'Custom', customLabel: 'Whole Bible reads',
        minimum: (count: number, books: number) => `At least ${count} ${count === 1 ? 'read' : 'reads'} for every chapter in your ${books} selected books`,
        effect: 'Higher totals and partial chapters stay intact. You can adjust each book before saving.',
        individual: 'Choose individual books instead', individualHelp: 'Enter completed books, chapter ranges or single chapters.',
        shortcut: 'Use the whole Bible shortcut', start: 'Review book totals', unsaved: 'Nothing is saved until you confirm your totals.',
        discard: 'Leave this page and discard unsaved reading totals?',
        extended: 'Esther and Daniel have extra chapters in this collection. Enter totals for both ranges to count the whole book.',
        totals: 'Book totals', total: 'Total', partial: 'Partial chapters', search: 'Find a book', empty: 'No matching books',
        pick: 'Select chapters read beyond your complete readings. Each counts once.',
        range: 'Select a range', first: 'Choose the first chapter', last: 'Choose the last chapter', clear: 'Clear', cancelRange: 'Cancel range',
        hint: 'Count all complete readings outside Delight, including the shortcut. Enter 0 to remove a total.',
        review: 'Review totals', confirm: 'Review past reading', save: 'Save totals', edit: 'Keep editing',
        warning: 'These values replace your saved totals for the included books. Earned badges remain even if you lower a total.',
        invalid: 'Check the chapter numbers. For a complete range, increase the total and clear the chapters.',
        expired: 'Your session expired. Copy your totals and chapters before reloading to sign in again. Reloading clears this draft.',
        error: 'Couldn’t confirm the save. Your entries are still here. Please retry.',
        none: 'No external readings for the included books.', removed: 'Removed',
    },
    fr: {
        welcome: 'Retour à l’accueil', skip: 'Passer cette étape', changeBooks: 'Modifier',
        collection: (extended: boolean) => extended ? 'Avec les livres deutérocanoniques' : 'Sans les livres deutérocanoniques',
        confirmBooks: 'Utiliser ces livres pour mes lectures passées',
        help: 'Ajoutez uniquement les lectures absentes du journal Delight. Elles comptent pour votre progression et vos badges. Votre série et votre historique restent inchangés.',
        question: 'Combien de fois avez-vous lu la Bible en entier ?', custom: 'Autre', customLabel: 'Lectures de la Bible entière',
        minimum: (count: number, books: number) => `Au moins ${count} lecture${count === 1 ? '' : 's'} pour chaque chapitre des ${books} livres sélectionnés`,
        effect: 'Les totaux supérieurs et les chapitres partiels sont conservés. Vous pourrez ajuster chaque livre avant d’enregistrer.',
        individual: 'Choisir les livres un par un', individualHelp: 'Ajoutez des livres terminés, des plages de chapitres ou des chapitres isolés.',
        shortcut: 'Utiliser le raccourci pour la Bible entière', start: 'Vérifier les totaux par livre', unsaved: 'Aucun changement avant la confirmation des totaux.',
        discard: 'Quitter cette page et perdre les modifications non enregistrées ?',
        extended: 'Esther et Daniel ont des chapitres supplémentaires dans cette collection. Remplissez les deux plages pour compter le livre entier.',
        totals: 'Totaux par livre', total: 'Total', partial: 'Chapitres partiels', search: 'Rechercher un livre', empty: 'Aucun livre trouvé',
        pick: 'Sélectionnez les chapitres lus en plus des lectures complètes. Chacun compte une fois.',
        range: 'Choisir une plage', first: 'Choisissez le premier chapitre', last: 'Choisissez le dernier chapitre', clear: 'Effacer', cancelRange: 'Annuler la plage',
        hint: 'Comptez toutes les lectures complètes hors de Delight, y compris le raccourci. Saisissez 0 pour effacer un total.',
        review: 'Vérifier les totaux', confirm: 'Vérifier les lectures hors de Delight', save: 'Enregistrer les totaux', edit: 'Modifier',
        warning: 'Ces valeurs remplacent les totaux des livres inclus. Les badges acquis restent même si vous réduisez un total.',
        invalid: 'Vérifiez les chapitres. Pour une plage complète, augmentez le total et effacez les chapitres.',
        expired: 'Votre session a expiré. Copiez vos totaux et vos chapitres avant de recharger la page pour vous reconnecter. Le brouillon sera effacé.',
        error: 'Enregistrement non confirmé. Vos saisies sont conservées. Veuillez réessayer.',
        none: 'Aucune lecture externe pour les livres inclus.', removed: 'Supprimé',
    },
};
