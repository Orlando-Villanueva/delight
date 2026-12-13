<template>
    <details :open="expanded" @toggle="toggle">
        <summary class="w-fit cursor-pointer py-2 text-sm text-primary-700 dark:text-primary-300">
            {{ copy.partial }} <span v-if="selected.size">({{ selected.size }})</span>
        </summary>
        <fieldset v-if="expanded" class="min-w-0 space-y-2 text-sm">
            <legend class="sr-only">{{ label }} · {{ copy.partial }}</legend>
            <p>{{ copy.pick }}</p>
            <div class="flex flex-wrap justify-between gap-2">
                <button type="button" class="min-h-11 underline" :aria-pressed="range" @click="setRange(!range)">{{ range ? copy.cancelRange : copy.range }}</button>
                <button type="button" class="min-h-11 underline" @click="clear">{{ copy.clear }}</button>
            </div>
            <p aria-live="polite">{{ prompt }}</p>
            <div class="grid grid-cols-5 gap-1 sm:grid-cols-10">
                <button v-for="chapter in chapters" :key="chapter" type="button"
                    :aria-pressed="selected.has(chapter)" :class="{ 'ring-2 ring-primary-500': start === chapter }"
                    class="min-h-11 scroll-mb-36 rounded-md border border-gray-300 aria-pressed:bg-primary-600 aria-pressed:font-bold aria-pressed:text-white dark:border-gray-600"
                    @click="pick(chapter)">{{ chapter }}</button>
            </div>
        </fieldset>
    </details>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { parseChapters, type externalCopy, type Section } from '@/external-reading';

const { section, label, copy } = defineProps<{ section: Section; label: string; copy: (typeof externalCopy)[keyof typeof externalCopy] }>();
const input = defineModel<string>({ required: true });
const expanded = ref(Boolean(input.value));
const range = ref(false);
const start = ref<number>();
const chapters = computed(() => Array.from({ length: section.end - section.start + 1 }, (_, i) => section.start + i));
const selected = computed(() => new Set(parseChapters(input.value, section) ?? []));
const prompt = computed(() => {
    if (range.value) return start.value === undefined ? copy.first : copy.last;
    return selected.value.size === chapters.value.length ? copy.invalid : '';
});

function toggle(event: Event) {
    expanded.value = (event.currentTarget as HTMLDetailsElement).open;
    setRange(false);
}

function setRange(enabled: boolean) {
    range.value = enabled;
    start.value = undefined;
}

function clear() {
    input.value = '';
    setRange(false);
}

function pick(chapter: number) {
    const next = new Set(selected.value);
    if (range.value) {
        if (start.value === undefined) {
            start.value = chapter;
            return;
        }
        for (let i = Math.min(start.value, chapter); i <= Math.max(start.value, chapter); i++) next.add(i);
        setRange(false);
    } else if (!next.delete(chapter)) {
        next.add(chapter);
    }
    input.value = [...next].sort((a, b) => a - b).join(', ');
}
</script>
