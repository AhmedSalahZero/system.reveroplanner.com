<script setup>
/**
 * Statistica/Compare.vue
 *
 * Put two or more series on one chart. Series in different units get a
 * second axis on the right, or can all be shown as an index (100 = the
 * first value in the range) so their movement can be read side by side.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatChart from '@/Components/StatChart.vue';
import { useTranslate } from '@/composables/useTranslate';
import {
    RANGES, rangeStart, between, rebase, axisOf, seriesStats, formatValue, formatPercent,
} from '@/Utils/statistica';

const props = defineProps({
    allSeries: { type: Array, required: true },
    seriesData: { type: Array, required: true },
    selected: { type: Array, default: () => [] },
});

const { t } = useTranslate();

const chosen = ref([...props.selected]);
const range = ref('all');
const indexed = ref(false);

const rangeLabel = (r) => (r.key === 'all' ? t('All') : r.label);
const isChosen = (id) => chosen.value.includes(id);

function toggle(id) {
    chosen.value = isChosen(id) ? chosen.value.filter((x) => x !== id) : [...chosen.value, id];
    router.get(route('statistica.compare'), chosen.value.length ? { series: chosen.value.join(',') } : {}, {
        preserveState: true, preserveScroll: true, replace: true,
    });
}

// The series the server sent, with their values in date order.
const base = computed(() => props.seriesData
    .filter((s) => chosen.value.includes(s.id))
    .map((s) => ({
        ...s,
        all: Object.entries(s.entries ?? {}).map(([date, value]) => ({ date, value: Number(value) })).sort((a, b) => a.date.localeCompare(b.date)),
    })));

const lastDate = computed(() => base.value.reduce((m, s) => (s.all.length && s.all[s.all.length - 1].date > m ? s.all[s.all.length - 1].date : m), ''));

const windowed = computed(() => base.value.map((s) => ({
    ...s,
    points: between(s.all, rangeStart(range.value, lastDate.value), ''),
})));

const mixedUnits = computed(() => new Set(base.value.map((s) => s.unit)).size > 1);
const axes = computed(() => axisOf(base.value));

const lines = computed(() => windowed.value.map((s) => ({
    id: s.id,
    name: s.name,
    color: s.color,
    unit: indexed.value ? t('index') : s.unit,
    axis: indexed.value ? 'left' : axes.value[s.id],
    points: indexed.value ? rebase(s.points) : s.points,
})));

const stats = computed(() => windowed.value.map((s) => ({ id: s.id, name: s.name, unit: s.unit, color: s.color, ...seriesStats(s.points) })));

const leftUnit = computed(() => base.value[0]?.unit ?? '');
</script>

<template>
    <Head :title="t('Compare series — Statistica')" />

    <AppLayout>
        <template #header>
            <Link :href="route('statistica.index')" class="mrp-header-back">← {{ t('Statistica') }}</Link>
            <h1 class="mrp-header-title">{{ t('Compare series') }}</h1>
            <p class="mrp-header-sub">{{ t('Put several series on one chart to see how they move together.') }}</p>
        </template>

        <div v-if="allSeries.length === 0" class="mrp-empty mrp-card" data-test="no-series">
            <i class="ti ti-chart-line mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No series available') }}</p>
            <Link :href="route('statistica.index')" class="mrp-link-btn">{{ t('Create some series first.') }}</Link>
        </div>

        <template v-else>
            <section class="mrp-card sc-section">
                <h2 class="sc-title">{{ t('Choose the series to compare') }}</h2>
                <div class="sc-picks" role="group" :aria-label="t('Choose the series to compare')">
                    <button
                        v-for="s in allSeries" :key="s.id" type="button" class="sc-pick" :class="{ 'sc-pick--on': isChosen(s.id) }"
                        :style="{ '--series': s.color }" :aria-pressed="isChosen(s.id)" data-test="pick" @click="toggle(s.id)"
                    >
                        <i class="sc-pick__dot" aria-hidden="true"></i>{{ s.name }}<span v-if="s.unit" class="sc-pick__unit">{{ s.unit }}</span>
                    </button>
                </div>
                <p v-if="chosen.length === 0" class="mrp-body-sm mrp-muted sc-hint" data-test="hint">{{ t('Choose 2 or more series to compare them.') }}</p>
                <p v-else-if="chosen.length === 1" class="mrp-body-sm mrp-muted sc-hint" data-test="hint-one">{{ t('Choose at least one more series to compare.') }}</p>
            </section>

            <section v-if="chosen.length" class="mrp-card sc-section" data-test="chart-card">
                <div class="sc-head">
                    <h2 class="sc-title">{{ t('Chart') }}</h2>
                    <div class="sc-controls">
                        <div class="sc-seg" role="group" :aria-label="t('Date range')">
                            <button
                                v-for="r in RANGES" :key="r.key" type="button" class="sc-seg__btn"
                                :class="{ 'sc-seg__btn--on': range === r.key }" :aria-pressed="range === r.key" :data-test="`range-${r.key}`" @click="range = r.key"
                            >{{ rangeLabel(r) }}</button>
                        </div>
                        <label v-if="chosen.length >= 2" class="sc-check">
                            <input v-model="indexed" type="checkbox" data-test="indexed" /> {{ t('Show as an index (100 = start)') }}
                        </label>
                    </div>
                </div>

                <p v-if="mixedUnits && !indexed && chosen.length >= 2" class="mrp-alert mrp-alert--warning sc-alert" data-test="dual-note">
                    <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
                    <span class="mrp-alert__message">{{ t('The series have different units, so there are two axes. The left axis is in :unit; series on the right axis are in their own unit.', { unit: leftUnit || t('the first series unit') }) }}</span>
                </p>

                <StatChart :lines="lines" :height="320" :label="t('The chosen series over time')" />

                <div class="sc-legend">
                    <span v-for="l in lines" :key="l.id" class="sc-legend__item" data-test="legend">
                        <i :style="{ background: l.color }"></i>{{ l.name }}<span v-if="!indexed && l.unit" class="mrp-muted"> ({{ l.unit }})</span><span v-if="!indexed && l.axis === 'right'" class="mrp-muted"> · {{ t('right axis') }}</span>
                    </span>
                </div>
            </section>

            <section v-if="chosen.length >= 2" class="mrp-card sc-section" data-test="stats-card">
                <h2 class="sc-title">{{ t('Summary') }}</h2>
                <div class="mrp-table-wrap">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table mrp-table--compact">
                            <thead>
                                <tr>
                                    <th>{{ t('Series') }}</th><th>{{ t('Latest') }}</th><th>{{ t('Lowest') }}</th><th>{{ t('Highest') }}</th>
                                    <th>{{ t('Average') }}</th><th>{{ t('Total change') }}</th><th>{{ t('Values') }}</th><th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="s in stats" :key="s.id" data-test="stat-row">
                                    <td><span class="sc-name"><i class="sc-pick__dot" :style="{ background: s.color }"></i><b>{{ s.name }}</b> <span class="mrp-muted">{{ s.unit }}</span></span></td>
                                    <td class="mrp-num"><b>{{ formatValue(s.latest) }}</b></td>
                                    <td class="mrp-num mrp-muted">{{ formatValue(s.min) }}</td>
                                    <td class="mrp-num mrp-muted">{{ formatValue(s.max) }}</td>
                                    <td class="mrp-num mrp-muted">{{ formatValue(s.avg) }}</td>
                                    <td class="mrp-num" :class="s.totalChangePct === null ? '' : s.totalChangePct >= 0 ? 'sc-up' : 'sc-down'">{{ s.totalChangePct !== null ? formatPercent(s.totalChangePct) : '—' }}</td>
                                    <td class="mrp-num mrp-muted">{{ s.count }}</td>
                                    <td><Link :href="route('statistica.show', s.id)" class="mrp-link-btn">{{ t('Open') }} →</Link></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>
        </template>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design; each series is drawn in the colour saved with it. */
.sc-section { margin-top: var(--space-5); }
.sc-head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-3); }
.sc-title { margin: 0 0 var(--space-3); font-size: var(--text-md); font-weight: var(--fw-semibold); }
.sc-head .sc-title { margin: 0; }
.sc-controls { display: flex; gap: var(--space-3); align-items: center; flex-wrap: wrap; }
.sc-check { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--text-sm); color: var(--mrp-text-secondary); cursor: pointer; }
.sc-hint { margin: var(--space-3) 0 0; }
.sc-alert { margin: 0 0 var(--space-3); }

.sc-picks { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.sc-pick {
    display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer;
    padding: var(--space-2) var(--space-3); border-radius: var(--radius-md);
    border: 1px solid var(--mrp-border-input); background: var(--mrp-surface); color: var(--mrp-text-secondary);
    font: inherit; font-size: var(--text-sm); font-weight: var(--fw-medium);
}
.sc-pick:hover { background: var(--mrp-surface-hover); }
.sc-pick--on { border-color: var(--series); background: color-mix(in srgb, var(--series) 10%, var(--mrp-surface)); color: var(--mrp-text-primary); }
.sc-pick__dot { display: inline-block; flex: none; width: 10px; height: 10px; border-radius: 50%; background: var(--series); }
.sc-pick__unit { color: var(--mrp-text-muted); font-weight: var(--fw-regular); }

.sc-seg { display: inline-flex; border: 1px solid var(--mrp-border-input); border-radius: var(--radius-md); overflow: hidden; }
.sc-seg__btn { border: 0; background: var(--mrp-surface); color: var(--mrp-text-secondary); padding: var(--space-1) var(--space-3); font: inherit; font-size: var(--text-sm); font-weight: var(--fw-medium); cursor: pointer; }
.sc-seg__btn + .sc-seg__btn { border-inline-start: 1px solid var(--mrp-border-input); }
.sc-seg__btn:hover { background: var(--mrp-surface-hover); }
.sc-seg__btn--on { background: var(--mrp-primary); color: var(--mrp-text-on-primary); }

.sc-legend { display: flex; gap: var(--space-4); flex-wrap: wrap; margin-top: var(--space-3); font-size: var(--text-sm); }
.sc-legend__item { display: inline-flex; align-items: center; gap: var(--space-2); }
.sc-legend__item i { width: 18px; height: 3px; border-radius: 2px; }
.sc-name { display: inline-flex; align-items: center; gap: var(--space-2); }
.sc-up { color: var(--mrp-success); }
.sc-down { color: var(--mrp-danger); }
</style>
