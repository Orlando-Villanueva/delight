<template>
    <div class="recap-grid" :style="{ '--weeks': calendar.weeks }" aria-hidden="true">
        <div class="recap-months">
            <span v-for="month in calendar.months.filter((month) => month.month % 2 === 0 || month.month === 11)"
                :key="month.month" :style="{ gridColumn: month.month === 11 ? calendar.weeks : month.week, justifySelf: month.month === 11 ? 'end' : undefined }">
                {{ month.short }}
            </span>
        </div>
        <svg v-if="exportGrid" class="recap-export-days" :viewBox="exportGrid.viewBox">
            <path v-for="path in exportGrid.paths" :key="path.state" :d="path.d" :style="{ fill: path.fill, stroke: path.stroke }" />
        </svg>
        <div v-else class="recap-days">
            <span v-for="day in calendar.days" :key="day.date" :class="day.state" />
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { recapCalendarExportGrid, type recapCalendar } from '@/annual-recap';

const props = defineProps<{ calendar: ReturnType<typeof recapCalendar>; exportWidth?: number }>();

const exportGrid = computed(() => props.exportWidth
    ? recapCalendarExportGrid(props.calendar, props.exportWidth)
    : undefined);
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
.recap-export-days { display: block; width: 100%; }
</style>
