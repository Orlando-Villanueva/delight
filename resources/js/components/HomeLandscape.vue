<template>
    <div class="landscape" :class="scene" aria-hidden="true">
        <svg viewBox="0 0 320 240" preserveAspectRatio="xMaxYMin slice">
            <defs>
                <linearGradient :id="gradientId" x2="0%" y2="100%"><stop stop-color="var(--zenith)"/><stop offset=".52" stop-color="var(--horizon)"/></linearGradient>
                <mask :id="maskId"><rect width="320" height="240" fill="white"/><circle cx="261" cy="52" r="24" fill="black"/></mask>
            </defs>
            <rect width="320" height="240" :fill="`url(#${gradientId})`"/>
            <g class="sun"><circle cx="241" cy="92" r="60" fill="var(--sun)" opacity=".14"/><circle cx="241" cy="92" r="40" fill="var(--sun)" opacity=".28"/><circle cx="241" cy="92" r="28" fill="var(--sun)"/></g>
            <g class="night-sky" fill="#ffefc3"><circle cx="249" cy="61" r="42" opacity=".06"/><circle cx="249" cy="61" r="32" opacity=".09"/><circle cx="249" cy="61" r="24" :mask="`url(#${maskId})`"/><circle v-for="([x, y, radius], index) in stars" :key="index" :cx="x" :cy="y" :r="radius"/><path d="M210 48l1 5 5 1-5 1-1 5-1-5-5-1 5-1zM282 44l1 4 4 1-4 1-1 4-1-4-4-1 4-1z"/></g>
            <path class="birds" d="M148 84q6-4 11 2 5-7 12-5m-41-13q4-3 8 1 4-5 8-4" fill="none" stroke="var(--birds)" stroke-width="2"/>
            <g class="clouds" fill="#fff1d4" opacity=".55"><path d="M132 82q19-1 26-5t30 1l33 4zM265 62q10-1 17-4t20 1l23 3z"/></g>
            <path d="M0 170 Q70 68 178 124T340 80V260H0" fill="var(--far)"/>
            <path class="mist" d="M0 145q60-22 165-6t160-17v65H0" fill="#fff5dd" opacity=".36"/>
            <path d="M0 200 Q88 197 182 141 T340 118V260H0" fill="var(--middle)"/>
            <path d="M0 140 C98 116 171 240 340 136V260H0" fill="var(--near)"/>
            <path d="M0 250 Q137 166 209 184T340 154V260H0" fill="var(--front)"/>
        </svg>
    </div>
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';

const id = useId();
const gradientId = `home-air-${id}`;
const maskId = `home-crescent-${id}`;
const stars = [[168,21,1],[228,22,1.5],[292,26,1],[178,68,1.6],[275,87,1.6],[213,94,1],[305,65,1],[194,43,1],[132,83,1],[261,16,.9],[208,13,.8],[297,98,.7],[164,96,.7],[183,85,.7]];
function currentScene() {
    const hour = new Date().getHours();
    return hour < 5 ? 'night' : hour < 8 ? 'sunrise' : hour < 17 ? 'daytime' : hour < 20 ? 'sunset' : 'night';
}
const scene = ref(currentScene());
let timer: ReturnType<typeof setInterval> | undefined;
function updateScene() { scene.value = currentScene(); }
onMounted(() => { timer = setInterval(updateScene, 60000); document.addEventListener('visibilitychange', updateScene); });
onBeforeUnmount(() => { clearInterval(timer); document.removeEventListener('visibilitychange', updateScene); });
</script>

<style scoped>
.landscape { --zenith: transparent; --horizon: transparent; --sun: #ffb465; --birds: #5b779e; --far: #8eaee0; --middle: #5c84bf; --near: #3763a3; --front: #254676; --art-height: 268px; position: absolute; inset: 0 0 0 auto; width: 48%; pointer-events: none; z-index: -1; mask-image: linear-gradient(90deg, transparent, #000 50%); background: linear-gradient(to bottom, transparent 0 calc(var(--art-height) - 1px), var(--front) calc(var(--art-height) - 1px)); }
.landscape svg { position: absolute; inset: 0; width: 100%; height: 100%; max-height: var(--art-height); }
.sunrise { --zenith: #ffdfd6; --horizon: #ffedca; --sun: #ffc467; --birds: #975569; --far: #efb6a1; --middle: #df9e96; --near: #bc8795; --front: #8c7898; }
.sunset { --zenith: #d4bfec; --horizon: #ffb68a; --sun: #ffe28d; --birds: #563964; --far: #e69eaa; --middle: #ce87a0; --near: #ab739a; --front: #805e92; }
.night { --zenith: #899ad7; --horizon: #c6d6fa; --far: #a7bcec; --middle: #839bd2; --near: #647fbd; --front: #46629b; }
@media (prefers-color-scheme: dark) {
    .sunrise { --zenith: #554868; --horizon: #ffb088; --sun: #fffae4; --birds: #f6ced3; --far: #c67d82; --middle: #965e79; --near: #634d79; --front: #3a3861; }
    .sunset { --zenith: #36295f; --horizon: #ef805b; --far: #a65372; --middle: #72386c; --near: #502e66; --front: #2b1e4e; }
    .night { --zenith: #0e1534; --horizon: #34477c; --far: #465a97; --middle: #2c3c74; --near: #1c2956; --front: #0f1638; }
}
.night-sky, .mist, .clouds, .night .sun, .night .birds { display: none; }
.night .night-sky, .sunrise .mist, .sunrise .clouds, .sunset .clouds { display: inline; }
.sunrise .sun { transform: translate(1px, 24px); } .sunset .sun { transform: translate(8px, 11px); }
.sunrise .birds, .sunset .birds { transform: translate(19px, -28px); }
.landscape:not(.daytime) { mask-image: linear-gradient(90deg, transparent, #000 61%); }
@media (max-width: 640px) { .landscape { width: 46%; --art-height: 210px; } }
@media (max-width: 640px) and (prefers-color-scheme: light) {
    .landscape:not(.daytime) { mask-image: linear-gradient(90deg, transparent, #0002 20%, #000b 53%, black 81%); }
}
@media (max-width: 365px) { .landscape { --art-height: 184px; } }
</style>
