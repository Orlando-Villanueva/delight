<template>
    <Head><title>{{ copy.homeTitle }}</title></Head>
    <div :class="home.first ? 'max-w-3xl' : 'max-w-6xl'" class="mx-auto w-full space-y-5 text-gray-900 dark:text-white">
        <header class="flex flex-wrap items-baseline justify-between gap-2">
            <h1 id="home-title" tabindex="-1" class="text-2xl font-bold tracking-tight sm:text-3xl">{{ home.starter ? copy.welcome : home.returning ? copy.welcomeBack : copy.homeTitle }}</h1>
            <time v-if="!home.starter" :datetime="home.date" class="text-sm text-gray-600 dark:text-gray-300">{{ today }}</time>
        </header>
        <section v-if="recap.show" aria-labelledby="dashboard-recap-title"
            class="flex flex-col gap-3 rounded-xl border border-primary-200 bg-primary-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6 dark:border-primary-800 dark:bg-primary-900/20">
            <div class="min-w-0">
                <h2 id="dashboard-recap-title" class="font-semibold text-gray-900 dark:text-white">{{ recap.dismissUrl ? copy.recapPreview(recap.year) : copy.recapLive(recap.year) }}</h2>
                <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ recap.dismissUrl ? (recap.isFinal ? copy.recapActivity : copy.recapShareReady) : copy.recapTeaser }}</p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1">
                <a :href="recap.url" class="inline-flex min-h-11 items-center rounded-lg bg-primary-600 px-4 text-sm font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500">{{ copy.viewRecap }}</a>
                <Link v-if="recap.dismissUrl" :href="recap.dismissUrl" method="post" as="button" :disabled="busy" :aria-label="copy.dismissRecap" @start="startRecapDismissal" @finish="dismissingRecap = false" class="min-h-11 rounded-lg px-2 text-sm text-gray-600 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-primary-500 dark:text-gray-300 disabled:opacity-60">{{ copy.dismissRecapShort }}</Link>
            </div>
        </section>
        <div v-if="refreshError" role="alert" class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-red-200 bg-white px-4 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-gray-800 dark:text-red-300"><p>{{ refreshError }}</p><button type="button" class="min-h-11 rounded-lg font-medium underline underline-offset-4 focus-visible:outline-2" @click="refresh">{{ copy.retry }}</button><a :href="page.props.reader.urls.dashboard" class="inline-flex min-h-11 items-center rounded-lg underline focus-visible:outline-2">{{ copy.refreshPage }}</a></div>
        <p class="sr-only" role="status">{{ saving ? copy.saving : refreshing ? copy.updatingOverview : announcement }}</p>
        <div class="grid items-start gap-5" :aria-busy="saving || refreshing" :class="home.first ? 'grid-cols-1' : 'xl:grid-cols-[minmax(0,1.85fr)_minmax(18rem,1fr)]'">
            <div class="min-w-0 space-y-4">
                <HomeReadingCards :home="home" :busy="busy" :kept="kept" :log-url="urls.log" :plans-url="onboarding.plansUrl" @save="save" />
                <Link v-if="home.plan || home.suggestions.length" :href="urls.log" :class="[linkClass,'w-full justify-center']">{{ copy.otherReading }}</Link>
                <DashboardOnboarding v-if="home.first" :has-plan="!!home.plan" :onboarding="{ ...onboarding, canRemind: onboarding.show && onboarding.canRemind }" :past-reading-url="urls.externalReading" :has-past-reading="bookProgress.external_chapters > 0" :dashboard-url="urls.dashboard" :csrf-token="page.props.reader.csrfToken" @reminded="reminded" />
            </div>
            <aside v-if="!home.first" class="min-w-0 space-y-4 xl:col-start-2 xl:row-span-2 xl:row-start-1">
                <section :class="card">
                    <div class="flex flex-wrap items-center justify-between">
                        <h2 class="text-lg font-bold">{{ copy.homeRhythm }}</h2>
                        <Link v-if="!recentActivity.length" :href="urls.history" :class="linkClass">{{ copy.viewHistory }} →</Link>
                    </div>
                    <dl class="mt-2 grid grid-cols-2 gap-3">
                        <div v-for="stat in [[copy.homeStreak, copy.days(streak.currentStreak)], [copy.personalBest, copy.days(streak.longestStreak)]]" :key="stat[0]" class="flex flex-col-reverse">
                            <dt class="text-sm text-gray-600 dark:text-gray-300">{{ stat[0] }}</dt>
                            <dd class="text-2xl font-bold tracking-tight">{{ stat[1] }}</dd>
                        </div>
                    </dl>
                    <DashboardCalendar :calendar="calendar" />
                    <p v-if="hasReadToday" class="mt-3 text-sm text-emerald-800 dark:text-emerald-300">✓ {{ copy.homeLogged }}</p>
                </section>
                <section v-if="recentActivity.length" :class="card">
                    <div class="flex flex-wrap items-center justify-between gap-x-2">
                        <h2 class="text-lg font-bold">{{ copy.homeRecent }}</h2>
                        <Link :href="urls.history" :class="linkClass">{{ copy.viewHistory }} →</Link>
                    </div>
                    <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                        <li v-for="reading in recentActivity" :key="reading.id" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2 last:pb-0">
                            <strong>{{ reading.passageText }}</strong>
                            <time :datetime="reading.dateRead" class="text-sm text-gray-600 dark:text-gray-300">{{ reading.timeAgo }}</time>
                        </li>
                    </ul>
                </section>
            </aside>
            <div v-if="!home.first" class="min-w-0 space-y-4 xl:col-start-1">
                <section :class="card">
                    <div class="flex flex-wrap items-center justify-between">
                        <h2 class="text-lg font-bold">{{ copy.homeTotal }}</h2>
                        <Link :href="urls.books" :class="linkClass">{{ copy.allBooks }} →</Link>
                    </div>
                    <dl class="my-4 grid grid-cols-2 gap-3">
                        <div class="flex flex-col-reverse"><dt class="text-sm text-gray-600 dark:text-gray-300">{{ copy.chaptersLogged }}</dt><dd class="text-2xl font-bold">{{ summary.totalChapters.toLocaleString(locale) }}</dd></div>
                        <div class="flex flex-col-reverse"><dt class="text-sm text-gray-600 dark:text-gray-300">{{ copy.bookCompletions }} <span v-if="bookProgress.external_chapters">{{ copy.includesExternal }}</span></dt><dd class="text-2xl font-bold">{{ summary.bookCompletions.toLocaleString(locale) }}</dd></div>
                    </dl>
                    <div v-for="book in recentBooks" :key="book.book_id" class="mt-3 flex items-center gap-3 text-sm" :title="bookDetails(book, locale)">
                        <span class="max-w-1/2">{{ book.name }} <span v-if="book.completed_count" class="text-xs font-semibold">×{{ book.completed_count }}</span></span>
                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-700">
                            <div class="h-full rounded-full bg-primary-600 dark:bg-primary-300" :style="{ width: currentBookProgress(book).percent + '%' }"></div>
                        </div>
                        <span>{{ copy.bookProgressLabel(currentBookProgress(book).chapters, book.chapter_count, book.completed_count > 0) }}</span>
                    </div>
                </section>
                <DashboardMilestone :milestone="milestone" :badge-base-url="badgeBaseUrl" :achievements-url="urls.achievements" />
            </div>
        </div>
        <TransientNotice :message="notice" :suspended="Boolean(celebration)" :dismiss-label="copy.dismissNotice" @dismiss="dismissNotice" />
        <ReadingCelebration v-if="celebration" :payload="celebration" :achievements-url="urls.achievements" :badge-base-url="badgeBaseUrl" @close="celebration = null" />
    </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, onMounted, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import HomeReadingCards from '@/components/HomeReadingCards.vue';
import ReadingCelebration from '@/components/ReadingCelebration.vue';
import TransientNotice from '@/components/TransientNotice.vue';
import type { ReadingCelebration as CelebrationPayload } from '@/components/reading-log-types';
import type { HomeAction } from '@/home-types';
import DashboardMilestone from '@/components/DashboardMilestone.vue';
import DashboardCalendar from '@/components/DashboardCalendar.vue';
import DashboardOnboarding from '@/components/DashboardOnboarding.vue';
import { bookDetails, currentBookProgress, loadDashboard } from '@/dashboard-helpers';
import type { DashboardProps } from '@/dashboard-types';
import type { ReaderPageProps } from '@/reader-types';
import { useReaderCopy } from '@/reader-copy';

const props = defineProps<DashboardProps>();
const page = usePage<ReaderPageProps>();
const copy = useReaderCopy();
const locale = computed(() => page.props.reader.locale === 'fr' ? 'fr-CA' : 'en');

const refreshing = ref(false);
const dismissingRecap = ref(false);
const refreshError = ref('');
const announcement = ref('');
let controller: AbortController | undefined;
let mounted = true;
let recapDismissalVersion = 0;

const urls = computed(() => page.props.reader.urls);
const card = 'rounded-xl border border-gray-200 bg-white p-4 sm:p-6 dark:border-gray-700 dark:bg-gray-800';
const linkClass = 'inline-flex min-h-11 items-center rounded-lg text-sm font-semibold text-primary-700 hover:underline focus-visible:outline-2 dark:text-primary-300';
const recentBooks = computed(() => {
    const progress = props.bookProgress;
    const books = [progress.old_testament, progress.new_testament, progress.deuterocanonical].flatMap(group => group?.processed_books ?? []);
    return props.home.recent_book_ids.flatMap(id => books.filter(book => book.book_id === id));
});
const today = computed(() => new Intl.DateTimeFormat(locale.value, { weekday: 'long', month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(props.home.date)));
const saving = ref(false);
const kept = ref(false);
const notice = ref('');
const celebration = ref<CelebrationPayload | null>(null);
const busy = computed(() => saving.value || refreshing.value || dismissingRecap.value || !!refreshError.value);

function dismissNotice(restoreFocus: boolean) {
    notice.value = '';
    if (restoreFocus) void nextTick(() => document.getElementById('home-title')?.focus({ preventScroll: true }));
}

async function save(action: HomeAction) {
    if (busy.value) return;
    saving.value = true;
    notice.value = '';
    const dateLabel = new Intl.DateTimeFormat(locale.value, { month: 'short', day: 'numeric', timeZone: 'UTC' }).format(new Date(`${props.home.date}T12:00:00Z`));
    const chapter = [props.home.starter, ...props.home.suggestions, ...props.home.plan?.chapters ?? []]
        .find(c => c && c.book_id === action.book_id && c.chapter === action.chapter);
    try {
        const result = await fetch(props.homeSaveUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': page.props.reader.csrfToken },
            body: JSON.stringify({ ...action, revision: props.home.revision }),
        });
        if (!mounted) return;
        if (result.status === 409) {
            refreshError.value = copy.value.homeConflict;
            return;
        }
        if (result.redirected || [401,419].includes(result.status)) {
            refreshError.value = copy.value.dashboardErrors.expired;
            return;
        }
        if (!result.ok) throw new Error();
        const payload = await result.json();
        if (!mounted) return;
        kept.value = action.action === 'independent';
        notice.value = chapter ? copy.value.homeSaved(`${chapter.book_name} ${chapter.chapter}`, dateLabel) : copy.value.homeApplied;
        celebration.value = payload.celebration;
        await refresh();
    } catch {
        if (mounted) refreshError.value = copy.value.homeUnknown;
    } finally {
        saving.value = false;
    }
}

function resume() {
    if (!document.hidden && !saving.value) void refresh();
}
watch(() => props.home.date, () => {
    kept.value = false;
    notice.value = '';
    celebration.value = null;
});

function checkDate() {
    if (Date.now() >= props.home.next_day_at && !refreshError.value) resume();
}
let timer: number;
onMounted(() => {
    document.addEventListener('visibilitychange', resume);
    timer = window.setInterval(checkDate, 60000);
});
onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', resume);
    window.clearInterval(timer);
});

const stopNavigation = router.on('navigate', event => {
    if (event.detail.type === 'history' && event.detail.page.component === 'Dashboard') void refresh();
});

async function refresh() {
    if (refreshing.value || dismissingRecap.value) return;
    refreshing.value = true;
    announcement.value = '';
    refreshError.value = '';
    controller = new AbortController();
    const dismissalVersion = recapDismissalVersion;
    try {
        const data = await loadDashboard(page.props.reader.urls.dashboard, controller.signal, undefined, copy.value.dashboardErrors);
        if (!mounted) return;
        if (data.readerContext !== props.readerContext) {
            window.location.reload();
            return;
        }
        await new Promise<void>(resolve => {
            router.replace<DashboardProps & ReaderPageProps>({
                props: current => mounted && dismissalVersion === recapDismissalVersion ? { ...current, ...data } : current,
                preserveState: true, preserveScroll: true,
                onSuccess: () => { if (mounted && dismissalVersion === recapDismissalVersion) announcement.value = copy.value.dashboardErrors.updated; },
                onFinish: () => resolve(),
            });
        });
    } catch (error) {
        if (mounted && dismissalVersion === recapDismissalVersion) refreshError.value = error instanceof Error ? error.message : copy.value.dashboardErrors.tryAgain;
    } finally {
        if (mounted) refreshing.value = false;
    }
}

function startRecapDismissal() {
    dismissingRecap.value = true;
    recapDismissalVersion++;
    controller?.abort();
}

function reminded() {
    router.replace<DashboardProps & ReaderPageProps>({ props: current => ({ ...current, onboarding: { ...current.onboarding, show: false } }), preserveState: true, preserveScroll: true });
    announcement.value = copy.value.dashboardErrors.dismissed;
}

onBeforeUnmount(() => { mounted = false; controller?.abort(); stopNavigation(); });
</script>
