<template>
    <form ref="form" class="space-y-6" :aria-busy="saving" @focusin="scheduleFieldVisibilityCheck" @submit.prevent="submit">
        <fieldset class="m-0 min-w-0 space-y-6 border-0 p-0" :disabled="saving">
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 dark:text-gray-300">{{ messages.when }}</legend>
                <div data-date-read-segmented-control class="grid grid-cols-2 overflow-hidden rounded-lg border border-gray-300 bg-white dark:border-gray-600 dark:bg-gray-700">
                    <div v-for="day in (['today', 'yesterday'] as const)" :key="day" class="flex items-center" :class="day === 'yesterday' ? 'border-l border-gray-300 dark:border-gray-600' : ''">
                        <input :id="day" v-model="values.date_read" type="radio" name="date_read" :value="dates[day]" class="peer sr-only" :aria-invalid="Boolean(errors.date_read)" :aria-describedby="errors.date_read ? 'date_read-error' : undefined">
                        <label :for="day" class="flex w-full cursor-pointer items-center justify-center bg-transparent px-3 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-50 peer-checked:bg-primary-50 peer-checked:text-primary-700 peer-checked:hover:bg-primary-50 peer-focus-visible:relative peer-focus-visible:z-10 peer-focus-visible:outline-none peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500 peer-focus-visible:ring-inset dark:text-gray-200 dark:hover:bg-gray-600 dark:peer-checked:bg-primary-900/30 dark:peer-checked:text-primary-300 dark:peer-checked:hover:bg-primary-900/30">{{ messages[day] }}</label>
                    </div>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ messages.date_help }}</p>
                <p v-if="errors.date_read" id="date_read-error" class="form-error" role="alert">{{ errors.date_read[0] }}</p>
            </fieldset>

            <div class="space-y-3">
                <label for="book_id" class="form-label">{{ messages.book }}</label>
                <div class="relative flex" @click.capture="pointerFocus = $event.detail > 0" @keydown.capture="pointerFocus = false" @keydown.esc.prevent="closeMenu(true)" @focusout="collectionFocusOut">
                    <!-- WebKit can blur the focused option on mouse down, closing the menu before click. -->
                    <button id="testament-button" ref="collectionButton" type="button" aria-controls="testament-dropdown" :aria-expanded="menuOpen" class="z-10 inline-flex shrink-0 items-center rounded-s-lg border border-gray-300 bg-white px-4 py-2 text-center text-sm font-medium text-gray-700 hover:bg-gray-50 outline-none dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600" :class="{ 'focus-visible:outline-2 focus-visible:outline-solid focus-visible:-outline-offset-2 focus-visible:outline-primary-500 dark:focus-visible:outline-primary-400': !pointerFocus }" @mousedown.left.prevent @click="menuOpen ? closeMenu(true) : openMenu()" @keydown.down.prevent="openMenu">
                        <span>{{ messages.collections[collection] }}</span>
                        <svg class="ms-2.5 h-2.5 w-2.5" aria-hidden="true" fill="none" viewBox="0 0 10 6"><path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m1 1 4 4 4-4" /></svg>
                    </button>
                    <div v-if="menuOpen" id="testament-dropdown" ref="collectionMenu" class="absolute start-0 top-full z-30 mt-1 w-52 divide-y divide-gray-100 rounded-lg bg-white py-2 shadow dark:divide-gray-600 dark:bg-gray-700" @mousedown.left.prevent @keydown="menuKeys">
                        <button v-for="[key, label] in collections" :key="key" type="button" class="inline-flex w-full px-4 py-2 text-sm text-gray-700 outline-none hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-600" :class="{ 'focus-visible:outline-2 focus-visible:outline-solid focus-visible:-outline-offset-2 focus-visible:outline-primary-500 dark:focus-visible:outline-primary-400': !pointerFocus }" @click="chooseCollection(key)">{{ label }}</button>
                    </div>
                    <div class="relative min-w-0 flex-1 focus-within:z-20">
                        <select id="book_id" v-model="values.book_id" name="book_id" required class="form-input -ml-px w-full rounded-s-none shadow-none" :aria-label="messages.book_label" :aria-invalid="Boolean(errors.book_id)" :aria-describedby="errors.book_id ? 'book_id-error' : undefined">
                            <option value="">{{ messages.select_book }}</option>
                            <option v-if="bookUnavailable" :value="values.book_id">{{ copy.unavailableBook }}</option>
                            <option v-for="book in visibleBooks" :key="book.id" :value="String(book.id)">{{ book.name }}</option>
                        </select>
                    </div>
                </div>
                <output v-if="bookUnavailable" class="block text-sm text-gray-600 dark:text-gray-400">{{ copy.unavailableBookHelp }}</output>
                <div v-if="recentBooks.length" data-recent-books class="recent-books-rail -mt-1 flex max-w-full items-center gap-2 overflow-x-auto py-1 [-webkit-overflow-scrolling:touch]" :class="{ 'is-scrolling': isScrolling }" @scroll.passive="recentScroll">
                    <p id="recent-books-label" class="shrink-0 text-xs font-medium text-gray-500 dark:text-gray-400">{{ messages.recent }}</p>
                    <div class="flex min-w-0 flex-nowrap gap-2" role="group" aria-labelledby="recent-books-label">
                        <button v-for="book in recentBooks" :key="book.id" type="button" :data-recent-book-suggestion="book.id" :aria-pressed="selectedBook?.id === book.id" class="inline-flex min-h-9 max-w-[11rem] shrink-0 items-center rounded-full border px-2.5 py-1 text-left text-xs font-medium transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:focus-visible:ring-primary-400 dark:focus-visible:ring-offset-gray-900" :class="selectedBook?.id === book.id ? 'border-gray-200 bg-primary-50 text-primary-700 hover:bg-primary-100 dark:border-gray-700 dark:bg-primary-900/40 dark:text-primary-300 dark:hover:bg-primary-900/60' : 'border-gray-200 bg-gray-50 text-gray-700 hover:border-gray-300 hover:bg-gray-100 hover:text-gray-900 dark:border-gray-700 dark:bg-gray-800/80 dark:text-gray-300 dark:hover:border-gray-600 dark:hover:bg-gray-700 dark:hover:text-gray-100'" @click="selectRecent(book)">
                            <span class="truncate">{{ book.name }}</span>
                        </button>
                    </div>
                </div>
                <p v-if="errors.book_id" id="book_id-error" class="form-error" role="alert">{{ errors.book_id[0] }}</p>
            </div>

            <div>
                <div class="grid grid-cols-2 gap-4">
                    <div v-for="field in ['start_chapter', 'end_chapter']" :key="field">
                        <label :for="field" class="form-label">{{ field === 'start_chapter' ? messages.start : messages.end }}</label>
                        <input :id="field" v-model="values[field]" :name="field" type="text" inputmode="numeric" pattern="[0-9]*" class="form-input" :required="field === 'start_chapter'" :placeholder="selectedBook ? (field === 'start_chapter' ? '1' : String(selectedBook.chapters)) : (field === 'start_chapter' ? messages.start_placeholder : messages.end_placeholder)" :aria-invalid="Boolean(chapterFieldError(field) || rangeErrors.length)" :aria-describedby="chapterDescription(field)">
                        <p v-if="chapterFieldError(field)" :id="`${field}-error`" class="form-error" role="alert">{{ chapterFieldError(field)?.[0] }}</p>
                    </div>
                </div>
                <p v-if="rangeErrors.length" id="chapter-range-error" class="form-error mt-2" role="alert">{{ rangeErrors[0] }}</p>
                <p v-if="chapterNote" class="mt-2 text-sm text-gray-500 dark:text-gray-400">{{ chapterNote }}</p>
            </div>

            <div class="space-y-3">
                <button v-if="!notesOpen" type="button" class="inline-flex items-center gap-2 text-sm font-medium text-primary-600 transition hover:text-primary-700 dark:text-primary-400 dark:hover:text-primary-300" @click="notesOpen = true; nextTick(() => form?.querySelector<HTMLTextAreaElement>('#notes_text')?.focus())"><span aria-hidden="true">+</span>{{ messages.add_note }}</button>
                <div v-show="notesOpen" class="space-y-1">
                    <div class="flex items-center justify-between gap-3">
                        <label for="notes_text" class="form-label">{{ messages.note }}</label>
                        <div class="flex items-center gap-3">
                            <span class="text-xs font-medium text-gray-500 tabular-nums dark:text-gray-400">{{ values.notes_text.length }}/1000</span>
                            <button ref="expandNoteButton" type="button" class="inline-flex min-h-11 items-center rounded-lg px-2 text-sm font-medium text-primary-700 hover:bg-primary-50 focus-visible:outline-2 focus-visible:outline-primary-500 dark:text-primary-300 dark:hover:bg-gray-700" @click="noteExpanded = true">{{ copy.expand }}</button>
                        </div>
                    </div>
                    <textarea id="notes_text" v-model="values.notes_text" name="notes_text" rows="3" maxlength="1000" class="form-input resize-y" :placeholder="messages.note_placeholder" :aria-invalid="Boolean(errors.notes_text)" :aria-describedby="errors.notes_text ? 'notes_text-error' : undefined"></textarea>
                    <p v-if="errors.notes_text" id="notes_text-error" class="form-error" role="alert">{{ errors.notes_text[0] }}</p>
                </div>
            </div>

            <div class="pt-0">
                <button type="submit" class="btn btn-accent min-h-12 w-full px-6 py-3 text-base font-medium shadow-sm disabled:cursor-wait disabled:opacity-60 sm:w-auto" :disabled="saving || uncertain">{{ saving ? messages.saving : messages.save }}</button>
            </div>
        </fieldset>
        <div v-if="notice" role="alert" class="space-y-3">
            <p class="form-error">{{ notice }}</p>
            <template v-if="uncertain">
                <a :href="config.historyUrl" target="_blank" rel="noopener" class="text-sm text-primary-600 underline dark:text-primary-400">{{ messages.check_history }}</a>
                <button type="button" class="block text-sm text-primary-600 underline dark:text-primary-400" @click="allowRetry">{{ messages.retry_checked }}</button>
            </template>
        </div>
    </form>
    <ReadingNoteDialog v-if="noteExpanded" v-model="values.notes_text" :title="messages.note" :label="messages.note" :placeholder="messages.note_placeholder" :description="copy.noteDraftDescription" draft @close="closeNoteEditor" @submit="closeNoteEditor" />
    <ReadingCelebration v-if="celebration" :payload="celebration" :achievements-url="config.achievementsUrl" :badge-base-url="config.achievementBadgeBaseUrl" @close="closeCelebration" />
    <TransientNotice :message="success" :suspended="Boolean(celebration)" :dismiss-label="messages.dismiss_success" @dismiss="dismissSuccess" />
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { consumeReadingLogOutcome, initializeReadingLogForm, readingSuccessPresentation, readingValidationPresentation, setReadingLogUncertain, submitReadingLog, updateReadingLogDateContext, updateReadingLogSnapshot } from '@/components/reading-log-session.ts';
import ReadingCelebration from '@/components/ReadingCelebration.vue';
import TransientNotice from '@/components/TransientNotice.vue';
import ReadingNoteDialog from '@/components/ReadingNoteDialog.vue';
import type { BibleBook, ReadingCelebration as ReadingCelebrationPayload, ReadingFormConfig, ReadingOutcome, ReadingSession, ReadingValues } from '@/components/reading-log-types';
import { useReaderCopy } from '@/reader-copy';
import { isReadingBookAvailable, refreshReadingDates } from '@/reading-drafts';
import type { ReaderPageProps } from '@/reader-types';
import { usePage } from '@inertiajs/vue3';

const { config, session } = defineProps<{ config: ReadingFormConfig; session: ReadingSession }>();
const emit = defineEmits<{ leaveWarning: [needed: boolean] }>();
const messages = computed(() => config.messages);
const copy = useReaderCopy();
const page = usePage<ReaderPageProps>();

const initialForm = initializeReadingLogForm(session, config);
const form = ref<HTMLFormElement | null>(null);
const collectionButton = ref<HTMLButtonElement | null>(null);
const collectionMenu = ref<HTMLDivElement | null>(null);
const menuOpen = ref(false);
const pointerFocus = ref(false);
const books = ref(config.books);
const recentBooks = ref(config.recentBooks);
const dates = ref(initialForm.dates);
watch(() => config, (confirmed) => {
    books.value = confirmed.books;
    recentBooks.value = confirmed.recentBooks;
    if (!session.pending && !session.uncertain) {
        refreshReadingDates(session, confirmed.dates, page.props.reader.readingTimezone);
        dates.value = { ...confirmed.dates };
        values.date_read = session.snapshot.values.date_read;
        errors.value = confirmed.errors;
        errorScopes.value = confirmed.errorScopes;
    }
});
const values = reactive({ ...initialForm.values });
const collection = ref(books.value.find((book) => String(book.id) === String(values.book_id))?.testament ?? session.snapshot.collection);
const notesOpen = ref(session.snapshot.notesOpen || Boolean(values.notes_text));
const noteExpanded = ref(false);
const expandNoteButton = ref<HTMLButtonElement | null>(null);

async function closeNoteEditor() {
    noteExpanded.value = false;
    await nextTick();
    expandNoteButton.value?.focus();
}
const errors = ref(config.errors);
const errorScopes = ref(config.errorScopes ?? {});
const rangeErrors = computed(() => errorScopes.value.start_chapter === 'chapter_range' ? (errors.value.start_chapter ?? []) : []);
const chapterFieldError = (field: keyof ReadingValues) => field === 'start_chapter' && rangeErrors.value.length ? null : errors.value[field];

function chapterDescription(field: keyof ReadingValues) {
    return [chapterFieldError(field) ? `${field}-error` : '', rangeErrors.value.length ? 'chapter-range-error' : ''].filter(Boolean).join(' ') || undefined;
}
const saving = ref(Boolean(session.pending));
const success = ref(config.successMessage);
const celebration = ref<ReadingCelebrationPayload | null>(null);
const notice = ref(session.uncertain ? messages.value.uncertain_error : '');
const uncertain = ref(session.uncertain);
const isScrolling = ref(false);
const needsLeaveWarning = computed(() => saving.value || uncertain.value || Boolean(values.book_id || values.start_chapter || values.end_chapter || values.notes_text || values.date_read !== dates.value.today));

watch(needsLeaveWarning, needed => emit('leaveWarning', needed), { immediate: true });
let scrollTimer: ReturnType<typeof setTimeout> | undefined;
let active = true;

const collections = computed(() => Object.entries(messages.value.collections).filter(([key]) => books.value.some((book) => book.testament === key)));
const visibleBooks = computed(() => books.value.filter((book) => book.testament === collection.value));
const selectedBook = computed(() => books.value.find((book) => String(book.id) === String(values.book_id)));
const bookUnavailable = computed(() => Boolean(values.book_id) && !isReadingBookAvailable(values.book_id, books.value));
const chapterNote = computed(() => {
    if (selectedBook.value?.id === 17 && selectedBook.value.chapters === 16) return messages.value.chapter_notes.esther_additions;
    if (selectedBook.value?.id === 27 && selectedBook.value.chapters === 14) return messages.value.chapter_notes.daniel_additions;
    return '';
});

function snapshot() {
    // A pending save owns the submitted snapshot until its result settles.
    if (!session.pending) updateReadingLogSnapshot(session, { values: { ...values }, collection: collection.value, notesOpen: notesOpen.value });
}

watch([values, collection, notesOpen], snapshot, { deep: true, flush: 'sync' });

function closeMenu(focus = false) {
    menuOpen.value = false;
    if (focus) collectionButton.value?.focus();
}

function chooseCollection(key: string) {
    collection.value = key;
    // Keep the submitted ID consistent with the visibly selected book.
    if (!visibleBooks.value.some((book) => String(book.id) === String(values.book_id))) values.book_id = '';
    closeMenu(true);
}

function selectRecent(book: BibleBook) {
    collection.value = book.testament;
    values.book_id = String(book.id);
}

async function openMenu() {
    menuOpen.value = true;
    await nextTick();
    collectionMenu.value?.querySelector('button')?.focus();
}

function menuKeys(event: KeyboardEvent) {
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    if (!collectionMenu.value) return;
    const buttons = [...collectionMenu.value.querySelectorAll('button')];
    const current = buttons.findIndex(button => button === document.activeElement);
    const index = event.key === 'Home' ? 0 : event.key === 'End' ? buttons.length - 1
        : (current + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length;
    buttons[index]?.focus();
}

function collectionFocusOut(event: FocusEvent) {
    if (!(event.currentTarget instanceof HTMLElement) || !(event.relatedTarget instanceof Node) || !event.currentTarget.contains(event.relatedTarget)) {
        pointerFocus.value = false;
        closeMenu();
    }
}

function outsideClick(event: MouseEvent) {
    if (event.target instanceof Node && !collectionMenu.value?.contains(event.target) && !collectionButton.value?.contains(event.target)) closeMenu();
}

function recentScroll() {
    isScrolling.value = true;
    clearTimeout(scrollTimer);
    scrollTimer = setTimeout(() => { isScrolling.value = false; }, 700);
}

function handleSuccess(outcome: Extract<ReadingOutcome, { kind: 'success' }>) {
    const data = outcome.data;
    const currentContext = {
        userId: page.props.reader.user.id,
        locale: config.locale,
        timeZone: page.props.reader.readingTimezone,
        includeDeuterocanonical: page.props.reader.includeDeuterocanonical,
    };
    const presentation = readingSuccessPresentation(outcome, currentContext, {
        books: config.books,
        recentBooks: config.recentBooks,
        dates: dates.value,
        values: config.values,
    });
    books.value = presentation.books;
    recentBooks.value = presentation.recentBooks;
    dates.value = { ...presentation.dates };
    Object.assign(values, presentation.values);
    collection.value = 'old';
    notesOpen.value = false;
    errors.value = {};
    errorScopes.value = {};
    notice.value = '';
    uncertain.value = false;
    celebration.value = presentation.current && (data.celebration.earned.length || data.celebration.record) ? presentation.celebration : null;
    const submitted = outcome.submission.submittedValues;
    const latestDates = presentation.dates;
    const dateLabel = new Intl.DateTimeFormat(config.locale ?? 'en', {
        month: 'short', day: 'numeric', timeZone: 'UTC',
    }).format(new Date(`${submitted.date_read}T12:00:00Z`));
    success.value = presentation.reference ? messages.value.saved.replace(':passage', presentation.reference).replace(':date', dateLabel) : copy.value.readingSaved;
    updateReadingLogDateContext(session, latestDates, currentContext.timeZone);
    snapshot();
}

async function handleValidation(outcome: Extract<ReadingOutcome, { kind: 'validation' }>) {
    const refreshedForm = initializeReadingLogForm(session, { dates: dates.value });
    dates.value = refreshedForm.dates;
    values.date_read = refreshedForm.values.date_read;
    const presentation = readingValidationPresentation(outcome, config.locale, copy.value.validationRetry);
    errors.value = presentation.errors;
    errorScopes.value = presentation.errorScopes;
    if (errors.value.notes_text) notesOpen.value = true;
    notice.value = presentation.notice;
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function handleOutcome(pending: Promise<ReadingOutcome>) {
    const settledOutcome = await pending;
    if (!active) return;
    const outcome = consumeReadingLogOutcome(session) ?? settledOutcome;
    saving.value = false;
    if (outcome.kind === 'success') {
        handleSuccess(outcome);
    } else if (outcome.kind === 'validation') {
        await handleValidation(outcome);
    } else {
        uncertain.value = outcome.kind === 'uncertain';
        if (outcome.kind === 'session') notice.value = messages.value.session_error;
        else notice.value = uncertain.value ? messages.value.uncertain_error : messages.value.request_error;
    }
}

async function submit() {
    if (saving.value || uncertain.value) return;
    snapshot();
    saving.value = true;
    errors.value = {};
    errorScopes.value = {};
    notice.value = '';
    success.value = '';
    await handleOutcome(submitReadingLog(session, values, {
        url: config.submitUrl, csrfToken: config.csrfToken,
        context: {
            userId: page.props.reader.user.id,
            locale: config.locale,
            timeZone: page.props.reader.readingTimezone,
            includeDeuterocanonical: page.props.reader.includeDeuterocanonical,
        },
        onSaved: () => document.body.dispatchEvent(new CustomEvent('readingLogAdded', { bubbles: true })),
    }));
}

async function dismissSuccess(restoreFocus: boolean) {
    success.value = '';
    if (restoreFocus) {
        await nextTick();
        form.value?.querySelector<HTMLButtonElement>('button[type="submit"]')?.focus();
    }
}

async function closeCelebration() {
    celebration.value = null;
    await nextTick();
    form.value?.querySelector<HTMLButtonElement>('button[type="submit"]')?.focus();
}

function allowRetry() {
    setReadingLogUncertain(session, false);
    uncertain.value = false;
    notice.value = '';
}

let scrollRegionObserver: ResizeObserver | undefined;
let fieldVisibilityTimer: ReturnType<typeof setTimeout> | undefined;

function focusedReadingField() {
    const field = document.activeElement;
    if (field instanceof HTMLElement && form.value?.contains(field) && field.matches('#start_chapter, #end_chapter, #notes_text')) return field;
}

function scheduleFieldVisibilityCheck() {
    if (!focusedReadingField()) return;

    // Recheck after the keyboard animation in case the browser pans late.
    clearTimeout(fieldVisibilityTimer);
    fieldVisibilityTimer = setTimeout(() => {
        fieldVisibilityTimer = undefined;
        keepFocusedFieldVisible();
    }, 450);
}

function checkFieldDuringViewportPan() {
    if (fieldVisibilityTimer !== undefined) keepFocusedFieldVisible();
}

function keepFocusedFieldVisible() {
    const viewport = window.visualViewport;
    if (viewport && viewport.scale !== 1) return;

    const field = focusedReadingField();
    const scrollRegion = field?.closest<HTMLElement>('main[scroll-region]');
    if (!field || !scrollRegion) return;

    const region = scrollRegion.getBoundingClientRect();
    const bounds = field.getBoundingClientRect();
    const viewportTop = viewport?.offsetTop ?? 0;
    const viewportBottom = viewportTop + (viewport?.height ?? window.innerHeight);
    const visibleTop = Math.max(region.top, viewportTop);
    const visibleBottom = Math.min(region.bottom - parseFloat(getComputedStyle(scrollRegion).paddingBottom), viewportBottom);
    if (visibleBottom <= visibleTop || (bounds.top >= visibleTop && bounds.bottom <= visibleBottom)) return;

    // Brave can shrink the reader after it has already scrolled to the focused field.
    scrollRegion.scrollBy({ top: (bounds.top + bounds.bottom - visibleTop - visibleBottom) / 2, behavior: 'instant' });
}

onMounted(() => {
    document.addEventListener('click', outsideClick);
    window.addEventListener('resize', keepFocusedFieldVisible);
    window.visualViewport?.addEventListener('resize', keepFocusedFieldVisible);
    window.visualViewport?.addEventListener('scroll', checkFieldDuringViewportPan);
    const scrollRegion = form.value?.closest('main[scroll-region]');
    if (scrollRegion) {
        scrollRegionObserver = new ResizeObserver(keepFocusedFieldVisible);
        scrollRegionObserver.observe(scrollRegion);
    }
    if (session.pending) void handleOutcome(session.pending);
    else if (session.outcome) void handleOutcome(Promise.resolve(session.outcome));
});

onBeforeUnmount(() => {
    active = false;
    snapshot();
    clearTimeout(scrollTimer);
    clearTimeout(fieldVisibilityTimer);
    scrollRegionObserver?.disconnect();
    document.removeEventListener('click', outsideClick);
    window.removeEventListener('resize', keepFocusedFieldVisible);
    window.visualViewport?.removeEventListener('resize', keepFocusedFieldVisible);
    window.visualViewport?.removeEventListener('scroll', checkFieldDuringViewportPan);
});
</script>
