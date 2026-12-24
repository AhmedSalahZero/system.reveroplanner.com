<script setup>
/**
 * Projects/SoftCosts/Edit.vue
 *
 * The form of ONE soft cost or expense (the list is Index.vue). Each expense is one item of the company
 * (Settings → Costs & Expenses)
 * and answers:
 *
 *   1. What is it?            the category (Soft Cost, Other OPEX, Marketing, Sales, General) and the item
 *   2. Where does it apply?   all phases / one phase / one property, and how it is shared (land, BUA …)
 *   3. How much?              a lump sum, a % of construction / sales / land / collection, monthly, one time
 *   4. When?                  start month and duration (the date is shown next to the number)
 *   5. How is it paid?        cash, monthly, quarterly / annually in advance, or customized rates and days
 *
 * "% of sales / rent" and "% of collection" follow "This cost belongs to": sales for sold units, rent for rented
 * units, both for both.
 *
 * Saving sends every expense of the study (the others as they are) and goes back to the list.
 *
 * Soft Cost and Other OPEX join the cost of the buildings (cost per m² by use); Marketing, Sales and General
 * expenses are SG&A. The numbers are worked out by the server and refresh a moment after the user stops typing.
 */
import { computed, ref, watch, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { leaveNewForm } from '@/Utils/freshAfterBack';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { fmt, compact, dateOf } from '@/Utils/salesPlan';
import {
    BASES, amountTypes, isPercent, isSoft, isService, paymentModes, normalise, chooseCategory, planForm, newPlan, payload,
    rowsTotal, manualTotal, paymentOk, manualTargets, planName, paymentLines,
} from '@/Utils/softCosts';
import { useTranslate } from '@/composables/useTranslate';
import { showErrors } from '@/Utils/showErrors';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    phases: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    version: { type: String, default: undefined },
    defaults: { type: Object, required: true },
    result: { type: Object, required: true },
    open: { type: Object, default: () => ({}) },          // what the list asked to open
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const MAX_PLANS = 80;

// The list as it was when this page was opened. A refused save brings newer props, so it is not read from them later.
const opened = props.version;
const form = useForm({ plans: props.plans.map(planForm) });
const result = ref(props.result);
const at = ref(0);
const payModal = ref(false);
const cur = computed(() => form.plans[at.value] || null);
const curRes = computed(() => result.value.plans?.[at.value] || null);
const hasPhases = computed(() => props.project.setup_type === 'compound');
const startYm = computed(() => props.project.start_month);
const summary = computed(() => result.value.summary || {});
const money = (v) => fmt(v);

// ── live numbers ────────────────────────────────────────────────
let timer = null;
let ticket = 0;
function schedule() {
    clearTimeout(timer);
    timer = setTimeout(refresh, 350);
}
const stale = ref('');        // why the last change is not in the numbers
async function refresh() {
    const mine = ++ticket;
    try {
        const res = await axios.post(route('projects.soft-costs.preview', props.project.id), { plans: form.plans.map(payload) });
        if (mine === ticket && res?.data) { result.value = res.data; stale.value = ''; }
    } catch (e) {
        // A half-typed value can be refused by the server; the last good numbers stay on screen, and the page says so.
        if (mine === ticket) stale.value = problemText(e, t);
    }
}
watch(() => JSON.stringify(form.plans.map(payload)), (now, before) => { if (before !== undefined && now !== before) schedule(); });
onBeforeUnmount(() => {
    clearTimeout(timer);
});

// ── the expense this page is for ───────────────────────────────
const warningsOf = (i) => result.value.warnings?.[i] || [];
const nameOf = (i) => planName(form.plans[i], props.items, t('New plan'));
function addPlan() {
    if (form.plans.length >= MAX_PLANS) return;
    form.plans.push(newPlan(props.defaults, props.phases));
    at.value = form.plans.length - 1;
}
onMounted(() => {
    const o = props.open || {};
    const i = form.plans.findIndex((p) => p.id === o.plan);
    if (i >= 0) at.value = i;
    if (o.new || form.plans.length === 0) {
        addPlan();
        refresh();
    }
});

// ── 1. What is it ───────────────────────────────────────────────
const HINTS = {
    cost_of_service: 'Design, supervision, consultants … Joins the cost of the buildings.',
    other_opex: 'Running costs of the project. Joins the cost of the buildings.',
    marketing_expenses: 'Campaigns and advertising. Goes to SG&A.',
    sales_expenses: 'Brokers and the sales office. Goes to SG&A.',
    general_expense: 'Head office and administration. Goes to SG&A.',
};
const ICONS = { cost_of_service: 'ti-ruler-2', other_opex: 'ti-settings', marketing_expenses: 'ti-speakerphone', sales_expenses: 'ti-briefcase', general_expense: 'ti-building-bank' };
const cats = computed(() => props.categories.map((c) => ({ key: c.value, name: t(c.label), hint: t(HINTS[c.value] || ''), icon: ICONS[c.value] || 'ti-receipt-2' })));
const itemsOfCat = computed(() => (cur.value ? props.items.filter((i) => i.category === cur.value.category) : []));
function pickCategory(key) { chooseCategory(cur.value, key, props.items); }
function pickType(key) { cur.value.amount_type = key; normalise(cur.value); }
const catLabel = computed(() => cats.value.find((c) => c.key === cur.value?.category)?.name || '');

// ── 2. Where it applies ─────────────────────────────────────────
const phase = computed(() => props.phases.find((p) => p.id === (cur.value?.compound_land_id ?? null)) || props.phases[0]);
const scopes = computed(() => (hasPhases.value
    ? [
        { key: 'project', icon: 'ti-building-community', name: t('All phases'), hint: t('One cost shared between the phases.') },
        { key: 'phase', icon: 'ti-layout-board', name: t('One phase'), hint: t('All the properties of one phase.') },
        { key: 'property', icon: 'ti-building', name: t('One property'), hint: t('A single property of a phase.') },
    ]
    : [
        { key: 'phase', icon: 'ti-building-community', name: t('The whole study'), hint: t('All the properties of the study.') },
        { key: 'property', icon: 'ti-building', name: t('One property'), hint: t('A single property of the study.') },
    ]));
function chooseScope(key) {
    cur.value.scope = key;
    if (key !== 'project' && cur.value.compound_land_id === null && hasPhases.value) cur.value.compound_land_id = props.phases[0]?.id ?? null;
    if (key === 'property') cur.value.building_id = phase.value?.properties?.[0]?.id ?? null;
    if (key === 'property' && cur.value.allocation_base === 'manual') cur.value.allocation_base = 'bua';
}
function choosePhase(e) {
    const v = e.target.value;
    cur.value.compound_land_id = v === '' ? null : Number(v);
    if (cur.value.scope === 'property') cur.value.building_id = phase.value?.properties?.[0]?.id ?? null;
}
const baseOptions = computed(() => BASES.filter((b) => cur.value?.scope !== 'property' || b.key !== 'manual'));
const manualOn = computed(() => cur.value?.allocation_base === 'manual' && cur.value?.scope !== 'property');
const targets = computed(() => (cur.value ? manualTargets(cur.value, props.phases) : []));
const shareLabel = computed(() => ({
    project: t('Share the cost between the phases and their properties by'),
    phase: t('Share the cost between the properties by'),
    property: t('Share the cost between the uses of the property by'),
}[cur.value?.scope] || ''));

// ── 3. How much ─────────────────────────────────────────────────
const types = computed(() => (cur.value ? amountTypes(cur.value.category) : []));
const pct = computed(() => (cur.value ? isPercent(cur.value.amount_type) : false));
const amountLabel = computed(() => ({
    lump_sum: t('Total amount'), monthly: t('Amount each month'), one_time: t('Total amount'),
}[cur.value?.amount_type] || t('Percentage')));
// '% of Sales / Rent' and '% of Collection' follow 'This cost belongs to'
const byBase = (p) => p.amount_type === 'pct_sales' || p.amount_type === 'pct_collection';
const facts = computed(() => {
    const r = curRes.value;
    const p = cur.value;
    if (!r || !p) return [];
    const out = [];
    if (pct.value && r.base_total > 0) out.push(t(':p% of :b = :a', { p: Number(p.amount) || 0, b: money(r.base_total), a: money(r.sales_total ?? r.total) }));
    if (byBase(p) && r.rent_total > 0) out.push(t('On rent: :p% of :b = :a', { p: Number(p.amount) || 0, b: money(r.rent_base), a: money(r.rent_total) }));
    if (p.amount_type === 'monthly' && p.duration_months) out.push(t(':a each month for :n months = :t', { a: money(p.amount), n: p.duration_months, t: money(r.total) }));
    if (p.amount_type === 'one_time' && p.duration_months) out.push(t(':a amortized over :n months = :m each month', { a: money(r.total), n: p.duration_months, m: money(r.total / Math.max(1, Number(p.duration_months) || 1)) }));
    out.push(t('The expense is :a. The cash paid is :c.', { a: money(r.total), c: money(r.cash_total) }));
    return out;
});

// ── 4. When ─────────────────────────────────────────────────────
const endMonth = computed(() => (Number(cur.value?.duration_months) >= 1 ? Number(cur.value.start_month || 0) + Number(cur.value.duration_months) - 1 : null));   // no date while the length is empty
const durationLabel = computed(() => (cur.value?.amount_type === 'one_time' ? t('Amortized over (months)') : t('Lasts (months)')));

// ── 5. Payment ──────────────────────────────────────────────────
const modes = computed(() => (cur.value ? paymentModes(cur.value.category, cur.value.amount_type) : []));
const payTotal = computed(() => (cur.value ? rowsTotal(cur.value) : 100));
const payOk = computed(() => (cur.value ? paymentOk(cur.value) : true));
const lines = computed(() => (cur.value ? paymentLines(cur.value, t) : []));
const totalCost = computed(() => curRes.value?.total || 0);
const amountOfPct = (p) => (Number(p) || 0) / 100 * totalCost.value;
function pickMode(key) {
    cur.value.payment_mode = key;
    normalise(cur.value);
    if (key === 'custom') payModal.value = true;
}
function addRow() { if (cur.value.payment_rows.length < 12) cur.value.payment_rows.push({ percent: 0, days: 30 }); }
function removeRow(i) { cur.value.payment_rows.splice(i, 1); }

// ── warnings of the plan on show, in words ──────────────────────
const WORDS = {
    payment_total: () => t('The payment rows add up to :p%, not 100%.', { p: payTotal.value }),
    no_amount: () => t('Enter an amount to see the numbers.'),
    no_scope: () => t('This phase or property is not in the study any more.'),
    no_sales: () => t('There are no sales yet to take a % of. Make the Sales Plan first.'),
    no_construction: () => t('There is no construction cost yet to take a % of. Make the Construction plans first.'),
    no_collection: () => t('There are no collections yet to take a % of. Make the Sales Plan first.'),
    no_land: () => t('There is no land cost in cash to take a % of. Check the Land Cost step.'),
    nothing_in_window: () => t('Nothing is sold, built or collected in these months, so the amount is zero. Move the start or make it longer.'),
    beyond_study: () => t('This plan runs past the end of the study (:n months).', { n: props.project.duration_months }),
    base_fallback: () => t('The chosen sharing base has no numbers yet, so built-up area is used.'),
    unpriced: () => t('Some units in :names have no selling price, so this cost is not shared correctly yet. Add their prices in Price Cards or in the Sales Plan.', { names: (result.value.plans?.[at.value]?.unpriced || []).join(', ') }),
    no_rent: () => t('There is no rent yet to take a % of. Make the Rent Plan first.'),
};
const warnings = computed(() => warningsOf(at.value).map((c) => ({ code: c, text: WORDS[c]?.() ?? c })));

// ── Save ────────────────────────────────────────────────────────
const canSave = computed(() => !form.processing && form.plans.every((p) => p.expense_item_id !== '' && paymentOk(p)
    && (p.allocation_base !== 'manual' || p.scope === 'property' || Math.abs(manualTotal(p) - 100) < 0.001)));
function submit() {
    // the server goes back to the list when the save works
    form.transform((d) => ({ version: opened, plans: d.plans.map(payload) })).put(route('projects.soft-costs.update', props.project.id), { ...showErrors, ...leaveNewForm() });
}
</script>

<template>
    <Head :title="t('Soft Cost & Expenses')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
                    <h1 class="mrp-header-title">{{ t('Soft Cost & Expenses') }}</h1>
                    <p class="mrp-header-sub">{{ t('Design and consultants, marketing, sales and general expenses: what each costs, where it applies, when and how it is paid.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('projects.soft-costs.index', project.id)" class="mrp-btn mrp-btn--outline" data-test="back">← {{ t('Back to the list') }}</Link>
                </div>
            </div>
        </template>

        <ProjectNav :project="project" active="soft_costs" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <template v-if="cur">
            <div class="cn-toolbar cn-toolbar--start">
                <strong data-test="editing-name">{{ nameOf(at) }}</strong>
            </div>

            <div v-if="cur" class="cn-main">
                <ul v-if="warnings.length" class="cn-warn" data-test="warnings">
                    <li v-for="w in warnings" :key="w.code"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ w.text }}</li>
                </ul>
                <ul v-if="Object.keys(form.errors).length" class="cn-warn cn-warn--error" data-test="errors">
                    <li v-for="(msg, k) in form.errors" :key="k"><i class="ti ti-circle-x" aria-hidden="true"></i> {{ msg }}</li>
                </ul>

                <!-- 1. What is it -->
                <section class="mrp-card" data-test="step-item">
                    <header class="cn-card__head"><span class="cn-step">1</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('What is it?') }}</h2><p class="mrp-body-sm cn-note">{{ t('Choose the category, then the item from your list.') }}</p></div></header>

                    <div class="cn-choice cn-choice--3" role="radiogroup" :aria-label="t('Category')">
                        <button v-for="c in cats" :key="c.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.category === c.key }" :aria-checked="cur.category === c.key" :data-test="`category-${c.key}`" @click="pickCategory(c.key)">
                            <i class="ti cn-tile__icon" :class="c.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ c.name }}</span>
                            <span class="cn-tile__hint">{{ c.hint }}</span>
                        </button>
                    </div>

                    <div class="mrp-form-group cn-gap">
                        <label class="mrp-form-label">{{ t('Item') }} *</label>
                        <select v-model="cur.expense_item_id" class="mrp-input mrp-select" data-test="item">
                            <option value="">{{ t('Choose an item…') }}</option>
                            <option v-for="i in itemsOfCat" :key="i.id" :value="i.id">{{ i.name }}</option>
                        </select>
                        <p v-if="itemsOfCat.length === 0" class="cn-bad" data-test="no-items"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('There is no item in :c yet.', { c: catLabel }) }}</p>
                        <p class="mrp-body-sm cn-note"><Link :href="route('expense-items.index')">{{ t('Manage the item list in Settings') }}</Link></p>
                    </div>
                </section>

                <!-- 2. Where it applies -->
                <section class="mrp-card" data-test="step-scope">
                    <header class="cn-card__head"><span class="cn-step">2</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('Where does it apply?') }}</h2><p class="mrp-body-sm cn-note">{{ t('The cost is shared down to every property and use, so you get a full cost per m² for each use.') }}</p></div></header>

                    <div class="cn-choice cn-choice--3" role="radiogroup" :aria-label="t('Where it applies')">
                        <button v-for="s in scopes" :key="s.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.scope === s.key }" :aria-checked="cur.scope === s.key" :data-test="`scope-${s.key}`" @click="chooseScope(s.key)">
                            <i class="ti cn-tile__icon" :class="s.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ s.name }}</span>
                            <span class="cn-tile__hint">{{ s.hint }}</span>
                        </button>
                    </div>

                    <div v-if="hasPhases && cur.scope !== 'project'" class="mrp-form-group cn-gap">
                        <label class="mrp-form-label">{{ t('Phase') }}</label>
                        <select :value="cur.compound_land_id ?? ''" class="mrp-input mrp-select" data-test="phase" @change="choosePhase">
                            <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </div>
                    <div v-if="cur.scope === 'property'" class="mrp-form-group cn-gap">
                        <label class="mrp-form-label">{{ t('Property') }}</label>
                        <select v-model="cur.building_id" class="mrp-input mrp-select" data-test="property">
                            <option v-for="x in phase?.properties || []" :key="x.id" :value="x.id">{{ x.name }}</option>
                        </select>
                    </div>

                    <div class="mrp-form-group cn-gap" data-test="applies-to-group">
                        <label class="mrp-form-label">{{ t('This cost belongs to') }}</label>
                        <select v-model="cur.applies_to" class="mrp-input mrp-select" data-test="applies-to">
                            <option value="both">{{ t('Both: units for sale and units for rent') }}</option>
                            <option value="sold">{{ t('Units for sale only') }}</option>
                            <option value="rented">{{ t('Units for rent only') }}</option>
                        </select>
                        <p class="mrp-body-sm cn-note">{{ byBase(cur) ? t('Sold units use sales, rented units use rent, and both use both.') : t('Costs of the units for rent reduce the rent when the Valuation works out their value. A cost shared by both is split by area.') }}</p>
                    </div>

                    <div class="cn-gap" data-test="allocation">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ shareLabel }}</label>
                            <select v-model="cur.allocation_base" class="mrp-input mrp-select" data-test="base">
                                <option v-for="b in baseOptions" :key="b.key" :value="b.key">{{ t(b.name) }}</option>
                            </select>
                            <p class="mrp-body-sm cn-note">{{ byBase(cur) ? t('Units kept for the landowner count in land, area and units, but bring no sales value.') : t('Units kept for the landowner count like any other unit.') }}</p>
                        </div>
                        <table v-if="manualOn" class="cn-table" data-test="manual">
                            <thead><tr><th>{{ cur.scope === 'project' ? t('Phase') : t('Property') }}</th><th class="cn-num">%</th></tr></thead>
                            <tbody>
                                <tr v-for="x in targets" :key="x.key">
                                    <td>{{ x.name }}</td>
                                    <td class="cn-num"><input v-model.number="cur.manual_split[x.key]" type="number" min="0" max="100" step="0.1" class="mrp-input cn-input" data-test="manual-percent" /></td>
                                </tr>
                            </tbody>
                            <tfoot><tr><td>{{ t('Total') }}</td><td class="cn-num" :class="{ 'cn-bad': Math.abs(manualTotal(cur) - 100) > 0.001 }">{{ manualTotal(cur) }}%</td></tr></tfoot>
                        </table>
                    </div>
                </section>

                <!-- 3. How much -->
                <section class="mrp-card" data-test="step-amount">
                    <header class="cn-card__head"><span class="cn-step">3</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('How much is it?') }}</h2><p class="mrp-body-sm cn-note">{{ isSoft(cur.category) ? t('A total amount, spread evenly over the months it lasts.') : t('A flow of cost inside the months it runs.') }}</p></div></header>

                    <div class="cn-choice cn-choice--3" role="radiogroup" :aria-label="t('How the amount is entered')">
                        <button v-for="m in types" :key="m.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.amount_type === m.key }" :aria-checked="cur.amount_type === m.key" :data-test="`type-${m.key}`" @click="pickType(m.key)">
                            <i class="ti cn-tile__icon" :class="m.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ t(m.name) }}</span>
                            <span class="cn-tile__hint">{{ t(m.hint) }}</span>
                        </button>
                    </div>

                    <div class="mrp-form-grid-2 cn-gap">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ amountLabel }} ({{ pct ? '%' : project.currency }})</label>
                            <input v-model.number="cur.amount" type="number" min="0" :max="pct ? 100 : undefined" step="any" class="mrp-input" data-test="amount" />
                        </div>
                    </div>
                    <ul v-if="curRes" class="cn-facts" data-test="amount-facts">
                        <li v-for="(f, i) in facts" :key="i"><strong v-if="i === facts.length - 1">{{ f }}</strong><template v-else>{{ f }}</template></li>
                    </ul>
                </section>

                <!-- 4. When -->
                <section class="mrp-card" data-test="step-time">
                    <header class="cn-card__head"><span class="cn-step">4</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('When?') }}</h2><p class="mrp-body-sm cn-note">{{ t('Months are counted from the start of the study.') }}</p></div></header>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Starts in month') }}</label>
                            <input v-model.number="cur.start_month" type="number" min="0" max="600" class="mrp-input" data-test="start" />
                            <p class="mrp-body-sm cn-note" data-test="start-date">{{ dateOf(startYm, cur.start_month) }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ durationLabel }}</label>
                            <input v-model.number="cur.duration_months" type="number" min="1" max="600" class="mrp-input" data-test="duration" />
                            <p class="mrp-body-sm cn-note" data-test="end-date">{{ t('Ends :d', { d: dateOf(startYm, endMonth) }) }}</p>
                        </div>
                    </div>
                </section>

                <!-- 5. Payment -->
                <section class="mrp-card" data-test="step-payment">
                    <header class="cn-card__head"><span class="cn-step">5</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('How is it paid?') }}</h2><p class="mrp-body-sm cn-note">{{ t('Payment only decides when the cash goes out. The expense follows the months above.') }}</p></div></header>
                    <div class="cn-choice cn-choice--3" role="radiogroup" :aria-label="t('Payment terms')">
                        <button v-for="m in modes" :key="m.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.payment_mode === m.key }" :aria-checked="cur.payment_mode === m.key" :data-test="`mode-${m.key}`" @click="pickMode(m.key)">
                            <i class="ti cn-tile__icon" :class="m.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ t(m.name) }}</span>
                            <span class="cn-tile__hint">{{ t(m.hint) }}</span>
                        </button>
                    </div>
                    <template v-if="cur.payment_mode === 'custom'">
                        <ul class="cn-pay cn-gap" data-test="pay-lines">
                            <li v-for="l in lines" :key="l.key" class="cn-pay__row">{{ l.text }}</li>
                        </ul>
                        <button type="button" class="mrp-btn mrp-btn--outline cn-gap" data-test="edit-payment" @click="payModal = true"><i class="ti ti-pencil" aria-hidden="true"></i> {{ t('Edit payment terms') }}</button>
                        <p v-if="!payOk" class="cn-bad" data-test="pay-bad"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('The payment rows add up to :p%, not 100%.', { p: payTotal }) }}</p>
                    </template>
                </section>

            </div>

            <div class="cn-save">
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="!canSave" data-test="save" @click="submit">{{ form.processing ? t('Saving…') : t('Save Soft Cost & Expenses') }}</button>
                <p v-if="!canSave && !form.processing" class="mrp-body-sm cn-note" data-test="save-hint">{{ t('Choose an item for every plan and make every customized payment add up to 100%.') }}</p>
            </div>
        </template>

        <!-- The payment terms pop-up (customized) -->
        <SettingsModal :show="payModal && !!cur" :title="t('Payment terms')" wide @close="payModal = false">
            <template v-if="cur">
                <p class="mrp-body-sm cn-note">{{ t('Each row pays a % of the amount, some days after it is incurred. The rows must add up to 100%.') }}</p>
                <table class="cn-table cn-table--pay" data-test="pay-table">
                    <thead><tr><th>{{ t('Payment') }}</th><th class="cn-num">%</th><th class="cn-num">{{ t('Due days') }}</th><th class="cn-num">{{ t('Amount') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr v-for="(r, i) in cur.payment_rows" :key="i" data-test="pay-row">
                            <td>{{ t('Payment :n', { n: i + 1 }) }}</td>
                            <td class="cn-num"><input v-model.number="r.percent" type="number" min="0" max="100" step="0.5" class="mrp-input cn-input" data-test="row-percent" /></td>
                            <td class="cn-num"><input v-model.number="r.days" type="number" min="0" max="720" step="1" class="mrp-input cn-input" data-test="row-days" /></td>
                            <td class="cn-num mrp-num">{{ money(amountOfPct(r.percent)) }}</td>
                            <td class="cn-num"><button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" @click="removeRow(i)"><i class="ti ti-x" aria-hidden="true"></i></button></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr :class="{ 'cn-bad': !payOk }" data-test="pay-total"><td>{{ t('Total') }}</td><td class="cn-num">{{ payTotal }}%</td><td></td><td class="cn-num mrp-num">{{ money(amountOfPct(payTotal)) }}</td><td></td></tr>
                    </tfoot>
                </table>
                <button v-if="cur.payment_rows.length < 12" type="button" class="mrp-btn mrp-btn--outline" data-test="add-row" @click="addRow">+ {{ t('Add a payment') }}</button>
                <p v-if="!payOk" class="cn-bad" data-test="pay-modal-bad"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('The rows must add up to 100%.') }}</p>
            </template>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--primary" data-test="pay-done" @click="payModal = false">{{ t('Done') }}</button>
            </template>
        </SettingsModal>

        <!-- Expanded chart -->
    </AppLayout>
</template>

<style scoped>
/* Only the tokens of the REVERO Blueprint design (resources/css/app.css) — no colours of their own. */
.cn-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-4); margin-bottom: var(--space-5); }
.cn-kpi { padding: var(--space-3) var(--space-4); display: flex; flex-direction: column; gap: var(--space-1); min-width: 0; }
.cn-kpi__label, .cn-kpi__sub { margin: 0; }
.cn-kpi__value { font-size: var(--text-xl); font-weight: var(--fw-bold); margin: 0; overflow-wrap: anywhere; }
.cn-kpi__unit { font-size: var(--text-base); font-weight: var(--fw-medium); color: var(--mrp-text-secondary); }
@media (max-width: 900px) { .cn-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 480px) { .cn-kpis { grid-template-columns: minmax(0, 1fr); } }

.cn-toolbar { display: flex; justify-content: flex-end; align-items: center; gap: var(--space-3); margin-bottom: var(--space-4); }
.cn-toolbar--start { justify-content: flex-start; }
.cn-list { margin-bottom: var(--space-5); }
.cn-filters { display: flex; gap: var(--space-3); flex-wrap: wrap; margin-bottom: var(--space-3); }
.cn-filters .mrp-select { width: auto; }
.cn-search { flex: 1 1 220px; }
.cn-list__scroll { overflow-x: auto; }
.cn-table--list { min-width: 980px; }
.cn-row__actions { white-space: nowrap; }
.cn-row__warn { color: var(--mrp-warning); }
.cn-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0 0; }
.cn-opt { color: var(--mrp-text-secondary); font-weight: var(--fw-regular); }

.cn-main { display: flex; flex-direction: column; gap: var(--space-5); margin-bottom: var(--space-5); }
.cn-card__head { display: flex; align-items: center; gap: var(--space-3); margin-bottom: var(--space-4); }
.cn-card__title { flex: 1; min-width: 0; }
.cn-card__title h2, .cn-card__title p { margin: 0; }
.cn-step { flex: none; width: 30px; height: 30px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: var(--mrp-badge-bg); color: var(--mrp-badge-text); font-weight: var(--fw-bold); }
.cn-gap { margin-top: var(--space-4); }

.cn-warn { list-style: none; margin: 0; padding: var(--space-3) var(--space-4); border-radius: var(--radius-md); background: var(--mrp-warning-soft); color: var(--mrp-text-primary); display: grid; gap: var(--space-1); }
.cn-warn .ti { color: var(--mrp-warning); }
.cn-warn--error { background: var(--mrp-danger-soft); }
.cn-warn--error .ti { color: var(--mrp-danger); }
.cn-bad { color: var(--mrp-danger); font-weight: var(--fw-semibold); }

.cn-choice { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3); }
.cn-choice--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
.cn-tile {
    position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: var(--space-2); text-align: start; cursor: pointer;
    padding: var(--space-4) var(--space-5); border-radius: var(--radius-lg); background: var(--mrp-surface);
    border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-primary);
    transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
}
.cn-tile:hover { border-color: var(--mrp-border-focus); }
.cn-tile:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.cn-tile--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); box-shadow: var(--shadow-card); }
.cn-tile__icon { font-size: 26px; color: var(--mrp-primary); }
.cn-tile__name { font-weight: var(--fw-semibold); font-size: var(--text-lg); }
.cn-tile__hint { font-size: var(--text-sm); color: var(--mrp-text-secondary); line-height: 1.45; }
.cn-tile::after { content: ''; position: absolute; top: var(--space-3); inset-inline-end: var(--space-3); width: 22px; height: 22px; border-radius: 50%; border: 2px solid var(--mrp-border-input); background: var(--mrp-surface); }
.cn-tile--on::after { border-color: var(--mrp-primary); background: var(--mrp-primary); box-shadow: inset 0 0 0 4px var(--mrp-surface); }

/* Colour: each card of a group has its own colour — a bar on top and a thin border, like the Project Set-up cards. */
.cn-tile { --tc: var(--mrp-accent-1); border: 1px solid color-mix(in srgb, var(--tc) 45%, var(--mrp-border-input)); border-top: 4px solid var(--tc); }
.cn-tile:nth-child(2) { --tc: var(--mrp-accent-2); }
.cn-tile:nth-child(3) { --tc: var(--mrp-accent-4); }
.cn-tile:hover { border-color: var(--tc); }
.cn-tile__icon { color: var(--tc); }
.cn-tile--on { border-color: var(--tc); background: color-mix(in srgb, var(--tc) 10%, var(--mrp-surface)); }
.cn-tile--on::after { border-color: var(--tc); background: var(--tc); box-shadow: inset 0 0 0 4px var(--mrp-surface); }
@media (max-width: 640px) { .cn-choice, .cn-choice--3 { grid-template-columns: minmax(0, 1fr); } }

.cn-planhint { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; margin: var(--space-4) 0 0; padding: var(--space-3) var(--space-4); border-radius: var(--radius-md); background: var(--mrp-badge-bg); color: var(--mrp-text-primary); }
.cn-planhint .ti { color: var(--mrp-primary); font-size: 18px; }
.cn-facts { list-style: none; margin: var(--space-3) 0 0; padding: 0; display: grid; gap: var(--space-2); color: var(--mrp-text-primary); }
.cn-facts li { position: relative; padding-inline-start: var(--space-4); line-height: 1.5; }
.cn-facts li::before { content: ''; position: absolute; inset-inline-start: 0; top: 0.6em; width: 6px; height: 6px; border-radius: 50%; background: var(--mrp-primary); }

.cn-curves { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-3); margin-top: var(--space-4); }
.cn-curve {
    display: flex; flex-direction: column; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-4) var(--space-2);
    border-radius: var(--radius-md); background: var(--mrp-surface); border: 1.5px solid var(--mrp-border-input); color: var(--mrp-text-secondary);
    transition: border-color 0.15s ease, background 0.15s ease, color 0.15s ease;
}
.cn-curve:hover { border-color: var(--mrp-border-focus); }
.cn-curve:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.cn-curve--on { border-color: var(--mrp-primary); background: var(--mrp-badge-bg); color: var(--mrp-primary); }
.cn-curve__glyph { width: 100%; max-width: 100px; height: 40px; }
.cn-curve__name { font-weight: var(--fw-semibold); color: var(--mrp-text-primary); text-align: center; }
.cn-curve__hint { font-size: var(--text-sm); color: var(--mrp-text-secondary); text-align: center; line-height: 1.4; }
@media (max-width: 640px) { .cn-curves { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

.cn-pay { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-2); }
.cn-pay__row { padding: var(--space-2) var(--space-4); border-radius: var(--radius-pill); background: var(--mrp-badge-bg); color: var(--mrp-text-primary); font-weight: var(--fw-medium); }
.cn-switch { flex: none; width: 46px; height: 26px; border-radius: var(--radius-pill); border: 0; cursor: pointer; background: var(--mrp-border-input); position: relative; transition: background 0.15s ease; }
.cn-switch--on { background: var(--mrp-primary); }
.cn-switch:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.cn-switch__dot { position: absolute; top: 3px; inset-inline-start: 3px; width: 20px; height: 20px; border-radius: 50%; background: var(--mrp-surface); transition: inset-inline-start 0.15s ease; }
.cn-switch--on .cn-switch__dot { inset-inline-start: 23px; }

.cn-table-wrap { border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); overflow: hidden; margin-top: var(--space-2); }
.cn-table { width: 100%; border-collapse: collapse; font-size: var(--text-base); }
.cn-table th { background: var(--mrp-table-head-bg); color: var(--mrp-table-head-text); font-size: var(--text-sm); font-weight: var(--fw-semibold); text-align: start; padding: var(--space-2) var(--space-3); border-bottom: 2px solid var(--mrp-table-head-border); }
.cn-table td { padding: var(--space-2) var(--space-3); border-bottom: 1px solid var(--mrp-border-light); vertical-align: middle; }
.cn-table tfoot td { font-weight: var(--fw-semibold); border-top: 2px solid var(--mrp-border); border-bottom: 0; }
.cn-num { text-align: end; font-variant-numeric: tabular-nums; }
.cn-table th.cn-num { text-align: end; }
.cn-input { width: 96px; max-width: 100%; margin-inline-start: auto; text-align: end; }
.cn-sub { display: block; font-size: var(--text-sm); color: var(--mrp-text-secondary); }
.cn-row--phase td { font-weight: var(--fw-semibold); background: var(--mrp-badge-bg); }
.cn-row--prop td:first-child { padding-inline-start: var(--space-6); }

.cn-chart { margin-top: var(--space-5); }
.cn-chart__head { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin-bottom: var(--space-3); }
.cn-chart__head h3 { margin: 0; }
.cn-ret { margin-top: var(--space-5); padding-top: var(--space-4); border-top: 1px solid var(--mrp-border-light); }
.cn-actions { display: flex; align-items: center; gap: var(--space-3); flex-wrap: wrap; }
.cn-save { display: flex; align-items: center; gap: var(--space-4); flex-wrap: wrap; margin-top: var(--space-5); }
.cn-overlay { position: fixed; inset: 0; z-index: 60; background: rgba(0, 0, 0, 0.5); display: flex; align-items: center; justify-content: center; padding: var(--space-4); }
.cn-overlay__card { width: min(1100px, 100%); padding: var(--space-5); }

@media (max-width: 760px) {
    .cn-table-wrap { border: 0; border-radius: 0; overflow: visible; }
    .cn-table--results thead, .cn-table--pay thead { display: none; }
    .cn-table--results, .cn-table--results tbody, .cn-table--results tr, .cn-table--results td,
    .cn-table--pay, .cn-table--pay tbody, .cn-table--pay tfoot, .cn-table--pay tr, .cn-table--pay td { display: block; width: 100%; }
    .cn-table--results tr, .cn-table--pay tr { margin-bottom: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface); padding: var(--space-2) var(--space-3); }
    .cn-table--results td, .cn-table--pay td { border: 0; padding: var(--space-1) 0; display: flex; justify-content: space-between; align-items: center; gap: var(--space-3); text-align: end; }
    .cn-table--results td:first-child, .cn-table--pay td:first-child { display: block; text-align: start; font-weight: var(--fw-semibold); }
    .cn-table--results td[data-label]::before { content: attr(data-label); color: var(--mrp-text-secondary); font-size: var(--text-sm); }
}
</style>
