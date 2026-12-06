<template>
    <div class="recap-grid" :style="{ '--weeks': calendar.weeks }" aria-hidden="true">
        <div class="recap-months">
            <span v-for="month in calendar.months.filter((month) => month.month % 2 === 0 || month.month === 11)"
                :key="month.month" :style="{ gridColumn: month.month === 11 ? calendar.weeks : month.week, justifySelf: month.month === 11 ? 'end' : undefined }">
                {{ month.short }}
            </span>
        </div>
        <svg v-if="exportGrid" class="recap-export-days" :viewBox="exportGrid.viewBox">
            <path v-for="[state, path] in exportGrid.paths" :key="state" :class="state" :d="path" />
        </svg>
        <div v-else class="recap-days">
            <span v-for="day in calendar.days" :key="day.date" :class="day.state" />
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import type { recapCalendar } from '@/annual-recap';

const props = defineProps<{ calendar: ReturnType<typeof recapCalendar>; exportWidth?: number }>();

// Batch the export squares by color so the image exporter clones only a handful of nodes.
const exportGrid = computed(() => {
    if (!props.exportWidth) return undefined;

    const gap = 3;
    const rows = 7;
    const cell = (props.exportWidth - (props.calendar.weeks - 1) * gap) / props.calendar.weeks;
    const step = cell + gap;
    const height = rows * step - gap;
    const paths = new Map<string, string>();

    props.calendar.days.forEach(({ state }, index) => {
        if (state === 'outside') return;

        const inset = state === 'future' ? 0.5 : 0;
        const x = Math.floor(index / rows) * step + inset;
        const y = index % rows * step + inset;
        const side = (cell - inset * 2).toFixed(3);
        const square = `M${x.toFixed(3)} ${y.toFixed(3)}h${side}v${side}h-${side}z`;
        paths.set(state, (paths.get(state) ?? '') + square);
    });

    return { viewBox: `0 0 ${props.exportWidth} ${height}`, paths };
});
</script>

<style scoped>
.recap-grid { --gap: var(--calendar-gap, 2px); }
.recap-months, .recap-days {
    display: grid;
    grid-template-columns: repeat(var(--weeks), minmax(0, 1fr));
    gap: var(--gap);
}
.recap-months { color: var(--recap-muted); font-size: var(--calendar-label, .7rem); margin-bottom: .35em; white-space: nowrap; }
.recap-days { grid-template-rows: repeat(7, 1fr); grid-auto-flow: column; }
.recap-days span { aspect-ratio: 1; background: var(--recap-empty); border-radius: var(--calendar-radius, 1px); }
.recap-days .outside { visibility: hidden; }
.recap-days .future { background: transparent; box-shadow: inset 0 0 0 1px var(--recap-empty); }
.recap-days .one { background: var(--recap-one); }
.recap-days .two { background: var(--recap-two); }
.recap-days .three { background: var(--recap-three); }
.recap-days .four { background: var(--recap-four); }
.recap-export-days { display: block; width: 100%; fill: var(--recap-empty); }
.recap-export-days .future { fill: none; stroke: var(--recap-empty); }
.recap-export-days .one { fill: var(--recap-one); }
.recap-export-days .two { fill: var(--recap-two); }
.recap-export-days .three { fill: var(--recap-three); }
.recap-export-days .four { fill: var(--recap-four); }
</style>
