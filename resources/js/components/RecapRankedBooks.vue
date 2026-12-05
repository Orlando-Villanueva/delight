<script setup lang="ts">
import type { RecapData } from '@/annual-recap';

defineProps<{ books: RecapData['books']; locale: string; heading: string; chapters: string }>();
</script>

<template>
    <section class="recap-books">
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

<style scoped>
.recap-books h2 { margin: 0 0 var(--books-heading-space, .7rem); font-size: var(--books-heading, .8rem); letter-spacing: .1em; text-transform: uppercase; font-weight: 650; }
ol { display: grid; gap: var(--books-gap, .5rem); list-style: none; padding: 0; margin: 0; }
li { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: .6em; font-size: var(--book-size, 1rem); }
li:first-child .recap-book-name { font-size: 1.14em; font-weight: 680; }
.recap-rank { display: inline-grid; place-items: center; width: 1.55em; height: 1.55em; border: 1px solid currentColor; border-radius: 50%; color: var(--recap-gold); font-size: .75em; }
li:nth-child(2) .recap-rank { color: var(--recap-silver); }
li:nth-child(3) .recap-rank { color: var(--recap-bronze); }
.recap-book-name { min-width: 0; overflow-wrap: anywhere; }
.recap-book-count { color: var(--recap-muted); font-size: .8em; }
</style>
