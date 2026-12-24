<script setup>
/**
 * Components/PeriodChart.vue
 *
 * The picture above a financial table: bars and lines over the periods the table shows.
 * Plain SVG, the app's colours, nothing to install. Hover a period to read its numbers.
 *
 * series: [{ key, label, type: 'bar'|'line', values: number[], tone?: 'primary'|'teal'|'amber'|'green'|'red'|'violet', signed?: boolean }]
 *   bars of the same sign are stacked; a "signed" bar series is green above zero and red below it
 */
import { computed } from 'vue';
import { compact, formatAmount, niceScale } from '@/Utils/financeFormat';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    labels: { type: Array, required: true },
    series: { type: Array, required: true },
    height: { type: Number, default: 260 },
});
const { t } = useTranslate();

const W = 880;
const H = computed(() => props.height);
const PAD = { l: 64, r: 16, t: 14, b: 30 };

const TONES = { primary: 'var(--mrp-primary)', teal: 'var(--mrp-accent-2)', amber: 'var(--mrp-accent-3)', green: 'var(--mrp-success)', red: 'var(--mrp-danger)', violet: 'var(--mrp-accent-4)' };
const tone = (s, i) => TONES[s.tone] || Object.values(TONES)[i % 6];

const n = computed(() => props.labels.length);
const bars = computed(() => props.series.filter((s) => s.type !== 'line'));
const lines = computed(() => props.series.filter((s) => s.type === 'line'));

const scale = computed(() => {
    let lo = 0, hi = 0;
    for (let i = 0; i < n.value; i++) {
        let pos = 0, neg = 0;
        for (const s of bars.value) {
            const v = Number(s.values[i]) || 0;
            if (v >= 0) pos += v; else neg += v;
        }
        hi = Math.max(hi, pos);
        lo = Math.min(lo, neg);
    }
    for (const s of lines.value) {
        for (const v of s.values) {
            hi = Math.max(hi, Number(v) || 0);
            lo = Math.min(lo, Number(v) || 0);
        }
    }
    return niceScale(lo, hi, 4);
});

const innerW = computed(() => W - PAD.l - PAD.r);
const innerH = computed(() => H.value - PAD.t - PAD.b);
const y = (v) => PAD.t + innerH.value * (1 - (v - scale.value.min) / (scale.value.max - scale.value.min || 1));
const band = computed(() => innerW.value / Math.max(1, n.value));
const x = (i) => PAD.l + band.value * (i + 0.5);
const barW = computed(() => Math.max(3, Math.min(56, band.value * 0.62)));

const stacks = computed(() => {
    const out = [];
    for (let i = 0; i < n.value; i++) {
        let pos = 0, neg = 0;
        const parts = [];
        bars.value.forEach((s, si) => {
            const v = Number(s.values[i]) || 0;
            if (Math.abs(v) < 0.005) return;
            const from = v >= 0 ? pos : neg;
            const to = from + v;
            if (v >= 0) pos = to; else neg = to;
            const color = s.signed ? (v >= 0 ? TONES.green : TONES.red) : tone(s, si);
            parts.push({ key: s.key, y: y(Math.max(from, to)), h: Math.abs(y(from) - y(to)), color });
        });
        out.push(parts);
    }
    return out;
});

const linePath = (s) => s.values.map((v, i) => (i ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(Number(v) || 0).toFixed(1)).join(' ');

const every = computed(() => Math.max(1, Math.ceil(n.value / 14)));
const tip = (i) => props.labels[i] + '\n' + props.series.map((s) => s.label + ': ' + formatAmount(s.values[i], 1).text).join('\n');
const legend = computed(() => props.series.map((s, i) => ({ key: s.key, label: s.label, line: s.type === 'line', color: s.signed ? TONES.green : tone(s, i) })));
</script>

<template>
    <figure class="pc" data-test="chart">
        <figcaption class="pc__legend">
            <span v-for="l in legend" :key="l.key" class="pc__key">
                <i class="pc__swatch" :class="{ 'is-line': l.line }" :style="{ background: l.color }"></i>{{ l.label }}
            </span>
        </figcaption>
        <svg :viewBox="`0 0 ${W} ${H}`" class="pc__svg" role="img" :aria-label="t('Chart by period')" preserveAspectRatio="xMidYMid meet" dir="ltr">
            <g>
                <template v-for="tk in scale.ticks" :key="tk">
                    <line :x1="PAD.l" :x2="W - PAD.r" :y1="y(tk)" :y2="y(tk)" class="pc__grid" :class="{ 'is-zero': tk === 0 }" />
                    <text :x="PAD.l - 8" :y="y(tk) + 4" class="pc__tick" text-anchor="end">{{ compact(tk) }}</text>
                </template>
            </g>
            <g v-for="(parts, i) in stacks" :key="'b' + i">
                <rect v-for="p in parts" :key="p.key" :x="x(i) - barW / 2" :y="p.y" :width="barW" :height="Math.max(1, p.h)" :fill="p.color" rx="2" class="pc__bar" />
            </g>
            <g v-for="(s, si) in lines" :key="s.key">
                <path :d="linePath(s)" fill="none" :stroke="tone(s, bars.length + si)" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />
                <circle v-for="(v, i) in s.values" v-show="n <= 24" :key="i" :cx="x(i)" :cy="y(Number(v) || 0)" r="3.5" :fill="tone(s, bars.length + si)" />
            </g>
            <text v-for="(l, i) in labels" v-show="i % every === 0" :key="'l' + i" :x="x(i)" :y="H - 8" class="pc__tick" text-anchor="middle">{{ l }}</text>
            <rect v-for="(l, i) in labels" :key="'h' + i" :x="PAD.l + band * i" :y="PAD.t" :width="band" :height="innerH" fill="transparent" class="pc__hit">
                <title>{{ tip(i) }}</title>
            </rect>
        </svg>
    </figure>
</template>

<style scoped>
.pc { margin: 0; }
.pc__legend { display: flex; flex-wrap: wrap; gap: var(--space-4); margin-bottom: var(--space-2); font-size: var(--text-xs); color: var(--mrp-text-secondary); font-weight: 600; }
.pc__key { display: inline-flex; align-items: center; gap: 6px; }
.pc__swatch { display: inline-block; width: 12px; height: 12px; border-radius: 3px; }
.pc__swatch.is-line { height: 3px; width: 16px; border-radius: 2px; }
.pc__svg { width: 100%; height: auto; display: block; }
.pc__grid { stroke: var(--mrp-border-light); stroke-width: 1; }
.pc__grid.is-zero { stroke: var(--mrp-text-muted); stroke-width: 1.2; }
.pc__tick { font-size: 11px; fill: var(--mrp-text-muted); font-variant-numeric: tabular-nums; }
.pc__hit:hover { fill: color-mix(in srgb, var(--mrp-primary) 7%, transparent); }
</style>
