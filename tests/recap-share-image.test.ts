import assert from 'node:assert/strict';
import { resolveObjectURL } from 'node:buffer';
import test from 'node:test';
import { useRecapShareImage } from '../resources/js/recap-share-image.ts';

const filename = 'delight-recap-2026.png';
const image = new Blob(['test image']);

test('recovers from preparation failure without running duplicate exports', async () => {
    let calls = 0;
    const share = useRecapShareImage(filename, async () => {
        calls++;
        if (calls === 1) throw new Error('Exporter failed to load');
        return image;
    });

    await share.prepare();
    assert.equal(share.error.value, 'image');
    assert.equal(share.pending.value, false);
    assert.equal(share.imageUrl.value, '');

    const retry = share.prepare();
    assert.equal(share.pending.value, true);
    await share.prepare();
    await retry;
    assert.equal(calls, 2);
    assert.equal(share.error.value, undefined);
    assert.equal(share.file.value?.name, filename);
    assert.equal(share.file.value?.type, 'image/png');

    const url = share.imageUrl.value;
    assert.equal(await resolveObjectURL(url)?.text(), 'test image');
    share.dispose();
    assert.equal(resolveObjectURL(url), undefined);
});

test('closing during preparation discards the late result', async () => {
    const result = Promise.withResolvers<Blob>();
    let renderSignal: AbortSignal | undefined;
    const share = useRecapShareImage(filename, signal => {
        renderSignal = signal;
        return result.promise;
    });

    const loading = share.prepare();
    share.dispose();
    assert.equal(renderSignal?.aborted, true);
    result.resolve(image);
    await loading;

    assert.equal(share.pending.value, false);
    assert.equal(share.file.value, undefined);
    assert.equal(share.imageUrl.value, '');
    assert.equal(share.error.value, undefined);
});

test('native cancellation is silent and a failed handoff keeps the download ready', async () => {
    const share = useRecapShareImage(filename, async () => image);
    await share.prepare();
    const onSuccess = () => assert.fail('Unsuccessful share must not report a handoff');

    await share.handoff(async () => { throw new DOMException('Canceled', 'AbortError'); }, onSuccess);
    assert.equal(share.error.value, undefined);
    assert.equal(share.sharing.value, false);

    await share.handoff(async () => { throw new Error('Share failed'); }, onSuccess);
    assert.equal(share.error.value, 'share');
    assert.equal(share.sharing.value, false);
    assert.ok(resolveObjectURL(share.imageUrl.value));
    share.dispose();
});
