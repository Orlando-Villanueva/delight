<template>
    <svg aria-hidden="true" viewBox="0 0 24 24" class="size-5 shrink-0 text-primary-700 dark:text-primary-300" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
        <path :d="paths[icon]" />
    </svg>
</template>

<script setup lang="ts">
import { planIcon } from '@/plan-icon';

const paths = {
    clipboard: planIcon,
    book: 'M12 6Q8 3 2 5V20Q8 18 12 21Q16 18 22 20V5Q16 3 12 6V21',
    plan: 'M4 5H20V21H4Z M4 10H20 M8 3V7 M16 3V7 M8 15L11 18L16 13',
    bell: 'M4 17H20L18 14V9A6 6 0 0 0 6 9V14Z M10 20Q12 23 14 20',
    history: 'M3 11A9 9 0 1 1 5 18 M3 5V11H9 M12 7V12L16 14',
};
defineProps<{ icon: keyof typeof paths }>();
</script>
