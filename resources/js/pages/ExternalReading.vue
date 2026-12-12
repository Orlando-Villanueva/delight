<template>
    <div class="mx-auto max-w-3xl space-y-5 text-gray-900 dark:text-white">
        <Head :title="readerCopy.externalReading" />
        <header>
            <Link :href="reader.urls.dashboard" class="inline-flex min-h-11 items-center text-sm text-primary-700 hover:underline dark:text-primary-300"><span aria-hidden="true" class="mr-1">←</span>{{ returnToWelcome ? copy.welcome : copy.cancel }}</Link>
            <h1 ref="title" tabindex="-1" class="text-2xl font-bold outline-none">{{ reviewing ? copy.confirm : readerCopy.externalReading }}</h1>
            <p class="mt-2 leading-6 text-gray-600 dark:text-gray-300">{{ copy.help }}</p>
        </header>
        <template v-if="!reviewing">
            <form class="rounded-xl border border-primary-200 bg-primary-50 p-4 sm:p-5 dark:border-primary-800 dark:bg-primary-900/20" @submit.prevent="apply">
                <h2 id="shortcut" class="font-semibold">{{ copy.shortcut }}</h2>
                <p id="effect" class="my-2 text-sm leading-6">{{ copy.effect(bookCount) }}</p>
                <div v-if="returnToWelcome" class="mb-2 text-sm">
                    <label class="flex min-h-11 cursor-pointer items-center gap-3 font-medium">
                        <input v-model="confirmed" type="checkbox" required class="size-5 shrink-0 rounded accent-primary-600" />
                        {{ copy.confirmBooks(bookCount, reader.includeDeuterocanonical) }}
                    </label>
                    <Link :href="reader.urls.settings" class="inline-flex min-h-11 items-center text-primary-700 underline underline-offset-4 dark:text-primary-300">{{ copy.changeBooks }}</Link>
                </div>
                <fieldset aria-labelledby="shortcut" aria-describedby="effect" class="mb-3 grid grid-cols-4 gap-2 sm:hidden">
                    <label v-for="option in options" :key="option" class="cursor-pointer">
                        <input v-model="choice" type="radio" name="bible-total" :value="option" class="peer sr-only" @change="applied = false" />
                        <span class="flex min-h-11 items-center justify-center rounded-lg border border-gray-300 bg-white text-sm font-semibold peer-checked:border-primary-600 peer-checked:bg-primary-600 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 dark:border-gray-600 dark:bg-gray-800 dark:peer-checked:bg-primary-600">{{ option === 'custom' ? copy.custom : option }}</span>
                    </label>
                </fieldset>
                <div class="flex flex-wrap gap-2">
                    <input id="whole" v-model="whole" type="number" min="1" :max="maxTotal" required inputmode="numeric" aria-labelledby="shortcut" aria-describedby="effect" class="form-input w-24 rounded-lg" :class="{ 'hidden sm:block': choice !== 'custom' }" @input="applied = false" />
                    <button class="min-h-11 rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700">{{ copy.apply }}</button>
                </div>
                <p role="status" class="mt-1 text-sm">{{ applied ? copy.applied : '' }}</p>
            </form>
            <section class="rounded-xl border border-gray-200 bg-white p-4 sm:p-5 dark:border-gray-700 dark:bg-gray-800">
                <h2 class="text-lg font-semibold">{{ copy.totals }}</h2>
                <p class="my-2 text-sm leading-6 text-gray-600 dark:text-gray-300">{{ copy.hint }}</p>
                <p v-if="reader.includeDeuterocanonical" class="mb-3 text-sm text-gray-600 dark:text-gray-300">{{ copy.extended }}</p>
                <input v-model="query" type="search" :placeholder="copy.search" :aria-label="copy.search" class="form-input mb-3 w-full rounded-lg" />
                <p v-if="!visible.length">{{ copy.empty }}</p>
                <div v-for="row in visible" :key="row.key" class="scroll-mb-28 border-t border-gray-200 py-3 dark:border-gray-700">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <label :for="row.key" class="font-medium">{{ row.label }}</label>
                        <label class="flex items-center gap-2 text-sm">
                            {{ copy.total }}
                            <input :id="row.key" v-model="row.total" type="number" min="0" :max="maxTotal" inputmode="numeric" :aria-label="row.label + ' · ' + copy.total" class="form-input w-24 rounded-lg" />
                        </label>
                    </div>
                    <details v-if="row.section.end > row.section.start" :open="!!row.input">
                        <summary class="w-fit cursor-pointer py-2 text-sm text-primary-700 dark:text-primary-300">{{ copy.partial }}</summary>
                        <input v-model="row.input" type="text" maxlength="800" :placeholder="row.section.start + '–' + row.section.end" :aria-label="row.label + ' · ' + copy.partial" class="form-input w-full rounded-lg" />
                    </details>
                </div>
            </section>
        </template>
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
        <footer class="sticky bottom-0 rounded-xl border border-gray-200 bg-white p-3 shadow-lg dark:border-gray-700 dark:bg-gray-800">
            <p v-if="error" role="alert" class="mb-2 text-sm text-red-700 dark:text-red-300">{{ error }}</p>
            <div class="flex flex-wrap justify-end gap-2">
                <Link v-if="returnToWelcome && !reviewing" :href="reader.urls.dashboard" class="mr-auto inline-flex min-h-11 items-center text-sm underline underline-offset-4">{{ copy.skip }}</Link>
                <button v-if="reviewing" :disabled="saving" class="min-h-11 px-3 underline" @click="changeStep(false)">{{ copy.edit }}</button>
                <button :disabled="saving" class="min-h-11 rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700 disabled:opacity-50" @click="reviewing ? save() : prepare()">{{ reviewing ? copy.save : copy.review }}</button>
            </div>
        </footer>
    </div>
</template>

<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { externalCopy, parseChapters, type Section } from '@/external-reading';
import { useReaderCopy } from '@/reader-copy';
import type { ReaderPageProps } from '@/reader-types';

const { sections, revision, maxTotal, returnToWelcome } = defineProps<{ returnToWelcome: boolean; sections: Record<string, Section>; revision: string; maxTotal: number }>();
const reader = usePage<ReaderPageProps>().props.reader;
const readerCopy = useReaderCopy();
const copy = externalCopy[reader.locale === 'fr' ? 'fr' : 'en'];
const rows = ref(Object.entries(sections).map(([key, section]) => ({
    key, section, total: section.total, input: section.chapters.join(', '),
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
const whole = computed({
    get: () => choice.value === 'custom' ? custom.value : choice.value,
    set: (value: number | '') => {
        custom.value = value;
        choice.value = 'custom';
    },
});
const confirmed = ref(false);
const applied = ref(false);
const reviewing = ref(false);
const saving = ref(false);
const title = ref<HTMLElement>();
const error = ref('');
const entries = ref<Record<string, { total: number; chapters: number[] }>>({});
const review = computed(() => rows.value.map(row => ({ ...row, ...entries.value[row.key] }))
    .filter(row => row.total || row.chapters.length || row.section.total || row.section.chapters.length));

function apply() {
    if (!whole.value) return;
    for (const row of rows.value) row.total = Math.max(row.total, whole.value);
    applied.value = true;
    query.value = '';
}

async function changeStep(value: boolean) {
    error.value = '';
    reviewing.value = value;
    await nextTick();
    title.value?.focus();
    title.value?.closest('main')?.scrollTo(0, 0);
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
    void changeStep(true);
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const response = await fetch(reader.urls.externalReading, {
            method: 'PUT', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': reader.csrfToken },
            body: JSON.stringify({ revision, entries: entries.value }),
        });
        if (response.status === 204) {
            window.location.replace(returnToWelcome ? reader.urls.dashboard : reader.urls.dashboard + '#book-progress');
            return;
        }
        error.value = response.status === 422 ? (await response.json()).message : copy.error;
    } catch {
        error.value = copy.error;
    }
    saving.value = false;
}
</script>
