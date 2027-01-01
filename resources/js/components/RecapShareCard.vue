<template>
    <article class="share-card" :lang="locale" :style="{ width: `${cardWidth}px`, paddingInline: `${cardInset}px` }">
        <header>
            <p class="kicker">{{ copy.kicker }} · {{ year }}</p>
            <h1>{{ copy.title }}</h1>
            <p v-if="!isFinal" class="through">{{ copy.through }} {{ recapDate(through, locale, { month: 'long', day: 'numeric' }) }}</p>
        </header>
        <section class="activity">
            <p class="days"><strong>{{ number(recap.days) }}</strong><span>{{ locale.startsWith('fr') ? (recap.days === 1 ? 'jour de lecture' : 'jours de lecture') : (recap.days === 1 ? 'reading day' : 'reading days') }}</span></p>
            <RecapCalendar :calendar="calendar" :export-width="cardWidth - 2 * cardInset" />
        </section>
        <dl class="totals">
            <div><dt>{{ copy.chapters }}</dt><dd>{{ number(recap.chapters) }}</dd></div>
            <div><dt>{{ copy.completions }}</dt><dd>{{ number(recap.completions) }}</dd></div>
            <div>
                <dt>{{ copy.streak }}</dt>
                <dd>{{ copy.streakText(number(recap.streak.days), recap.streak.days === 1) }}</dd>
                <p class="through">{{ recapStreakDates(recap.streak, locale) }}</p>
            </div>
        </dl>
        <div class="summary">
            <RecapRankedBooks v-if="recap.books.length" :class="{ 'long-books': recap.books.some(book => book.name.length > 14) }" :books="recap.books" :locale="locale" :heading="copy.books" chapters="ch." compact />
            <dl>
                <dt>{{ copy.bibleCompletion }}</dt>
                <dd :class="{ wide: recap.bibleCompletion >= 1000 }">{{ copy.percent(recap.bibleCompletion) }}</dd>
            </dl>
        </div>
        <footer><img :src="logoUrl" width="56" height="56" alt="" /><strong>Delight</strong><span>mydelight.app</span></footer>
    </article>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import RecapCalendar from '@/components/RecapCalendar.vue';
import RecapRankedBooks from '@/components/RecapRankedBooks.vue';
import { recapCopy, recapDate, recapStreakDates, type recapCalendar, type RecapData } from '@/annual-recap';

const props = defineProps<{
    year: number; through: string; isFinal: boolean; locale: string; logoUrl: string;
    recap: RecapData; calendar: ReturnType<typeof recapCalendar>;
}>();
const cardWidth = 1080;
const cardInset = 64;
const copy = computed(() => recapCopy(props.locale.startsWith('fr')));
const number = (value: number) => value.toLocaleString(props.locale);
</script>

<style scoped>
.share-card {
    --recap-muted: var(--color-gray-300);
    --recap-empty: var(--color-gray-800);
    --recap-one: var(--color-primary-800);
    --recap-two: var(--color-primary-600);
    --recap-three: var(--color-primary-400);
    --recap-four: var(--color-primary-200);
    --recap-gold: #f2cb74;
    --recap-silver: #c2ccd7;
    --recap-bronze: #e5a77d;
    --calendar-gap: 3px;
    --calendar-label: 29px;
    --books-heading: 32px;
    --books-heading-space: 17px;
    --books-gap: 16px;
    --book-size: 46px;
    --book-line-height: 1.1;
    --book-count-size: 38px;
    --books-column-gap: 24px;
    --rule: var(--color-gray-700);
    display: flex;
    flex-direction: column;
    height: 1350px;
    padding-block: 58px;
    background: var(--color-gray-900);
    color: var(--color-gray-100);
    font: 30px/1.25 system-ui, sans-serif;
}
header { padding-bottom: 27px; border-bottom: 1px solid var(--rule); }
.kicker { color: var(--recap-muted); font-size: 29px; font-weight: 650; text-transform: uppercase; letter-spacing: .10em; }
h1 { margin: 14px 0 0; font-size: 92px; font-weight: 700; line-height: 1; letter-spacing: -.04em; text-wrap: balance; }
.share-card:lang(fr) h1 { font-size: 84px; }
.through { color: var(--recap-muted); }
header .through { margin-top: 12px; }
.activity { margin-block: 40px; }
.days { display: flex; align-items: baseline; gap: 20px; margin: 0 0 24px; font-size: 47px; }
.days strong { color: var(--color-primary-300); font-size: 128px; font-weight: 700; line-height: .85; letter-spacing: -.045em; }
.totals { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; padding: 36px 0; border-block: 1px solid var(--rule); }
dt { color: var(--recap-muted); font-size: 36px; }
dd { margin: 6px 0 0; font-size: 65px; font-weight: 670; line-height: 1; letter-spacing: -.045em; }
.totals .through { margin-top: 10px; font-size: 30px; }
.summary { display: grid; grid-template-columns: minmax(0, 1fr) 300px; align-items: center; gap: 24px; margin-block: 36px 30px; }
.long-books { --book-size: 38px; --book-count-size: 34px; --books-column-gap: 18px; }
.summary dl { grid-column: 2; text-align: center; }
.summary dt { font-size: 32px; }
.summary dd { color: var(--color-primary-300); font-size: 72px; white-space: nowrap; }
.summary dd.wide { font-size: 54px; }
footer { display: flex; align-items: center; gap: 16px; margin-top: auto; padding-top: 23px; border-top: 1px solid var(--rule); font-size: 36px; }
footer span { margin-inline-start: auto; color: var(--recap-muted); font-size: 32px; }
</style>
