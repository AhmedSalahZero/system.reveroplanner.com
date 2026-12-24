<script setup>
/**
 * QuickStudies/Edit.vue — the Quick Study inputs on one page:
 *
 *   1 The plot of land      2 What will be built (up to four uses, each with its price and sales plan)
 *   3 Construction          4 Fees, soft costs and expenses     5 Funding     6 Tax and the cost of equity
 *
 * "Calculate" saves the inputs, builds the small hidden study behind it and opens the results
 * (Funding, Project Cash Flow, Project Results and the Valuation: the same calculations as the Full Study).
 */
import { computed, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { fmt } from '@/Utils/salesPlan';
import {
    USE_KEYS, USE_NAMES, EVERY_OPTIONS, CURVES, LINE_TYPES, LAND_MODES, LOAN_INTERVALS, STEP_INTERVALS, basesFor, followedBase,
    evenSales, sellYears, saleableTotal, builtArea, builtAreaOf, unitsTotal, constructionCost, constructionCostOf, unitCount, usedUses, salesTotal, payTotal, planParts,
} from '@/Utils/quickStudy';
import { LOAN_TYPES, loanType } from '@/Utils/loanTypes';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    inputs: { type: Object, required: true },
    version: { type: String, default: undefined },
    derived: { type: Object, default: () => ({}) },
    issues: { type: Array, default: () => [] },
    installmentPlans: { type: Array, default: () => [] },
});

const { t } = useTranslate();
// What was saved when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;
let openedName = props.inputs.name;      // an unchanged name is not saved over a newer one
const form = useForm({ inputs: JSON.parse(JSON.stringify(props.inputs)) });
const q = computed(() => form.inputs);
const cur$ = computed(() => form.inputs.currency || props.project.currency);
const CURRENCIES = ['EGP', 'USD', 'EUR', 'SAR', 'AED', 'QAR'];

const years = computed(() => sellYears(q.value));
const saleable = computed(() => saleableTotal(q.value));
const built = computed(() => builtArea(q.value));

// the even yearly split follows the length of the study and the month sales start, until the yearly shares are typed by hand
watch(() => [q.value.years, q.value.sales_start], () => {
    USE_KEYS.forEach((k) => {
        const u = q.value.uses[k];
        if (u.auto_sales || u.sales.length !== years.value) {
            u.sales = evenSales(q.value.sales_start, q.value.years);
            u.auto_sales = true;
        }
    });
}, { immediate: true });

function typedSales(k, y, v) {
    const u = q.value.uses[k];
    u.sales[y] = Number.isFinite(Number(v)) ? Number(v) : 0;
    u.auto_sales = false;
}
function spreadEvenly(k) {
    const u = q.value.uses[k];
    u.sales = evenSales(q.value.sales_start, q.value.years);
    u.auto_sales = true;
}
const salesOk = (k) => Math.abs(salesTotal(q.value.uses[k]) - 100) < 0.05;
const planOf = (id) => props.installmentPlans.find((p) => p.id === id) || null;
const payOk = (k) => Math.abs(payTotal(q.value.uses[k].cons) - 100) < 0.05;
const consUses = computed(() => (saleable.value > 0 ? usedUses(q.value) : []));
function addPay(k) { const p = q.value.uses[k].cons.pay; if (p.length < 8) p.push({ p: 0, days: 30 }); }
function removePay(k, j) { const p = q.value.uses[k].cons.pay; if (j > 0 && p.length > 1) p.splice(j, 1); }

function addLine() {
    q.value.lines.push({ name: t('New line'), type: 'service', basis: 'fixed', value: 0, vat: 0, start: 0, months: 1 });
}
function removeLine(i) { q.value.lines.splice(i, 1); }
function typeChanged(l) {
    if (!basesFor(l.type).some((b) => b.value === l.basis)) l.basis = 'fixed';
}
const needsMonths = (l) => ['fixed', 'monthly', 'sales_pct', 'build_pct', 'land_pct', 'per_built', 'per_unit'].includes(l.basis) && l.type !== 'setup';

// what is wrong, in words
const ISSUE_TEXT = {
    sales_total: (i) => t(':name: the yearly sales add up to :v%, they must add up to 100%.', { name: t(i.name), v: i.value }),
    no_plan: (i) => t(':name: choose an installment plan for the buyers.', { name: t(i.name) }),
    no_area: () => t('Enter a saleable area for at least one use.'),
    cons_pay: (i) => t('Construction of :name — the payment terms add up to :v%, they must add up to 100%.', { name: i.name, v: i.value }),
    land_n: () => t('Land: enter the number of land instalments, or set the down payment to 100%.'),
    land_loan_term: () => t('Land: enter the loan term in months, or set the down payment to 100%.'),
};
const issueTexts = computed(() => props.issues.map((i) => (ISSUE_TEXT[i.key] ? ISSUE_TEXT[i.key](i) : i.key)));

// the same checks, live, from what is typed now
const liveIssues = computed(() => {
    const out = [];
    USE_KEYS.forEach((k) => {
        const u = q.value.uses[k];
        if (!(u.area > 0)) return;
        if (!salesOk(k)) out.push(ISSUE_TEXT.sales_total({ name: USE_NAMES[k], value: Math.round(salesTotal(u) * 10) / 10 }));
        if (!planOf(u.plan_id)) out.push(ISSUE_TEXT.no_plan({ name: USE_NAMES[k] }));
        if (!payOk(k)) out.push(ISSUE_TEXT.cons_pay({ name: USE_NAMES[k], value: Math.round(payTotal(u.cons) * 10) / 10 }));
    });
    if (!(saleable.value > 0)) out.push(ISSUE_TEXT.no_area());
    if (q.value.land.mode === 'installments' && q.value.land.down < 100 && !(q.value.land.n > 0)) out.push(ISSUE_TEXT.land_n());
    if (q.value.land.mode === 'loan' && q.value.land.down < 100 && !(q.value.land.loan.term > 0)) out.push(ISSUE_TEXT.land_loan_term());
    return out;
});

// monthly expenses that ran for the whole study keep doing so when its length changes
watch(() => q.value.years, (years, before) => {
    if (!(years >= 1 && years <= 10)) return;
    q.value.lines.forEach((l) => {
        if (l.basis !== 'monthly') return;
        const room = Math.max(1, years * 12 - (Number(l.start) || 0));
        if (l.months >= (Number(before) || 0) * 12 - (Number(l.start) || 0) || l.months > room) l.months = room;
    });
});

function calculate() {
    form.transform((d) => ({ version: opened, opened_name: openedName, ...d })).put(route('quick-studies.update', props.project.id));
}
function rename() {
    router.patch(route('quick-studies.rename', props.project.id), { name: q.value.name }, { preserveScroll: true, onSuccess: () => { openedName = props.project.name; } });
}
</script>

<template>
    <Head :title="t('Quick Study')" />

    <AppLayout>
        <template #header>
            <Link :href="route('quick-studies.index')" class="mrp-header-back">← {{ t('Quick Study') }}</Link>
            <h1 class="mrp-header-title">{{ project.name }}</h1>
            <p class="mrp-header-sub">{{ t('Fill the six steps, then press Calculate. Typical Egypt inputs are already there: change them to yours.') }}</p>
        </template>

        <div v-if="form.errors.inputs" class="mrp-alert mrp-alert--danger qe-alert" data-test="server-error">
            <i class="ti ti-alert-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body"><p class="mrp-alert__message">{{ form.errors.inputs }}</p></div>
        </div>

        <div v-if="liveIssues.length" class="mrp-alert mrp-alert--warning qe-alert" data-test="issues">
            <i class="ti ti-alert-triangle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p v-for="(x, i) in liveIssues" :key="i" class="mrp-alert__message" data-test="issue">{{ x }}</p>
            </div>
        </div>

        <div class="qe-bar">
            <Link :href="route('quick-studies.results', project.id)" class="mrp-btn mrp-btn--outline" data-test="to-results"><i class="ti ti-report-money" aria-hidden="true"></i> {{ t('Last results') }}</Link>
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="calculate" @click="calculate">
                <i class="ti ti-calculator" aria-hidden="true"></i> {{ t('Calculate') }}
            </button>
        </div>

        <!-- 1 · the plot -->
        <div class="mrp-card qe-card" data-test="card-plot">
            <p class="mrp-form-section__title">{{ t('1 · The plot of land') }}</p>
            <div class="qe-grid">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Study name') }}</label>
                    <input v-model="q.name" type="text" maxlength="120" class="mrp-input" data-test="name" @change="rename" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Currency') }}</label>
                    <select v-model="q.currency" class="mrp-input mrp-select" data-test="currency">
                        <option v-for="c in CURRENCIES" :key="c" :value="c">{{ c }}</option>
                    </select></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Study starts (month)') }}</label>
                    <input v-model="q.start" type="month" class="mrp-input" data-test="start" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Project length (years)') }}</label>
                    <input v-model.number="q.years" type="number" min="1" max="10" class="mrp-input" data-test="years" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Plot area (m²)') }}</label>
                    <input v-model.number="q.plot_area" type="number" min="0" class="mrp-input" data-test="plot" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Land price (total)') }}</label>
                    <input v-model.number="q.land_price" type="number" min="0" class="mrp-input" data-test="land-price" />
                    <p class="mrp-body-sm qe-note" data-test="land-m2">{{ fmt(q.plot_area ? q.land_price / q.plot_area : 0) }} {{ cur$ }} / m²</p></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Sales start (month of the project)') }}</label>
                    <input v-model.number="q.sales_start" type="number" min="0" class="mrp-input" data-test="sales-start" /></div>
            </div>
            <p class="mrp-form-section__title qe-sub">{{ t('How the land is paid') }}</p>
            <div class="qe-grid">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Land payment') }}</label>
                    <select v-model="q.land.mode" class="mrp-input" data-test="land-mode"><option v-for="o in LAND_MODES" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div v-if="q.land.mode !== 'cash'" class="mrp-form-group"><label class="mrp-form-label">{{ q.land.mode === 'loan' ? t('Down payment % (paid by the owners)') : t('Down payment %') }}</label>
                    <input v-model.number="q.land.down" type="number" min="0" max="100" class="mrp-input" data-test="land-down" /></div>
            </div>

            <div v-if="q.land.mode === 'installments'" class="qe-grid" data-test="land-installments">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Number of instalments') }}</label>
                    <input v-model.number="q.land.n" type="number" min="0" class="mrp-input" data-test="land-n" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Instalment every') }}</label>
                    <select v-model.number="q.land.every" class="mrp-input" data-test="land-every"><option v-for="o in EVERY_OPTIONS" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Grace period (months)') }}</label>
                    <input v-model.number="q.land.grace" type="number" min="0" class="mrp-input" data-test="land-grace" /></div>
            </div>

            <div v-if="q.land.mode === 'loan'" class="qe-grid" data-test="land-loan">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan amount') }}</label>
                    <p class="mrp-input qe-calc" data-test="land-loan-amount">{{ fmt(q.land_price * (1 - (q.land.down || 0) / 100)) }}</p></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan interest rate (% a year)') }}</label>
                    <input v-model.number="q.land.loan.rate" type="number" min="0" max="100" step="0.01" class="mrp-input" data-test="land-loan-rate" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan term (months)') }}</label>
                    <input v-model.number="q.land.loan.term" type="number" min="0" class="mrp-input" data-test="land-loan-term" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Instalment every') }}</label>
                    <select v-model="q.land.loan.interval" class="mrp-input" data-test="land-loan-interval"><option v-for="o in LOAN_INTERVALS" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan is drawn in month') }}</label>
                    <input v-model.number="q.land.loan.disb" type="number" min="0" class="mrp-input" data-test="land-loan-disb" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan type') }}</label>
                    <select v-model="q.land.loan.type" class="mrp-input" data-test="land-loan-type"><option v-for="o in LOAN_TYPES" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div v-if="loanType(q.land.loan.type).grace" class="mrp-form-group"><label class="mrp-form-label">{{ t('Grace period (months)') }}</label>
                    <input v-model.number="q.land.loan.grace" type="number" min="0" class="mrp-input" data-test="land-loan-grace" /></div>
                <template v-if="loanType(q.land.loan.type).steps">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Step %') }}</label>
                        <input v-model.number="q.land.loan.step_pct" type="number" min="0" max="100" step="0.01" class="mrp-input" data-test="land-loan-step" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Step every') }}</label>
                        <select v-model="q.land.loan.step_interval" class="mrp-input" data-test="land-loan-step-interval"><option v-for="o in STEP_INTERVALS" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                </template>
                <div v-if="q.land.loan.type !== 'variable'" class="mrp-form-group"><label class="mrp-form-label">{{ t('Instalments are paid') }}</label>
                    <select v-model="q.land.loan.timing" class="mrp-input" data-test="land-loan-timing"><option value="end">{{ t('At the end of the period') }}</option><option value="begin">{{ t('At the start of the period') }}</option></select></div>
            </div>
            <p class="mrp-body-sm qe-note" data-test="land-note">{{
                q.land.mode === 'cash' ? t('Paid in full at the start.')
                : q.land.mode === 'loan' ? t('The seller is paid in full when the loan is drawn: the down payment by the owners, the rest by the bank. The bank is repaid by the loan engine, with its interest. It is the same loan as in the Land Cost page.')
                : t('The down payment is paid at the start. The rest is paid in equal instalments after the grace period.') }}</p>
        </div>

        <!-- 2 · the uses -->
        <div class="mrp-card qe-card" data-test="card-uses">
            <p class="mrp-form-section__title">{{ t('2 · What will be built on the plot') }}</p>
            <p class="mrp-body-sm qe-note">{{ t('Fill the saleable area of each use the plot will have. Each use you fill opens its own sales plan: price, yearly price increase, how much is sold each year and how buyers pay.') }}</p>

            <div v-for="k in USE_KEYS" :key="k" class="qe-use" :data-test="'use-' + k">
                <p class="qe-use__title">{{ t(USE_NAMES[k]) }}</p>
                <div class="qe-grid">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Saleable area (m²)') }}</label>
                        <input v-model.number="q.uses[k].area" type="number" min="0" class="mrp-input" :data-test="k + '-area'" /></div>
                    <template v-if="q.uses[k].area > 0">
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Average unit size (m²)') }}</label>
                            <input v-model.number="q.uses[k].unit_size" type="number" min="1" class="mrp-input" :data-test="k + '-size'" />
                            <p class="mrp-body-sm qe-note">{{ t(':n units', { n: unitCount(q, k) }) }}</p></div>
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Selling price per m²') }}</label>
                            <input v-model.number="q.uses[k].price" type="number" min="0" class="mrp-input" :data-test="k + '-price'" /></div>
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Annual price increase %') }}</label>
                            <input v-model.number="q.uses[k].infl" type="number" min="0" max="100" class="mrp-input" :data-test="k + '-infl'" /></div>
                    </template>
                </div>

                <template v-if="q.uses[k].area > 0">
                    <p class="qe-label">{{ t('Share of this use sold in each year of selling') }}</p>
                    <div class="qe-grid qe-grid--sm">
                        <div v-for="(v, y) in q.uses[k].sales" :key="y" class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Year :n', { n: y + 1 }) }} %</label>
                            <input :value="v" type="number" min="0" max="100" step="0.1" class="mrp-input" :data-test="k + '-sales-' + y" @input="typedSales(k, y, $event.target.value)" />
                        </div>
                    </div>
                    <p class="qe-badges">
                        <span class="mrp-badge" :class="salesOk(k) ? 'mrp-badge--success' : 'mrp-badge--danger'" :data-test="k + '-sales-badge'">{{ salesOk(k) ? '100%' : t('adds up to :v% · must be 100%', { v: Math.round(salesTotal(q.uses[k]) * 10) / 10 }) }}</span>
                        <button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" :data-test="k + '-spread'" @click="spreadEvenly(k)">{{ t('Spread evenly') }}</button>
                    </p>

                    <p class="qe-label">{{ t('How buyers pay') }}</p>
                    <div v-if="!installmentPlans.length" class="mrp-alert mrp-alert--warning" :data-test="k + '-no-plans'">
                        <div class="mrp-alert__body"><p class="mrp-alert__message">{{ t('There is no installment plan yet. Create one under Settings, then come back and choose it.') }}
                            <Link :href="route('installment-plans.create')" class="mrp-link">{{ t('Create an installment plan') }}</Link></p></div>
                    </div>
                    <div v-else class="qe-grid">
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Installment plan') }}</label>
                            <select v-model.number="q.uses[k].plan_id" class="mrp-input" :data-test="k + '-plan'">
                                <option :value="null">{{ t('Choose a plan') }}</option>
                                <option v-for="p in installmentPlans" :key="p.id" :value="p.id">{{ p.name }}</option>
                            </select></div>
                    </div>
                    <p v-if="planOf(q.uses[k].plan_id)" class="qe-badges" :data-test="k + '-plan-terms'">
                        <span v-for="(pt, n) in planParts(planOf(q.uses[k].plan_id), t)" :key="n" class="mrp-badge">{{ t(pt[0]) }}: {{ pt[1] }}</span>
                    </p>
                    <p class="mrp-body-sm qe-note">{{ t('Sales at today\'s prices') }}: <strong :data-test="k + '-today'">{{ fmt(q.uses[k].area * q.uses[k].price) }}</strong> {{ cur$ }}</p>
                </template>
            </div>

            <div class="qe-kpis" data-test="areas">
                <div class="qe-kpi"><strong data-test="k-saleable">{{ fmt(saleable) }} m²</strong><span>{{ t('Total saleable') }}</span></div>
                <div class="qe-kpi"><strong data-test="k-built">{{ fmt(built) }} m²</strong><span>{{ t('Built-up') }}</span></div>
                <div class="qe-kpi"><strong>{{ q.plot_area ? (built / q.plot_area).toFixed(2) + '×' : '—' }}</strong><span>{{ t('Built-up ÷ plot') }}</span></div>
                <div class="qe-kpi"><strong data-test="k-units">{{ unitsTotal(q) }}</strong><span>{{ t('Units') }}</span></div>
            </div>
        </div>

        <!-- 3 · construction: one card for each use -->
        <div class="mrp-card qe-card" data-test="card-cons">
            <p class="mrp-form-section__title">{{ t('3 · Construction') }}</p>
            <p class="mrp-body-sm qe-note">{{ t('Each use has its own construction card: its own cost, timing and the way the contractor is paid, as in the Full Study.') }}</p>
            <p v-if="!consUses.length" class="mrp-body-sm qe-note" data-test="cons-none">{{ t('Fill the saleable area of a use above and its construction card appears here.') }}</p>

            <div v-for="k in consUses" :key="k" class="qe-use" :data-test="'cons-' + k">
                <p class="qe-use__title">{{ t(USE_NAMES[k]) }}</p>
                <div class="qe-grid">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Built-up area (m²)') }}</label>
                        <input v-model.number="q.uses[k].cons.built" type="number" min="0" class="mrp-input" :data-test="'cons-' + k + '-built'" />
                        <p class="mrp-body-sm qe-note">{{ t('Leave 0 to use :n m²', { n: fmt(q.uses[k].area / (Math.max(1, q.uses[k].cons.eff) / 100)) }) }}</p></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Efficiency (saleable ÷ built-up) %') }}</label>
                        <input v-model.number="q.uses[k].cons.eff" type="number" min="1" max="100" class="mrp-input" :data-test="'cons-' + k + '-eff'" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Cost per built-up m²') }}</label>
                        <input v-model.number="q.uses[k].cons.rate" type="number" min="0" class="mrp-input" :data-test="'cons-' + k + '-rate'" />
                        <p class="mrp-body-sm qe-note" :data-test="'cons-' + k + '-total'">{{ t('Construction at today\'s prices') }}: {{ fmt(constructionCostOf(q, k)) }} {{ cur$ }}</p></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Contingency %') }}</label>
                        <input v-model.number="q.uses[k].cons.cont" type="number" min="0" max="100" class="mrp-input" :data-test="'cons-' + k + '-cont'" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Annual cost increase %') }}</label>
                        <input v-model.number="q.uses[k].cons.infl" type="number" min="0" max="100" class="mrp-input" :data-test="'cons-' + k + '-infl'" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Construction starts (month)') }}</label>
                        <input v-model.number="q.uses[k].cons.start" type="number" min="0" class="mrp-input" :data-test="'cons-' + k + '-start'" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Construction months') }}</label>
                        <input v-model.number="q.uses[k].cons.months" type="number" min="1" class="mrp-input" :data-test="'cons-' + k + '-months'" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Spending pattern') }}</label>
                        <select v-model="q.uses[k].cons.curve" class="mrp-input" :data-test="'cons-' + k + '-curve'"><option v-for="o in CURVES" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                </div>

                <p class="qe-label">{{ t('How the contractor is paid') }}</p>
                <p class="mrp-body-sm qe-note">{{ t('A down payment, then balance payments some days after the work, and a retention held back until it is released.') }}</p>
                <div v-for="(r, j) in q.uses[k].cons.pay" :key="j" class="qe-grid qe-pay">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ j ? t('Balance :n %', { n: j }) : t('Down payment %') }}</label>
                        <input v-model.number="r.p" type="number" min="0" max="100" class="mrp-input" :data-test="'pay-' + k + '-p-' + j" /></div>
                    <div v-if="j" class="mrp-form-group"><label class="mrp-form-label">{{ t('Paid after (days)') }}</label>
                        <input v-model.number="r.days" type="number" min="0" class="mrp-input" :data-test="'pay-' + k + '-days-' + j" /></div>
                    <div v-if="j" class="mrp-form-group"><button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" :data-test="'pay-' + k + '-remove-' + j" @click="removePay(k, j)">{{ t('Remove') }}</button></div>
                </div>
                <p class="qe-badges">
                    <span class="mrp-badge" :class="payOk(k) ? 'mrp-badge--success' : 'mrp-badge--danger'" :data-test="'pay-' + k + '-badge'">{{ payOk(k) ? '100%' : t('adds up to :v% · must be 100%', { v: Math.round(payTotal(q.uses[k].cons) * 10) / 10 }) }}</span>
                    <button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" :data-test="'pay-' + k + '-add'" @click="addPay(k)">{{ t('Add a payment') }}</button>
                </p>
                <div class="qe-grid">
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Retention % held back') }}</label>
                        <input v-model.number="q.uses[k].cons.ret" type="number" min="0" max="50" class="mrp-input" :data-test="'cons-' + k + '-ret'" /></div>
                    <div v-if="q.uses[k].cons.ret > 0" class="mrp-form-group"><label class="mrp-form-label">{{ t('Retention released after (months)') }}</label>
                        <input v-model.number="q.uses[k].cons.ret_months" type="number" min="0" class="mrp-input" :data-test="'cons-' + k + '-ret-months'" /></div>
                </div>
            </div>
            <p v-if="consUses.length > 1" class="mrp-body-sm qe-note" data-test="cons-sum">{{ t('All uses together') }}: {{ fmt(constructionCost(q)) }} {{ cur$ }}</p>
        </div>

        <!-- 4 · fees, soft costs and expenses -->
        <div class="mrp-card qe-card" data-test="card-lines">
            <p class="mrp-form-section__title">{{ t('4 · Fees, soft costs and expenses') }}</p>
            <p class="mrp-body-sm qe-note">{{ t('Government fees, design, marketing, sales commission and general expenses. Choose what each line is and how it is charged. VAT is added to the amount.') }}</p>
            <div v-for="(l, i) in q.lines" :key="i" class="qe-line" data-test="line">
                <div class="mrp-form-group qe-line__name"><label class="mrp-form-label">{{ t('Name') }}</label>
                    <input v-model="l.name" type="text" maxlength="120" class="mrp-input" :data-test="'line-name-' + i" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('What it is') }}</label>
                    <select v-model="l.type" class="mrp-input" :data-test="'line-type-' + i" @change="typeChanged(l)"><option v-for="o in LINE_TYPES" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Charged as') }}</label>
                    <select v-model="l.basis" class="mrp-input" :data-test="'line-basis-' + i"><option v-for="o in basesFor(l.type)" :key="o.value" :value="o.value">{{ t(o.label) }}</option></select></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Rate / amount') }}</label>
                    <input v-model.number="l.value" type="number" min="0" class="mrp-input" :data-test="'line-value-' + i" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('VAT %') }}</label>
                    <input v-model.number="l.vat" type="number" min="0" max="100" class="mrp-input" :data-test="'line-vat-' + i" /></div>
                <p v-if="followedBase(l)" class="mrp-body-sm qe-note qe-line__follows" :data-test="'line-follows-' + i">{{ followedBase(l) === 'sales' ? t('Paid with the sales, month by month.') : t('Paid with the construction, month by month.') }}</p>
                <template v-else>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Starts (month)') }}</label>
                        <input v-model.number="l.start" type="number" min="0" class="mrp-input" :data-test="'line-start-' + i" /></div>
                    <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Months') }}</label>
                        <input v-model.number="l.months" type="number" min="1" :disabled="!needsMonths(l)" class="mrp-input" :data-test="'line-months-' + i" /></div>
                </template>
                <button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline qe-line__del" :aria-label="t('Delete')" :data-test="'line-del-' + i" @click="removeLine(i)"><i class="ti ti-trash" aria-hidden="true"></i></button>
            </div>
            <p><button type="button" class="mrp-btn mrp-btn--sm mrp-btn--outline" data-test="add-line" @click="addLine"><i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add a line') }}</button></p>
        </div>

        <!-- 5 · funding -->
        <div class="mrp-card qe-card" data-test="card-funding">
            <p class="mrp-form-section__title">{{ t('5 · Funding') }}</p>
            <p class="mrp-body-sm qe-note">{{ t('You type only the loan as a % of the need. The equity is calculated, so there is never a gap: the owners pay in first, then the loan is drawn. The cushion is paid in by the owners and kept in the bank.') }}</p>
            <div class="qe-grid">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan % of the need before the loan') }}</label>
                    <input v-model.number="q.funding.loan_pct" type="number" min="0" max="100" class="mrp-input" data-test="loan-pct" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan interest rate (% a year)') }}</label>
                    <input v-model.number="q.funding.rate" type="number" min="0" max="100" class="mrp-input" data-test="loan-rate" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Loan term (months)') }}</label>
                    <input v-model.number="q.funding.term" type="number" min="0" class="mrp-input" data-test="loan-term" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Cushion % of the need') }}</label>
                    <input v-model.number="q.funding.cushion" type="number" min="0" max="100" class="mrp-input" data-test="cushion" /></div>
            </div>
        </div>

        <!-- 6 · tax and value -->
        <div class="mrp-card qe-card" data-test="card-tax">
            <p class="mrp-form-section__title">{{ t('6 · Tax and the cost of equity') }}</p>
            <div class="qe-grid">
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Corporate tax rate %') }}</label>
                    <input v-model.number="q.tax" type="number" min="0" max="100" class="mrp-input" data-test="tax" /></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Cost of equity (% a year)') }}</label>
                    <input v-model.number="q.valuation.coe" type="number" min="0" max="100" class="mrp-input" data-test="coe" />
                    <p class="mrp-body-sm qe-note">{{ t('The return the owners expect. The value is the cash flow to the owners (after the loan repayments) discounted at this rate.') }}</p></div>
                <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Cap rate, only if units are for rent (%)') }}</label>
                    <input v-model.number="q.valuation.cap_rate" type="number" min="0" max="100" class="mrp-input" data-test="cap" /></div>
            </div>
        </div>

        <div class="qe-bar qe-bar--end">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" data-test="calculate-bottom" @click="calculate">
                <i class="ti ti-calculator" aria-hidden="true"></i> {{ t('Calculate') }}
            </button>
        </div>
    </AppLayout>
</template>

<style scoped>
.qe-alert { margin-bottom: var(--space-4); }
.qe-bar { display: flex; gap: var(--space-3); justify-content: flex-end; margin-bottom: var(--space-4); }
.qe-bar--end { margin-top: var(--space-2); }
.qe-card { margin-bottom: var(--space-4); padding: var(--space-4); }
.qe-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(12.5rem, 1fr)); gap: var(--space-3); margin-top: var(--space-3); }
.qe-grid--sm { grid-template-columns: repeat(auto-fit, minmax(7rem, 1fr)); }
.qe-sub { margin-top: var(--space-5); }
.qe-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.qe-label { font-weight: 600; margin: var(--space-4) 0 0; }
.qe-use { border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface-alt); padding: var(--space-4); margin-top: var(--space-4); }
.qe-use__title { font-weight: 700; margin: 0; }
.qe-badges { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; margin: var(--space-2) 0 0; }
.qe-calc { display: flex; align-items: center; margin: 0; background: var(--mrp-surface-alt); }
.qe-kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-3); margin-top: var(--space-4); }
.qe-kpi { display: flex; flex-direction: column; padding: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); }
.qe-kpi strong { font-size: 1.25rem; }
.qe-kpi span { color: var(--mrp-text-secondary); font-size: 0.85rem; }
.qe-line { display: grid; grid-template-columns: minmax(13.5rem, 3fr) 12.75rem 12rem 8.5rem repeat(3, 4.25rem) auto; gap: var(--space-3); align-items: end; margin-top: var(--space-3); padding-bottom: var(--space-3); border-bottom: 1px solid var(--mrp-border); }
.qe-line .mrp-input { padding-inline: var(--space-2); font-size: 13px; }
.qe-line__del { margin-bottom: 0.25rem; }
.qe-line__follows { grid-column: span 2; margin: 0 0 0.5rem; }
@media (max-width: 1350px) { .qe-line { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 560px) { .qe-line__name, .qe-line > :has(select) { grid-column: 1 / -1; } }
</style>
