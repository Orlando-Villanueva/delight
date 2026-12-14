<template>
    <div class="mx-auto max-w-[44rem] space-y-4 sm:space-y-5 text-gray-900 dark:text-white"
        :class="{ 'lg:grid lg:max-w-[64rem] lg:grid-cols-[minmax(0,1fr)_15rem] lg:items-start lg:gap-x-6 lg:gap-y-5 lg:space-y-0': showActions }">
        <Head><title>{{ readerCopy.externalReading }}</title></Head>
        <header class="lg:col-span-2">
            <Link :replace="returnToWelcome" :href="returnToWelcome ? reader.urls.dashboard : reader.urls.settings + '#reading'" class="inline-flex min-h-11 items-center text-sm text-primary-700 hover:underline dark:text-primary-300"><span aria-hidden="true" class="mr-1">←</span>{{ returnToWelcome ? copy.welcome : readerCopy.settingsTitle }}</Link>
            <h1 ref="title" tabindex="-1" class="text-2xl font-bold outline-none">{{ reviewing ? copy.confirm : readerCopy.externalReading }}</h1>
            <p class="mt-2 text-sm leading-6 sm:text-base text-gray-600 dark:text-gray-300">{{ copy.help }}</p>
        </header>
        <form v-if="changingBooks" class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 sm:p-6 dark:border-gray-700 dark:bg-gray-800" @submit.prevent="saveCollection">
            <h2 class="text-lg font-semibold">{{ readerCopy.bibleCollection }} · {{ readerCopy.selectedBooks(includeExtra ? 73 : 66) }}</h2>
            <p class="text-sm">{{ copy.collectionHelp }}</p>
            <label class="flex min-h-11 cursor-pointer items-center gap-3 font-medium">
                <input ref="collectionToggle" v-model="includeExtra" :disabled="saving" type="checkbox" aria-describedby="collection-help" class="size-5 shrink-0 rounded accent-primary-600" />
                {{ readerCopy.includeDeuterocanonical }}
            </label>
            <p id="collection-help" class="text-sm leading-6 text-gray-600 dark:text-gray-300">{{ readerCopy.deuterocanonicalHelp }}</p>
            <p v-if="reader.includeDeuterocanonical && !includeExtra" class="text-sm">{{ copy.pausePlan }}</p>
            <p v-if="error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ error }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" :disabled="saving" class="min-h-11 px-3 underline" @click="toggleCollection(false)">{{ readerCopy.cancel }}</button>
                <button type="submit" :disabled="saving || !collectionDirty" class="min-h-11 rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700 disabled:opacity-50">{{ copy.saveBooks }}</button>
            </div>
        </form>
        <template v-else-if="step === 'start' || step === 'shortcut'">
            <section class="space-y-4 rounded-xl border border-gray-200 bg-white p-4 sm:p-6 dark:border-gray-700 dark:bg-gray-800">
                <div role="group" aria-labelledby="collection-summary" class="border-b border-gray-200 pb-4 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <ReadingActionIcon icon="book" class="hidden sm:block" />
                        <div id="collection-summary">
                            <p class="font-semibold">{{ readerCopy.selectedBooks(bookCount) }}</p>
                            <p class="text-xs text-gray-600 sm:text-sm dark:text-gray-300">{{ copy.collection(reader.includeDeuterocanonical) }}</p>
                        </div>
                        <button v-if="returnToWelcome" ref="changeBooks" type="button" class="ml-auto min-h-11 shrink-0 text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300" @click="toggleCollection(true)">{{ copy.changeBooks }}</button>
                        <Link v-else :href="reader.urls.settings + '#bible-collection'" class="ml-auto inline-flex min-h-11 shrink-0 items-center text-sm font-semibold text-primary-700 hover:underline dark:text-primary-300">{{ copy.changeBooks }}</Link>
                    </div>
                </div>
                <template v-if="step === 'start'">
                    <h2 class="text-lg font-semibold">{{ copy.entryQuestion }}</h2>
                    <button v-for="path in paths" :key="path.step" type="button"
                        class="flex w-full items-center justify-between gap-3 rounded-xl border border-gray-300 p-4 text-left hover:border-primary-500 focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-gray-600 dark:hover:border-primary-300"
                        @click="changeStep(path.step)">
                        <span>
                            <span class="block font-semibold">{{ path.label }}</span>
                            <span class="mt-1 block text-sm text-gray-600 dark:text-gray-300">{{ path.help }}</span>
                        </span>
                        <span aria-hidden="true" class="text-xl text-primary-700 dark:text-primary-300">›</span>
                    </button>
                </template>
                <form v-else class="space-y-4" @submit.prevent="apply">
                    <fieldset aria-describedby="effect">
                        <legend class="mb-3 font-bold sm:text-lg">{{ copy.question }}</legend>
                        <div class="grid grid-cols-4 gap-1.5 sm:gap-3">
                            <label v-for="option in options" :key="option" class="relative cursor-pointer">
                                <input v-model="choice" type="radio" name="bible-total" :value="option" class="peer sr-only" />
                                <span class="flex min-h-12 items-center justify-center rounded-lg border border-gray-300 text-sm font-semibold peer-checked:border-primary-600 peer-checked:bg-primary-600 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 sm:text-base dark:border-gray-600">{{ option === 'custom' ? copy.custom : option }}</span>
                            </label>
                        </div>
                        <label v-if="choice === 'custom'" class="mt-3 flex items-center gap-2 rounded-lg border border-gray-300 px-3 focus-within:border-primary-600 focus-within:ring-2 focus-within:ring-primary-300 dark:border-gray-600">
                            <input id="whole" v-model="custom" type="number" min="1" :max="maxTotal" required inputmode="numeric" class="min-h-12 w-20 flex-1 border-none bg-transparent font-semibold focus:outline-none focus:ring-0" />
                            <span class="text-right text-sm text-gray-600 dark:text-gray-300">{{ copy.customLabel }}</span>
                        </label>
                    </fieldset>
                    <div id="effect" class="rounded-lg bg-primary-50 p-3 text-sm sm:p-4 dark:bg-primary-900/30">
                        <p aria-live="polite" class="font-semibold text-primary-900 dark:text-primary-200">{{ whole && Number.isInteger(whole) && whole > 0 && whole <= maxTotal ? copy.minimum(whole, bookCount) : copy.customLabel + ' (1–' + maxTotal + ')' }}</p>
                        <p class="mt-1 text-gray-700 dark:text-gray-300">{{ copy.effect }}</p>
                    </div>
                    <button type="submit" class="min-h-12 w-full rounded-lg bg-primary-600 px-3 font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2">{{ copy.start }} <span aria-hidden="true">→</span></button>
                    <button type="button" class="min-h-11 w-full text-sm font-semibold text-primary-700 underline dark:text-primary-300" @click="changeStep('books')">{{ copy.individual }}</button>
                </form>
            </section>
            <p class="text-center text-sm text-gray-600 dark:text-gray-300">{{ copy.unsaved }}</p>
            <Link v-if="returnToWelcome" replace :href="reader.urls.dashboard" class="flex min-h-11 items-center justify-center text-sm underline">{{ copy.skip }}</Link>
        </template>
        <section v-else-if="step === 'books'" class="rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-gray-700 dark:bg-gray-800">
            <div class="flex flex-wrap items-center justify-between gap-x-3">
                <h2 class="text-lg font-semibold">{{ copy.totals }}</h2>
                <button type="button" class="min-h-11 text-sm font-semibold text-primary-700 underline dark:text-primary-300" @click="changeStep('shortcut')">{{ copy.shortcut }}</button>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300">{{ readerCopy.selectedBooks(bookCount) }} · {{ copy.collection(reader.includeDeuterocanonical) }}</p>
            <p class="my-2 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ copy.hint }}</p>
            <p v-if="reader.includeDeuterocanonical" class="mb-3 text-sm text-gray-600 dark:text-gray-300">{{ copy.extended }}</p>
            <input v-model="query" type="search" :placeholder="copy.search" :aria-label="copy.search" class="form-input mb-3 w-full rounded-lg" />
            <p v-if="!visible.length">{{ copy.empty }}</p>
            <div v-for="row in visible" :key="row.key" class="scroll-mb-28 border-t border-gray-200 py-3 dark:border-gray-700">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label :for="row.key" class="font-medium">{{ row.label }}</label>
                    <label class="flex items-center gap-2 text-sm">
                        {{ copy.total }}
                        <input :id="row.key" v-model="row.total" @change="row.baseline = row.total" type="number" min="0" :max="maxTotal" inputmode="numeric" :aria-label="row.label + ' · ' + copy.total" class="form-input w-24 rounded-lg" />
                    </label>
                </div>
                <PartialChapters v-if="row.section.end > row.section.start" v-model="row.input" :section="row.section" :label="row.label" :copy="copy" />
            </div>
        </section>
        <section v-else class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
            <p class="mb-4 text-sm leading-6">{{ copy.warning }}</p>
            <p v-if="!review.length">{{ copy.none }}</p>
            <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                <li v-for="row in review" :key="row.key" class="py-3">
                    <div class="flex justify-between gap-2 font-medium"><span>{{ row.label }}</span><span>{{ row.total || row.chapters.length ? copy.total + ' · ' + row.total : copy.removed }}</span></div>
                    <p v-if="row.chapters.length" class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ copy.partial }} · {{ row.chapters.join(', ') }}</p>
                </li>
            </ul>
        </section>
        <aside v-if="showActions" aria-labelledby="changes-panel-title"
            class="sticky top-6 hidden rounded-xl border border-gray-200 bg-white p-4 lg:block dark:border-gray-700 dark:bg-gray-800">
            <div class="mb-4 border-b border-gray-200 pb-4 dark:border-gray-700">
                <h2 id="changes-panel-title" class="font-semibold">{{ copy.yourChanges }}</h2>
                <p class="mt-1 text-sm leading-5 text-gray-600 dark:text-gray-300" aria-live="polite">
                    {{ summary.books ? copy.booksEdited(summary.books) : copy.noChanges }}
                    <template v-if="summary.chaptersAdded"> · {{ copy.chaptersAdded(summary.chaptersAdded) }}</template>
                </p>
            </div>
            <p v-if="error" role="alert" class="mb-2 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
            <button type="button" :disabled="saving" class="min-h-11 w-full rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700 disabled:opacity-50" @click="reviewing ? save() : prepare()">{{ reviewing ? copy.save : copy.review }}</button>
            <button v-if="reviewing" type="button" :disabled="saving" class="mt-1 min-h-11 w-full text-sm underline underline-offset-4 disabled:opacity-50" @click="changeStep('books')">{{ copy.edit }}</button>
            <Link v-else-if="returnToWelcome" replace :href="reader.urls.dashboard" class="mt-1 flex min-h-11 items-center justify-center text-sm underline underline-offset-4">{{ copy.skip }}</Link>
        </aside>
        <footer v-if="showActions" class="sticky bottom-0 rounded-xl border border-gray-200 bg-white p-3 lg:hidden dark:border-gray-700 dark:bg-gray-800">
            <p v-if="error" role="alert" class="mb-2 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <Link v-if="returnToWelcome && !reviewing" replace :href="reader.urls.dashboard" class="mr-auto inline-flex min-h-11 items-center text-sm underline underline-offset-4">{{ copy.skip }}</Link>
                <button v-if="reviewing" :disabled="saving" class="min-h-11 px-3 underline" @click="changeStep('books')">{{ copy.edit }}</button>
                <button :disabled="saving" class="min-h-11 rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700 disabled:opacity-50" @click="reviewing ? save() : prepare()">{{ reviewing ? copy.save : copy.review }}</button>
            </div>
        </footer>
    </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { applyWholeBibleMinimum, externalReadingCopy, parseChapters, summarizeReadingChanges, type Section } from '@/external-reading';
import PartialChapters from '@/components/PartialChapters.vue';
import ReadingActionIcon from '@/components/ReadingActionIcon.vue';
import { useLeaveWarning } from '@/useLeaveWarning';
import { useReaderCopy } from '@/reader-copy';
import type { ReaderPageProps } from '@/reader-types';

const { sections, revision, maxTotal, returnToWelcome } = defineProps<{ returnToWelcome: boolean; sections: Record<string, Section>; revision: string; maxTotal: number }>();
const reader = usePage<ReaderPageProps>().props.reader;
const readerCopy = useReaderCopy();
const copy = externalReadingCopy(reader.locale);
const rows = ref(Object.entries(sections).map(([key, section]) => ({
    key, section, total: section.total, baseline: section.total, input: section.chapters.join(', '),
    label: section.start > 1 || sections[key.split(':')[0] + ':' + (section.end + 1)]
        ? section.name + ' ' + section.start + '–' + section.end : section.name,
})));
const bookCount = rows.value.filter(row => row.section.start === 1).length;
const query = ref('');
const visible = computed(() => rows.value.filter(row => row.label.toLowerCase().includes(query.value.trim().toLowerCase())));
const options = [1, 2, 3, 'custom'] as const;
const initial = Math.max(1, Math.min(...rows.value.map(row => row.total)));
const choice = ref<number | 'custom'>(initial > 3 ? 'custom' : initial);
const custom = ref<number | ''>(initial > 3 ? initial : '');
const whole = computed(() => choice.value === 'custom' ? custom.value : choice.value);
type Step = 'start' | 'shortcut' | 'books' | 'review';
const paths = [
    { step: 'books', label: copy.booksPath, help: copy.booksHelp },
    { step: 'shortcut', label: copy.wholePath, help: copy.wholeHelp },
] as const;
const step = ref<Step>(rows.value.some(row => row.total || row.input) ? 'books' : 'start');
const reviewing = computed(() => step.value === 'review');
const saving = ref(false);
const title = ref<HTMLElement>();
const error = ref('');
const entries = ref<Record<string, { total: number; chapters: number[] }>>({});
const review = computed(() => rows.value.map(row => ({ ...row, ...entries.value[row.key] }))
    .filter(row => row.total || row.chapters.length || row.section.total || row.section.chapters.length));

const changingBooks = ref(false);
const editingBooks = computed(() => !changingBooks.value && step.value === 'books');
const showActions = computed(() => editingBooks.value || reviewing.value);
const summary = computed(() => summarizeReadingChanges(rows.value));
const includeExtra = ref(reader.includeDeuterocanonical);
const collectionDirty = computed(() => changingBooks.value && includeExtra.value !== reader.includeDeuterocanonical);
const collectionToggle = ref<HTMLInputElement>();
const changeBooks = ref<HTMLButtonElement>();
const draftDirty = computed(() => rows.value.some(row => row.total !== row.section.total || row.input !== row.section.chapters.join(', ')));

let active = true;
let saved = false;
onBeforeUnmount(() => { active = false; });

onMounted(() => {
    if (returnToWelcome) title.value?.focus({ preventScroll: true });
});

useLeaveWarning(() => !saved && (draftDirty.value || collectionDirty.value || saving.value), copy.discard);

async function toggleCollection(open: boolean) {
    error.value = '';
    changingBooks.value = open;
    includeExtra.value = reader.includeDeuterocanonical;
    await nextTick();
    (open ? collectionToggle : changeBooks).value?.focus();
}

function saveCollection() {
    if (!collectionDirty.value) return;
    if ((draftDirty.value || whole.value !== initial) && !window.confirm(copy.discardForBooks)) return;
    void save('collection');
}

function apply() {
    if (!whole.value) return;
    applyWholeBibleMinimum(rows.value, whole.value);
    void changeStep('books');
}

async function changeStep(value: Step) {
    error.value = '';
    query.value = '';
    step.value = value;
    await nextTick();
    title.value?.focus();
    if (returnToWelcome) window.scrollTo(0, 0);
    else title.value?.closest('main')?.scrollTo(0, 0);
}

function prepare() {
    for (const row of rows.value) {
        const chapters = parseChapters(row.input, row.section);
        if (!Number.isInteger(row.total) || row.total < 0 || row.total > maxTotal || !chapters || chapters.length === row.section.end - row.section.start + 1) {
            query.value = row.label;
            error.value = row.label + ' · ' + (!chapters || chapters.length === row.section.end - row.section.start + 1 ? copy.invalid : copy.total + ' 0–' + maxTotal);
            nextTick(() => document.getElementById(row.key)?.focus());
            return;
        }
        entries.value[row.key] = { total: row.total, chapters };
    }
    void changeStep('review');
}

async function submitUpdate(collectionOnly: boolean): Promise<string | null> {
    const response = await fetch(collectionOnly ? reader.urls.settings : reader.urls.externalReading, {
        method: collectionOnly ? 'PATCH' : 'PUT',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': reader.csrfToken },
        body: JSON.stringify(collectionOnly ? { include_deuterocanonical: includeExtra.value } : { revision, entries: entries.value }),
    });
    if (response.redirected || [401, 419].includes(response.status)) return copy.expired;
    if (response.status === 422) return (await response.json()).message || copy.error;
    if (!collectionOnly) return response.status === 204 ? null : copy.error;
    if (response.status !== 200) return copy.error;
    const result = await response.json();
    return result.include_deuterocanonical === includeExtra.value ? null : copy.error;
}

async function save(target: 'collection' | 'reading' = 'reading') {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const failure = await submitUpdate(target === 'collection');
        if (!active) return;
        if (failure) {
            error.value = failure;
            return;
        }
        saved = true;
        if (target === 'collection') window.location.reload();
        else window.location.replace(returnToWelcome ? reader.urls.dashboard : reader.urls.dashboard + '#book-progress');
    } catch {
        if (active) error.value = copy.error;
    } finally {
        if (active && !saved) saving.value = false;
    }
}
</script>
