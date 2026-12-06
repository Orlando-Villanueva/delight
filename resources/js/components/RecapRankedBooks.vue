<template>
    <section class="recap-books" :class="{ 'recap-books--compact': compact }">
        <h2>{{ heading }}</h2>
        <ol>
            <li v-for="(book, index) in books" :key="book.id">
                <span class="recap-rank">{{ index + 1 }}</span>
                <span class="recap-book-name">{{ book.name }}</span>
                <span class="recap-book-count">{{ book.chapters.toLocaleString(locale) }} {{ chapters }}</span>
            </li>
        </ol>
    </section>
</template>

<script setup lang="ts">
import type { RecapData } from '@/annual-recap';

defineProps<{ books: RecapData['books']; locale: string; heading: string; chapters: string; compact?: boolean }>();
</script>

<style scoped>
.recap-books h2 { margin: 0 0 var(--books-heading-space, .7rem); font-size: var(--books-heading, .8rem); letter-spacing: .1em; text-transform: uppercase; font-weight: 650; }
ol { display: grid; gap: var(--books-gap, .5rem); list-style: none; padding: 0; margin: 0; }
li { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: .6em; font-size: var(--book-size, 1rem); line-height: var(--book-line-height, inherit); }
li:first-child .recap-book-name { font-size: 1.14em; font-weight: 680; }
.recap-rank { display: inline-grid; place-items: center; width: 1.55em; height: 1.55em; border: 1px solid currentColor; border-radius: 50%; color: var(--recap-gold); font-size: .75em; }
li:nth-child(2) .recap-rank { color: var(--recap-silver); }
li:nth-child(3) .recap-rank { color: var(--recap-bronze); }
.recap-book-name { min-width: 0; overflow-wrap: anywhere; }
.recap-book-count { color: var(--recap-muted); font-size: var(--book-count-size, .8em); }

@supports (grid-template-columns: subgrid) {
    .recap-books--compact ol {
        width: fit-content;
        max-width: 100%;
        grid-template-columns: auto minmax(0, max-content) auto;
        column-gap: var(--books-column-gap, .875rem);
    }

    .recap-books--compact li {
        grid-column: 1 / -1;
        grid-template-columns: subgrid;
        column-gap: inherit;
    }
}

.recap-books--compact .recap-book-count {
    text-align: end;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
}
</style>
