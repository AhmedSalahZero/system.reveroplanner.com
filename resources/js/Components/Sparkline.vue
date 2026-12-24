<script setup>
/**
 * Components/Sparkline.vue
 *
 * A tiny line with a soft area under it, for the cards of the Dashboard: it shows the shape of a number over the
 * periods at a glance. Plain SVG, no axes, no numbers. An all-zero or one-point series draws a quiet flat line.
 */
import { computed } from 'vue';

const props = defineProps({
    values: { type: Array, default: () => [] },
    tone: { type: String, default: 'primary' },
    height: { type: Number, default: 44 },
});

const W = 200;
const uid = `sp${Math.random().toString(36).slice(2, 8)}`;
const TONES = { primary: 'var(--mrp-primary)', teal: 'var(--mrp-accent-2)', amber: 'var(--mrp-accent-3)', green: 'var(--mrp-success)', red: 'var(--mrp-danger)', violet: 'var(--mrp-accent-4)' };
const color = computed(() => TONES[props.tone] || TONES.primary);

const pts = computed(() => {
    const v = (props.values || []).map((x) => Number(x) || 0);
    if (v.length < 2) return [[0, props.height / 2], [W, props.height / 2]];
    const lo = Math.min(...v);
    const hi = Math.max(...v);
    const span = hi - lo || 1;
    const pad = 4;
    return v.map((x, i) => [(i / (v.length - 1)) * W, hi === lo ? props.height / 2 : pad + (props.height - pad * 2) * (1 - (x - lo) / span)]);
});
const line = computed(() => pts.value.map((p, i) => (i ? 'L' : 'M') + p[0].toFixed(1) + ' ' + p[1].toFixed(1)).join(' '));
const area = computed(() => `${line.value} L${W} ${props.height} L0 ${props.height} Z`);
const last = computed(() => pts.value[pts.value.length - 1]);
</script>

<template>
    <svg :viewBox="`0 0 ${W} ${height}`" class="spark" preserveAspectRatio="none" aria-hidden="true" data-test="spark" dir="ltr">
        <defs>
            <linearGradient :id="uid" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" :stop-color="color" stop-opacity="0.28" />
                <stop offset="100%" :stop-color="color" stop-opacity="0" />
            </linearGradient>
        </defs>
        <path :d="area" :fill="`url(#${uid})`" />
        <path :d="line" fill="none" :stroke="color" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
        <circle :cx="last[0]" :cy="last[1]" r="3" :fill="color" vector-effect="non-scaling-stroke" />
    </svg>
</template>

<style scoped>
.spark { width: 100%; height: 44px; display: block; overflow: visible; }
</style>
