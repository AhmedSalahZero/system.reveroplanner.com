<script setup>
/**
 * Projects/Construction/Edit.vue
 *
 * Construction — a study has as many CONSTRUCTION PLANS as it needs (chips under the numbers).
 * Each plan is one activity from the company's list (+ an optional sub-activity name) and answers:
 *
 *   1. What is built?          the whole study / one phase / one property
 *   2. How much does it cost?  per built m², a lump sum, or per unit; contingency; yearly inflation
 *   3. When is it built?       start, duration and the spending pattern (S-curve, even …)
 *   4. How is the contractor paid?   down payment + balance rates (pop-up), optional retention
 *   5. Price changes           optional: the part of the cost that follows cement, steel, fuel …
 *
 * The numbers (cost per phase and property, monthly work and cash) are worked out by the server and
 * refresh a moment after the user stops typing. Months are typed as numbers from the study start;
 * the page always shows the real date (mm/yyyy) next to them.
 */
import { computed, reactive, ref, watch, onBeforeUnmount } from 'vue';
import axios from 'axios';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import SalesBars from '@/Components/SalesBars.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import { fmt, compact, dateOf } from '@/Utils/salesPlan';
import {
    COST_MODES, CURVES, BASES, curvePath, planForm, newPlan, payload, paymentTotal, weightsTotal, manualTotal,
    scopeNumbers, baseCost, planName, paymentLines, yearly,
} from '@/Utils/construction';
import { useTranslate } from '@/composables/useTranslate';
import { vWindow } from '@/composables/useWindowFocus';
import { showErrors } from '@/Utils/showErrors';
import { problemText } from '@/Utils/serverProblem';
import StaleNumbers from '@/Components/StaleNumbers.vue';

const props = defineProps({
    project: { type: Object, required: true },
    inventory: { type: Array, default: () => [] },
    activities: { type: Array, default: () => [] },
    serviceTypes: { type: Array, default: () => [] },
    factors: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    version: { type: String, default: undefined },
    defaults: { type: Object, required: true },
    result: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const MAX_PLANS = 60;

// The list as it was when this page was opened. A refused save brings newer props, so it is not read from them later.
let opened = props.version;
const form = useForm({ plans: props.plans.map(planForm) });
const result = ref(props.result);
const at = ref(0);
const payModal = ref(false);
const expanded = ref(false);
const confirmRemove = ref(false);
function onKey(e) { if (e.key === 'Escape') expanded.value = false; }
if (typeof window !== 'undefined') window.addEventListener('keydown', onKey);

const cur = computed(() => form.plans[at.value] || null);
const isService = computed(() => cur.value?.kind === 'service');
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
        const res = await axios.post(route('projects.construction.preview', props.project.id), { plans: form.plans.map(payload) });
        if (mine === ticket && res?.data) { result.value = res.data; stale.value = ''; }
    } catch (e) {
        // A half-typed value can be refused by the server; the last good numbers stay on screen, and the page says so.
        if (mine === ticket) stale.value = problemText(e, t);
    }
}
watch(() => JSON.stringify(form.plans.map(payload)), (now, before) => { if (before !== undefined && now !== before) schedule(); });
onBeforeUnmount(() => {
    clearTimeout(timer);
    if (typeof window !== 'undefined') window.removeEventListener('keydown', onKey);
});

// ── the plans ───────────────────────────────────────────────────
function addPlan() {
    if (form.plans.length >= MAX_PLANS) return;
    form.plans.push(newPlan(props.defaults, props.inventory));
    at.value = form.plans.length - 1;
    confirmRemove.value = false;
    refresh();
}
function removePlan() {
    form.plans.splice(at.value, 1);
    at.value = Math.max(0, at.value - 1);
    confirmRemove.value = false;
    refresh();
}
function choose(i) { at.value = i; confirmRemove.value = false; }
const nameOf = (i) => planName(form.plans[i], props.activities, t('New plan'));
const serviceAt = (i) => form.plans[i]?.kind === 'service';
const totalOf = (i) => result.value.plans?.[i]?.totals?.total || 0;
const warningsOf = (i) => result.value.warnings?.[i] || [];
const planHasError = (i) => Object.keys(form.errors).some((k) => k.startsWith(`plans.${i}.`));

// ── 1. What is built ────────────────────────────────────────────
const phase = computed(() => props.inventory.find((p) => p.id === (cur.value?.compound_land_id ?? null)) || props.inventory[0]);
const numbers = computed(() => (cur.value ? scopeNumbers(cur.value, props.inventory) : { bua: 0, units: 0, properties: 0 }));
const scopes = computed(() => (hasPhases.value
    ? (isService.value ? [
        { key: 'project', icon: 'ti-building-community', name: t('All phases'), hint: t('One cost shared between the phases.') },
        { key: 'phase', icon: 'ti-layout-board', name: t('One phase'), hint: t('The cost of one phase only.') },
    ] : [
        { key: 'project', icon: 'ti-building-community', name: t('All phases'), hint: t('One cost shared between the phases.') },
        { key: 'phase', icon: 'ti-layout-board', name: t('One phase'), hint: t('All the properties of one phase.') },
        { key: 'property', icon: 'ti-building', name: t('One property'), hint: t('A single property of a phase.') },
    ])
    : [
        { key: 'phase', icon: 'ti-building-community', name: t('The whole study'), hint: t('All the properties of the study.') },
        { key: 'property', icon: 'ti-building', name: t('One property'), hint: t('A single property of the study.') },
    ].filter((s) => !isService.value || s.key !== 'property')));

const kinds = computed(() => [
    { key: 'building', icon: 'ti-hammer', name: t('Building work'), hint: t('Structure, masonry, finishing … of the properties.') },
    { key: 'service', icon: 'ti-road', name: t('Service & common area'), hint: t('Roads, green areas, clubhouse, mosque … that are not sold.') },
]);
function chooseKind(key) {
    const p = cur.value;
    p.kind = key;
    if (key === 'service') {
        if (p.scope === 'property') p.scope = 'phase';
        if (p.cost_mode === 'per_unit') p.cost_mode = 'per_m2';
    }
}
const costModes = computed(() => (isService.value ? COST_MODES.filter((m) => m.key !== 'per_unit') : COST_MODES));

function chooseScope(key) {
    cur.value.scope = key;
    if (key !== 'project' && cur.value.compound_land_id === null && hasPhases.value) cur.value.compound_land_id = props.inventory[0]?.id ?? null;
    if (key === 'property') cur.value.building_id = phase.value?.properties?.[0]?.id ?? null;
}
function choosePhase(e) {
    cur.value.compound_land_id = e.target.value === '' ? null : Number(e.target.value);
    if (cur.value.scope === 'property') cur.value.building_id = phase.value?.properties?.[0]?.id ?? null;
}
const manualOn = computed(() => cur.value?.scope === 'project' && cur.value.allocation_base === 'manual');
function key(id) { return String(id ?? 0); }

// ── 2. Cost ─────────────────────────────────────────────────────
const base = computed(() => (cur.value ? baseCost(cur.value, props.inventory) : 0));
const rateLabel = computed(() => ({ per_m2: isService.value ? t('Cost per m²') : t('Cost per built m²'), lump_sum: t('Total cost'), per_unit: t('Cost per unit') }[cur.value?.cost_mode] || ''));
const baseLine = computed(() => {
    if (!cur.value) return '';
    const n = numbers.value;
    if (cur.value.cost_mode === 'lump_sum') return t('One lump sum of :a', { a: money(base.value) });
    if (isService.value) return t(':r × :n m² = :a', { r: money(cur.value.rate), n: money(cur.value.quantity_sqm || 0), a: money(base.value) });
    if (cur.value.cost_mode === 'per_unit') return t(':r × :n units = :a', { r: money(cur.value.rate), n: money(n.units), a: money(base.value) });
    return t(':r × :n m² built = :a', { r: money(cur.value.rate), n: money(n.bua), a: money(base.value) });
});

// ── 3. Time ─────────────────────────────────────────────────────
const endMonth = computed(() => (Number(cur.value?.duration_months) >= 1 ? Number(cur.value.start_month || 0) + Number(cur.value.duration_months) - 1 : null));   // no date while the length is empty

// ── 4. Payment ──────────────────────────────────────────────────
const payTotal = computed(() => (cur.value ? paymentTotal(cur.value) : 100));
const payOk = computed(() => Math.abs(payTotal.value - 100) < 0.001);
const lines = computed(() => (cur.value ? paymentLines(cur.value, t) : []));
const totalCost = computed(() => curRes.value?.totals?.total || 0);
const amountOfPct = (p) => (Number(p) || 0) / 100 * totalCost.value;
function addBalance() { if (cur.value.balance_rows.length < 8) cur.value.balance_rows.push({ percent: 0, days: 30 }); }
function removeBalance(i) { cur.value.balance_rows.splice(i, 1); }

// ── 5. Price changes ────────────────────────────────────────────
const wTotal = computed(() => (cur.value ? weightsTotal(cur.value) : 0));
function addFactor() {
    const used = cur.value.adjust_weights.map((w) => Number(w.factor_id));
    const next = props.factors.find((f) => !used.includes(f.id));
    cur.value.adjust_weights.push({ factor_id: next ? next.id : '', weight: 20 });
}
function removeFactor(i) { cur.value.adjust_weights.splice(i, 1); }
function toggleAdjust() {
    cur.value.adjust_prices = !cur.value.adjust_prices;
    if (cur.value.adjust_prices && cur.value.adjust_weights.length === 0 && props.factors.length) addFactor();
}

// ── warnings of the plan on show, in words ──────────────────────
const WORDS = {
    payment_total: () => t('The payment rows add up to :p%, not 100%.', { p: payTotal.value }),
    weights_full: () => t('The weights of the price factors must add up to less than 100%.'),
    beyond_study: () => t('This plan runs past the end of the study (:n months).', { n: props.project.duration_months }),
    no_quantity: () => t('Type the area in m² to see the numbers.'),
    no_area: () => t('There is no built area or unit in this scope to cost.'),
    no_rate: () => t('Enter a cost to see the numbers.'),
    no_scope: () => t('This phase or property is not in the study any more.'),
    base_fallback: () => (cur.value?.allocation_base === 'sales'
        ? t('There are no selling prices yet, so built-up area is used.')
        : t('The chosen sharing base has no numbers yet, so built-up area is used.')),
    unpriced: () => t('Some units in :names have no selling price, so this cost is not shared correctly yet. Add their prices in Price Cards or in the Sales Plan.', { names: (result.value.plans?.[at.value]?.unpriced || []).join(', ') }),
    duplicate: () => t('Another plan has the same activity, sub-activity and scope. Check it is not entered twice.'),
};
const warnings = computed(() => warningsOf(at.value).map((c) => ({ code: c, text: WORDS[c]?.() ?? c })));

// ── the results ─────────────────────────────────────────────────
const bars = computed(() => yearly(result.value.monthly || {}, startYm.value));
const phaseRows = computed(() => (result.value.phases || []).filter((p) => p.total > 0 || (result.value.plans || []).length === 0));

// ── Save ────────────────────────────────────────────────────────
const canSave = computed(() => !form.processing && form.plans.every((p) => Math.abs(paymentTotal(p) - 100) < 0.001 && (p.kind === 'service' ? String(p.service_name || '').trim() !== '' : p.construction_activity_id !== '')));
function submit() {
    form.transform((d) => ({ version: opened, plans: d.plans.map(payload) })).put(route('projects.construction.update', props.project.id), {
        ...showErrors,
        onSuccess: () => { opened = props.version; showErrors.onSuccess(); },      // the page stays open after a save
    });
}
</script>

<template>
    <Head :title="t('Construction')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
            <h1 class="mrp-header-title">{{ t('Construction') }}</h1>
            <p class="mrp-header-sub">{{ t('What is built, what it costs, when the work is done, and how the contractor is paid.') }}</p>
        </template>

        <ProjectNav :project="project" active="construction" :section-status="sectionStatus" />

        <StaleNumbers :problem="stale" />

        <!-- The numbers that matter -->
        <div class="cn-kpis" data-test="kpis">
            <div class="mrp-card cn-kpi mrp-card--blue">
                <p class="mrp-body-sm cn-kpi__label">{{ t('Total construction cost') }}</p>
                <p class="cn-kpi__value mrp-num" data-test="kpi-total">{{ money(summary.total || 0) }} <span class="cn-kpi__unit">{{ project.currency }}</span></p>
                <p class="mrp-body-sm cn-kpi__sub">{{ t('All plans, with contingency, inflation and price changes') }}</p>
            </div>
            <div class="mrp-card cn-kpi mrp-card--teal">
                <p class="mrp-body-sm cn-kpi__label">{{ t('Cost per built m²') }}</p>
                <p class="cn-kpi__value mrp-num" data-test="kpi-sqm">{{ summary.cost_per_sqm ? money(summary.cost_per_sqm) : '—' }}</p>
                <p class="mrp-body-sm cn-kpi__sub">{{ t(':n m² built in the study', { n: money(summary.bua || 0) }) }}</p>
            </div>
            <div class="mrp-card cn-kpi mrp-card--amber">
                <p class="mrp-body-sm cn-kpi__label">{{ t('Price changes add') }}</p>
                <p class="cn-kpi__value mrp-num" data-test="kpi-adjust">{{ money(summary.adjustment || 0) }}</p>
                <p class="mrp-body-sm cn-kpi__sub">{{ t('Cement, steel, fuel … above their band') }}</p>
            </div>
            <div class="mrp-card cn-kpi mrp-card--violet">
                <p class="mrp-body-sm cn-kpi__label">{{ t('Held back as retention') }}</p>
                <p class="cn-kpi__value mrp-num" data-test="kpi-retention">{{ money(summary.retention || 0) }}</p>
                <p class="mrp-body-sm cn-kpi__sub">{{ t('Paid to the contractor after the work ends') }}</p>
            </div>
        </div>

        <!-- Empty -->
        <div v-if="form.plans.length === 0" class="mrp-card mrp-empty" data-test="empty">
            <i class="ti ti-hammer mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No construction plan yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add a plan for each activity — Structure, Masonry, Finishing … — and for each service area — roads, clubhouse … — and say what it costs and when.') }}</p>
            <button type="button" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" data-test="add-first" @click="addPlan">+ {{ t('Add a construction plan') }}</button>
        </div>

        <template v-else>
            <!-- The plans -->
            <div class="mrp-card cn-plans" data-test="plans-bar">
                <div class="cn-plans__row">
                    <div class="cn-plans__tabs" role="tablist" :aria-label="t('Construction plans')">
                    <button
                        v-for="(pl, i) in form.plans" :key="pl.id || 'new' + i" type="button" role="tab" class="cn-chip"
                        :class="{ 'cn-chip--active': i === at, 'cn-chip--error': planHasError(i) }" :aria-selected="i === at" data-test="plan-chip" @click="choose(i)"
                    >
                        <i v-if="serviceAt(i)" class="ti ti-road cn-chip__icon" aria-hidden="true" data-test="service-chip"></i>
                        <span class="cn-chip__name">{{ nameOf(i) }}</span>
                        <span class="cn-chip__sub">{{ compact(totalOf(i)) }}</span>
                        <i v-if="warningsOf(i).some((c) => c !== 'duplicate' && c !== 'base_fallback')" class="ti ti-alert-triangle cn-chip__warn" aria-hidden="true"></i>
                    </button>
                    </div>
                    <button v-if="form.plans.length < MAX_PLANS" type="button" class="cn-chip cn-chip--add" data-test="add-plan" @click="addPlan">
                        <i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add a construction plan') }}
                    </button>
                </div>
                <p class="mrp-body-sm cn-note">{{ t('One plan for each part of the work. Masonry for the villas and Masonry for the towers are two plans — give each a sub-activity name to tell them apart.') }}</p>
            </div>

            <div v-if="cur" class="cn-main">
                <!-- Warnings of this plan -->
                <ul v-if="warnings.length" class="cn-warn" data-test="warnings">
                    <li v-for="w in warnings" :key="w.code"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ w.text }}</li>
                </ul>
                <ul v-if="Object.keys(form.errors).length" class="cn-warn cn-warn--error" data-test="errors">
                    <li v-for="(msg, k) in form.errors" :key="k"><i class="ti ti-circle-x" aria-hidden="true"></i> {{ msg }}</li>
                </ul>

                <!-- 1. What is built -->
                <section class="mrp-card" data-test="step-scope">
                    <header class="cn-card__head"><span class="cn-step">1</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('What is built?') }}</h2><p class="mrp-body-sm cn-note">{{ isService ? t('Name the service or common area, and say where it is built.') : t('Choose the activity, and where it is built.') }}</p></div></header>

                    <div class="cn-choice" role="radiogroup" :aria-label="t('What kind of work is it?')">
                        <button v-for="k in kinds" :key="k.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.kind === k.key }" :aria-checked="cur.kind === k.key" :data-test="`kind-${k.key}`" @click="chooseKind(k.key)">
                            <i class="ti cn-tile__icon" :class="k.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ k.name }}</span>
                            <span class="cn-tile__hint">{{ k.hint }}</span>
                        </button>
                    </div>

                    <div v-if="isService" class="cn-gap" data-test="service-fields">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Name') }} *</label>
                            <input v-model="cur.service_name" type="text" maxlength="120" list="service-type-list" class="mrp-input" :placeholder="t('e.g. Internal roads')" data-test="service-name" />
                            <datalist id="service-type-list" data-test="service-type-list">
                                <option v-for="n in serviceTypes" :key="n" :value="n"></option>
                            </datalist>
                            <p class="mrp-body-sm cn-note">{{ t('Pick a name from your list or type a new one — a new name is added to your list when you save.') }} <Link :href="route('service-types.index')">{{ t('Manage the list in Settings') }}</Link></p>
                        </div>
                    </div>

                    <div v-else class="mrp-form-grid-2 cn-gap">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Activity') }} *</label>
                            <select v-model="cur.construction_activity_id" class="mrp-input mrp-select" data-test="activity">
                                <option value="">{{ t('Choose an activity…') }}</option>
                                <option v-for="a in activities" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                            <p class="mrp-body-sm cn-note"><Link :href="route('construction-activities.index')">{{ t('Manage the activity list in Settings') }}</Link></p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Sub-activity') }} <span class="cn-opt">({{ t('optional') }})</span></label>
                            <input v-model="cur.sub_activity" type="text" maxlength="120" class="mrp-input" :placeholder="t('e.g. Mas-Sub-1')" data-test="sub-activity" />
                            <p class="mrp-body-sm cn-note">{{ t('A name to tell two plans of the same activity apart.') }}</p>
                        </div>
                    </div>

                    <div class="cn-choice" :class="{ 'cn-choice--3': scopes.length === 3 }" role="radiogroup" :aria-label="t('Where is it built?')">
                        <button v-for="s in scopes" :key="s.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.scope === s.key }" :aria-checked="cur.scope === s.key" :data-test="`scope-${s.key}`" @click="chooseScope(s.key)">
                            <i class="ti cn-tile__icon" :class="s.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ s.name }}</span>
                            <span class="cn-tile__hint">{{ s.hint }}</span>
                        </button>
                    </div>

                    <div v-if="hasPhases && cur.scope !== 'project'" class="mrp-form-group cn-gap">
                        <label class="mrp-form-label">{{ t('Phase') }}</label>
                        <select :value="cur.compound_land_id ?? ''" class="mrp-input mrp-select" data-test="phase" @change="choosePhase">
                            <option v-for="p in inventory" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </div>
                    <div v-if="cur.scope === 'property'" class="mrp-form-group cn-gap">
                        <label class="mrp-form-label">{{ t('Property') }}</label>
                        <select v-model="cur.building_id" class="mrp-input mrp-select" data-test="property">
                            <option v-for="x in phase?.properties || []" :key="x.id" :value="x.id">{{ x.name }}</option>
                        </select>
                    </div>

                    <div v-if="hasPhases && cur.scope === 'project'" class="cn-gap" data-test="allocation">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Share the cost between the phases by') }}</label>
                            <select v-model="cur.allocation_base" class="mrp-input mrp-select" data-test="base">
                                <option v-for="b in BASES" :key="b.key" :value="b.key">{{ t(b.name) }}</option>
                            </select>
                        </div>
                        <table v-if="manualOn" class="cn-table" data-test="manual">
                            <thead><tr><th>{{ t('Phase') }}</th><th class="cn-num">%</th></tr></thead>
                            <tbody>
                                <tr v-for="p in inventory" :key="p.id">
                                    <td>{{ p.name }}</td>
                                    <td class="cn-num"><input v-model.number="cur.manual_split[key(p.id)]" type="number" min="0" max="100" step="0.1" class="mrp-input cn-input" /></td>
                                </tr>
                            </tbody>
                            <tfoot><tr><td>{{ t('Total') }}</td><td class="cn-num" :class="{ 'cn-bad': Math.abs(manualTotal(cur) - 100) > 0.001 }">{{ manualTotal(cur) }}%</td></tr></tfoot>
                        </table>
                    </div>

                    <p v-if="isService" class="cn-planhint" data-test="scope-numbers"><i class="ti ti-info-circle" aria-hidden="true"></i>
                        {{ cur.scope === 'project' ? t('The cost is shared between the phases, then between each phase\'s properties by built area.') : t('The cost goes to this phase and is shared between its properties by built area.') }}
                    </p>
                    <p v-else class="cn-planhint" data-test="scope-numbers"><i class="ti ti-ruler-2" aria-hidden="true"></i>
                        {{ t(':bua m² built · :units units · :n properties', { bua: money(numbers.bua), units: money(numbers.units), n: numbers.properties }) }}
                    </p>
                </section>

                <!-- 2. Cost -->
                <section class="mrp-card" data-test="step-cost">
                    <header class="cn-card__head"><span class="cn-step">2</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('How much does it cost?') }}</h2><p class="mrp-body-sm cn-note">{{ t('At today\'s prices. Contingency and yearly inflation are added on top.') }}</p></div></header>

                    <div class="cn-choice cn-choice--3" role="radiogroup" :aria-label="t('How the cost is entered')">
                        <button v-for="m in costModes" :key="m.key" type="button" role="radio" class="cn-tile" :class="{ 'cn-tile--on': cur.cost_mode === m.key }" :aria-checked="cur.cost_mode === m.key" :data-test="`mode-${m.key}`" @click="cur.cost_mode = m.key">
                            <i class="ti cn-tile__icon" :class="m.icon" aria-hidden="true"></i>
                            <span class="cn-tile__name">{{ isService && m.key === 'per_m2' ? t('Area × cost per m²') : t(m.name) }}</span>
                            <span class="cn-tile__hint">{{ isService && m.key === 'per_m2' ? t('You type the area in m² and the cost of each m².') : t(m.hint) }}</span>
                        </button>
                    </div>

                    <div class="mrp-form-grid-3 cn-gap">
                        <div v-if="isService && cur.cost_mode === 'per_m2'" class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Area (m²)') }}</label>
                            <input v-model.number="cur.quantity_sqm" type="number" min="0" step="any" class="mrp-input" data-test="quantity" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ rateLabel }} ({{ project.currency }})</label>
                            <input v-model.number="cur.rate" type="number" min="0" step="any" class="mrp-input" data-test="rate" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Contingency %') }}</label>
                            <input v-model.number="cur.contingency_percent" type="number" min="0" max="100" step="0.1" class="mrp-input" data-test="contingency" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Cost inflation % a year') }}</label>
                            <input v-model.number="cur.inflation_percent" type="number" min="0" max="100" step="0.1" class="mrp-input" data-test="inflation" />
                        </div>
                    </div>
                    <p class="cn-planhint" data-test="base-line"><i class="ti ti-calculator" aria-hidden="true"></i> {{ baseLine }}</p>
                    <ul v-if="curRes" class="cn-facts" data-test="cost-facts">
                        <li>{{ t('Contingency adds :a', { a: money(curRes.totals.contingency) }) }}</li>
                        <li>{{ t('Inflation adds :a', { a: money(curRes.totals.inflation) }) }}</li>
                        <li v-if="curRes.totals.adjustment">{{ t('Price changes add :a', { a: money(curRes.totals.adjustment) }) }}</li>
                        <li><strong>{{ (isService ? t('This item costs :a', { a: money(curRes.totals.total) }) : t('This plan costs :a (:s per m² built)', { a: money(curRes.totals.total), s: curRes.cost_per_sqm ? money(curRes.cost_per_sqm) : '—' })) }}</strong></li>
                    </ul>
                </section>

                <!-- 3. Time -->
                <section class="mrp-card" data-test="step-time">
                    <header class="cn-card__head"><span class="cn-step">3</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('When is it built?') }}</h2><p class="mrp-body-sm cn-note">{{ t('Months are counted from the start of the study.') }}</p></div></header>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Starts in month') }}</label>
                            <input v-model.number="cur.start_month" type="number" min="0" max="600" class="mrp-input" data-test="start" />
                            <p class="mrp-body-sm cn-note" data-test="start-date">{{ dateOf(startYm, cur.start_month) }}</p>
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Lasts (months)') }}</label>
                            <input v-model.number="cur.duration_months" type="number" min="1" max="600" class="mrp-input" data-test="duration" />
                            <p class="mrp-body-sm cn-note" data-test="end-date">{{ t('Ends :d', { d: dateOf(startYm, endMonth) }) }}</p>
                        </div>
                    </div>
                    <div class="cn-curves" role="radiogroup" :aria-label="t('How the work is spread')">
                        <button v-for="c in CURVES" :key="c.key" type="button" role="radio" class="cn-curve" :class="{ 'cn-curve--on': cur.curve === c.key }" :aria-checked="cur.curve === c.key" :data-test="`curve-${c.key}`" @click="cur.curve = c.key">
                            <svg class="cn-curve__glyph" viewBox="0 0 100 36" preserveAspectRatio="none" aria-hidden="true"><path :d="curvePath(c.key)" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" /></svg>
                            <span class="cn-curve__name">{{ t(c.name) }}</span>
                            <span class="cn-curve__hint">{{ t(c.hint) }}</span>
                        </button>
                    </div>
                </section>

                <!-- 4. Payment -->
                <section class="mrp-card" data-test="step-payment">
                    <header class="cn-card__head"><span class="cn-step">4</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('How is the contractor paid?') }}</h2><p class="mrp-body-sm cn-note">{{ t('A down payment on the whole cost, then the balance in rates after each month\'s work is delivered.') }}</p></div>
                        <button type="button" class="mrp-btn mrp-btn--outline" data-test="edit-payment" @click="payModal = true"><i class="ti ti-pencil" aria-hidden="true"></i> {{ t('Edit payment terms') }}</button>
                    </header>
                    <ul class="cn-pay" data-test="pay-lines">
                        <li v-for="l in lines" :key="l.key" class="cn-pay__row">{{ l.text }}</li>
                    </ul>
                    <p v-if="!payOk" class="cn-bad" data-test="pay-bad"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('The payment rows add up to :p%, not 100%.', { p: payTotal }) }}</p>
                </section>

                <!-- 5. Price changes -->
                <section class="mrp-card" data-test="step-adjust">
                    <header class="cn-card__head"><span class="cn-step">5</span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('Price changes') }}</h2><p class="mrp-body-sm cn-note">{{ t('Optional. Part of the cost can follow the price of cement, steel, fuel or any price in Statistica.') }}</p></div>
                        <button type="button" role="switch" class="cn-switch" :class="{ 'cn-switch--on': cur.adjust_prices }" :aria-checked="cur.adjust_prices" :aria-label="t('Adjust this plan for price changes')" data-test="adjust-toggle" @click="toggleAdjust"><span class="cn-switch__dot"></span></button>
                    </header>
                    <template v-if="cur.adjust_prices">
                        <p v-if="factors.length === 0" class="cn-planhint" data-test="no-factors"><i class="ti ti-info-circle" aria-hidden="true"></i> {{ t('No price factor yet.') }} <Link :href="route('projects.price-factors.index', project.id)">{{ t('Add one for this study') }}</Link></p>
                        <table v-else class="cn-table" data-test="weights">
                            <thead><tr><th>{{ t('Price') }}</th><th class="cn-num">{{ t('Share of the cost that follows it (%)') }}</th><th></th></tr></thead>
                            <tbody>
                                <tr v-for="(w, i) in cur.adjust_weights" :key="i">
                                    <td><select v-model="w.factor_id" class="mrp-input mrp-select" data-test="factor"><option value="">{{ t('Choose a price…') }}</option><option v-for="f in factors" :key="f.id" :value="f.id">{{ f.name }}</option></select></td>
                                    <td class="cn-num"><input v-model.number="w.weight" type="number" min="0" max="100" step="0.5" class="mrp-input cn-input" data-test="weight" /></td>
                                    <td class="cn-num"><button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" @click="removeFactor(i)"><i class="ti ti-x" aria-hidden="true"></i></button></td>
                                </tr>
                            </tbody>
                            <tfoot><tr><td>{{ t('Total') }}</td><td class="cn-num" :class="{ 'cn-bad': wTotal >= 100 }">{{ wTotal }}%</td><td></td></tr></tfoot>
                        </table>
                        <button v-if="factors.length" type="button" class="mrp-btn mrp-btn--outline cn-gap" data-test="add-factor" @click="addFactor">+ {{ t('Add a price') }}</button>
                        <p v-if="curRes" class="cn-planhint" data-test="adjust-line"><i class="ti ti-trending-up" aria-hidden="true"></i> {{ t('Price changes add :a to this plan.', { a: money(curRes.totals.adjustment) }) }}</p>
                    </template>
                </section>

                <div class="cn-actions">
                    <button type="button" class="mrp-btn mrp-btn--outline" data-test="remove-plan" @click="confirmRemove = true"><i class="ti ti-trash" aria-hidden="true"></i> {{ t('Remove this plan') }}</button>
                    <template v-if="confirmRemove">
                        <span class="mrp-body-sm">{{ t('Remove this plan?') }}</span>
                        <button type="button" class="mrp-btn mrp-btn--danger" data-test="confirm-remove" @click="removePlan">{{ t('Yes, remove') }}</button>
                        <button type="button" class="mrp-btn mrp-btn--outline" @click="confirmRemove = false">{{ t('No') }}</button>
                    </template>
                </div>
            </div>

            <!-- Results -->
            <section class="mrp-card cn-results" data-test="results">
                <header class="cn-card__head"><span class="cn-step"><i class="ti ti-report-analytics" aria-hidden="true"></i></span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('Construction cost by phase and property') }}</h2><p class="mrp-body-sm cn-note">{{ t('Every plan added together. Properties share a phase cost by built area.') }}</p></div></header>
                <div class="cn-table-wrap">
                    <table class="cn-table cn-table--results" data-test="phase-table">
                        <thead><tr><th>{{ t('Phase / property') }}</th><th class="cn-num">{{ t('Built m²') }}</th><th class="cn-num">{{ t('Cost') }}</th><th class="cn-num">{{ t('Cost per m²') }}</th></tr></thead>
                        <tbody>
                            <template v-for="ph in phaseRows" :key="ph.id ?? 0">
                                <tr class="cn-row--phase"><td>{{ ph.name }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(ph.bua) }}</td><td class="cn-num" :data-label="t('Cost')">{{ money(ph.total) }}</td><td class="cn-num" :data-label="t('Cost per m²')">{{ ph.cost_per_sqm ? money(ph.cost_per_sqm) : '—' }}</td></tr>
                                <tr v-for="x in ph.properties" :key="x.id" class="cn-row--prop"><td>{{ x.name }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(x.bua) }}</td><td class="cn-num" :data-label="t('Cost')">{{ money(x.total) }}</td><td class="cn-num" :data-label="t('Cost per m²')">{{ x.cost_per_sqm ? money(x.cost_per_sqm) : '—' }}</td></tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <p v-if="summary.service_total > 0" class="cn-planhint" data-test="service-line"><i class="ti ti-road" aria-hidden="true"></i>
                    {{ t('Of the total, service & common areas cost :a.', { a: money(summary.service_total) }) }}
                </p>

                <div class="cn-chart">
                    <div class="cn-chart__head">
                        <h3 class="mrp-card-title">{{ t('Work done and cash paid, by year') }}</h3>
                        <button type="button" class="mrp-btn mrp-btn--outline" data-test="expand" @click="expanded = true"><i class="ti ti-arrows-maximize" aria-hidden="true"></i> {{ t('Expand') }}</button>
                    </div>
                    <SalesBars :years="bars" :currency="project.currency" :first-label="t('Work done')" :second-label="t('Cash paid')" :empty-text="t('Nothing to show yet — add a cost to a plan.')" />
                </div>
            </section>

            <div class="cn-save">
                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="!canSave" data-test="save" @click="submit">{{ form.processing ? t('Saving…') : t('Save Construction') }}</button>
                <p v-if="!canSave && !form.processing" class="mrp-body-sm cn-note" data-test="save-hint">{{ t('Choose an activity (or name the service) for every plan and make each payment add up to 100%.') }}</p>
            </div>
        </template>

        <!-- The payment terms pop-up -->
        <SettingsModal :show="payModal && !!cur" :title="t('Payment terms')" wide @close="payModal = false">
            <template v-if="cur">
                <p class="mrp-body-sm cn-note">{{ t('The down payment is a % of the whole plan cost, paid in the first month of the work. Each balance rate pays a % of every month\'s work, some days after it is delivered.') }}</p>
                <table class="cn-table cn-table--pay" data-test="pay-table">
                    <thead><tr><th>{{ t('Payment') }}</th><th class="cn-num">%</th><th class="cn-num">{{ t('Days after delivery') }}</th><th class="cn-num">{{ t('Amount') }}</th><th></th></tr></thead>
                    <tbody>
                        <tr data-test="down-row">
                            <td>{{ t('Down payment from total') }}<span class="cn-sub">{{ t('Paid in the first month of the work') }}</span></td>
                            <td class="cn-num"><input v-model.number="cur.down_percent" type="number" min="0" max="100" step="0.5" class="mrp-input cn-input" data-test="down" /></td>
                            <td class="cn-num">—</td>
                            <td class="cn-num mrp-num">{{ money(amountOfPct(cur.down_percent)) }}</td>
                            <td></td>
                        </tr>
                        <tr v-for="(r, i) in cur.balance_rows" :key="i" data-test="balance-row">
                            <td>{{ t('Balance rate :n', { n: i + 1 }) }}</td>
                            <td class="cn-num"><input v-model.number="r.percent" type="number" min="0" max="100" step="0.5" class="mrp-input cn-input" data-test="balance-percent" /></td>
                            <td class="cn-num"><input v-model.number="r.days" type="number" min="0" max="720" step="1" class="mrp-input cn-input" data-test="balance-days" /></td>
                            <td class="cn-num mrp-num">{{ money(amountOfPct(r.percent)) }}</td>
                            <td class="cn-num"><button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Remove')" @click="removeBalance(i)"><i class="ti ti-x" aria-hidden="true"></i></button></td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr :class="{ 'cn-bad': !payOk }" data-test="pay-total"><td>{{ t('Total') }}</td><td class="cn-num">{{ payTotal }}%</td><td></td><td class="cn-num mrp-num">{{ money(amountOfPct(payTotal)) }}</td><td></td></tr>
                    </tfoot>
                </table>
                <button v-if="cur.balance_rows.length < 8" type="button" class="mrp-btn mrp-btn--outline" data-test="add-balance" @click="addBalance">+ {{ t('Add a balance rate') }}</button>
                <p v-if="!payOk" class="cn-bad" data-test="pay-modal-bad"><i class="ti ti-alert-triangle" aria-hidden="true"></i> {{ t('The rows must add up to 100%.') }}</p>

                <div class="cn-ret">
                    <h3 class="mrp-card-title">{{ t('Retention') }} <span class="cn-opt">({{ t('optional') }})</span></h3>
                    <p class="mrp-body-sm cn-note">{{ t('A % held back from every balance payment and paid after the work ends.') }}</p>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Held back %') }}</label><input v-model.number="cur.retention_percent" type="number" min="0" max="100" step="0.5" class="mrp-input" data-test="retention" /></div>
                        <div class="mrp-form-group"><label class="mrp-form-label">{{ t('Paid how many months after the end of the work') }}</label><input v-model.number="cur.retention_release_months" type="number" min="0" max="120" class="mrp-input" data-test="release" /></div>
                    </div>
                </div>
            </template>
            <template #footer>
                <button type="button" class="mrp-btn mrp-btn--primary" data-test="pay-done" @click="payModal = false">{{ t('Done') }}</button>
            </template>
        </SettingsModal>

        <!-- Expanded chart -->
        <div v-if="expanded" v-window class="cn-overlay" role="dialog" aria-modal="true" data-test="overlay" @click.self="expanded = false">
            <div class="cn-overlay__card mrp-card">
                <div class="cn-chart__head"><h3 class="mrp-card-title">{{ t('Work done and cash paid, by year') }}</h3><button type="button" class="mrp-btn mrp-btn--outline" data-test="collapse" @click="expanded = false">{{ t('Close') }}</button></div>
                <SalesBars :years="bars" :currency="project.currency" size="xl" :first-label="t('Work done')" :second-label="t('Cash paid')" />
            </div>
        </div>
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

.cn-plans { padding: var(--space-4); margin-bottom: var(--space-5); }
.cn-plans__tabs { display: contents; }
.cn-plans__row { display: flex; gap: var(--space-2); overflow-x: auto; padding-bottom: var(--space-2); }
.cn-chip {
    flex: none; display: inline-flex; align-items: center; gap: var(--space-2); cursor: pointer; padding: var(--space-2) var(--space-4);
    border-radius: var(--radius-pill); font-size: var(--text-base); font-weight: var(--fw-medium);
    background: var(--mrp-surface); color: var(--mrp-text-primary); border: 1px solid var(--mrp-border);
    transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.cn-chip:hover { border-color: var(--mrp-border-focus); }
.cn-chip:focus-visible { outline: 2px solid var(--mrp-border-focus); outline-offset: 2px; }
.cn-chip--active { background: var(--mrp-primary); border-color: var(--mrp-primary); color: var(--mrp-text-on-primary); }
.cn-chip--error { border-color: var(--mrp-danger); }
.cn-chip--add { border-style: dashed; color: var(--mrp-primary); }
.cn-chip__icon { font-size: 16px; }
.cn-chip__sub { font-size: var(--text-sm); opacity: 0.85; font-variant-numeric: tabular-nums; }
.cn-chip__warn { color: var(--mrp-warning); }
.cn-chip--active .cn-chip__warn { color: var(--mrp-text-on-primary); }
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
