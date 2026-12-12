<template>
    <Head><title>{{ copy.dashboard }}</title></Head>
    <div class="mx-auto w-full max-w-7xl space-y-4">
        <header><h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ copy.dashboard }}</h1></header>
        <p v-if="refreshing" role="status" class="text-sm text-gray-600 dark:text-gray-300">{{ copy.updatingOverview }}</p>
        <div v-if="refreshError" role="alert" class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-xl border border-red-200 bg-white px-4 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-gray-800 dark:text-red-300"><p>{{ refreshError }}</p><button type="button" class="min-h-11 rounded-lg font-medium underline underline-offset-4 focus-visible:outline-2" @click="refresh">{{ copy.retry }}</button><a :href="page.props.reader.urls.dashboard" class="inline-flex min-h-11 items-center rounded-lg underline focus-visible:outline-2">{{ copy.refreshPage }}</a></div>
        <p class="sr-only" role="status">{{ announcement }}</p>
        <section v-if="recap.show" aria-labelledby="dashboard-recap-title"
            class="flex flex-col gap-3 rounded-xl border border-primary-200 bg-primary-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-6 dark:border-primary-800 dark:bg-primary-900/20">
            <div class="min-w-0">
                <h2 id="dashboard-recap-title" class="font-semibold text-gray-900 dark:text-white">{{ recap.dismissUrl ? copy.recapPreview(recap.year) : copy.recapLive(recap.year) }}</h2>
                <p class="mt-1 text-sm text-gray-700 dark:text-gray-300">{{ recap.dismissUrl ? (recap.isFinal ? copy.recapActivity : copy.recapShareReady) : copy.recapTeaser }}</p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-x-3 gap-y-1">
                <a :href="recap.url" class="inline-flex min-h-11 items-center rounded-lg bg-primary-600 px-4 text-sm font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500">{{ copy.viewRecap }}</a>
                <Link v-if="recap.dismissUrl" :href="recap.dismissUrl" method="post" as="button" :disabled="dismissingRecap" :aria-label="copy.dismissRecap" @start="startRecapDismissal" @finish="dismissingRecap = false" class="min-h-11 rounded-lg px-2 text-sm text-gray-600 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-primary-500 dark:text-gray-300 disabled:opacity-60">{{ copy.dismissRecapShort }}</Link>
            </div>
        </section>
        <div class="grid grid-cols-1 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="min-w-0 space-y-4">
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <DashboardStreak :streak="streak" :log-url="page.props.reader.urls.log" />
                    <DashboardMilestone :milestone="milestone" :badge-base-url="badgeBaseUrl" :achievements-url="page.props.reader.urls.achievements" />
                </div>
                <div class="grid items-stretch gap-4 md:grid-cols-[minmax(0,1fr)_20rem] xl:grid-cols-1">
                    <section aria-labelledby="all-time-title" class="relative flex min-w-0 flex-col rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                        <h2 id="all-time-title" class="text-sm font-semibold text-gray-900 dark:text-white">{{ copy.allTimeActivity }}</h2>
                        <dl class="mt-3 grid flex-1 grid-cols-2 content-center gap-x-4 gap-y-5 sm:grid-cols-4 md:grid-cols-1 md:content-stretch md:gap-y-0 xl:grid-cols-4 xl:content-center xl:gap-y-3">
                            <div class="md:flex md:items-center md:justify-between md:gap-4 md:border-b md:border-gray-100 md:py-4 md:last:border-0 xl:block xl:border-0 xl:py-0 dark:md:border-gray-700"><dd class="text-xl font-semibold md:text-2xl xl:text-xl text-gray-900 dark:text-white">{{ summary.daysRead.toLocaleString(locale) }}</dd><dt class="mt-1 text-xs text-gray-600 md:mt-0 md:text-end xl:mt-1 xl:text-start dark:text-gray-400">{{ copy.daysRead }}</dt></div>
                            <div class="md:flex md:items-center md:justify-between md:gap-4 md:border-b md:border-gray-100 md:py-4 md:last:border-0 xl:block xl:border-0 xl:py-0 dark:md:border-gray-700"><dd class="text-xl font-semibold md:text-2xl xl:text-xl text-gray-900 dark:text-white">{{ summary.totalChapters.toLocaleString(locale) }}</dd><dt class="mt-1 text-xs text-gray-600 md:mt-0 md:text-end xl:mt-1 xl:text-start dark:text-gray-400">{{ copy.chaptersLogged }}</dt></div>
                            <div class="md:flex md:items-center md:justify-between md:gap-4 md:border-b md:border-gray-100 md:py-4 md:last:border-0 xl:block xl:border-0 xl:py-0 dark:md:border-gray-700"><dd class="text-xl font-semibold md:text-2xl xl:text-xl text-gray-900 dark:text-white">{{ summary.bookCompletions.toLocaleString(locale) }}</dd><dt class="mt-1 text-xs text-gray-600 md:mt-0 md:text-end xl:mt-1 xl:text-start dark:text-gray-400">{{ copy.bookCompletions }}<span v-if="bookProgress.external_chapters" class="block">{{ copy.includesExternal }}</span></dt></div>
                            <div class="md:flex md:items-center md:justify-between md:gap-4 md:border-b md:border-gray-100 md:py-4 md:last:border-0 xl:block xl:border-0 xl:py-0 dark:md:border-gray-700"><dd class="text-xl font-semibold md:text-2xl xl:text-xl text-gray-900 dark:text-white">{{ summary.averageChaptersPerDay.toLocaleString(locale, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }}</dd><dt :aria-describedby="averageDescriptionId" :title="copy.chapterAverageHelp" class="mt-1 text-xs text-gray-600 md:mt-0 md:text-end xl:mt-1 xl:text-start dark:text-gray-400">{{ copy.chaptersPerDay }}</dt></div>
                        </dl>
                        <p :id="averageDescriptionId" class="sr-only">{{ copy.chapterAverageHelp }}</p>
                    </section>
                    <DashboardCalendar :calendar="calendar" class="w-full xl:hidden" />
                </div>
                <DashboardBookProgress :progress="bookProgress" />
            </div>
            <div class="hidden min-w-0 space-y-4 xl:block">
                <DashboardCalendar :calendar="calendar" />
                <section aria-labelledby="recent-activity-title" class="min-w-0 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                    <div class="flex flex-wrap items-center justify-between gap-x-3">
                        <h2 id="recent-activity-title" class="font-semibold text-gray-900 dark:text-white">{{ copy.recentActivity }}</h2>
                        <Link :href="page.props.reader.urls.history" class="inline-flex min-h-11 items-center rounded-lg text-sm font-medium text-primary-700 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-primary-500 dark:text-primary-300">{{ copy.viewHistory }}</Link>
                    </div>
                    <ul v-if="recentActivity.length" class="mt-2 space-y-3"><li v-for="reading in recentActivity" :key="reading.id" class="text-sm"><p class="font-medium text-gray-800 dark:text-gray-200">{{ reading.passageText }}</p><p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ reading.timeAgo }}</p></li></ul>
                    <p v-else class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ copy.recentReadings }}</p>
                </section>
            </div>
        </div>
    </div>
    <DashboardOnboarding v-if="onboarding.show && !refreshing" :onboarding="onboarding" :past-reading-url="page.props.reader.urls.externalReading" :has-past-reading="bookProgress.external_chapters > 0" :log-url="page.props.reader.urls.log" :dashboard-url="page.props.reader.urls.dashboard" :csrf-token="page.props.reader.csrfToken" @reminded="reminded" />
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import DashboardStreak from '@/components/DashboardStreak.vue';
import DashboardMilestone from '@/components/DashboardMilestone.vue';
import DashboardCalendar from '@/components/DashboardCalendar.vue';
import DashboardBookProgress from '@/components/DashboardBookProgress.vue';
import DashboardOnboarding from '@/components/DashboardOnboarding.vue';
import { loadDashboard } from '@/dashboard-helpers';
import type { DashboardProps } from '@/dashboard-types';
import type { ReaderPageProps } from '@/reader-types';
import { useReaderCopy } from '@/reader-copy';

defineProps<DashboardProps>();
const page = usePage<ReaderPageProps>();
const copy = useReaderCopy();
const locale = computed(() => page.props.reader.locale === 'fr' ? 'fr-CA' : 'en');
const averageDescriptionId = useId();
const refreshing = ref(false);
const dismissingRecap = ref(false);
const refreshError = ref('');
const announcement = ref('');
let controller: AbortController | undefined;
let mounted = true;
let recapDismissalVersion = 0;

const stopNavigation = router.on('navigate', event => {
    if (event.detail.type === 'history' && event.detail.page.component === 'Dashboard') void refresh();
});

async function refresh() {
    if (refreshing.value || dismissingRecap.value) return;
    refreshing.value = true;
    refreshError.value = '';
    controller = new AbortController();
    const dismissalVersion = recapDismissalVersion;
    try {
        const data = await loadDashboard(page.props.reader.urls.dashboard, controller.signal, undefined, copy.value.dashboardErrors);
        if (!mounted) return;
        router.replace<DashboardProps & ReaderPageProps>({
            props: current => mounted && dismissalVersion === recapDismissalVersion ? { ...current, ...data } : current,
            preserveState: true, preserveScroll: true,
            onSuccess: () => { if (mounted && dismissalVersion === recapDismissalVersion) announcement.value = copy.value.dashboardErrors.updated; },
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
