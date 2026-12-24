<script setup>
/**
 * Components/StatChart.vue
 *
 * One line chart for every Statistica page: a series over time, several
 * series on top of each other (with a second axis for series in another
 * unit), and an optional forecast with its band.
 *
 *   lines    [{ id, name, color, unit, axis: 'left' | 'right', dashed, points: [{ date, value }] }]
 *   forecast { name, color, points: [{ date, value, upper, lower }] }   (optional)
 *   area     true = a soft fill under the first line (one-series charts)
 *
 * Drawn in plain SVG. Text and grid use the REVERO tokens; only the lines
 * take the colour saved with each series. Move the pointer over the chart
 * to read the values of that date.
 */
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { useTranslate } from '@/composables/useTranslate';
import {
    dayNumber, niceTicks, linear, pathOf, bandPath,
    formatValue, formatDate, formatDateShort,
} from '@/Utils/statistica';

const props = defineProps({
    lines: { type: Array, default: () => [] },
    forecast: { type: Object, default: null },
    height: { type: Number, default: 260 },
    area: { type: Boolean, default: false },
    label: { type: String, default: '' },
});

const { t, locale } = useTranslate();

const box = ref(null);
const width = ref(800);
let observer = null;

onMounted(() => {
    const measure = () => {
        const w = box.value?.clientWidth;
        if (w) width.value = w;
    };
    measure();
    if (typeof ResizeObserver !== 'undefined' && box.value) {
        observer = new ResizeObserver(measure);
        observer.observe(box.value);
    }
});
onBeforeUnmount(() => observer?.disconnect());

const hasRight = computed(() => props.lines.some((l) => l.axis === 'right'));
const pad = computed(() => ({ l: 62, r: hasRight.value ? 62 : 16, t: 12, b: 26 }));

const forecastPoints = computed(() => props.forecast?.points ?? []);

const domainX = computed(() => {
    const days = [];
    props.lines.forEach((l) => l.points.forEach((p) => days.push(dayNumber(p.date))));
    forecastPoints.value.forEach((p) => days.push(dayNumber(p.date)));
    if (!days.length) return null;
    let min = Math.min(...days);
    let max = Math.max(...days);
    if (min === max) { min -= 1; max += 1; }
    return [min, max];
});

function domainY(side) {
    const values = [];
    props.lines.filter((l) => (l.axis === 'right') === (side === 'right')).forEach((l) => l.points.forEach((p) => values.push(Number(p.value))));
    if (side === 'left') {
        forecastPoints.value.forEach((p) => values.push(p.value, p.upper, p.lower));
    }
    const clean = values.filter((v) => Number.isFinite(v));
    if (!clean.length) return null;
    const ticks = niceTicks(Math.min(...clean), Math.max(...clean), 5);
    return { ticks, min: ticks[0], max: ticks[ticks.length - 1] };
}
const left = computed(() => domainY('left'));
const right = computed(() => domainY('right'));

const sx = computed(() => (domainX.value ? linear(domainX.value[0], domainX.value[1], pad.value.l, width.value - pad.value.r) : null));
const syLeft = computed(() => (left.value ? linear(left.value.max, left.value.min, pad.value.t, props.height - pad.value.b) : null));
const syRight = computed(() => (right.value ? linear(right.value.max, right.value.min, pad.value.t, props.height - pad.value.b) : null));
const syOf = (line) => (line.axis === 'right' ? syRight.value : syLeft.value);

const drawn = computed(() => props.lines.map((line, index) => {
    const sy = syOf(line);
    const points = sy && sx.value
        ? line.points.map((p) => ({ x: sx.value(dayNumber(p.date)), y: sy(Number(p.value)), date: p.date, value: Number(p.value) }))
        : [];
    const path = pathOf(points);
    const base = props.height - pad.value.b;
    const areaPath = props.area && index === 0 && points.length > 1
        ? `${path} L${points[points.length - 1].x.toFixed(2)},${base} L${points[0].x.toFixed(2)},${base} Z`
        : '';
    return { ...line, drawnPoints: points, path, areaPath };
}));

const drawnForecast = computed(() => {
    if (!props.forecast || !forecastPoints.value.length || !sx.value || !syLeft.value) return null;
    const mk = (key) => forecastPoints.value.map((p) => ({ x: sx.value(dayNumber(p.date)), y: syLeft.value(p[key]) }));
    // The forecast line starts where the real line ends, so the two meet.
    const lead = drawn.value[0]?.drawnPoints.slice(-1) ?? [];
    return {
        color: props.forecast.color,
        name: props.forecast.name,
        line: pathOf([...lead.map((p) => ({ x: p.x, y: p.y })), ...mk('value')]),
        band: bandPath(mk('upper'), mk('lower')),
    };
});

const xTicks = computed(() => {
    if (!domainX.value || !sx.value) return [];
    const [a, b] = domainX.value;
    const n = Math.min(6, Math.max(2, Math.floor((width.value - pad.value.l - pad.value.r) / 110)));
    return Array.from({ length: n }, (_, i) => {
        const day = a + ((b - a) * i) / (n - 1);
        const date = new Date(Math.round(day) * 86400000).toISOString().slice(0, 10);
        return { x: sx.value(day), label: formatDateShort(date, locale.value) };
    });
});

const gridLeft = computed(() => (left.value && syLeft.value ? left.value.ticks.map((v) => ({ y: syLeft.value(v), label: formatValue(v) })) : []));
const gridRight = computed(() => (right.value && syRight.value ? right.value.ticks.map((v) => ({ y: syRight.value(v), label: formatValue(v) })) : []));

// ── hover ─────────────────────────────────────────────────────────
const hover = ref(null);

const hoverDates = computed(() => {
    const set = new Set();
    props.lines.forEach((l) => l.points.forEach((p) => set.add(p.date)));
    forecastPoints.value.forEach((p) => set.add(p.date));
    return [...set].sort();
});

function onMove(event) {
    if (!sx.value || !hoverDates.value.length) return;
    const rect = event.currentTarget.getBoundingClientRect();
    const x = event.clientX - rect.left;
    let best = null;
    let bestGap = Infinity;
    for (const date of hoverDates.value) {
        const gap = Math.abs(sx.value(dayNumber(date)) - x);
        if (gap < bestGap) { bestGap = gap; best = date; }
    }
    if (!best) return;

    const rows = drawn.value
        .map((l) => {
            const p = l.drawnPoints.find((q) => q.date === best);
            return p ? { id: l.id, name: l.name, color: l.color, unit: l.unit, value: p.value, y: p.y } : null;
        })
        .filter(Boolean);
    const f = forecastPoints.value.find((p) => p.date === best);

    hover.value = { date: best, x: sx.value(dayNumber(best)), rows, forecast: f ?? null };
}

const tipStyle = computed(() => {
    if (!hover.value) return {};
    const tipWidth = 190;
    const x = Math.min(Math.max(hover.value.x + 12, 4), width.value - tipWidth - 4);
    return { insetInlineStart: `${x}px`, top: `${pad.value.t}px`, width: `${tipWidth}px` };
});
</script>

<template>
    <div ref="box" class="sc" data-test="chart" :style="{ height: `${height}px` }">
        <svg
            v-if="domainX"
            class="sc__svg"
            :width="width"
            :height="height"
            :viewBox="`0 0 ${width} ${height}`"
            role="img"
            :aria-label="label || t('Chart of the values over time')"
            @mousemove="onMove"
            @mouseleave="hover = null"
        >
            <g v-for="(g, i) in gridLeft" :key="`gl${i}`">
                <line class="sc__grid" :x1="pad.l" :x2="width - pad.r" :y1="g.y" :y2="g.y" />
                <text class="sc__axis" :x="pad.l - 8" :y="g.y + 4" text-anchor="end">{{ g.label }}</text>
            </g>
            <text v-for="(g, i) in gridRight" :key="`gr${i}`" class="sc__axis" :x="width - pad.r + 8" :y="g.y + 4" text-anchor="start">{{ g.label }}</text>
            <text v-for="(x, i) in xTicks" :key="`x${i}`" class="sc__axis" :x="x.x" :y="height - 6" text-anchor="middle">{{ x.label }}</text>

            <path v-if="drawnForecast" class="sc__band" :d="drawnForecast.band" :style="{ fill: drawnForecast.color }" data-test="chart-band" />
            <path v-if="drawnForecast" class="sc__line sc__line--dashed" :d="drawnForecast.line" :style="{ stroke: drawnForecast.color }" data-test="chart-forecast" />

            <template v-for="l in drawn" :key="l.id">
                <path v-if="l.areaPath" class="sc__area" :d="l.areaPath" :style="{ fill: l.color }" />
                <path class="sc__line" :class="{ 'sc__line--dashed': l.dashed }" :d="l.path" :style="{ stroke: l.color }" data-test="chart-line" />
                <circle v-if="l.drawnPoints.length === 1" :cx="l.drawnPoints[0].x" :cy="l.drawnPoints[0].y" r="4" :style="{ fill: l.color }" />
            </template>

            <template v-if="hover">
                <line class="sc__cross" :x1="hover.x" :x2="hover.x" :y1="pad.t" :y2="height - pad.b" />
                <circle v-for="r in hover.rows" :key="r.id" class="sc__dot" :cx="hover.x" :cy="r.y" r="4" :style="{ fill: r.color }" />
            </template>
        </svg>

        <p v-else class="sc__empty mrp-muted" data-test="chart-empty">{{ t('Not enough data to draw a chart yet. Add at least 2 values.') }}</p>

        <div v-if="hover" class="sc__tip" :style="tipStyle" data-test="chart-tip">
            <p class="sc__tip-date">{{ formatDate(hover.date, locale) }}</p>
            <p v-for="r in hover.rows" :key="r.id" class="sc__tip-row">
                <span class="sc__tip-name"><i :style="{ background: r.color }"></i>{{ r.name }}</span>
                <b class="mrp-num">{{ formatValue(r.value) }}</b>
            </p>
            <template v-if="hover.forecast">
                <p class="sc__tip-row">
                    <span class="sc__tip-name"><i :style="{ background: forecast.color }"></i>{{ t('Forecast') }}</span>
                    <b class="mrp-num">{{ formatValue(hover.forecast.value) }}</b>
                </p>
                <p class="sc__tip-range mrp-muted">{{ formatValue(hover.forecast.lower) }} – {{ formatValue(hover.forecast.upper) }}</p>
            </template>
        </div>
    </div>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design; the lines take the colour saved with each series. */
.sc { position: relative; width: 100%; }
.sc__svg { display: block; width: 100%; height: 100%; }
.sc__grid { stroke: var(--mrp-border-light); stroke-width: 1; }
.sc__axis { fill: var(--mrp-text-muted); font-size: 10px; }
.sc__line { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; }
.sc__line--dashed { stroke-dasharray: 6 4; }
.sc__area { opacity: 0.1; }
.sc__band { opacity: 0.14; stroke: none; }
.sc__cross { stroke: var(--mrp-border-input); stroke-width: 1; stroke-dasharray: 3 3; }
.sc__dot { stroke: var(--mrp-surface); stroke-width: 2; }
.sc__empty { display: flex; align-items: center; justify-content: center; height: 100%; margin: 0; text-align: center; }

.sc__tip {
    position: absolute; pointer-events: none; z-index: 2;
    background: var(--mrp-surface); border: 1px solid var(--mrp-border); border-radius: var(--radius-md);
    padding: var(--space-2) var(--space-3); box-shadow: 0 6px 18px color-mix(in srgb, var(--mrp-text-primary) 14%, transparent);
}
.sc__tip-date { margin: 0 0 var(--space-1); font-size: var(--text-xs); font-weight: var(--fw-semibold); color: var(--mrp-text-secondary); }
.sc__tip-row { margin: 0; display: flex; justify-content: space-between; gap: var(--space-3); font-size: var(--text-sm); }
.sc__tip-name { display: inline-flex; align-items: center; gap: var(--space-2); min-width: 0; color: var(--mrp-text-secondary); }
.sc__tip-name i { flex: none; width: 8px; height: 8px; border-radius: 50%; }
.sc__tip-range { margin: 0; font-size: var(--text-xs); text-align: end; }
</style>
