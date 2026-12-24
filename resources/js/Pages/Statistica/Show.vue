<script setup>
/**
 * Statistica/Show.vue
 *
 * One series: its latest value and changes, the chart (with a simple
 * forecast on request), growth from period to period and year on year, and
 * every dated value. The company admin can type a value, change or delete
 * values, and import a CSV / Excel file. Everyone else can look.
 *
 * The forecast is a guide to direction only. A study uses the prices typed
 * by hand, never a forecast.
 */
import { computed, ref, reactive } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import StatChart from '@/Components/StatChart.vue';
import { useTranslate } from '@/composables/useTranslate';
import {
    RANGES, rangeStart, formatValue, formatPercent, formatDate, seriesStats, lastChange,
} from '@/Utils/statistica';

const props = defineProps({
    series: { type: Object, required: true },
    entries: { type: Array, required: true },
    forecast: { type: Array, default: () => [] },
    growth: { type: Object, default: () => ({}) },
    filters: { type: Object, required: true },
    bounds: { type: Object, default: () => ({ first: null, last: null, count: 0 }) },
    canEdit: { type: Boolean, default: false },
});

const { t, locale } = useTranslate();

const categoryLabel = (key) => ({
    commodities: t('Materials & commodities'),
    fx_rates: t('Exchange rates'),
    oil_energy: t('Fuel & energy'),
    interest_rates: t('Interest rates'),
    custom: t('Custom'),
}[key] ?? key);

const frequencyLabel = (key) => ({
    daily: t('Daily'), weekly: t('Weekly'), monthly: t('Monthly'), quarterly: t('Quarterly'),
}[key] ?? key);

const rangeLabel = (r) => (r.key === 'all' ? t('All') : r.label);

// ── numbers at the top ────────────────────────────────────────────
const stats = computed(() => seriesStats(props.entries));
const change = computed(() => lastChange(props.entries));
const lastYoy = computed(() => (props.growth?.yoy?.length ? props.growth.yoy[props.growth.yoy.length - 1].pct : null));

// ── date range ────────────────────────────────────────────────────
const customStart = ref(props.filters.start_date);
const customEnd = ref(props.filters.end_date);

const activeRange = computed(() => {
    if (props.filters.mode === 'all') return 'all';
    const hit = RANGES.find((r) => r.key !== 'all'
        && props.filters.start_date === rangeStart(r.key, props.bounds.last)
        && props.filters.end_date === props.bounds.last);
    return hit ? hit.key : '';
});

function load(start, end) {
    router.get(route('statistica.show', props.series.id), { start_date: start, end_date: end }, { preserveState: true, preserveScroll: true, replace: true });
}

function pickRange(key) {
    if (key === 'all') {
        customStart.value = '';
        customEnd.value = '';
        load('', '');
        return;
    }
    customStart.value = rangeStart(key, props.bounds.last);
    customEnd.value = props.bounds.last;
    load(customStart.value, customEnd.value);
}

function applyCustom() {
    if (customStart.value && customEnd.value) load(customStart.value, customEnd.value);
}

// ── chart ─────────────────────────────────────────────────────────
const showForecast = ref(true);

const lines = computed(() => [{
    id: props.series.id,
    name: props.series.name,
    color: props.series.color,
    unit: props.series.unit,
    axis: 'left',
    points: props.entries.map((e) => ({ date: e.entry_date, value: e.value })),
}]);

const chartForecast = computed(() => (
    showForecast.value && props.forecast.length
        ? { name: t('Forecast'), color: props.series.color, points: props.forecast }
        : null
));

// ── growth bars ───────────────────────────────────────────────────
const growthKind = ref('pop');
const growthRows = computed(() => (growthKind.value === 'yoy' ? props.growth?.yoy : props.growth?.pop) ?? []);

const bars = computed(() => {
    const rows = growthRows.value.slice(-48);
    if (!rows.length) return { items: [], zero: 60 };
    const top = Math.max(...rows.map((r) => Math.abs(r.pct)), 1);
    const slot = 800 / rows.length;
    return {
        zero: 60,
        items: rows.map((r, i) => {
            const h = (Math.abs(r.pct) / top) * 54;
            return { x: i * slot + slot * 0.12, w: slot * 0.76, y: r.pct >= 0 ? 60 - h : 60, h: Math.max(h, 1), up: r.pct >= 0, date: r.date, pct: r.pct };
        }),
    };
});

// ── the table of values ───────────────────────────────────────────
const SHOWN_AT_FIRST = 100;
const visible = ref(SHOWN_AT_FIRST);

const withChange = computed(() => props.entries.map((e, i) => {
    const prev = i > 0 ? props.entries[i - 1].value : null;
    return { ...e, change: prev === null ? null : e.value - prev, pct: prev ? ((e.value - prev) / Math.abs(prev)) * 100 : null };
}));
const newestFirst = computed(() => [...withChange.value].reverse());
const rows = computed(() => newestFirst.value.slice(0, visible.value));

const selected = ref([]);
const allSelected = computed(() => rows.value.length > 0 && rows.value.every((r) => selected.value.includes(r.id)));

function toggleAll() {
    selected.value = allSelected.value ? [] : rows.value.map((r) => r.id);
}

function bulkDelete() {
    if (!selected.value.length) return;
    if (confirm(t('Delete :n selected values? This cannot be undone.', { n: selected.value.length }))) {
        router.post(route('statistica.entries.bulk-delete', props.series.id), { ids: selected.value }, {
            preserveScroll: true,
            onSuccess: () => { selected.value = []; },
        });
    }
}

// ── add / change a value ──────────────────────────────────────────
const entryModal = reactive({ show: false, editing: null });
const entryForm = useForm({ entry_date: '', value: '', notes: '' });

function openEntry(entry = null) {
    entryModal.editing = entry;
    entryForm.clearErrors();
    entryForm.entry_date = entry ? entry.entry_date : '';
    entryForm.value = entry ? String(entry.value) : '';
    entryForm.notes = entry?.notes ?? '';
    entryModal.show = true;
}

function saveEntry() {
    const options = { preserveScroll: true, onSuccess: () => { entryModal.show = false; } };
    if (entryModal.editing) {
        entryForm.put(route('statistica.entries.update', [props.series.id, entryModal.editing.id]), options);
    } else {
        entryForm.post(route('statistica.entries.store', props.series.id), options);
    }
}

function deleteEntry(entry) {
    if (confirm(t('Delete the value of :date?', { date: formatDate(entry.entry_date, locale.value) }))) {
        router.delete(route('statistica.entries.destroy', [props.series.id, entry.id]), { preserveScroll: true });
    }
}

// ── import ────────────────────────────────────────────────────────
const importOpen = ref(false);
const importForm = useForm({ file: null });

function pickFile(event) {
    importForm.file = event.target.files?.[0] ?? null;
}

function runImport() {
    importForm.post(route('statistica.import', props.series.id), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { importOpen.value = false; importForm.reset(); },
    });
}

const tone = (n) => (n === null || n === 0 ? '' : n > 0 ? 'st-up' : 'st-down');
</script>

<template>
    <Head :title="t(':name — Statistica', { name: series.name })" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('statistica.index')" class="mrp-header-back">← {{ t('Statistica') }}</Link>
                    <h1 class="mrp-header-title"><i class="ss-dot" :style="{ background: series.color }" aria-hidden="true"></i> {{ series.name }}</h1>
                    <p class="mrp-header-sub" data-test="subtitle">
                        {{ categoryLabel(series.category) }} · {{ frequencyLabel(series.frequency) }}<template v-if="series.unit"> · {{ t('Unit: :unit', { unit: series.unit }) }}</template><template v-if="series.source"> · {{ t('Source: :source', { source: series.source }) }}</template>
                    </p>
                </div>
                <div class="ss-actions">
                    <template v-if="canEdit">
                        <button type="button" class="mrp-btn mrp-btn--outline" data-test="open-import" @click="importOpen = true">
                            <i class="ti ti-upload" aria-hidden="true"></i> {{ t('Import CSV / Excel') }}
                        </button>
                        <a :href="route('statistica.template')" class="mrp-btn mrp-btn--outline" data-test="template">
                            <i class="ti ti-download" aria-hidden="true"></i> {{ t('Template') }}
                        </a>
                        <button type="button" class="mrp-btn mrp-btn--primary" data-test="add-entry" @click="openEntry()">+ {{ t('Add a value') }}</button>
                    </template>
                    <span v-else class="mrp-badge" data-test="view-only">{{ t('View only') }}</span>
                </div>
            </div>
        </template>

        <div v-if="$page.props.flash?.success" class="mrp-alert mrp-alert--success" data-test="flash">
            <i class="ti ti-circle-check mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ $page.props.flash.success }}</p></div>
        </div>

        <div class="mrp-kpi-row-4" data-test="tiles">
            <div class="mrp-card ss-tile">
                <p class="mrp-body-sm mrp-muted">{{ t('Latest value') }}</p>
                <p class="ss-tile__value mrp-num" data-test="tile-latest">{{ stats.latest !== null ? formatValue(stats.latest) : '—' }}</p>
                <p class="mrp-body-sm mrp-muted">{{ stats.count ? [series.unit, formatDate(entries[entries.length - 1].entry_date, locale)].filter(Boolean).join(' · ') : t('No values yet') }}</p>
            </div>
            <div class="mrp-card ss-tile">
                <p class="mrp-body-sm mrp-muted">{{ t('Last change') }}</p>
                <p class="ss-tile__value mrp-num" :class="tone(change.change)" data-test="tile-change">{{ change.change !== null ? (change.change >= 0 ? '+' : '') + formatValue(change.change) : '—' }}</p>
                <p class="mrp-body-sm" :class="tone(change.pct)">{{ change.pct !== null ? formatPercent(change.pct) : '' }}</p>
            </div>
            <div class="mrp-card ss-tile">
                <p class="mrp-body-sm mrp-muted">{{ t('Values shown') }}</p>
                <p class="ss-tile__value mrp-num" data-test="tile-count">{{ entries.length }}</p>
                <p class="mrp-body-sm mrp-muted">{{ entries.length ? `${formatDate(entries[0].entry_date, locale)} → ${formatDate(entries[entries.length - 1].entry_date, locale)}` : t('No range') }}</p>
            </div>
            <div class="mrp-card ss-tile">
                <p class="mrp-body-sm mrp-muted">{{ t('Year on year') }}</p>
                <p class="ss-tile__value mrp-num" :class="tone(lastYoy)" data-test="tile-yoy">{{ lastYoy !== null ? formatPercent(lastYoy, 1) : '—' }}</p>
                <p class="mrp-body-sm mrp-muted">{{ t('against the same date last year') }}</p>
            </div>
        </div>

        <!-- Chart -->
        <section class="mrp-card ss-section" data-test="chart-card">
            <div class="ss-head">
                <h2 class="ss-title">{{ t('History') }}</h2>
                <div class="ss-controls">
                    <div class="ss-seg" role="group" :aria-label="t('Date range')">
                        <button
                            v-for="r in RANGES" :key="r.key" type="button" class="ss-seg__btn"
                            :class="{ 'ss-seg__btn--on': activeRange === r.key }" :aria-pressed="activeRange === r.key" :data-test="`range-${r.key}`" @click="pickRange(r.key)"
                        >{{ rangeLabel(r) }}</button>
                    </div>
                    <div class="ss-dates">
                        <input v-model="customStart" type="date" class="mrp-input" :aria-label="t('From')" data-test="from" />
                        <input v-model="customEnd" type="date" class="mrp-input" :aria-label="t('To')" data-test="to" />
                        <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" data-test="apply-range" @click="applyCustom">{{ t('Apply') }}</button>
                    </div>
                    <label v-if="forecast.length" class="ss-check">
                        <input v-model="showForecast" type="checkbox" data-test="toggle-forecast" /> {{ t('Show forecast') }}
                    </label>
                </div>
            </div>

            <StatChart :lines="lines" :forecast="chartForecast" area :height="280" :label="t('History of :name', { name: series.name })" />

            <p v-if="chartForecast" class="mrp-body-sm mrp-muted ss-note" data-test="forecast-note">
                <i class="ti ti-info-circle" aria-hidden="true"></i>
                {{ t('The dashed line is a simple trend forecast with its likely range. It shows direction only — a study uses the prices you type by hand.') }}
            </p>
            <p v-else-if="bounds.count > 0 && bounds.count < 4" class="mrp-body-sm mrp-muted ss-note" data-test="need-four">
                {{ t('A forecast needs at least 4 values.') }}
            </p>
        </section>

        <!-- Growth -->
        <section v-if="growthRows.length || bounds.count > 1" class="mrp-card ss-section" data-test="growth-card">
            <div class="ss-head">
                <h2 class="ss-title">{{ t('Growth') }}</h2>
                <div class="ss-seg" role="group" :aria-label="t('Growth')">
                    <button type="button" class="ss-seg__btn" :class="{ 'ss-seg__btn--on': growthKind === 'pop' }" :aria-pressed="growthKind === 'pop'" data-test="growth-pop" @click="growthKind = 'pop'">{{ t('Period to period') }}</button>
                    <button type="button" class="ss-seg__btn" :class="{ 'ss-seg__btn--on': growthKind === 'yoy' }" :aria-pressed="growthKind === 'yoy'" data-test="growth-yoy" @click="growthKind = 'yoy'">{{ t('Year on year') }}</button>
                </div>
            </div>
            <svg v-if="bars.items.length" class="ss-bars" viewBox="0 0 800 120" preserveAspectRatio="none" role="img" :aria-label="t('Growth from one period to the next')" data-test="growth-bars">
                <line class="ss-bars__zero" x1="0" x2="800" :y1="bars.zero" :y2="bars.zero" />
                <rect v-for="b in bars.items" :key="b.date" :class="b.up ? 'ss-bar--up' : 'ss-bar--down'" :x="b.x" :y="b.y" :width="b.w" :height="b.h"><title>{{ formatDate(b.date, locale) }}: {{ formatPercent(b.pct) }}</title></rect>
            </svg>
            <p v-else class="mrp-muted" data-test="growth-empty">{{ growthKind === 'yoy' ? t('Year on year needs values from a year earlier.') : t('Not enough values yet.') }}</p>
        </section>

        <!-- Values and forecast side by side -->
        <div class="ss-split">
        <section class="mrp-card ss-section" data-test="values-card">
            <div class="ss-head">
                <h2 class="ss-title">{{ t('Values') }} <span class="mrp-body-sm mrp-muted">({{ entries.length }})</span></h2>
                <button v-if="canEdit && selected.length" type="button" class="mrp-btn mrp-btn--danger mrp-btn--sm" data-test="bulk-delete" @click="bulkDelete">
                    <i class="ti ti-trash" aria-hidden="true"></i> {{ t('Delete :n selected', { n: selected.length }) }}
                </button>
            </div>

            <p v-if="entries.length === 0" class="mrp-muted" data-test="no-values">{{ canEdit ? t('No values in this range. Add one, or import a file.') : t('No values in this range.') }}</p>

            <div v-else class="mrp-table-wrap">
                <div class="mrp-table-scroll">
                    <table class="mrp-table mrp-table--compact">
                        <thead>
                            <tr>
                                <th v-if="canEdit" style="width: 36px;"><input type="checkbox" :checked="allSelected" :aria-label="t('Select all')" data-test="select-all" @change="toggleAll" /></th>
                                <th>{{ t('Date') }}</th>
                                <th>{{ t('Value') }}</th>
                                <th>{{ t('Change') }}</th>
                                <th>{{ t('Notes') }}</th>
                                <th>{{ t('Added by') }}</th>
                                <th v-if="canEdit"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="e in rows" :key="e.id" data-test="entry-row">
                                <td v-if="canEdit"><input v-model="selected" type="checkbox" :value="e.id" :aria-label="t('Select')" data-test="select-row" /></td>
                                <td>{{ formatDate(e.entry_date, locale) }}</td>
                                <td class="mrp-num"><b>{{ formatValue(e.value) }}</b></td>
                                <td class="mrp-num" :class="tone(e.change)">
                                    <template v-if="e.change !== null">{{ e.change >= 0 ? '+' : '' }}{{ formatValue(e.change) }} <span v-if="e.pct !== null" class="mrp-body-sm">({{ formatPercent(e.pct) }})</span></template>
                                    <template v-else>—</template>
                                </td>
                                <td class="mrp-muted">{{ e.notes }}</td>
                                <td class="mrp-muted">{{ e.created_by_name }}</td>
                                <td v-if="canEdit">
                                    <div class="ss-row-tools">
                                        <button type="button" class="mrp-icon-btn" :title="t('Edit')" data-test="edit-entry" @click="openEntry(e)"><i class="ti ti-pencil" aria-hidden="true"></i></button>
                                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" data-test="delete-entry" @click="deleteEntry(e)"><i class="ti ti-x" aria-hidden="true"></i></button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div v-if="newestFirst.length > visible" style="padding: var(--space-3);">
                    <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--full" data-test="show-more" @click="visible += SHOWN_AT_FIRST">
                        {{ t('Show more') }} ({{ newestFirst.length - visible }})
                    </button>
                </div>
            </div>
        </section>

        <!-- Forecast table -->
        <section class="mrp-card ss-section" data-test="forecast-card">
            <div class="ss-head">
                <h2 class="ss-title"><i class="ti ti-sparkles" aria-hidden="true"></i> {{ t('Forecast') }}</h2>
            </div>
            <p class="mrp-body-sm mrp-muted">{{ t('Exponential smoothing trend. Direction only — a study uses the prices you type by hand.') }}</p>
            <p v-if="forecast.length === 0" class="mrp-muted" data-test="forecast-empty">{{ t('A forecast needs at least 4 values.') }}</p>
            <div v-else class="mrp-table-wrap ss-fc">
                <div class="mrp-table-scroll ss-fc__scroll">
                    <table class="mrp-table">
                        <thead>
                            <tr><th>{{ t('Date') }}</th><th class="mrp-table-num">{{ t('Forecast') }}</th><th class="mrp-table-num">{{ t('Range') }}</th></tr>
                        </thead>
                        <tbody>
                            <tr v-for="f in forecast" :key="f.date" data-test="forecast-row">
                                <td>{{ formatDate(f.date, locale) }}</td>
                                <td class="mrp-table-num ss-fc__value">{{ formatValue(f.value) }}</td>
                                <td class="mrp-table-num mrp-muted">{{ formatValue(f.lower) }} – {{ formatValue(f.upper) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        </div>

        <!-- Add / change a value -->
        <SettingsModal :show="entryModal.show" :title="entryModal.editing ? t('Change a value') : t('Add a value')" @close="entryModal.show = false">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Date') }} *</label>
                <input v-model="entryForm.entry_date" type="date" class="mrp-input" data-test="e-date" />
                <p v-if="entryForm.errors.entry_date" class="mrp-form-error">{{ entryForm.errors.entry_date }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Value') }} *<span v-if="series.unit"> ({{ series.unit }})</span></label>
                <input v-model="entryForm.value" type="number" step="any" class="mrp-input" data-test="e-value" />
                <p v-if="entryForm.errors.value" class="mrp-form-error">{{ entryForm.errors.value }}</p>
            </div>
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Notes') }}</label>
                <input v-model="entryForm.notes" type="text" class="mrp-input" data-test="e-notes" />
                <p v-if="entryForm.errors.notes" class="mrp-form-error">{{ entryForm.errors.notes }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="entryModal.show = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="entryForm.processing" data-test="e-save" @click="saveEntry">
                    {{ entryForm.processing ? t('Saving…') : t('Save') }}
                </button>
            </template>
        </SettingsModal>

        <!-- Import -->
        <SettingsModal :show="importOpen" :title="t('Import values')" @close="importOpen = false">
            <p class="mrp-body-sm mrp-muted" style="margin-top: 0;">{{ t('A CSV or Excel file with the date in the first column, the value in the second and an optional note in the third. The first row is the heading. Dates such as 03/04/2026 are read as day/month/year. A date that already has a value is replaced.') }}</p>
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <input type="file" accept=".csv,.txt,.xlsx,.xls" class="mrp-input" data-test="i-file" @change="pickFile" />
                <p v-if="importForm.errors.file" class="mrp-form-error" data-test="i-error">{{ importForm.errors.file }}</p>
            </div>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--outline" @click="importOpen = false">{{ t('Cancel') }}</button>
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="importForm.processing || !importForm.file" data-test="i-save" @click="runImport">
                    {{ importForm.processing ? t('Importing…') : t('Import') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design; the dot and the chart line take the colour saved with the series. */
.ss-dot { display: inline-block; width: 12px; height: 12px; border-radius: 50%; margin-inline-end: var(--space-2); }
.ss-actions { display: flex; gap: var(--space-2); flex-wrap: wrap; align-items: center; }
.ss-tile { display: flex; flex-direction: column; gap: var(--space-1); }
.ss-tile p { margin: 0; }
.ss-tile__value { font-size: var(--text-xl); font-weight: var(--fw-bold); }
.st-up { color: var(--mrp-success); }
.st-down { color: var(--mrp-danger); }

.ss-section { margin-top: var(--space-5); }
.ss-split { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.ss-split > .ss-section { min-width: 0; }
.ss-fc__scroll { max-height: var(--mrp-table-max-h); overflow-y: auto; }
.ss-fc__value { font-weight: var(--fw-semibold); color: var(--mrp-primary); }
@media (max-width: 900px) { .ss-split { grid-template-columns: minmax(0, 1fr); gap: 0; } }
.ss-head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-3); }
.ss-title { margin: 0; font-size: var(--text-md); font-weight: var(--fw-semibold); }
.ss-controls { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; }
.ss-dates { display: flex; align-items: center; flex-wrap: wrap; gap: var(--space-2); max-width: 100%; }
.ss-dates .mrp-input { width: 150px; max-width: 100%; }
.ss-check { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--text-sm); color: var(--mrp-text-secondary); cursor: pointer; }
.ss-seg { display: inline-flex; border: 1px solid var(--mrp-border-input); border-radius: var(--radius-md); overflow: hidden; }
.ss-seg__btn { border: 0; background: var(--mrp-surface); color: var(--mrp-text-secondary); padding: var(--space-1) var(--space-3); font: inherit; font-size: var(--text-sm); font-weight: var(--fw-medium); cursor: pointer; }
.ss-seg__btn + .ss-seg__btn { border-inline-start: 1px solid var(--mrp-border-input); }
.ss-seg__btn:hover { background: var(--mrp-surface-hover); }
.ss-seg__btn--on { background: var(--mrp-primary); color: var(--mrp-text-on-primary); }
.ss-note { margin: var(--space-3) 0 0; display: flex; gap: var(--space-2); align-items: flex-start; }

.ss-bars { display: block; width: 100%; height: 120px; }
.ss-bars__zero { stroke: var(--mrp-border-input); stroke-width: 1; }
.ss-bar--up { fill: var(--mrp-success); }
.ss-bar--down { fill: var(--mrp-danger); }
.ss-row-tools { display: flex; gap: var(--space-1); justify-content: flex-end; }
</style>
