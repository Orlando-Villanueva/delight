<template>
    <div>
        <ReaderDialog labelledby="recap-share-title" size="lg" :busy="sharing" @close="$emit('close')">
            <div class="space-y-4 p-5">
                <h2 id="recap-share-title" class="pe-11 text-lg font-semibold">{{ copy.sharePreview }}</h2>
                <img v-if="imageUrl" :src="imageUrl" :alt="copy.imageAlt" class="mx-auto max-h-[62dvh] max-w-full rounded-sm object-contain" />
                <output v-if="pending" class="block">{{ copy.preparing }}</output>
                <p v-if="error" role="alert" class="text-red-700 dark:text-red-300">{{ error }}</p>
                <div class="flex flex-wrap gap-3">
                    <button v-if="sharePayload" type="button" :disabled="sharing" class="min-h-11 rounded-lg bg-primary-600 px-4 font-medium text-white disabled:opacity-60" @click="share">{{ combinedShare ? copy.saveOrShare : copy.share }}</button>
                    <a v-if="file && !combinedShare" :href="imageUrl" :download="file.name" class="inline-flex min-h-11 items-center rounded-lg border px-4 font-medium" @click="$emit('save')">{{ copy.download }}</a>
                    <button v-if="error && !file" type="button" class="min-h-11 rounded-lg border px-4" @click="prepare">{{ copy.retry }}</button>
                </div>
            </div>
        </ReaderDialog>
        <Teleport to="body">
            <div v-if="!imageUrl" ref="exportRoot" aria-hidden="true" inert class="pointer-events-none fixed -left-[12000px] top-0">
                <RecapShareCard v-bind="props" />
            </div>
        </Teleport>
    </div>
</template>

<script lang="ts">
let exporterAttempt = 0;
</script>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import ReaderDialog from '@/components/ReaderDialog.vue';
import RecapShareCard from '@/components/RecapShareCard.vue';
import { recapCopy, type recapCalendar, type RecapData } from '@/annual-recap';

const props = defineProps<{
    year: number; through: string; isFinal: boolean; locale: string; logoUrl: string; shareUrl: string;
    recap: RecapData; calendar: ReturnType<typeof recapCalendar>;
}>();
const emit = defineEmits<{ close: []; handoff: []; save: [] }>();
const copy = computed(() => recapCopy(props.locale.startsWith('fr')));
const exportRoot = useTemplateRef('exportRoot');
const file = ref<File>();
const imageUrl = ref('');
const error = ref('');
const pending = ref(false);
const sharing = ref(false);
let disposed = false;

type ImageExporter = { toBlob: (element: HTMLElement, options: Record<string, unknown>) => Promise<Blob | null> };
const exportWindow = window as Window & { htmlToImage?: ImageExporter };
const isAppleMobile = /iPad|iPhone|iPod/.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
const filePayload = computed(() => file.value ? { files: [file.value] } : undefined);
const sharePayload = computed(() => {
    if (!filePayload.value || !navigator.share || !navigator.canShare?.(filePayload.value)) return undefined;

    const caption = { ...filePayload.value, text: copy.value.caption, url: props.shareUrl };
    return navigator.canShare(caption) ? caption : filePayload.value;
});
const combinedShare = computed(() => isAppleMobile && Boolean(sharePayload.value));

async function loadExporter(): Promise<ImageExporter> {
    if (exportWindow.htmlToImage) return exportWindow.htmlToImage;

    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const source = '/js/vendor/html-to-image-1.11.11.min.js';
        // A retry must not rejoin the timed-out request still held by the browser.
        script.src = exporterAttempt === 0 ? source : `${source}?retry=${exporterAttempt}`;
        exporterAttempt++;
        script.integrity = 'sha384-lELZMVO0WZSKHeOrm8rKLCq9ZXjY1+2I9uL/QyDxIXSd83b3/z5xBXb1uDoFi3P/';
        script.crossOrigin = 'anonymous';

        const cleanup = () => {
            window.clearTimeout(timeout);
            script.onload = null;
            script.onerror = null;
            script.remove();
        };
        const timeout = window.setTimeout(() => {
            cleanup();
            reject(new Error('Image exporter timed out'));
        }, 10_000);

        script.onload = () => {
            cleanup();
            if (exportWindow.htmlToImage) resolve(exportWindow.htmlToImage);
            else reject(new Error('Image exporter unavailable'));
        };
        script.onerror = () => {
            cleanup();
            reject(new Error('Image exporter could not load'));
        };
        document.head.append(script);
    });
}

async function inlineLogo(logo: HTMLImageElement) {
    await logo.decode();
    const originalSrc = logo.src;
    if (originalSrc.startsWith('data:')) return;

    const canvas = document.createElement('canvas');
    canvas.width = logo.width;
    canvas.height = logo.height;
    const context = canvas.getContext('2d');
    if (!context) return;

    try {
        context.drawImage(logo, 0, 0, canvas.width, canvas.height);
        const dataUrl = canvas.toDataURL('image/png');
        if (dataUrl === 'data:,') return;

        logo.src = dataUrl;
        await logo.decode();
    } catch {
        if (logo.src !== originalSrc) logo.src = originalSrc;
    }
}

async function prepare() {
    if (pending.value || file.value) return;

    pending.value = true;
    error.value = '';
    try {
        await nextTick();
        const card = exportRoot.value?.firstElementChild;
        if (!(card instanceof HTMLElement)) throw new Error('Share card unavailable');

        const logo = card.querySelector('img');
        const [exporter] = await Promise.all([loadExporter(), logo && inlineLogo(logo)]);
        if (disposed) return;

        const blob = await exporter.toBlob(card, { width: card.offsetWidth, height: card.offsetHeight, pixelRatio: 1, skipFonts: true });
        if (disposed) return;
        if (!blob) throw new Error('Share image unavailable');

        file.value = new File([blob], `delight-recap-${props.year}.png`, { type: 'image/png' });
        imageUrl.value = URL.createObjectURL(file.value);
    } catch {
        if (!disposed) error.value = copy.value.imageError;
    } finally {
        pending.value = false;
    }
}

async function share() {
    if (!sharePayload.value || sharing.value) return;

    sharing.value = true;
    error.value = '';
    try {
        await navigator.share(sharePayload.value);
        emit('handoff');
    } catch (exception) {
        if (!(exception instanceof DOMException && exception.name === 'AbortError')) error.value = copy.value.shareError;
    } finally {
        sharing.value = false;
    }
}

onMounted(() => void prepare());

onBeforeUnmount(() => {
    disposed = true;
    if (imageUrl.value) URL.revokeObjectURL(imageUrl.value);
});
</script>
