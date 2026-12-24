<script setup>
/**
 * QuickStudies/Results.vue — the results of a quick study. They come from the same calculations as the Full Study:
 *
 *   Summary       sales, cost, profit, the funding and the value to the owners (FCFE at the cost of equity)
 *   Cash Flow     the Project Cash Flow statement
 *   Results       the Project Results statement
 *   Valuation     the cash flow to the owners, discounted
 *
 * Monthly / Quarterly / Annually (calendar years). The Excel file is the same one as the Full Study's report.
 */
import { keepSign } from '@/Utils/bidi';
import { computed, ref } from 'vue';
import axios from 'axios';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';
import { fmt } from '@/Utils/salesPlan';
import { monthLabel } from '@/Utils/dateOffset';
import { nothingToGetBack } from '@/Utils/financeFormat';
import { VIEWS } from '@/Utils/funding';
import { forceScrollToTop } from '@/composables/useScrollToTop';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';

const props = defineProps({
    project: { type: Object, required: true },
    view: { type: String, default: 'annual' },
    funding: { type: Object, required: true },
    kpis: { type: Object, required: true },
    warnings: { type: Object, default: () => ({}) },
    tables: { type: Object, required: true },
    inputs: { type: Object, default: () => ({}) },
});

const { t, locale } = useTranslate();
const tab = ref('summary');
const TABS = [
    { key: 'summary', label: 'Summary' }, { key: 'cash_flow', label: 'Project Cash Flow' },
    { key: 'results', label: 'Project Results' }, { key: 'valuation', label: 'Valuation' },
];

// "The price needed for your target": by how much would every selling price have to change?
const tg = ref({ basis: props.inputs.target?.basis || 'margin', pct: props.inputs.target?.pct ?? 20 });
const tgBusy = ref(false);
const tgAnswer = ref(null);
const tgApplying = ref(false);
const tgError = ref('');
const tgMargin = computed(() => (tg.value.basis === 'markup' ? (tg.value.pct / (100 + tg.value.pct)) * 100 : tg.value.pct));
async function askTarget() {
    tgBusy.value = true; tgError.value = ''; tgAnswer.value = null;
    try {
        const res = await axios.post(route('quick-studies.target', props.project.id), { basis: tg.value.basis, pct: tg.value.pct });
        tgAnswer.value = res.data;
    } catch (e) {
        tgError.value = e.response?.data?.errors?.inputs?.[0] || (e.response?.status === 422 ? t('The target could not be worked out. Please check the percentage and try again.') : problemText(e, t));
    } finally { tgBusy.value = false; }
}
function applyTarget() {
    router.post(route('quick-studies.apply-target', props.project.id), { shift: tgAnswer.value.shift, version: tgAnswer.value.version }, {
        preserveScroll: true,      // a refusal is said in this box
        // the change is in the prices now: applied again it would raise them twice
        onSuccess: () => { tgAnswer.value = null; forceScrollToTop(); },
        onStart: () => { tgApplying.value = true; tgError.value = ''; },
        onError: (e) => { tgError.value = e.inputs || e.version || t('The prices were not changed. Please try again.'); },
        onFinish: () => { tgApplying.value = false; },
    });
}
const signed = (v) => (v >= 0 ? '+' : '') + keepSign(Number(v).toFixed(1) + '%');

const cur$ = computed(() => props.project.currency);
const k = computed(() => props.kpis);
const f = computed(() => props.funding);
const pct = (v, d = 1) => (v === null || v === undefined ? '—' : keepSign((v * 100).toFixed(d) + '%'));
// each valuation figure comes with how it is read: a percentage (0.25 = 25%), "times", money or text
const kpiText = ([, v, kind]) => {
    if (v === null || v === undefined) return '—';
    if (typeof v !== 'number') return v;
    if (kind === 'pct') return pct(v);
    if (kind === 'times') return v.toFixed(2) + '×';
    return fmt(v, 0);
};
const pctPoints = (v) => (v === null || v === undefined ? '—' : keepSign(Number(v).toFixed(1) + '%'));
const when = (m) => (m === null || m === undefined ? '—' : monthLabel(props.project.start_month, m));
const good = computed(() => k.value.npv >= 0);

function setView(v) {
    router.get(route('quick-studies.results', props.project.id), { view: v }, { preserveState: true, preserveScroll: true, replace: true });
}

// a statement of the report builder → rows of the financial table
function tableRows(sheet) {
    return (sheet.rows || []).map((r, i) => (r.type === 'section'
        ? { kind: 'header', key: 'h-' + i, label: r.label }
        : { key: r.key + '-' + i, label: r.label, kind: r.kind, values: r.values, total: r.total }));
}
const rows = computed(() => ({
    cash_flow: tableRows(props.tables.cash_flow), results: tableRows(props.tables.results), valuation: tableRows(props.tables.valuation),
}));
const series = (sheet, key) => (sheet.rows || []).find((r) => r.key === key)?.values || [];
const chart = computed(() => [
    { key: 'net', label: t('Net cash flow'), type: 'bar', signed: true, values: series(props.tables.cash_flow, 'net_cash_flow') },
    { key: 'cash', label: t('Cash in the bank at the end'), type: 'line', tone: 'primary', values: series(props.tables.cash_flow, 'closing_cash') },
]);
const excelHref = computed(() => route('projects.reports.excel', props.project.id) + '?' + new URLSearchParams({ view: props.view, lang: locale?.value || 'en' }).toString());
const payback = computed(() => (k.value.discounted_payback === null || k.value.discounted_payback === undefined ? t(nothingToGetBack(k.value) ? 'Nothing to get back' : 'Not within the study') : when(k.value.discounted_payback)));
</script>

<template>
    <Head :title="t('Quick Study results')" />

    <AppLayout>
        <template #header>
            <Link :href="route('quick-studies.edit', project.id)" class="mrp-header-back">← {{ t('Back to the inputs') }}</Link>
            <h1 class="mrp-header-title">{{ project.name }}</h1>
            <p class="mrp-header-sub">{{ t('Quick study results: the same calculations as the Full Study.') }}</p>
        </template>

        <div class="qr-bar">
            <div class="qr-tabs" role="tablist">
                <button v-for="x in TABS" :key="x.key" type="button" role="tab" class="mrp-btn mrp-btn--sm" :class="tab === x.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :aria-selected="tab === x.key" :data-test="'tab-' + x.key" @click="tab = x.key">{{ t(x.label) }}</button>
            </div>
            <div class="qr-right">
                <div class="qr-views" role="group" :aria-label="t('Show by')">
                    <button v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                            :data-test="'view-' + v.key" :aria-pressed="view === v.key" @click="setView(v.key)">{{ t(v.label) }}</button>
                </div>
                <a :href="excelHref" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="excel" download><i class="ti ti-file-spreadsheet" aria-hidden="true"></i> {{ t('Excel') }}</a>
                <Link :href="route('quick-studies.edit', project.id)" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="edit"><i class="ti ti-pencil" aria-hidden="true"></i> {{ t('Change the inputs') }}</Link>
            </div>
        </div>

        <div v-if="warnings.recalculate" class="mrp-alert mrp-alert--warning qr-alert" data-test="recalculate-note">
            <i class="ti ti-refresh-alert mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The way costs are charged was corrected after this study was calculated. Open the inputs and press Calculate to update the numbers.') }}</p>
                <Link :href="route('quick-studies.edit', project.id)" class="mrp-link-btn">{{ t('Change the inputs') }} →</Link>
            </div>
        </div>
        <div v-if="warnings.short_months > 0" class="mrp-alert mrp-alert--warning qr-alert" data-test="short-warning">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ t('The cash runs short in :n months. Change the funding.', { n: warnings.short_months }) }}</p></div>
        </div>
        <div v-if="(warnings.valuation || []).includes('late_collections')" class="mrp-alert mrp-alert--info qr-alert" data-test="late-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ t('Some collections of sold units fall after the end of the study. They are counted in the value.') }}</p></div>
        </div>

        <!-- summary -->
        <template v-if="tab === 'summary'">
            <div class="qr-kpis" data-test="kpis">
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Total sales') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-revenue">{{ fmt(k.sales) }}</p><p class="mrp-body-sm qr-note" data-test="kpi-rent">{{ cur$ }} · {{ t('Total rent') }}: {{ fmt(k.rent) }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Total cost') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-cost">{{ fmt(k.total_cost) }}</p><p class="mrp-body-sm qr-note">{{ cur$ }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Net profit after tax') }}</p><p class="mrp-num qr-kpi__v" :class="k.net_profit >= 0 ? 'qr-good' : 'qr-bad'" data-test="kpi-profit">{{ fmt(k.net_profit) }}</p>
                    <p class="mrp-body-sm qr-note">{{ t('margin :a · on cost :b', { a: pct(k.net_margin), b: pct(k.profit_on_cost) }) }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Funding needed at the peak') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-peak">{{ fmt(k.peak_need) }}</p><p class="mrp-body-sm qr-note">{{ cur$ }}</p></div>
            </div>
            <div class="qr-kpis">
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Value to the owners today (NPV)') }}</p><p class="mrp-num qr-kpi__v" :class="good ? 'qr-good' : 'qr-bad'" data-test="kpi-npv">{{ fmt(k.npv) }}</p>
                    <p class="mrp-body-sm qr-note">{{ t('at a cost of equity of :n%', { n: fmt(inputs.valuation?.coe, 2) }) }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Return to the owners (IRR)') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-irr">{{ pct(k.equity_irr) }}</p><p class="mrp-body-sm qr-note">{{ t('project IRR before funding :n', { n: pct(k.project_irr) }) }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Owners get their money back, in today\'s terms') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-payback">{{ payback }}</p></div>
                <div class="mrp-card qr-kpi"><p class="mrp-body-sm qr-note">{{ t('Cash taken out for each 1 put in') }}</p><p class="mrp-num qr-kpi__v" data-test="kpi-multiple">{{ k.multiple === null || k.multiple === undefined ? '—' : Number(k.multiple).toFixed(2) + '×' }}</p>
                    <p class="mrp-body-sm qr-note">{{ t('put in :a · taken out :b', { a: fmt(k.equity_put_in), b: fmt(k.equity_taken_out) }) }}</p></div>
            </div>

            <div class="mrp-card qr-card" data-test="card-target">
                <p class="mrp-form-section__title">{{ t('Price needed for your target') }}</p>
                <p class="mrp-body-sm qr-note">{{ t('Set the profit you want and see by how much all the selling prices would have to change. The whole study is worked out again with the new prices, so the commissions and the loan interest follow.') }}</p>
                <div class="qe-grid">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('What does the percentage mean?') }}</label>
                        <select v-model="tg.basis" class="mrp-input" data-test="target-basis"><option value="margin">{{ t('Margin on selling price') }}</option><option value="markup">{{ t('Mark-up on full cost') }}</option></select></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Percentage') }}</label>
                        <input v-model.number="tg.pct" type="number" min="0" max="90" step="any" class="mrp-input" data-test="target-pct" />
                        <p class="mrp-body-sm qr-note" data-test="target-eq">{{ tg.basis === 'markup' ? t('A :a% mark-up equals a :b% margin on the selling price.', { a: tg.pct, b: tgMargin.toFixed(1) }) : t('Equals a :a% mark-up on full cost.', { a: (tg.pct / (100 - tg.pct) * 100 || 0).toFixed(1) }) }}</p></div>
                </div>
                <p><button type="button" class="mrp-btn mrp-btn--secondary" :disabled="tgBusy || warnings.recalculate" data-test="target-go" @click="askTarget">{{ tgBusy ? t('Working it out…') : t('Work out the price') }}</button></p>
                <p v-if="warnings.recalculate" class="mrp-body-sm qr-note" data-test="target-wait">{{ t('Press Calculate in the inputs first, then work out the price.') }}</p>
                <p v-if="tgError" class="mrp-body-sm qr-bad" data-test="target-error">{{ tgError }}</p>
                <div v-if="tgAnswer" data-test="target-answer">
                    <p v-if="tgAnswer.shift === null" class="mrp-body-sm" data-test="target-cannot">{{ t('This target cannot be reached by the selling prices alone. Check the costs.') }}</p>
                    <p v-else-if="Math.abs(tgAnswer.shift) < 0.05" class="mrp-body-sm qr-good" data-test="target-met">{{ t('The target is already met with your prices.') }}</p>
                    <template v-else>
                        <p class="mrp-body-sm" data-test="target-shift">{{ t('Change all the selling prices by :n to reach the target.', { n: signed(tgAnswer.shift) }) }}</p>
                        <p class="mrp-body-sm qr-note">{{ t('Your margin now is :a. The target margin is :b.', { a: pct(tgAnswer.margin_now), b: pct(tgAnswer.goal) }) }}</p>
                        <p><button type="button" class="mrp-btn mrp-btn--primary" data-test="target-apply" :disabled="tgApplying" @click="applyTarget">{{ t('Apply to all prices') }}</button></p>
                    </template>
                </div>
            </div>

            <div class="mrp-card qr-card" data-test="card-funding">
                <p class="mrp-form-section__title">{{ t('Funding') }}</p>
                <div class="qr-fund">
                    <div><p class="mrp-body-sm qr-note">{{ t('Peak funding need') }}</p><p class="mrp-num qr-fund__v" data-test="f-need">{{ fmt(f.need) }}</p></div>
                    <div><p class="mrp-body-sm qr-note">{{ t('Equity (calculated)') }}</p><p class="mrp-num qr-fund__v" data-test="f-equity">{{ fmt(f.equity) }}</p><p class="mrp-body-sm qr-note">{{ pctPoints(f.equity_share) }}</p></div>
                    <div><p class="mrp-body-sm qr-note">{{ t('Cushion') }}</p><p class="mrp-num qr-fund__v" data-test="f-cushion">{{ fmt(f.cushion) }}</p></div>
                    <div><p class="mrp-body-sm qr-note">{{ t('Development loan') }}</p><p class="mrp-num qr-fund__v" data-test="f-loan">{{ fmt(f.loan) }}</p><p class="mrp-body-sm qr-note">{{ pctPoints(f.loan_share) }}</p></div>
                    <div><p class="mrp-body-sm qr-note">{{ t('Loan interest over the study') }}</p><p class="mrp-num qr-fund__v">{{ fmt(f.interest_total) }}</p></div>
                </div>
                <p class="mrp-body-sm qr-note">{{ t('Equity is paid in first, then the loan. The cushion is paid in by the owners at the start and comes back at the end.') }}</p>
            </div>

            <div class="mrp-card qr-card" data-test="card-chart">
                <p class="mrp-form-section__title">{{ t('Cash by period') }}</p>
                <PeriodChart :labels="tables.cash_flow.periods" :series="chart" />
            </div>
        </template>

        <!-- the statements -->
        <div v-for="key in ['cash_flow', 'results', 'valuation']" v-show="tab === key" :key="key" class="mrp-card qr-card" :data-test="'card-' + key">
            <p class="mrp-form-section__title">{{ t(TABS.find((x) => x.key === key).label) }}</p>
            <div v-if="key === 'valuation' && (tables[key].kpis || []).length" class="qr-vk" data-test="valuation-kpis">
                <div v-for="(x, i) in tables[key].kpis" :key="i" class="qr-vk__i"><span class="mrp-body-sm qr-note">{{ x[0] }}</span><strong>{{ kpiText(x) }}</strong></div>
            </div>
            <FinancialTable :periods="tables[key].periods" :rows="rows[key]" :currency="cur$" :label="t(TABS.find((x) => x.key === key).label)" :storage-key="'mrp.quick.' + key" />
        </div>
    </AppLayout>
</template>

<style scoped>
.qr-bar { display: flex; gap: var(--space-3); justify-content: space-between; flex-wrap: wrap; margin-bottom: var(--space-4); }
.qr-tabs, .qr-views, .qr-right { display: flex; gap: var(--space-2); flex-wrap: wrap; align-items: center; }
.qr-alert { margin-bottom: var(--space-4); }
.qr-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-4); }
.qr-kpi { padding: var(--space-4); }
.qr-kpi__v { margin: var(--space-1) 0; font-size: 1.5rem; font-weight: 600; }
.qr-good { color: var(--mrp-num-green); }
.qr-bad { color: var(--mrp-num-red); }
.qr-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.qr-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.qr-fund { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-4); margin: var(--space-3) 0; }
.qr-fund__v { font-size: 1.25rem; font-weight: 600; margin: 0; }
.qr-vk { display: grid; grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); gap: var(--space-3); margin: var(--space-3) 0; }
.qr-vk__i { display: flex; flex-direction: column; padding: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); }
@media (max-width: 900px) { .qr-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .qr-kpis { grid-template-columns: minmax(0, 1fr); } }
</style>
