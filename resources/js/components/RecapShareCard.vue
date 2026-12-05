<template>
    <article class="share-card" :lang="locale">
        <header>
            <p class="kicker">{{ copy.kicker }} · {{ year }}</p>
            <h1>{{ copy.shareTitle[0] }}<br />{{ copy.shareTitle[1] }}</h1>
            <p v-if="!isFinal" class="through">{{ copy.through }} {{ recapDate(through, locale, { month: 'long', day: 'numeric' }) }}</p>
        </header>
        <section class="activity">
            <p class="days"><strong>{{ number(recap.days) }}</strong><span>{{ locale.startsWith('fr') ? (recap.days === 1 ? 'jour de lecture' : 'jours de lecture') : (recap.days === 1 ? 'reading day' : 'reading days') }}</span></p>
            <RecapCalendar :calendar="calendar" />
            <p v-if="pattern" class="pattern">{{ pattern }}</p>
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
        <RecapRankedBooks v-if="recap.books.length" class="books" :books="recap.books" :locale="locale" :heading="copy.books" chapters="ch." />
        <footer><img :src="logoUrl" width="60" height="60" alt="" /><strong>Delight</strong><span>mydelight.app</span></footer>
    </article>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import RecapCalendar from '@/components/RecapCalendar.vue';
import RecapRankedBooks from '@/components/RecapRankedBooks.vue';
import { recapCopy, recapDate, recapStreakDates, type recapCalendar, type RecapData } from '@/annual-recap';

const props = defineProps<{
    year: number; through: string; isFinal: boolean; locale: string; logoUrl: string;
    recap: RecapData; calendar: ReturnType<typeof recapCalendar>; pattern: string;
}>();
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
    --calendar-radius: 0;
    --calendar-label: 28px;
    --books-heading: 32px;
    --books-heading-space: 27px;
    --books-gap: 23px;
    --book-size: 45px;
    --rule: var(--color-gray-700);
    display: flex;
    flex-direction: column;
    width: 1080px;
    height: 1920px;
    padding: 112px 64px 154px;
    background: var(--color-gray-900);
    color: var(--color-gray-100);
    font: 30px/1.25 system-ui, sans-serif;
}
header { padding-bottom: 40px; border-bottom: 1px solid var(--rule); }
.kicker { color: var(--recap-muted); font-size: 25px; font-weight: 650; text-transform: uppercase; letter-spacing: .13em; }
h1 { margin: 22px 0 0; max-width: 790px; font-size: 103px; font-weight: 680; line-height: .97; letter-spacing: -.055em; }
.through, .pattern { color: var(--recap-muted); }
header .through { margin-top: 20px; }
.activity { margin-block: 54px; }
.days { display: flex; align-items: baseline; gap: 26px; margin: 0 0 34px; font-size: 48px; }
.days strong { color: var(--color-primary-300); font-size: 155px; font-weight: 700; line-height: .85; letter-spacing: -.045em; }
.pattern { margin-top: 19px; font-size: 34px; }
.totals { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; padding: 43px 0; border-block: 1px solid var(--rule); }
dt { color: var(--recap-muted); font-size: 33px; }
dd { margin: 6px 0 0; font-size: 64px; font-weight: 670; line-height: 1; letter-spacing: -.045em; }
.totals .through { margin-top: 10px; font-size: 30px; }
.books { margin-block: 48px 46px; }
footer { display: flex; align-items: center; gap: 16px; margin-top: auto; padding-top: 33px; border-top: 1px solid var(--rule); font-size: 37px; }
footer span { margin-inline-start: auto; color: var(--recap-muted); font-size: 33px; }
</style>
