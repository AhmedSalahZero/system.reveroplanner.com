<script setup>
/**
 * Projects/ResultsStatement/Edit.vue
 *
 * Project Results Statement — the whole life of the project on a CONTRACT basis, for the owners:
 *
 *   revenue (units at contract value when sold, plus rent) → development cost → gross profit
 *   → expenses → operating profit → full finance cost → profit before tax → tax → net profit
 *   where the money comes from and where it goes
 *   the return to the owners (return on equity, equity multiple, equity IRR)
 *
 * The numbers come from the server (StudyService::resultsStatement).
 * WHAT-IF: the user can type a % change for the selling prices and for the construction cost; the server works
 * everything out again (nothing is saved) and the page shows the new results next to the current ones.
 * Monthly / Quarterly / Annually (calendar years).
 */
import { keepSign } from '@/Utils/bidi';
import { computed, ref, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { fmt } from '@/Utils/salesPlan';
import { VIEWS, extraFrom, groupSeries } from '@/Utils/funding';
import { rowTotal } from '@/Utils/financeFormat';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    statement: { type: Object, required: true },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const view = ref('annual');

const start = computed(() => props.project.start_month);
const cur$ = computed(() => props.project.currency);
// the statement on screen: the what-if one while the user is trying a change, else the saved study
const price = ref(0);
const cost = ref(0);
const scenario = ref(null);
const busy = ref(false);
const problem = ref(false);
let timer = null;
let ticket = 0;

const num = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? 0 : Number(v));
const active = computed(() => scenario.value !== null);
const shown = computed(() => scenario.value || props.statement);

function schedule() {
    clearTimeout(timer);
    timer = setTimeout(ask, 400);
}

async function ask() {
    const p = num(price.value);
    const c = num(cost.value);
    const mine = ++ticket;
    if (p === 0 && c === 0) { scenario.value = null; busy.value = false; problem.value = false; return; }
    busy.value = true;
    try {
        const res = await axios.post(route('projects.results-statement.what-if', props.project.id), { price_percent: p, cost_percent: c });
        if (mine === ticket && res?.data) { scenario.value = res.data; problem.value = false; }
    } catch (e) {
        if (mine === ticket) problem.value = true;      // a half-typed value: the last good numbers stay on screen
    } finally {
        if (mine === ticket) busy.value = false;
    }
}

function reset() {
    price.value = 0;
    cost.value = 0;
    clearTimeout(timer);
    ticket++;
    scenario.value = null;
    busy.value = false;
    problem.value = false;
}

watch([price, cost], schedule);
onBeforeUnmount(() => clearTimeout(timer));

const signed = (v) => (num(v) > 0 ? '+' : '') + fmt(num(v), 2).replace(/\.00$/, '') + '%';

const k = computed(() => shown.value.kpis || {});

const SECTIONS = { revenue: 'Revenue', cost: 'Development cost', expenses: 'Expenses', finance: 'Finance cost and profit', tax: 'Tax' };
const LABELS = {
    unit_sales: 'Sales of units (contract value)', rent: 'Rent Revenues', revenue: 'Total revenue',
    land: 'Land', setup: 'Governmental and setup expenses', construction: 'Construction', soft_cost: 'Soft cost', development_cost: 'Total development cost', gross_profit: 'Gross profit',
    land_share: 'Landowner share of sales', expenses: 'Marketing, sales and general expenses', commission: 'Sales commissions', total_expenses: 'Total expenses', operating_profit: 'Operating profit',
    land_loan_interest: 'Land loan interest', loan_interest: 'Development loan interest', finance_cost: 'Total finance cost', profit_before_tax: 'Profit before tax', tax: 'Corporate tax', net_profit: 'Net profit after tax',
};
const SOURCES = {
    customers: "Customers' instalments", rent: 'Rent received', deposits: 'Deposits held', equity: "Owners' equity", loan: 'Development loan', land_loan: 'Land loan',
};
const USES = {
    land: 'Land', setup: 'Governmental and setup expenses', construction: 'Construction', soft_cost: 'Soft cost', expenses: 'Expenses and sales commissions',
    tax: 'Corporate tax paid', interest: 'Loan interest', repayments: 'Loan repayments', cash_left: 'Cash left in the bank',
};
const SIGNAL = ['gross_profit', 'operating_profit', 'profit_before_tax', 'net_profit'];

const periods = computed(() => groupSeries(start.value, shown.value.rows?.[0]?.values || [], view.value, 'sum').map((p) => p.label));
const extra = computed(() => extraFrom(start.value, (shown.value.rows?.[0]?.values || []).length, Number(props.project.duration_months), view.value));

const grouped = (key) => {
    const r = (shown.value.rows || []).find((x) => x.key === key);
    return r ? groupSeries(start.value, r.values, view.value, 'sum').map((p) => p.value) : [];
};

const table = computed(() => {
    const out = [];
    let section = null;
    for (const r of shown.value.rows || []) {
        if (r.section !== section) {
            section = r.section;
            out.push({ kind: 'header', key: 'h-' + section, label: t(SECTIONS[section]) });
        }
        const values = groupSeries(start.value, r.values, view.value, 'sum').map((p) => p.value);
        if (r.kind === 'line' && values.every((v) => Math.abs(v) < 0.005)) continue;   // a line with nothing in it is left out
        out.push({ key: r.key, label: t(LABELS[r.key] || r.key), kind: r.kind, values, total: rowTotal(r.values, 'sum'), signal: SIGNAL.includes(r.key) });
    }
    return out;
});

// the picture: revenue up, costs down, and the profit of each period as a line
const chart = computed(() => {
    const rev = grouped('revenue');
    const dev = grouped('development_cost');
    const rest = grouped('total_expenses').map((v, i) => v + (grouped('finance_cost')[i] || 0));
    return [
        { key: 'revenue', label: t('Revenue'), type: 'bar', tone: 'primary', values: rev },
        { key: 'dev', label: t('Development cost'), type: 'bar', tone: 'amber', values: dev },
        { key: 'rest', label: t('Expenses and finance cost'), type: 'bar', tone: 'violet', values: rest },
        { key: 'profit', label: t('Net profit after tax'), type: 'line', tone: 'green', values: grouped('net_profit') },
    ];
});

// current against what-if: money rows show the change in money and in %, ratio rows the change in points
const COMPARE = [
    { key: 'revenue', label: 'Total revenue', kind: 'money' },
    { key: 'development_cost', label: 'Total development cost', kind: 'money' },
    { key: 'profit_before_tax', label: 'Profit before tax', kind: 'money' },
    { key: 'net_profit', label: 'Net profit after tax', kind: 'money' },
    { key: 'net_margin', label: 'Net margin', kind: 'ratio' },
    { key: 'equity', label: "Owners' equity paid in", kind: 'money' },
    { key: 'return_on_equity', label: 'Return on equity', kind: 'ratio' },
];
const compare = computed(() => {
    if (!active.value) return [];
    const a = props.statement.kpis || {};
    const b = scenario.value.kpis || {};

    return COMPARE.map((c) => {
        const x = a[c.key];
        const y = b[c.key];
        const diff = x === null || x === undefined || y === null || y === undefined ? null : y - x;
        const rel = c.kind === 'money' && diff !== null && Math.abs(x) > 0.005 ? diff / Math.abs(x) : null;
        return { ...c, base: x, now: y, diff, rel };
    });
});
const fmtCmp = (c, v) => (v === null || v === undefined ? '—' : c.kind === 'ratio' ? keepSign((v * 100).toFixed(1) + '%') : fmt(v));
const fmtDiff = (c) => {
    if (c.diff === null) return '—';
    if (c.kind === 'ratio') return (c.diff > 0 ? '+' : '') + (c.diff * 100).toFixed(1) + ' ' + t('points');
    return (c.diff > 0 ? '+' : '') + fmt(c.diff) + (c.rel === null ? '' : ' (' + (c.rel > 0 ? '+' : '') + (c.rel * 100).toFixed(1) + '%)');
};
// for costs a rise is bad; for everything else a rise is good
const tone = (c) => {
    if (c.diff === null || Math.abs(c.diff) < 0.005) return '';
    const good = c.key === 'development_cost' ? c.diff < 0 : c.diff > 0;
    return good ? 'rs-good' : 'rs-bad';
};

const pct = (v) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(1) + '%'));
const negative = computed(() => (k.value.net_profit || 0) < 0);

const sourceRows = computed(() => (shown.value.sources || []).filter((r) => Math.abs(r.amount) > 0.005));
const useRows = computed(() => (shown.value.uses || []).filter((r) => Math.abs(r.amount) > 0.005));
const ok = computed(() => Math.abs(shown.value.check_gap || 0) < 1);
</script>

<template>
    <Head :title="t('Project Results')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Project Results Statement') }}</h1>
            <p class="mrp-header-sub">{{ t('The whole life of the project for the owners: what it earns, what it costs, the profit, and the return on the equity.') }}</p>
        </template>

        <ProjectNav :project="project" active="results_statement" :section-status="sectionStatus" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info rs-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div v-if="k.collected_after_study > 0" class="mrp-alert mrp-alert--info rs-alert" data-test="after-study">
            <i class="ti ti-calendar-time mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t(':n is collected after the study duration. It is counted.', { n: fmt(k.collected_after_study) }) }}</p>
            </div>
        </div>

        <div v-if="k.collected_after_limit > 0" class="mrp-alert mrp-alert--warning rs-alert" data-test="after-limit">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('Customers and tenants still pay :n after month 600. It is not counted, because a study is calculated for 600 months at most.', { n: fmt(k.collected_after_limit) }) }}</p>
            </div>
        </div>

        <div class="mrp-card rs-card rs-whatif" :class="{ 'rs-whatif--on': active }" data-test="card-whatif">
            <div class="rs-head">
                <div class="rs-grow">
                    <p class="mrp-form-section__title"><i class="ti ti-adjustments-horizontal" aria-hidden="true"></i> {{ t('What if?') }}</p>
                    <p class="mrp-body-sm rs-note">{{ t('Try a change in the selling prices and in the construction cost. The whole study is worked out again, including the funding. Nothing is saved.') }}</p>
                </div>
                <button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" :disabled="!active && !num(price) && !num(cost)" data-test="whatif-reset" @click="reset">{{ t('Reset') }}</button>
            </div>
            <div class="rs-whatif__inputs">
                <div class="mrp-form-group">
                    <label class="mrp-form-label" for="rs-price">{{ t('Selling prices change %') }}</label>
                    <input id="rs-price" v-model.number="price" type="number" step="0.5" min="-90" max="500" class="mrp-input" data-test="whatif-price" />
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label" for="rs-cost">{{ t('Construction cost change %') }}</label>
                    <input id="rs-cost" v-model.number="cost" type="number" step="0.5" min="-90" max="500" class="mrp-input" data-test="whatif-cost" />
                </div>
            </div>
            <p class="mrp-body-sm rs-note">{{ t('Soft costs that are a % of the construction cost move with it. A minus sign lowers the price or the cost.') }}</p>
            <p v-if="busy" class="mrp-body-sm rs-note" data-test="whatif-busy">{{ t('Working it out…') }}</p>
            <p v-if="problem" class="mrp-body-sm rs-bad" data-test="whatif-problem">{{ t('This change cannot be worked out. Use a number between -90 and 500.') }}</p>

            <template v-if="active">
                <p class="rs-whatif__badge" data-test="whatif-badge"><i class="ti ti-flask" aria-hidden="true"></i> {{ t('What-if view: selling prices :a, construction cost :b. The numbers below are not saved.', { a: signed(price), b: signed(cost) }) }}</p>
                <div class="rs-cmp" data-test="whatif-compare">
                    <div class="rs-cmp__row rs-cmp__row--head"><span></span><span>{{ t('Current') }}</span><span>{{ t('What if') }}</span><span>{{ t('Change') }}</span></div>
                    <div v-for="c in compare" :key="c.key" class="rs-cmp__row" data-test="cmp-row" :data-key="c.key">
                        <span>{{ t(c.label) }}</span>
                        <span data-test="cmp-base">{{ fmtCmp(c, c.base) }}</span>
                        <strong data-test="cmp-now">{{ fmtCmp(c, c.now) }}</strong>
                        <span :class="tone(c)" data-test="cmp-diff">{{ fmtDiff(c) }}</span>
                    </div>
                </div>
            </template>
        </div>

        <div class="rs-kpis" data-test="summary">
            <div class="mrp-card rs-kpi">
                <p class="mrp-body-sm rs-note">{{ t('Net profit after tax') }}</p>
                <p class="mrp-num rs-kpi__value" :class="negative ? 'rs-bad' : 'rs-good'" data-test="kpi-profit">{{ fmt(k.net_profit) }}</p>
                <p class="mrp-body-sm rs-note" data-test="kpi-net-margin">{{ cur$ }} · {{ t(':n of the revenue', { n: pct(k.net_margin) }) }}</p>
            </div>
            <div class="mrp-card rs-kpi">
                <p class="mrp-body-sm rs-note">{{ t('Total revenue') }}</p>
                <p class="mrp-num rs-kpi__value" data-test="kpi-revenue">{{ fmt(k.revenue) }}</p>
                <p class="mrp-body-sm rs-note">{{ cur$ }} · {{ t('total cost :n', { n: fmt(k.total_cost) }) }}</p>
            </div>
            <div class="mrp-card rs-kpi">
                <p class="mrp-body-sm rs-note">{{ t('Return on equity') }}</p>
                <p class="mrp-num rs-kpi__value" data-test="kpi-roe">{{ pct(k.return_on_equity) }}</p>
                <p class="mrp-body-sm rs-note">{{ t('profit ÷ :n equity paid in', { n: fmt(k.equity) }) }}</p>
            </div>
            <div class="mrp-card rs-kpi">
                <p class="mrp-body-sm rs-note">{{ t("Owners' return (IRR a year)") }}</p>
                <p class="mrp-num rs-kpi__value" data-test="kpi-irr">{{ pct(k.equity_irr) }}</p>
                <p class="mrp-body-sm rs-note" data-test="kpi-multiple">{{ k.equity_multiple === null || k.equity_multiple === undefined ? '—' : t(':n times the equity back', { n: fmt(k.equity_multiple, 2) }) }}</p>
            </div>
        </div>

        <div class="rs-strip" data-test="margins">
            <div class="rs-strip__item"><span>{{ t('Gross margin') }}</span><strong data-test="m-gross">{{ pct(k.gross_margin) }}</strong></div>
            <div class="rs-strip__item"><span>{{ t('Operating margin') }}</span><strong data-test="m-operating">{{ pct(k.operating_margin) }}</strong></div>
            <div class="rs-strip__item"><span>{{ t('Profit on cost') }}</span><strong data-test="m-cost">{{ pct(k.profit_on_cost) }}</strong></div>
            <div class="rs-strip__item"><span>{{ t('Loans to cost') }}</span><strong data-test="m-loan">{{ pct(k.loan_to_cost) }}</strong></div>
            <div class="rs-strip__item"><span>{{ t('Project return (IRR a year)') }}</span><strong data-test="m-project-irr">{{ pct(k.project_irr) }}</strong></div>
        </div>

        <div class="mrp-card rs-card" data-test="card-chart">
            <p class="mrp-form-section__title">{{ t('Revenue, cost and profit by period') }}</p>
            <p class="mrp-body-sm rs-note">{{ t('Revenue is above the line, costs below it. The green line is the profit of each period.') }}</p>
            <PeriodChart :labels="periods" :series="chart" />
        </div>

        <div class="mrp-card rs-card" data-test="card-statement">
            <div class="rs-head">
                <div class="rs-grow">
                    <p class="mrp-form-section__title">{{ t('Results statement') }}</p>
                    <p class="mrp-body-sm rs-note">{{ t('Sales are counted at their contract value when they are signed and costs when they are incurred. Costs are in brackets. Years are calendar years.') }}</p>
                </div>
                <div class="rs-views" role="group" :aria-label="t('Show by')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
            </div>
            <FinancialTable :extra-from="extra" :periods="periods" :rows="table" :currency="cur$" :label="t('Results')" storage-key="mrp.results.unit" />
            <p class="mrp-body-sm rs-note" data-test="basis-note">{{ t('This is the owners view. Units not sold, and the value of rented buildings, are not in the profit: see the Valuation. Tax is the charge in the Income Statement, shown in the periods where units are handed over.') }}</p>
        </div>

        <div class="mrp-card rs-card" data-test="card-sources">
            <p class="mrp-form-section__title">{{ t('Where the money comes from and where it goes') }}</p>
            <p class="mrp-body-sm rs-note">{{ t('Over the whole study, in :c.', { c: cur$ }) }}</p>
            <div class="rs-su">
                <div class="rs-su__col" data-test="sources">
                    <p class="rs-su__title">{{ t('Sources') }}</p>
                    <div v-for="r in sourceRows" :key="r.key" class="rs-su__row" data-test="source-row" :data-key="r.key">
                        <div class="rs-su__line"><span>{{ t(SOURCES[r.key]) }}</span><strong>{{ fmt(r.amount) }}</strong></div>
                        <div class="rs-su__bar"><i class="rs-su__fill rs-su__fill--in" :style="{ width: Math.min(100, r.share * 100) + '%' }"></i><em>{{ pct(r.share) }}</em></div>
                    </div>
                    <div class="rs-su__total"><span>{{ t('Total sources') }}</span><strong data-test="sources-total">{{ fmt(shown.sources_total) }}</strong></div>
                </div>
                <div class="rs-su__col" data-test="uses">
                    <p class="rs-su__title">{{ t('Uses') }}</p>
                    <div v-for="r in useRows" :key="r.key" class="rs-su__row" data-test="use-row" :data-key="r.key">
                        <div class="rs-su__line"><span>{{ t(USES[r.key]) }}</span><strong>{{ fmt(r.amount) }}</strong></div>
                        <div class="rs-su__bar"><i class="rs-su__fill rs-su__fill--out" :style="{ width: Math.min(100, r.share * 100) + '%' }"></i><em>{{ pct(r.share) }}</em></div>
                    </div>
                    <div class="rs-su__total"><span>{{ t('Total uses') }}</span><strong data-test="uses-total">{{ fmt(shown.uses_total) }}</strong></div>
                </div>
            </div>
            <p v-if="!ok" class="mrp-body-sm rs-bad" data-test="check-warning">{{ t('Sources and uses differ by :n. Please tell support.', { n: fmt(shown.check_gap) }) }}</p>
        </div>
    </AppLayout>
</template>

<style scoped>
.rs-whatif { border-inline-start: 4px solid var(--mrp-border, var(--mrp-text-muted)); }
.rs-whatif--on { border-inline-start-color: var(--mrp-num-blue); }
.rs-whatif__inputs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); max-width: 40rem; margin-top: var(--space-3); }
.rs-whatif__badge { margin: var(--space-3) 0; padding: var(--space-2) var(--space-3); border-radius: var(--radius-md, 8px); background: var(--mrp-table-head-bg); color: var(--mrp-num-blue); font-weight: 600; }
.rs-cmp { display: grid; gap: 0; overflow-x: auto; }
.rs-cmp__row { display: grid; grid-template-columns: minmax(10rem, 2fr) repeat(3, minmax(7rem, 1.2fr)); gap: var(--space-3); padding: var(--space-3) var(--space-2); border-bottom: 1px solid var(--mrp-border, rgba(128, 128, 128, 0.2)); align-items: center; font-variant-numeric: tabular-nums; }
.rs-cmp__row > :not(:first-child) { text-align: end; }
.rs-cmp__row--head { background: var(--mrp-table-head-bg); font-weight: 600; border-bottom-width: 2px; }
.rs-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.rs-kpi { padding: var(--space-4); }
.rs-kpi__value { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.rs-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.rs-good { color: var(--mrp-num-green); }
.rs-bad { color: var(--mrp-num-red); }
.rs-alert { margin-bottom: var(--space-4); }
.rs-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.rs-head { display: flex; gap: var(--space-3); align-items: flex-start; margin-bottom: var(--space-3); }
.rs-grow { flex: 1; }
.rs-views { display: flex; gap: var(--space-2); }

/* the margins strip */
.rs-strip { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); margin-bottom: var(--space-4); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface); box-shadow: var(--shadow-card); overflow: hidden; }
.rs-strip__item { display: flex; flex-direction: column; gap: 2px; padding: var(--space-3) var(--space-4); border-inline-end: 1px solid var(--mrp-border-light); }
.rs-strip__item:last-child { border-inline-end: 0; }
.rs-strip__item span { font-size: var(--text-xs); text-transform: uppercase; letter-spacing: 0.05em; color: var(--mrp-text-muted); font-weight: 600; }
.rs-strip__item strong { font-size: 1.15rem; color: var(--mrp-num-blue); font-variant-numeric: tabular-nums; }

/* sources and uses */
.rs-su { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-6, 1.5rem); margin-top: var(--space-3); }
.rs-su__title { margin: 0 0 var(--space-2); font-size: var(--text-xs); text-transform: uppercase; letter-spacing: 0.08em; font-weight: 700; color: var(--mrp-table-head-text); padding-bottom: var(--space-2); border-bottom: 3px solid var(--mrp-table-head-border); }
.rs-su__row { padding: var(--space-2) 0; }
.rs-su__line { display: flex; justify-content: space-between; gap: var(--space-3); font-size: var(--text-sm); }
.rs-su__line span { color: var(--mrp-text-secondary); }
.rs-su__line strong { font-variant-numeric: tabular-nums; color: var(--mrp-text-primary); }
.rs-su__bar { position: relative; height: 8px; margin-top: 6px; border-radius: 999px; background: var(--mrp-bar-bg); display: flex; align-items: center; }
.rs-su__fill { display: block; height: 100%; border-radius: 999px; min-width: 3px; }
.rs-su__fill--in { background: var(--mrp-success); }
.rs-su__fill--out { background: var(--mrp-primary); }
.rs-su__bar em { position: absolute; inset-inline-end: 0; top: 12px; font-style: normal; font-size: var(--text-xs); color: var(--mrp-text-muted); }
.rs-su__row { padding-bottom: calc(var(--space-2) + 14px); }
.rs-su__total { display: flex; justify-content: space-between; margin-top: var(--space-2); padding: var(--space-3) var(--space-3); border-radius: var(--radius-md, 8px); background: color-mix(in srgb, var(--mrp-primary) 9%, var(--mrp-surface)); font-weight: 700; color: var(--mrp-num-blue); font-variant-numeric: tabular-nums; }

@media (max-width: 1000px) { .rs-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rs-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rs-su { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 560px) { .rs-kpis { grid-template-columns: minmax(0, 1fr); } .rs-head { flex-wrap: wrap; } }
</style>
