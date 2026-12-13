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

export function summarizeReadingChanges(rows: { key: string; section: Section; total: number; input: string }[]) {
    const books = new Set<string>();
    let chaptersAdded = 0;

    for (const row of rows) {
        const unchangedChapters = row.input === row.section.chapters.join(', ');
        if (row.total === row.section.total && unchangedChapters) continue;

        books.add(row.key.split(':')[0]);
        if (unchangedChapters) continue;

        const chapters = parseChapters(row.input, row.section);
        chaptersAdded += chapters?.filter(chapter => !row.section.chapters.includes(chapter)).length ?? 0;
    }

    return { books: books.size, chaptersAdded };
}

export function externalReadingCopy(locale: string) {
    const text = (english: string, french: string) => locale === 'fr' ? french : english;

    return {
        welcome: text('Back to welcome', 'Retour à l’accueil'),
        skip: text('Skip for now', 'Passer cette étape'),
        collectionHelp: text(
            'This changes your Bible collection across Delight. Saving returns you to Past reading.',
            'Ce choix modifie votre collection dans Delight. Vous reviendrez ensuite aux lectures passées.',
        ),
        saveBooks: text('Save collection', 'Enregistrer la sélection'),
        discardForBooks: text(
            'Changing books will discard your unsaved reading edits. Save the new collection anyway?',
            'Changer de livres effacera vos lectures non enregistrées. Enregistrer la nouvelle sélection ?',
        ),
        pausePlan: text('This can pause an active Catholic reading plan.', 'Ce changement peut suspendre un plan de lecture catholique actif.'),
        changeBooks: text('Change books', 'Modifier les livres'),
        collection: (extended: boolean) => extended
            ? text('Includes Deuterocanonical books', 'Avec les livres deutérocanoniques')
            : text('Excludes Deuterocanonical books', 'Sans les livres deutérocanoniques'),
        help: text(
            'Only include reading you haven’t logged in Delight. It counts toward lifetime progress and completion badges. Your streak and history stay the same.',
            'Ajoutez uniquement les lectures absentes du journal Delight. Elles comptent pour votre progression et vos badges. Votre série et votre historique restent inchangés.',
        ),
        question: text('How many times have you read the whole Bible?', 'Combien de fois avez-vous lu la Bible en entier ?'),
        custom: text('Custom', 'Autre'),
        customLabel: text('Whole Bible reads', 'Lectures de la Bible entière'),
        minimum: (count: number, books: number) => text(
            `At least ${count} ${count === 1 ? 'read' : 'reads'} for every chapter in your ${books} selected books`,
            `Au moins ${count} lecture${count === 1 ? '' : 's'} pour chaque chapitre des ${books} livres sélectionnés`,
        ),
        effect: text(
            'Higher totals and partial chapters stay intact. You can adjust each book before saving.',
            'Les totaux supérieurs et les chapitres partiels sont conservés. Vous pourrez ajuster chaque livre avant d’enregistrer.',
        ),
        individual: text('Choose individual books instead', 'Choisir les livres un par un'),
        entryQuestion: text('What have you read?', 'Qu’avez-vous lu ?'),
        booksPath: text('Books and chapters', 'Livres et chapitres'),
        wholePath: text('The whole Bible', 'La Bible entière'),
        wholeHelp: text(
            'Add one or more complete Bible readings. You can add extra books and chapters afterward.',
            'Ajoutez une ou plusieurs lectures de la Bible entière. Vous pourrez ensuite ajouter d’autres livres et chapitres.',
        ),
        booksHelp: text(
            'Choose books you’ve finished or just the chapters you’ve read.',
            'Choisissez les livres que vous avez terminés ou simplement les chapitres que vous avez lus.',
        ),
        shortcut: text('Use the whole Bible shortcut', 'Utiliser le raccourci pour la Bible entière'),
        start: text('Review book totals', 'Vérifier les totaux par livre'),
        unsaved: text(
            'Nothing is saved until you confirm your totals.',
            'Aucun changement avant la confirmation des totaux.',
        ),
        discard: text(
            'Leave this page and discard unsaved reading totals?',
            'Quitter cette page et perdre les modifications non enregistrées ?',
        ),
        extended: text(
            'Esther and Daniel have extra chapters in this collection. Enter totals for both ranges to count the whole book.',
            'Esther et Daniel ont des chapitres supplémentaires dans cette collection. Remplissez les deux plages pour compter le livre entier.',
        ),
        totals: text('Book totals', 'Totaux par livre'),
        total: text('Total', 'Total'),
        partial: text('Partial chapters', 'Chapitres partiels'),
        search: text('Find a book', 'Rechercher un livre'),
        empty: text('No matching books', 'Aucun livre trouvé'),
        pick: text(
            'Select chapters read beyond your complete readings. Each counts once.',
            'Sélectionnez les chapitres lus en plus des lectures complètes. Chacun compte une fois.',
        ),
        range: text('Select a range', 'Choisir une plage'),
        first: text('Choose the first chapter', 'Choisissez le premier chapitre'),
        last: text('Choose the last chapter', 'Choisissez le dernier chapitre'),
        clear: text('Clear', 'Effacer'),
        cancelRange: text('Cancel range', 'Annuler la plage'),
        hint: text(
            'Count all complete readings outside Delight, including the shortcut. Enter 0 to remove a total.',
            'Comptez toutes les lectures complètes hors de Delight, y compris le raccourci. Saisissez 0 pour effacer un total.',
        ),
        yourChanges: text('Your changes', 'Vos modifications'),
        noChanges: text('No changes yet.', 'Aucune modification pour l’instant.'),
        booksEdited: (count: number) => text(
            `${count} ${count === 1 ? 'book edited' : 'books edited'}`,
            `${count} ${count === 1 ? 'livre modifié' : 'livres modifiés'}`,
        ),
        chaptersAdded: (count: number) => text(
            `${count} ${count === 1 ? 'chapter added' : 'chapters added'}`,
            `${count} ${count === 1 ? 'chapitre ajouté' : 'chapitres ajoutés'}`,
        ),
        review: text('Review totals', 'Vérifier les totaux'),
        confirm: text('Review past reading', 'Vérifier les lectures hors de Delight'),
        save: text('Save totals', 'Enregistrer les totaux'),
        edit: text('Keep editing', 'Modifier'),
        warning: text(
            'These values replace your saved totals for the included books. Earned badges remain even if you lower a total.',
            'Ces valeurs remplacent les totaux des livres inclus. Les badges acquis restent même si vous réduisez un total.',
        ),
        invalid: text(
            'Check the chapter numbers. For a complete range, increase the total and clear the chapters.',
            'Vérifiez les chapitres. Pour une plage complète, augmentez le total et effacez les chapitres.',
        ),
        expired: text(
            'Your session expired. Copy your totals and chapters before reloading to sign in again. Reloading clears this draft.',
            'Votre session a expiré. Copiez vos totaux et vos chapitres avant de recharger la page pour vous reconnecter. Le brouillon sera effacé.',
        ),
        error: text(
            'Couldn’t confirm the save. Your entries are still here. Please retry.',
            'Enregistrement non confirmé. Vos saisies sont conservées. Veuillez réessayer.',
        ),
        none: text('No external readings for the included books.', 'Aucune lecture externe pour les livres inclus.'),
        removed: text('Removed', 'Supprimé'),
    };
}
