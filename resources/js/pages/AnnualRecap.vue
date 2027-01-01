<template>
    <article class="annual-recap mx-auto max-w-4xl space-y-8 px-4 py-8 text-gray-900 sm:space-y-10 sm:px-8 sm:py-12 dark:text-gray-100">
        <Head><title>{{ copy.title }} · {{ year }}</title></Head>
        <header class="space-y-3">
            <p class="text-xs font-semibold tracking-[.15em] text-[var(--recap-muted)] uppercase">{{ copy.kicker }} · {{ year }}</p>
            <h1 class="text-4xl leading-tight font-semibold tracking-tight sm:text-6xl">{{ copy.title }}</h1>
            <p v-if="!isFinal" class="text-sm text-[var(--recap-muted)]">{{ copy.through }} {{ throughLabel }}</p>
        </header>

        <section v-if="!recap" class="space-y-4 border-y border-[var(--recap-rule)] py-8">
            <h2 class="text-xl font-semibold">{{ copy.emptyTitle }}</h2>
            <p class="text-[var(--recap-muted)]">{{ copy.emptyText(year) }}</p>
        </section>

        <template v-else>
            <section aria-labelledby="recap-activity-title" class="space-y-5 border-t border-[var(--recap-rule)] pt-7">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 id="recap-activity-title" class="mb-2 text-sm font-medium text-[var(--recap-muted)]">{{ copy.activity }}</h2>
                        <p class="text-xl sm:text-2xl">
                            <strong class="me-2 text-5xl leading-none font-semibold tracking-tight text-[var(--recap-accent)] sm:text-7xl">{{ number(recap.days) }}</strong>
                            {{ locale === 'fr-CA' ? (recap.days === 1 ? 'jour de lecture' : 'jours de lecture') : (recap.days === 1 ? 'reading day' : 'reading days') }}
                        </p>
                    </div>
                    <button v-if="isFinal" type="button" class="min-h-11 rounded-lg bg-primary-600 px-4 font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500" @click="openShare">{{ copy.share }}</button>
                </div>
                <p v-if="!isFinal" class="text-sm text-[var(--recap-muted)]">{{ copy.shareReady }}</p>
                <RecapCalendar :calendar="calendar" />
                <p v-if="pattern" class="text-sm">{{ pattern }}</p>
                <p v-if="!isFinal" class="text-sm text-[var(--recap-muted)]">{{ copy.future }}</p>
                <details class="text-sm text-[var(--recap-muted)]">
                    <summary class="w-fit cursor-pointer py-2 font-medium">{{ copy.calendarDetails }}</summary>
                    <dl class="mt-3 grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2 md:grid-cols-3">
                        <div v-for="month in calendar.months" :key="month.month" class="flex flex-wrap justify-between gap-x-3 border-b border-[var(--recap-rule)] pb-1">
                            <dt class="capitalize">{{ month.name }}</dt>
                            <dd>{{ month.month + 1 > Number(through.slice(5, 7)) ? '—' : copy.daysText(number(month.days), month.days === 1) }}</dd>
                        </div>
                    </dl>
                </details>
            </section>

            <dl class="grid grid-cols-2 gap-x-5 gap-y-3 border-y border-[var(--recap-rule)] py-4 sm:grid-cols-3 sm:gap-5 sm:py-6">
                <div><dt class="text-sm text-[var(--recap-muted)]">{{ copy.chapters }}</dt><dd class="mt-1 text-3xl font-semibold">{{ number(recap.chapters) }}</dd></div>
                <div><dt class="text-sm text-[var(--recap-muted)]">{{ copy.completions }}</dt><dd class="mt-1 text-3xl font-semibold">{{ number(recap.completions) }}</dd></div>
                <div class="col-span-full flex flex-wrap items-baseline gap-x-3 gap-y-1 sm:col-span-1 sm:block">
                    <dt class="basis-full text-sm text-[var(--recap-muted)]">{{ copy.streak }}</dt>
                    <dd class="text-3xl font-semibold sm:mt-1">{{ copy.streakText(number(recap.streak.days), recap.streak.days === 1) }}</dd>
                    <dd v-if="recap.streak.start" class="text-sm text-[var(--recap-muted)] sm:mt-1">{{ recapStreakDates(recap.streak, locale) }}</dd>
                </div>
            </dl>

            <div class="flex flex-wrap items-center justify-between gap-6">
                <RecapRankedBooks v-if="recap.books.length" class="max-w-[30rem]" compact :books="recap.books" :heading="copy.books" :locale="locale" chapters="ch." />
                <dl class="sm:text-center">
                    <dt class="text-sm text-[var(--recap-muted)]">{{ copy.bibleCompletion }}</dt>
                    <dd class="mt-1 text-4xl font-semibold tracking-tight text-[var(--recap-accent)]">{{ copy.percent(recap.bibleCompletion) }}</dd>
                </dl>
            </div>

            <RecapShareDialog v-if="isFinal && showShare" :year="year" :through="through" :is-final="isFinal" :recap="recap"
                :calendar="calendar" :locale="locale" :logo-url="logoUrl" :share-url="shareUrl"
                @close="showShare = false" @handoff="track('native_handoff')" @save="track('save_initiated')" />
        </template>

        <footer class="flex flex-wrap items-center gap-4">
            <Link :href="page.props.reader.urls.plans" class="inline-flex min-h-11 items-center rounded-lg border border-[var(--recap-rule)] px-4 font-semibold" @start="track('read_today')">
                {{ copy.read }}
            </Link>
            <a v-if="archiveUrl" :href="archiveUrl" class="inline-flex min-h-11 items-center text-sm font-medium text-primary-700 underline underline-offset-4 focus-visible:outline-2 dark:text-primary-300">{{ copy.archive }}</a>
        </footer>
    </article>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import RecapCalendar from '@/components/RecapCalendar.vue';
import RecapRankedBooks from '@/components/RecapRankedBooks.vue';
import RecapShareDialog from '@/components/RecapShareDialog.vue';
import { recapCalendar, recapCopy, recapDate, recapPattern, recapStreakDates, type RecapData } from '@/annual-recap';

const props = defineProps<{
    year: number; through: string; isFinal: boolean; recap: RecapData | null;
    archiveUrl: string | null; eventsUrl: string; logoUrl: string; shareUrl: string;
}>();
const page = usePage<{ reader: { locale: string; csrfToken: string; urls: { plans: string } } }>();
const locale = computed(() => page.props.reader.locale === 'fr' ? 'fr-CA' : 'en');
const copy = computed(() => recapCopy(locale.value === 'fr-CA'));
const calendar = computed(() => recapCalendar(props.year, props.through, props.recap?.activity ?? {}, locale.value));
const pattern = computed(() => recapPattern(calendar.value, props.through, props.isFinal, locale.value));
const throughLabel = computed(() => recapDate(props.through, locale.value, { month: 'long', day: 'numeric' }));
const showShare = ref(false);
const number = (value: number) => value.toLocaleString(locale.value);

type Metric = 'open' | 'share_tap' | 'native_handoff' | 'save_initiated' | 'read_today';
function track(event: Metric) {
    void fetch(props.eventsUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': page.props.reader.csrfToken },
        body: JSON.stringify({ event }),
        keepalive: true,
    }).catch(() => {});
}

function openShare() {
    showShare.value = true;
    track('share_tap');
}

onMounted(() => track('open'));
</script>

<style scoped>
.annual-recap {
    --recap-muted: var(--color-gray-600);
    --recap-accent: var(--color-primary-700);
    --recap-rule: var(--color-gray-200);
    --recap-empty: var(--color-gray-200);
    --recap-one: var(--color-primary-200);
    --recap-two: var(--color-primary-400);
    --recap-three: var(--color-primary-600);
    --recap-four: var(--color-primary-800);
    --recap-gold: #835617;
    --recap-silver: #566777;
    --recap-bronze: #8b4e37;
    --calendar-gap: clamp(1px, .3vw, 3px);
    --calendar-label: clamp(.52rem, 2vw, .75rem);
}
@media (prefers-color-scheme: dark) {
    .annual-recap {
        --recap-muted: var(--color-gray-400);
        --recap-accent: var(--color-primary-300);
        --recap-rule: var(--color-gray-700);
        --recap-empty: var(--color-gray-800);
        --recap-one: var(--color-primary-800);
        --recap-two: var(--color-primary-600);
        --recap-three: var(--color-primary-400);
        --recap-four: var(--color-primary-200);
        --recap-gold: #f2cb74;
        --recap-silver: #c2ccd7;
        --recap-bronze: #e5a77d;
    }
}
</style>
