<template>
    <div class="space-y-4">
        <section v-if="home.plan || home.starter" class="hero relative isolate overflow-hidden rounded-xl border border-gray-200 bg-linear-to-br from-white to-blue-100 p-5 sm:p-7 dark:border-gray-700 dark:from-gray-800 dark:to-[#213553]" :class="{ intro: !home.plan }">
            <HomeLandscape />
            <div class="relative">
                <p v-if="home.plan" class="flex max-w-2/3 items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                    <ReadingActionIcon icon="clipboard" />
                    <span class="min-w-0 wrap-anywhere">
                        <span class="font-semibold text-gray-800 dark:text-gray-100">{{ home.plan.name }}</span>
                        <span class="whitespace-nowrap"> · {{ copy.day(home.plan.day) }}</span>
                    </span>
                </p>
                <p v-else class="flex max-w-2/3 items-center gap-2 text-xs font-bold tracking-widest text-primary-700 uppercase dark:text-primary-300">
                    <ReadingActionIcon icon="book" />{{ copy.placeToBegin }}
                </p>
                <h2 class="hero-title mt-3 text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl dark:text-white">{{ heroTitle }}</h2>
                <p v-if="home.plan" class="hero-sub mt-2 text-sm text-gray-700 dark:text-gray-200">{{ home.plan.complete ? `${planPassages} · ${copy.chapterCount(completedCount, home.plan.chapters.length)}` : copy.progress(completedCount, home.plan.chapters.length) }}</p>
                <p v-else class="intro-copy mt-3 max-w-md text-sm leading-6 text-gray-700 dark:text-gray-200">{{ copy.intro }}</p>
                <div v-if="home.plan" class="mt-4 flex max-w-60 gap-1.5" role="progressbar" :aria-label="copy.planProgress" :aria-valuenow="completedCount" :aria-valuemax="home.plan.chapters.length" aria-valuemin="0" :aria-valuetext="copy.progress(completedCount, home.plan.chapters.length)"><span v-for="(chapter, index) in home.plan.chapters" :key="`${chapter.book_id}-${chapter.chapter}-${index}`" class="h-1.5 flex-1 rounded-full" :class="chapter.completed ? 'bg-emerald-600 dark:bg-emerald-300' : 'bg-gray-300 dark:bg-gray-600'"></span></div>
                <p v-if="blocked.length" class="mt-3 rounded-lg bg-white/95 p-3 text-sm text-gray-800 dark:bg-gray-800/95 dark:text-gray-100">
                    {{ blocked.map(passage).join(', ') }} · {{ copy.blocked }}
                </p>
                <p v-if="applyFirst" class="hero-sub mt-3 text-sm font-medium">{{ matches.map(passage).join(', ') }}</p>
                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <button v-if="applyFirst" type="button" :disabled="busy" :class="primaryClass" @click="emit('save', { action: 'apply' })"><CheckIcon />{{ copy.apply }}</button>
                    <button v-else-if="home.plan && nextChapter" type="button" :disabled="busy" :aria-label="copy.markPassage(passage(nextChapter))" :class="primaryClass" @click="savePlan(nextChapter)"><CheckIcon />{{ copy.mark }}</button>
                    <button v-else-if="home.starter && !home.plan" type="button" :disabled="busy" :aria-label="copy.markPassage(passage(home.starter))" :class="primaryClass" @click="saveIndependent(home.starter)"><CheckIcon />{{ copy.mark }}</button>
                    <Link v-if="home.plan" :href="home.plan.url" :class="home.plan.complete && home.plan.next_day ? primaryClass : textClass">{{ home.plan.complete && home.plan.next_day ? copy.continueDay(home.plan.next_day) : copy.viewPlan }}</Link>
                    <Link v-else :href="logUrl" :class="textClass">{{ copy.logSomethingElse }}</Link>
                </div>
                <div v-if="matches.length && !applyFirst" class="mt-4 rounded-lg bg-white/95 p-3 text-sm text-gray-800 dark:bg-gray-800/95 dark:text-gray-100"><p>{{ copy.loggedToday }} · {{ matches.map(passage).join(', ') }}</p><button type="button" :disabled="busy" class="min-h-11 rounded-lg font-semibold text-primary-700 underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:opacity-50 dark:text-primary-300" @click="emit('save', { action: 'apply' })">{{ copy.apply }}</button></div>
            </div>
        </section>
        <section v-if="home.suggestions.length" class="rounded-xl border border-gray-200 bg-white p-4 sm:p-6 dark:border-gray-700 dark:bg-gray-800">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ kept ? copy.keepReading : home.returning ? copy.pickUp : copy.continueReading }}</h2>
            <ul class="divide-y divide-gray-200 dark:divide-gray-700"><li v-for="item in home.suggestions" :key="`${item.book_id}-${item.chapter}`" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 py-3 last:pb-0"><div><h3 class="text-lg font-bold text-gray-900 dark:text-white">{{ passage(item) }}</h3><p class="text-sm text-gray-600 dark:text-gray-300">{{ copy.lastRead }} · {{ item.book_name }} {{ item.chapter - 1 }}</p></div><button type="button" :disabled="busy" :aria-label="copy.markPassage(passage(item))" :class="outlineClass" @click="saveIndependent(item)"><CheckIcon />{{ copy.mark }}</button></li></ul>
        </section>
        <section v-else-if="!home.plan && !home.starter" class="rounded-xl border border-gray-200 bg-white p-4 sm:p-6 dark:border-gray-700 dark:bg-gray-800">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">{{ kept ? copy.keepReading : copy.yourReading }}</h2>
            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">{{ copy.lastRead }} · {{ home.last || copy.noReading }}</p>
            <div class="mt-4 flex flex-wrap gap-2"><Link :href="logUrl" :class="primaryClass">{{ copy.logReading }}</Link><Link :href="plansUrl" :class="textClass">{{ copy.explorePlans }}</Link></div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { computed, defineComponent, h } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import HomeLandscape from '@/components/HomeLandscape.vue';
import ReadingActionIcon from '@/components/ReadingActionIcon.vue';
import type { HomeAction, HomeChapter, HomeReading } from '@/home-types';
import type { ReaderPageProps } from '@/reader-types';

const props = defineProps<{ home: HomeReading; busy: boolean; kept: boolean; logUrl: string; plansUrl: string }>();
const emit = defineEmits<{ save: [action: HomeAction] }>();
const page = usePage<ReaderPageProps>();
const copy = computed(() => page.props.reader.locale === 'fr' ? {
    day: (n: number) => `Jour ${n}`, dayComplete: (n: number) => `Jour ${n} terminé`, placeToBegin: 'Un point de départ', intro: 'Lisez ce chapitre dans votre Bible ou votre application biblique préférée, puis revenez enregistrer votre lecture.',
    mark: 'Marquer comme lu', markPassage: (name: string) => `Marquer ${name} comme lu`, viewPlan: 'Voir le plan', continueDay: (n: number) => `Continuer au jour ${n} →`, logSomethingElse: 'Enregistrer une autre lecture',
    progress: (n: number, total: number) => `${n} chapitre${n === 1 ? '' : 's'} sur ${total} terminé${n === 1 ? '' : 's'}`, chapterCount: (n: number, total: number) => `${n} sur ${total}`, planProgress: 'Progression du plan', alreadyLogged: 'Déjà lu', blocked: 'Déjà comptabilisé pour un autre jour du plan. Relisez ce passage demain pour ce jour.', retryTomorrow: 'À reprendre demain', loggedToday: "Lu aujourd’hui", apply: 'Appliquer au plan',
    keepReading: 'Continuer la lecture?', pickUp: 'Reprenez où vous en étiez', continueReading: 'Continuer la lecture', lastRead: 'Dernière lecture', yourReading: 'Votre lecture', noReading: 'Aucune lecture', logReading: 'Enregistrer une lecture', explorePlans: 'Explorer les plans',
} : {
    day: (n: number) => `Day ${n}`, dayComplete: (n: number) => `Day ${n} complete`, placeToBegin: 'A place to begin', intro: 'Read this chapter in your Bible or favorite Bible app, then come back to record your reading.',
    mark: 'Mark as read', markPassage: (name: string) => `Mark ${name} as read`, viewPlan: 'View plan', continueDay: (n: number) => `Continue to Day ${n} →`, logSomethingElse: 'Log something else',
    progress: (n: number, total: number) => `${n} of ${total} ${total === 1 ? 'chapter' : 'chapters'} complete`, chapterCount: (n: number, total: number) => `${n} of ${total} ${total === 1 ? 'chapter' : 'chapters'}`, planProgress: 'Plan progress', alreadyLogged: 'Already logged', blocked: 'Already counted toward another plan day. Read again tomorrow to count it here.', retryTomorrow: 'Resume tomorrow', loggedToday: 'Logged today', apply: 'Apply to plan',
    keepReading: 'Keep reading?', pickUp: 'Pick up where you left off', continueReading: 'Continue reading', lastRead: 'Last read', yourReading: 'Your reading', noReading: 'No reading yet', logReading: 'Log a reading', explorePlans: 'Explore plans',
});
const passage = (chapter: HomeChapter) => `${chapter.book_name} ${chapter.chapter}`;
const completedCount = computed(() => props.home.plan?.chapters.filter(chapter => chapter.completed).length ?? 0);
const matches = computed(() => props.home.plan?.chapters.filter(chapter => !chapter.completed && chapter.logged_today) ?? []);
const blocked = computed(() => props.home.plan?.chapters.filter(chapter => chapter.credited_elsewhere) ?? []);
const nextChapter = computed(() => props.home.plan?.chapters.find(chapter => !chapter.completed && !chapter.logged_today && !chapter.credited_elsewhere));
const applyFirst = computed(() => matches.value.length > 0 && !nextChapter.value);
const planPassages = computed(() => props.home.plan?.chapters.map(passage).join(', ') ?? '');
const heroTitle = computed(() => {
    const { plan, starter } = props.home;
    if (!plan) return starter ? passage(starter) : '';
    if (plan.complete) return copy.value.dayComplete(plan.day);
    if (nextChapter.value) return passage(nextChapter.value);
    return applyFirst.value ? copy.value.alreadyLogged : copy.value.retryTomorrow;
});
function savePlan(chapter: HomeChapter) { emit('save', { action: 'plan', book_id: chapter.book_id, chapter: chapter.chapter }); }
function saveIndependent(chapter: HomeChapter) { emit('save', { action: 'independent', book_id: chapter.book_id, chapter: chapter.chapter }); }
const primaryClass = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:opacity-50';
const textClass = 'bg-white dark:bg-gray-800 inline-flex min-h-11 items-center justify-center rounded-lg px-3 py-2 text-sm font-semibold text-primary-700 hover:bg-primary-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 dark:text-primary-300 dark:hover:bg-gray-700';
const outlineClass = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-primary-700 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-500 disabled:opacity-50 dark:border-gray-600 dark:text-primary-300 dark:hover:bg-gray-700';
const CheckIcon = defineComponent({ setup: () => () => h('svg', { 'aria-hidden': 'true', width: 18, height: 18, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round' }, [h('path', { d: 'M4 12l5 5L20 6' })]) });
</script>

<style scoped>
.intro :deep(.landscape) { opacity: .32; }
.hero-title, .hero-sub { max-width: 66%; overflow-wrap: anywhere; }
@media (max-width: 640px) { .intro :deep(.landscape) { opacity: .24; } }
</style>
