import { ref } from 'vue';

export function useRecapShareImage(filename: string, render: (signal: AbortSignal) => Promise<Blob | null>) {
    const file = ref<File>();
    const imageUrl = ref('');
    const error = ref<'image' | 'share'>();
    const pending = ref(false);
    const sharing = ref(false);
    const lifetime = new AbortController();
    const { signal } = lifetime;

    async function prepare() {
        if (signal.aborted || pending.value || file.value) return;

        pending.value = true;
        error.value = undefined;
        try {
            const blob = await render(signal);
            if (signal.aborted) return;
            if (!blob) throw new Error('Share image unavailable');

            const png = new File([blob], filename, { type: 'image/png' });
            imageUrl.value = URL.createObjectURL(png);
            file.value = png;
        } catch {
            if (!signal.aborted) error.value = 'image';
        } finally {
            pending.value = false;
        }
    }

    async function handoff(send: () => Promise<void>, onSuccess: () => void) {
        if (signal.aborted || sharing.value) return;

        sharing.value = true;
        error.value = undefined;
        try {
            await send();
            if (!signal.aborted) onSuccess();
        } catch (exception) {
            if (!signal.aborted && !(exception instanceof DOMException && exception.name === 'AbortError')) error.value = 'share';
        } finally {
            sharing.value = false;
        }
    }

    function dispose() {
        lifetime.abort();
        if (imageUrl.value) URL.revokeObjectURL(imageUrl.value);
        imageUrl.value = '';
        file.value = undefined;
    }

    return { file, imageUrl, error, pending, sharing, prepare, handoff, dispose };
}
