<template>
    <Head><title>{{ copy.settingsTitle }}</title></Head>
    <section class="mx-auto w-full max-w-3xl" aria-labelledby="settings-title">
        <header class="mb-6">
            <h1 id="settings-title" class="text-2xl font-bold text-gray-900 dark:text-white">{{ copy.settingsTitle }}</h1>
            <p class="mt-1 text-gray-600 dark:text-gray-400">{{ copy.settingsDescription }}</p>
        </header>
        <form
            ref="element"
            :aria-busy="form.processing"
            class="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800"
            @submit.prevent="save"
        >
            <fieldset :disabled="form.processing || deviceBusy" class="space-y-6">
                <div class="space-y-6">
                <section aria-labelledby="language-title" class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_14rem] sm:items-center">
                    <div class="space-y-2">
                    <label id="language-title" for="preferred_locale" class="block text-lg font-semibold text-gray-900 dark:text-white">{{ copy.language }}</label>
                    <p id="language-help" class="text-sm leading-6 text-gray-600 dark:text-gray-400">{{ copy.languageHelp }}</p>
                    </div>
                    <div>
                    <select id="preferred_locale" v-model="form.preferred_locale" name="preferred_locale" aria-describedby="language-help preferred_locale-error" :aria-invalid="form.errors.preferred_locale ? 'true' : undefined" class="form-input w-full rounded-lg">
                        <option value="en">English</option>
                        <option value="fr">Français</option>
                    </select>
                    <p v-if="form.errors.preferred_locale" id="preferred_locale-error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ form.errors.preferred_locale }}</p>
                    </div>
                </section>
                <section id="reading" aria-labelledby="reading-title" class="border-t border-gray-200 pt-5 text-gray-900 dark:border-gray-700 dark:text-white">
                    <h2 id="reading-title" class="mb-3 text-lg font-semibold">{{ copy.readingGroup }}</h2>
                    <div class="divide-y divide-gray-200 rounded-xl border border-gray-200 dark:divide-gray-700 dark:border-gray-700">
                        <details id="bible-collection" ref="collection" class="group px-4">
                            <summary class="flex min-h-14 cursor-pointer list-none items-center gap-3 py-3 focus-visible:outline-2">
                                <ReadingActionIcon icon="book" />
                                <span><span class="block font-semibold">{{ copy.bibleCollection }}</span>
                                    <span class="block text-sm text-gray-600 dark:text-gray-400">{{ copy.selectedBooks(form.include_deuterocanonical ? 73 : 66) }}</span>
                                </span>
                                <svg aria-hidden="true" viewBox="0 0 20 20" class="ml-auto size-5 shrink-0 group-open:rotate-180 motion-safe:transition-transform">
                                    <path d="m5 8 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.6" />
                                </svg>
                            </summary>
                            <label class="flex min-h-11 items-start justify-between gap-4 py-3">
                                <span class="space-y-2">
                                    <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ copy.deuterocanonical }}</span>
                                    <span id="canon-help" class="block text-sm leading-6 text-gray-600 dark:text-gray-400">{{ copy.deuterocanonicalHelp }}</span>
                                </span>
                                <input
                                    v-model="form.include_deuterocanonical"
                                    type="checkbox"
                                    name="include_deuterocanonical"
                                    :aria-label="copy.includeDeuterocanonical"
                                    aria-describedby="canon-help"
                                    class="peer sr-only"
                                />
                                <span
                                    class="relative mt-1 h-6 w-11 shrink-0 rounded-full bg-gray-200 after:absolute after:start-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:border after:border-gray-300 after:bg-white after:transition-all peer-checked:bg-primary-600 peer-checked:after:translate-x-full peer-focus:ring-4 peer-focus:ring-primary-300 dark:bg-gray-700 dark:peer-focus:ring-primary-800"
                                ></span>
                            </label>
                        </details>
                        <component :is="collectionChanged ? 'div' : Link"
                            :href="collectionChanged ? undefined : page.props.reader.urls.externalReading"
                            :aria-disabled="collectionChanged || undefined"
                            :class="collectionChanged ? 'cursor-not-allowed bg-gray-50 dark:bg-gray-900' : 'hover:bg-gray-50 dark:hover:bg-gray-700'"
                            class="flex min-h-14 items-center gap-3 rounded-b-xl px-4 py-3 focus-visible:outline-2">
                            <ReadingActionIcon icon="history" />
                            <span><span class="block font-semibold">{{ copy.externalReading }}</span>
                                <output v-if="collectionChanged" class="block text-sm text-gray-600 dark:text-gray-400">{{ copy.saveCollection }}</output>
                                <span v-else class="block text-sm text-gray-600 dark:text-gray-400">{{ copy.pastReadingHelp }}</span>
                            </span>
                            <span v-if="!collectionChanged" aria-hidden="true" class="ml-auto text-xl">›</span>
                        </component>
                    </div>
                </section>
                </div>
                <BrowserReminders :key="page.props.reader.locale" :config="push" :csrf-token="page.props.reader.csrfToken" @busy="deviceBusy = $event" />
                <section aria-labelledby="reminder-schedule-title" class="border-t border-gray-200 pt-6 dark:border-gray-700">
                    <h2 id="reminder-schedule-title" class="text-lg font-semibold text-gray-900 dark:text-white">{{ copy.reminderSchedule }}</h2>
                    <p class="mt-2 mb-3 text-sm text-gray-600 dark:text-gray-400">{{ copy.saveChangesBelow }}</p>
                    <div class="divide-y divide-gray-200 dark:divide-gray-700">
                        <label v-for="preference in reminders" :key="preference.name" class="flex min-h-11 items-start gap-3 py-3">
                            <input
                                v-model="form[preference.name]"
                                type="checkbox"
                                :name="preference.name"
                                :aria-describedby="preference.name + '-help'"
                                class="mt-1 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                            />
                            <span class="space-y-1">
                                <span class="block text-sm font-semibold text-gray-900 dark:text-white">{{ preference.label }}</span>
                                <span :id="preference.name + '-help'" class="block text-sm leading-6 text-gray-600 dark:text-gray-400">{{
                                    preference.help
                                }}</span>
                            </span>
                        </label>
                    </div>
                </section>
                <div class="space-y-3 border-t border-gray-200 pt-6 dark:border-gray-700">
                    <label for="reading_timezone" class="text-lg font-semibold text-gray-900 dark:text-white">{{ copy.timeZone }}</label>
                    <p id="timezone-help" class="text-sm leading-6 text-gray-600 dark:text-gray-400">{{ copy.timeZoneHelp }}</p>
                    <select
                        id="reading_timezone"
                        v-model="form.reading_timezone"
                        name="reading_timezone"
                        :aria-invalid="form.errors.reading_timezone ? 'true' : undefined"
                        aria-describedby="timezone-help reading_timezone-error"
                        class="form-input rounded-lg pr-10 shadow-none"
                    >
                        <option v-for="(label, zone) in readingTimezoneOptions" :key="zone" :value="zone">{{ label }}</option>
                    </select>
                    <p id="reading_timezone-error" role="alert" class="text-sm text-red-700 dark:text-red-300">
                        {{ form.errors.reading_timezone }}
                    </p>
                </div>
                <p v-for="(error, field) in otherErrors" :key="field" role="alert" class="text-sm text-red-700 dark:text-red-300">
                    {{ error }}
                </p>
                <div
                    class="grid gap-4 border-t border-gray-200 pt-6 dark:border-gray-700 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                >
                    <p role="status" aria-live="polite" class="text-sm font-medium text-success-600 dark:text-success-400">
                        {{ form.isDirty ? '' : page.props.status }}
                    </p>
                    <button
                        type="submit"
                        :disabled="form.processing || deviceBusy || !form.isDirty"
                        class="min-h-11 justify-self-end rounded-lg bg-accent-500 px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-600 focus-visible:outline-2 focus-visible:outline-primary-500 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {{ form.processing ? copy.savingSettings : copy.saveSettings }}
                    </button>
                </div>
            </fieldset>
        </form>
    </section>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { useLeaveWarning } from '@/useLeaveWarning';
import ReadingActionIcon from '@/components/ReadingActionIcon.vue';
import BrowserReminders from '@/components/BrowserReminders.vue';
import type { ReaderPageProps, SettingsProps } from '@/reader-types';
import { useReaderCopy } from '@/reader-copy';
import { reconcileSettings } from '@/settings-state';

const props = defineProps<SettingsProps>();
const page = usePage<ReaderPageProps>();
const copy = useReaderCopy();
const form = useForm({ ...props.values });
const confirmedValues = ref({ ...props.values });
const collectionChanged = computed(() => form.include_deuterocanonical !== confirmedValues.value.include_deuterocanonical);

const collection = ref<HTMLDetailsElement>();

onMounted(() => {
    if (window.location.hash !== '#bible-collection' || !collection.value) return;
    collection.value.open = true;
    collection.value.querySelector('summary')?.focus();
});

watch(() => props.values, (confirmed) => {
    if (form.processing) return;
    const reconciled = reconcileSettings(form.data(), confirmedValues.value, confirmed);
    form.defaults({ ...confirmed });
    Object.assign(form, reconciled);
    confirmedValues.value = { ...confirmed };
});
const element = ref<HTMLFormElement | null>(null);
const deviceBusy = ref(false);

const reminders = computed(() => [
    { name: 'daily_reading_reminder_enabled' as const, label: copy.value.dailyReminder, help: copy.value.dailyReminderHelp },
    {
        name: 'streak_warning_enabled' as const,
        label: copy.value.streakWarning,
        help: copy.value.streakWarningHelp,
    },
]);
const otherErrors = computed(() => Object.fromEntries(Object.entries(form.errors).filter(([field]) => !['reading_timezone', 'preferred_locale'].includes(field))));
function save() {
    if (form.processing || deviceBusy.value) return;
    form.patch(props.updateUrl, {
        preserveScroll: true,
        onSuccess: () => {
            Object.assign(form, props.values);
            form.defaults({ ...props.values });
            confirmedValues.value = { ...props.values };
        },
        onError: async () => {
            await nextTick();
            element.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
        },
    });
}

useLeaveWarning(() => form.isDirty || form.processing || deviceBusy.value, () => copy.value.leaveSettings);
</script>
