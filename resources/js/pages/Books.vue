<template>
    <div class="mx-auto w-full max-w-7xl space-y-4">
        <Head><title>{{ copy.books }}</title></Head>
        <header><h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ copy.books }}</h1></header>
        <DashboardBookProgress :progress="bookProgress" />
    </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import DashboardBookProgress from '@/components/DashboardBookProgress.vue';
import type { BibleProgress } from '@/dashboard-types';
import { useReaderCopy } from '@/reader-copy';

defineProps<{ bookProgress: BibleProgress }>();
const copy = useReaderCopy();
const stopNavigation = router.on('navigate', event => {
    if (event.detail.type === 'history' && event.detail.page.component === 'Books') router.reload();
});
onBeforeUnmount(stopNavigation);
</script>
