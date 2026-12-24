<script setup>
/**
 * Statistica/Multivariate.vue
 *
 * "What may happen to this price if those prices move?"  Pick the series to
 * forecast and the series that influence it. The server finds how the target
 * has moved with them on the dates they share, and nudges the target's own
 * trend forecast by where the influencing series are heading.
 *
 * A guide to direction only: a study uses the prices typed by hand.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import StatChart from '@/Components/StatChart.vue';
import { useTranslate } from '@/composables/useTranslate';
import { formatValue, formatDate } from '@/Utils/statistica';

const props = defineProps({
    allSeries: { type: Array, required: true },
    targetId: { type: Number, default: null },
    predictorIds: { type: Array, default: () => [] },
    result: { type: Object, default: null },
    error: { type: String, default: null },
});

const { t, locale } = useTranslate();

const target = ref(props.targetId ?? '');
const predictors = ref([...props.predictorIds]);

const targetOptions = computed(() => props.allSeries);
const predictorOptions = computed(() => props.allSeries.filter((s) => s.id !== Number(target.value)));
const canRun = computed(() => Number(target.value) > 0 && predictors.value.length > 0);

function changeTarget() {
    // The series being forecast cannot also be its own influence.
    predictors.value = predictors.value.filter((id) => id !== Number(target.value));
}

function toggle(id) {
    predictors.value = predictors.value.includes(id) ? predictors.value.filter((x) => x !== id) : [...predictors.value, id];
}

function run() {
    if (!canRun.value) return;
    router.get(route('statistica.multivariate'), { target: target.value, predictors: predictors.value.join(',') }, { preserveScroll: true });
}

// ── result ────────────────────────────────────────────────────────
const lines = computed(() => {
    if (!props.result) return [];
    const r = props.result.target;
    return [{ id: r.id, name: r.name, color: r.color, unit: r.unit, axis: 'left', points: r.historical }];
});

const forecastLine = computed(() => (props.result ? {
    name: t('Forecast'), color: props.result.target.color,
    points: props.result.target.forecast,
} : null));

const fit = computed(() => {
    const r = props.result?.r_squared ?? 0;
    return r >= 0.7 ? 'strong' : r >= 0.4 ? 'moderate' : 'weak';
});
const fitText = computed(() => ({
    strong: t('Strong: the influencing series explain most of the movement.'),
    moderate: t('Moderate: they explain part of the movement. Read the forecast with care.'),
    weak: t('Weak: they explain little of the movement. Do not rely on this forecast.'),
}[fit.value]));

const directionOf = (c) => (c > 0 ? t('moves with it') : c < 0 ? t('moves against it') : t('no effect'));
</script>

<template>
    <Head :title="t('Forecast with influencing series — Statistica')" />

    <AppLayout>
        <template #header>
            <Link :href="route('statistica.index')" class="mrp-header-back">← {{ t('Statistica') }}</Link>
            <h1 class="mrp-header-title">{{ t('Forecast with influencing series') }}</h1>
            <p class="mrp-header-sub">{{ t('Pick a series and the series that influence it. The forecast follows where those series are heading.') }}</p>
        </template>

        <div v-if="allSeries.length < 2" class="mrp-empty mrp-card" data-test="few-series">
            <i class="ti ti-chart-dots mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('You need at least 2 series') }}</p>
            <Link :href="route('statistica.index')" class="mrp-link-btn">{{ t('Create some series first.') }}</Link>
        </div>

        <template v-else>
            <section class="mrp-card mv-section" data-test="picker">
                <div class="mrp-form-group">
                    <label class="mrp-form-label" for="mv-target">{{ t('Series to forecast') }} *</label>
                    <select id="mv-target" v-model="target" class="mrp-input mrp-select" data-test="target" @change="changeTarget">
                        <option value="">{{ t('Choose a series') }}</option>
                        <option v-for="s in targetOptions" :key="s.id" :value="s.id">{{ s.name }}{{ s.unit ? ` (${s.unit})` : '' }}</option>
                    </select>
                </div>

                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <p class="mrp-form-label">{{ t('Series that influence it') }} *</p>
                    <p v-if="!target" class="mrp-body-sm mrp-muted" data-test="pick-target-first">{{ t('Choose the series to forecast first.') }}</p>
                    <div v-else class="mv-picks" role="group" :aria-label="t('Series that influence it')">
                        <button
                            v-for="s in predictorOptions" :key="s.id" type="button" class="mv-pick" :class="{ 'mv-pick--on': predictors.includes(s.id) }"
                            :style="{ '--series': s.color }" :aria-pressed="predictors.includes(s.id)" data-test="predictor" @click="toggle(s.id)"
                        >
                            <i class="mv-pick__dot" aria-hidden="true"></i>{{ s.name }}
                        </button>
                    </div>
                </div>

                <div style="margin-top: var(--space-4);">
                    <button type="button" class="mrp-btn mrp-btn--primary" :disabled="!canRun" data-test="run" @click="run">
                        <i class="ti ti-chart-dots" aria-hidden="true"></i> {{ t('Run the forecast') }}
                    </button>
                </div>
            </section>

            <div v-if="error" class="mrp-alert mrp-alert--danger mv-section" data-test="error">
                <i class="ti ti-alert-circle mrp-alert__icon" aria-hidden="true"></i>
                <div class="mrp-alert__body"><p class="mrp-alert__message">{{ error }}</p></div>
            </div>

            <template v-if="result">
                <div class="mrp-kpi-row-4 mv-section" data-test="tiles">
                    <div class="mrp-card mv-tile">
                        <p class="mrp-body-sm mrp-muted">{{ t('How well they explain it') }}</p>
                        <p class="mv-tile__value mrp-num" data-test="r2">{{ (result.r_squared * 100).toFixed(1) }}%</p>
                        <p class="mrp-body-sm mrp-muted" data-test="fit-text">{{ fitText }}</p>
                    </div>
                    <div class="mrp-card mv-tile">
                        <p class="mrp-body-sm mrp-muted">{{ t('Dates they share') }}</p>
                        <p class="mv-tile__value mrp-num" data-test="overlap">{{ result.overlap_count }}</p>
                        <p class="mrp-body-sm mrp-muted">{{ t('values used to measure the link') }}</p>
                    </div>
                    <div class="mrp-card mv-tile">
                        <p class="mrp-body-sm mrp-muted">{{ t('Influencing series') }}</p>
                        <p class="mv-tile__value mrp-num">{{ result.coefficients.length }}</p>
                        <p class="mrp-body-sm mrp-muted" data-test="influencers">{{ result.coefficients.map((c) => c.series_name).join(', ') }}</p>
                    </div>
                    <div class="mrp-card mv-tile">
                        <p class="mrp-body-sm mrp-muted">{{ t('Forecast steps') }}</p>
                        <p class="mv-tile__value mrp-num" data-test="steps">{{ result.target.forecast.length }}</p>
                        <p class="mrp-body-sm mrp-muted">{{ result.target.frequency }}</p>
                    </div>
                </div>

                <section class="mrp-card mv-section" data-test="chart-card">
                    <h2 class="mv-title">{{ t('Forecast of :name', { name: result.target.name }) }}</h2>
                    <StatChart :lines="lines" :forecast="forecastLine" area :height="300" :label="t('Forecast of :name', { name: result.target.name })" />
                    <p class="mrp-body-sm mrp-muted mv-note">
                        <i class="ti ti-info-circle" aria-hidden="true"></i>
                        {{ t('A guide to direction only. A study uses the prices you type by hand, never a forecast.') }}
                    </p>
                </section>

                <section class="mrp-card mv-section" data-test="coefficients">
                    <h2 class="mv-title">{{ t('How each series moves it') }}</h2>
                    <div class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table mrp-table--compact">
                                <thead><tr><th>{{ t('Series') }}</th><th>{{ t('Effect on :name per 1 unit', { name: result.target.name }) }}</th><th>{{ t('Direction') }}</th></tr></thead>
                                <tbody>
                                    <tr v-for="c in result.coefficients" :key="c.series_id" data-test="coef-row">
                                        <td><b>{{ c.series_name }}</b></td>
                                        <td class="mrp-num">{{ c.coefficient >= 0 ? '+' : '' }}{{ formatValue(c.coefficient) }}</td>
                                        <td class="mrp-muted">{{ directionOf(c.coefficient) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="mrp-card mv-section" data-test="forecast-table">
                    <h2 class="mv-title">{{ t('The forecast, step by step') }}</h2>
                    <div class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table mrp-table--compact">
                                <thead><tr><th>{{ t('Date') }}</th><th>{{ t('Own trend') }}</th><th>{{ t('With influencing series') }}</th><th>{{ t('Lowest') }}</th><th>{{ t('Highest') }}</th></tr></thead>
                                <tbody>
                                    <tr v-for="f in result.target.forecast" :key="f.date" data-test="fc-row">
                                        <td>{{ formatDate(f.date, locale) }}</td>
                                        <td class="mrp-num mrp-muted">{{ formatValue(f.baseline) }}</td>
                                        <td class="mrp-num"><b>{{ formatValue(f.value) }}</b></td>
                                        <td class="mrp-num mrp-muted">{{ formatValue(f.lower) }}</td>
                                        <td class="mrp-num mrp-muted">{{ formatValue(f.upper) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </template>
        </template>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design; each series is drawn in the colour saved with it. */
.mv-section { margin-top: var(--space-5); }
.mv-title { margin: 0 0 var(--space-3); font-size: var(--text-md); font-weight: var(--fw-semibold); }
.mv-note { margin: var(--space-3) 0 0; display: flex; gap: var(--space-2); align-items: flex-start; }
.mv-tile { display: flex; flex-direction: column; gap: var(--space-1); }
.mv-tile p { margin: 0; }
.mv-tile__value { font-size: var(--text-xl); font-weight: var(--fw-bold); }

.mv-picks { display: flex; gap: var(--space-2); flex-wrap: wrap; }
.mv-pick {
    display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer;
    padding: var(--space-2) var(--space-3); border-radius: var(--radius-md);
    border: 1px solid var(--mrp-border-input); background: var(--mrp-surface); color: var(--mrp-text-secondary);
    font: inherit; font-size: var(--text-sm); font-weight: var(--fw-medium);
}
.mv-pick:hover { background: var(--mrp-surface-hover); }
.mv-pick--on { border-color: var(--series); background: color-mix(in srgb, var(--series) 10%, var(--mrp-surface)); color: var(--mrp-text-primary); }
.mv-pick__dot { display: inline-block; flex: none; width: 10px; height: 10px; border-radius: 50%; background: var(--series); }
</style>
