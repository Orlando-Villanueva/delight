<template>
    <section class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800">
        <h2 class="mb-3 text-lg font-bold">{{ copy.otherWays }}</h2>
        <div class="divide-y divide-gray-200 rounded-xl border border-gray-200 text-sm font-medium dark:divide-gray-700 dark:border-gray-700">
            <a v-if="!hasPlan" :href="onboarding.plansUrl" :class="actionClass">
                <ReadingActionIcon icon="plan" />{{ copy.startReadingPlan }}<span aria-hidden="true" class="ml-auto text-xl">›</span>
            </a>
            <a :href="pastReadingUrl + '?from=welcome'" :class="actionClass">
                <ReadingActionIcon icon="book" />{{ hasPastReading ? copy.editPastReading : copy.bringProgress }}<span aria-hidden="true" class="ml-auto text-xl">›</span>
            </a>
            <button v-if="onboarding.canRemind" type="button" :disabled="busy || uncertain" :class="actionClass" class="text-left disabled:opacity-50" @click="remind">
                <ReadingActionIcon icon="bell" />{{ busy ? copy.onboardingReminder.scheduling : copy.onboardingReminder.remind }}<span aria-hidden="true" class="ml-auto text-xl">›</span>
            </button>
        </div>
        <div v-if="error" role="alert" class="text-sm text-red-600 dark:text-red-400"><p>{{ error }}</p><a v-if="uncertain" :href="dashboardUrl" class="inline-flex min-h-11 items-center underline">{{ copy.refreshDashboard }}</a></div>
    </section>
</template>

<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import ReadingActionIcon from '@/components/ReadingActionIcon.vue';
import type { DashboardOnboarding } from '@/dashboard-types';
import { useReaderCopy } from '@/reader-copy';

const actionClass = 'flex min-h-13 w-full items-center gap-3 px-4 py-3 hover:bg-gray-50 focus-visible:outline-2 focus-visible:outline-primary-500 dark:hover:bg-gray-700';
const copy = useReaderCopy();
const { onboarding, csrfToken } = defineProps<{ hasPlan: boolean; onboarding: DashboardOnboarding; pastReadingUrl: string; hasPastReading: boolean; dashboardUrl: string; csrfToken: string }>();
const emit = defineEmits<{ reminded: [] }>();
const busy = ref(false);
const uncertain = ref(false);
const error = ref('');
let mounted = true;

async function remind() {
    if (busy.value || uncertain.value) return;
    busy.value = true;
    error.value = '';
    try {
        const response = await fetch(onboarding.remindUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken } }).catch(() => { throw new Error(copy.value.onboardingReminder.uncertain); });
        if (response.redirected || [401, 419].includes(response.status)) throw new Error(copy.value.onboardingReminder.expired);
        if (response.status !== 204) throw new Error(copy.value.onboardingReminder.uncertain);
        if (mounted) emit('reminded');
    } catch (cause) {
        if (mounted) { uncertain.value = true; error.value = cause instanceof Error ? cause.message : copy.value.onboardingReminder.uncertain; }
    } finally {
        if (mounted) busy.value = false;
    }
}

onBeforeUnmount(() => { mounted = false; });
</script>
