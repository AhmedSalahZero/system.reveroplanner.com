<script setup>
/**
 * Components/FinancialTable.vue
 *
 * THE table of every financial statement (Funding, Project Cash Flow, and the statements to come).
 * One design, so every statement looks and behaves the same:
 *
 *   - accounting numbers: (1,234) for a negative, a quiet dash for zero, tabular digits
 *   - a Full / Thousands / Millions switch ("Auto" by default) so big projects fit the screen
 *   - sections that fold, subtotals and totals that stand out, a Total column
 *   - the label column and the header stay in view while the periods scroll
 *   - works in English and Arabic (right to left), in the light and dark theme
 *   - on paper nothing can scroll, so the periods are printed in parts under each other, the Total in the last one
 *
 * Rows: { key, label, kind: 'header'|'line'|'subtotal'|'total'|'balance'|'check', values: number[], total?: number, signal?: boolean }
 *   check  — a row of marks, not numbers: { marks: boolean[], titles?: string[], okLabel, badLabel, totalOk? }: a green tick when true, a red cross when false
 *   signal — colour the numbers (green when positive, red when negative): for the lines that say how the project is doing
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { UNITS, formatAmount, maxAbs, resolveUnit, unitWord } from '@/Utils/financeFormat';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    periods: { type: Array, required: true },
    rows: { type: Array, required: true },
    currency: { type: String, default: '' },
    label: { type: String, default: '' },
    totalLabel: { type: String, default: 'Total' },
    showTotal: { type: Boolean, default: true },
    /** index of the first period that comes after the study duration (null = none) */
    extraFrom: { type: Number, default: null },
    storageKey: { type: String, default: 'mrp.financialTable.unit' },
});

const { t } = useTranslate();

// ── the unit ──
const choice = ref('auto');
onMounted(() => {
    try {
        const saved = window.localStorage.getItem(props.storageKey);
        if (saved && UNITS.some((u) => u.key === saved)) choice.value = saved;
    } catch (e) { /* a browser that keeps nothing: the choice just lasts for this visit */ }
    measure();
});
function pick(key) {
    choice.value = key;
    try { window.localStorage.setItem(props.storageKey, key); } catch (e) { /* see above */ }
}
const unit = computed(() => resolveUnit(choice.value, maxAbs(props.rows)));
const note = computed(() => [props.currency, unitWord(unit.value) ? t(unitWord(unit.value)) : ''].filter(Boolean).join(' · '));

// ── folding sections ──
const folded = ref({});
function toggle(key) { folded.value = { ...folded.value, [key]: !folded.value[key] }; }

const shown = computed(() => {
    const out = [];
    let hidden = false;
    for (const r of props.rows) {
        if (r.kind === 'header') {
            hidden = !!folded.value[r.key];
            out.push(r);
        } else if (!hidden) {
            out.push(r);
        }
    }
    return out;
});

const cell = (v) => formatAmount(v, unit.value);

// ── the shadow that tells the user there is more to scroll ──
const scroller = ref(null);
const scrolled = ref(false);
const more = ref(false);
function measure() {
    const el = scroller.value;
    if (!el) return;
    const x = Math.abs(el.scrollLeft);
    scrolled.value = x > 2;
    more.value = x + el.clientWidth < el.scrollWidth - 2;
}

// ── on paper ──
const ON_PAPER = 6;   // periods that fit an A4 page next to the labels and the Total
const printing = ref(false);
const parts = computed(() => {
    const n = props.periods.length;
    const count = printing.value ? Math.max(1, Math.ceil(n / ON_PAPER)) : 1;
    const size = Math.max(1, Math.ceil(n / count));
    const out = [];
    for (let from = 0; from < n || !out.length; from += size) out.push({ from, to: Math.min(n, from + size), total: false });
    out[out.length - 1].total = props.showTotal;
    return out;
});
const colCount = (p) => p.to - p.from + 1 + (p.total ? 1 : 0);

let paper = null;
const onPaper = () => { printing.value = true; };
const offPaper = () => { printing.value = false; };
const paperChanged = (e) => { printing.value = e.matches; };
onMounted(() => {
    paper = window.matchMedia?.('print') ?? null;
    paper?.addEventListener?.('change', paperChanged);
    window.addEventListener('beforeprint', onPaper);
    window.addEventListener('afterprint', offPaper);
});
onBeforeUnmount(() => {
    paper?.removeEventListener?.('change', paperChanged);
    window.removeEventListener('beforeprint', onPaper);
    window.removeEventListener('afterprint', offPaper);
});
</script>

<template>
    <div class="ft">
        <div class="ft__toolbar">
            <p class="ft__note" data-test="unit-note">{{ note }}</p>
            <div class="ft__units" role="group" :aria-label="t('Show amounts in')">
                <span class="ft__units-label">{{ t('Show in') }}</span>
                <button
                    v-for="u in UNITS" :key="u.key" type="button" class="ft__unit" :class="{ 'is-on': choice === u.key }"
                    :aria-pressed="choice === u.key" :data-test="'unit-' + u.key" @click="pick(u.key)"
                >{{ t(u.label) }}</button>
            </div>
        </div>

        <p v-if="extraFrom !== null" class="ft__extra-note" data-test="extra-note">
            <span class="ft__extra-key" aria-hidden="true"></span>
            {{ t('Shaded periods (from :p) come after the study duration. The money in them is counted.', { p: periods[extraFrom] }) }}
        </p>

        <div class="ft__wrap" :class="{ 'is-scrolled': scrolled, 'has-more': more }">
            <div ref="scroller" class="ft__scroll" tabindex="0" @scroll="measure">
                <table v-for="part in parts" :key="part.from" class="ft__table" data-test="cash-table">
                    <thead>
                        <tr>
                            <th class="ft__label ft__th">{{ label }}</th>
                            <th
                                v-for="(p, i) in periods.slice(part.from, part.to)" :key="p" class="ft__num ft__th" :class="{ 'ft__th--extra': extraFrom !== null && part.from + i >= extraFrom }"
                                data-test="period"
                            >{{ p }}</th>
                            <th v-if="part.total" class="ft__num ft__th ft__total-col" data-test="total-head">{{ t(totalLabel) }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="r in shown" :key="r.key">
                            <tr v-if="r.kind === 'header'" class="ft__row ft__row--header" data-test="section-row">
                                <td class="ft__label" :colspan="colCount(part)">
                                    <button type="button" class="ft__fold" :aria-expanded="!folded[r.key]" @click="toggle(r.key)">
                                        <i class="ti ti-chevron-down ft__chev" :class="{ 'is-folded': folded[r.key] }" aria-hidden="true"></i>
                                        <span>{{ r.label }}</span>
                                    </button>
                                </td>
                            </tr>
                            <tr v-else-if="r.kind === 'check'" class="ft__row ft__row--check" data-test="check-row" :data-key="r.key">
                                <td class="ft__label">{{ r.label }}</td>
                                <td
                                    v-for="(ok, i) in r.marks.slice(part.from, part.to)" :key="i" class="ft__num ft__mark" :class="ok ? 'is-ok' : 'is-bad'"
                                    :title="r.titles?.[part.from + i] || ''" :data-ok="ok ? 1 : 0" data-test="check-cell"
                                >
                                    <i class="ti" :class="ok ? 'ti-check' : 'ti-x'" aria-hidden="true"></i>
                                    <span class="sr-only">{{ ok ? r.okLabel : r.badLabel }}</span>
                                </td>
                                <td v-if="part.total" class="ft__num ft__total-col ft__mark" :class="r.totalOk ? 'is-ok' : 'is-bad'" data-test="total-cell">
                                    <i class="ti" :class="r.totalOk ? 'ti-check' : 'ti-x'" aria-hidden="true"></i>
                                </td>
                            </tr>
                            <tr v-else :class="['ft__row', 'ft__row--' + (r.kind || 'line')]" data-test="cash-row" :data-key="r.key">
                                <td class="ft__label">{{ r.label }}</td>
                                <td
                                    v-for="(v, i) in r.values.slice(part.from, part.to)" :key="i" class="ft__num"
                                    :class="['is-' + cell(v).tone, { 'is-signal': r.signal }]"
                                >{{ cell(v).text }}</td>
                                <td v-if="part.total" class="ft__num ft__total-col" :class="['is-' + cell(r.total).tone, { 'is-signal': r.signal }]" data-test="total-cell">{{ cell(r.total).text }}</td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>

<style scoped>
.ft { display: flex; flex-direction: column; gap: var(--space-3); }

/* toolbar */
.ft__toolbar { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); flex-wrap: wrap; }
.ft__note { margin: 0; font-size: var(--text-xs); font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; color: var(--mrp-text-muted); }
.ft__units { display: inline-flex; align-items: center; gap: 2px; padding: 3px; border-radius: 999px; background: var(--mrp-surface-alt); border: 1px solid var(--mrp-border); }
.ft__units-label { padding: 0 var(--space-2) 0 var(--space-3); font-size: var(--text-xs); color: var(--mrp-text-muted); }
.ft__unit { border: 0; background: transparent; padding: 5px 12px; border-radius: 999px; font-size: var(--text-xs); font-weight: 600; color: var(--mrp-text-secondary); cursor: pointer; transition: background var(--transition-fast), color var(--transition-fast); }
.ft__unit:hover { color: var(--mrp-primary); }
.ft__unit.is-on { background: var(--mrp-primary); color: var(--mrp-text-on-primary); box-shadow: var(--shadow-button); }

/* frame — the same frame as every table in the app */
.ft__wrap { position: relative; background: var(--mrp-surface); border: 1px solid color-mix(in srgb, var(--mrp-table-head-border) 22%, var(--mrp-border)); border-radius: var(--radius-lg); box-shadow: var(--shadow-card); overflow: hidden; }
.ft__scroll { overflow: auto; max-height: var(--mrp-table-max-h, 2256px); outline: none; }
.ft__scroll:focus-visible { box-shadow: inset 0 0 0 2px var(--mrp-border-focus); }
/* a soft edge on the side where more periods wait */
.ft__wrap.has-more::after { content: ''; position: absolute; inset-block: 0; inset-inline-end: 0; width: 28px; pointer-events: none; z-index: 5; background: linear-gradient(to left, color-mix(in srgb, var(--mrp-primary) 10%, transparent), transparent); }
[dir='rtl'] .ft__wrap.has-more::after { background: linear-gradient(to right, color-mix(in srgb, var(--mrp-primary) 10%, transparent), transparent); }

.ft__table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: var(--text-sm); white-space: nowrap; font-variant-numeric: tabular-nums; }

/* header */
.ft__extra-note { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--text-sm); }
.ft__extra-key { display: inline-block; width: 0.9rem; height: 0.9rem; border-radius: 3px; background: #b45309; }
.ft__th.ft__num.ft__th--extra { background: #b45309; color: #fff; }
.ft__th { position: sticky; top: 0; z-index: 3; background: var(--mrp-table-head-bg); color: var(--mrp-table-head-text); text-transform: uppercase; letter-spacing: 0.07em; font-size: var(--text-sm); font-weight: var(--fw-bold); height: var(--mrp-table-head-h, 3.5rem); padding: var(--space-4) var(--space-4); border-bottom: 4px solid var(--mrp-table-head-border); }

/* columns */
.ft__label { position: sticky; inset-inline-start: 0; z-index: 2; min-width: 16rem; max-width: 24rem; text-align: start; padding: 0 var(--space-4); background: var(--ft-bg, var(--mrp-surface)); }
.ft__th.ft__label { z-index: 4; background: var(--mrp-table-head-bg); }
.ft__num { min-width: 7.25rem; text-align: end; padding: 0 var(--space-4); background: var(--ft-bg, var(--mrp-surface)); }
.ft__th.ft__num { background: var(--mrp-table-head-bg); }
.ft__total-col { position: sticky; inset-inline-end: 0; z-index: 2; min-width: 8.5rem; font-weight: var(--fw-bold); border-inline-start: 1px solid var(--mrp-border); background: color-mix(in srgb, var(--mrp-primary) 6%, var(--ft-bg, var(--mrp-surface))); }
.ft__th.ft__total-col { z-index: 4; background: color-mix(in srgb, var(--mrp-primary) 14%, var(--mrp-table-head-bg)); }
.ft__wrap.is-scrolled .ft__label { box-shadow: 8px 0 12px -8px rgba(15, 34, 51, 0.22); }
[dir='rtl'] .ft__wrap.is-scrolled .ft__label { box-shadow: -8px 0 12px -8px rgba(15, 34, 51, 0.22); }

/* rows */
.ft__row > td { height: var(--mrp-table-row-h, 2.75rem); border-bottom: 1px solid var(--mrp-border-light); transition: background var(--transition-fast); }
.ft__row--line { --ft-bg: var(--mrp-surface); }
.ft__row--line .ft__label { padding-inline-start: 2rem; color: var(--mrp-text-secondary); }
.ft__row--line:hover { --ft-bg: var(--mrp-surface-hover); }

.ft__row--subtotal { --ft-bg: var(--mrp-surface-alt); font-weight: var(--fw-bold); }
.ft__row--subtotal > td { border-top: 1px solid var(--mrp-border); color: var(--mrp-text-primary); }

.ft__row--total { --ft-bg: color-mix(in srgb, var(--mrp-primary) 9%, var(--mrp-surface)); font-weight: var(--fw-bold); }
.ft__row--total > td { height: 3.125rem; border-top: 2px solid color-mix(in srgb, var(--mrp-primary) 55%, transparent); border-bottom: 1px solid color-mix(in srgb, var(--mrp-primary) 25%, var(--mrp-border)); color: var(--mrp-num-blue); }

.ft__row--balance { --ft-bg: var(--mrp-surface); }
.ft__row--balance > td { color: var(--mrp-text-muted); font-style: italic; }

.ft__row--header { --ft-bg: color-mix(in srgb, var(--mrp-primary) 7%, var(--mrp-surface)); }
.ft__row--header > td { height: 2.5rem; padding: 0; border-bottom: 1px solid var(--mrp-border); box-shadow: inset 4px 0 0 var(--mrp-primary); }
[dir='rtl'] .ft__row--header > td { box-shadow: inset -4px 0 0 var(--mrp-primary); }
.ft__fold { display: inline-flex; align-items: center; gap: var(--space-2); height: 2.5rem; padding: 0 var(--space-4); border: 0; background: transparent; cursor: pointer; font: inherit; font-size: var(--text-xs); font-weight: var(--fw-bold); letter-spacing: 0.08em; text-transform: uppercase; color: var(--mrp-table-head-text); text-align: start; position: sticky; inset-inline-start: 0; }
.ft__chev { font-size: 14px; transition: transform var(--transition-fast); }
.ft__chev.is-folded { transform: rotate(-90deg); }
[dir='rtl'] .ft__chev.is-folded { transform: rotate(90deg); }

/* the numbers */
.ft__num.is-zero { color: var(--mrp-text-muted); font-weight: 400; opacity: 0.7; }
.ft__num.is-signal.is-pos { color: var(--mrp-num-green); }
/* a row of ticks: every period is checked, a cross shows exactly where something is wrong */
.ft__row--check > td { height: 2.5rem; border-top: 1px dashed var(--mrp-border); }
.ft__mark { text-align: center; font-size: 1.1rem; font-weight: 700; }
.ft__mark.is-ok { color: var(--mrp-num-green); }
.ft__mark.is-bad { color: var(--mrp-num-red); background: color-mix(in srgb, var(--mrp-num-red) 10%, transparent); }
.ft__num.is-signal.is-neg { color: var(--mrp-num-red); }

@media print {
    .ft__toolbar { display: none; }
    .ft__scroll { max-height: none; overflow: visible; }
    .ft__label, .ft__total-col, .ft__th { position: static; }
    .ft__wrap { box-shadow: none; border: 0; overflow: visible; }
    .ft__wrap.has-more::after { display: none; }
    .ft__table { font-size: 9px; margin-bottom: 14px; }
    .ft__label { min-width: 0; max-width: none; width: 28%; padding: 0 6px; white-space: normal; }
    .ft__num, .ft__total-col { min-width: 0; padding: 0 5px; }
    .ft__th { height: auto; padding: 6px 5px; font-size: 9px; letter-spacing: 0; border-bottom-width: 2px; }
    .ft__row > td, .ft__row--total > td, .ft__row--check > td, .ft__row--header > td { height: 21px; }
    .ft__row--line .ft__label { padding-inline-start: 14px; }
    .ft__fold { height: auto; padding: 3px 6px; font-size: 9px; position: static; }
    .ft__mark { font-size: 11px; }
    tr { break-inside: avoid; }
}
</style>
