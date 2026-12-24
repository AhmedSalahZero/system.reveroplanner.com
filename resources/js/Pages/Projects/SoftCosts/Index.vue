<script setup>
/**
 * Projects/SoftCosts/Index.vue
 *
 * Soft Cost & Expenses — the list: one line per expense with search and filters, then the cost per m² by use
 * and the chart. Adding and editing open the form (Edit.vue); deleting is done here.
 */
import { computed, ref, onBeforeUnmount } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import ConfirmDelete from '@/Components/ConfirmDelete.vue';
import SalesBars from '@/Components/SalesBars.vue';
import { fmt, compact } from '@/Utils/salesPlan';
import { amountTypes, isPercent, planForm, planName, yearly } from '@/Utils/softCosts';
import { useTranslate } from '@/composables/useTranslate';
import { vWindow } from '@/composables/useWindowFocus';

const props = defineProps({
    project: { type: Object, required: true },
    items: { type: Array, default: () => [] },
    categories: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    result: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const money = (v) => fmt(v);
const expanded = ref(false);
const search = ref('');
const onlyCategory = ref('');
const onlyBelongs = ref('');
const deleting = ref(null);                  // the line asked about, while the box is open
const busy = ref(false);

function onKey(e) { if (e.key === 'Escape') expanded.value = false; }
if (typeof window !== 'undefined') window.addEventListener('keydown', onKey);
onBeforeUnmount(() => { if (typeof window !== 'undefined') window.removeEventListener('keydown', onKey); });

const hasPhases = computed(() => props.project.setup_type === 'compound');
const summary = computed(() => props.result.summary || {});
const open = (query) => route('projects.soft-costs.edit', { project: props.project.id, ...query });
function deletePlan() {
    busy.value = true;
    router.delete(route('projects.soft-costs.destroy', [props.project.id, deleting.value.plan.id]), { preserveScroll: true, onFinish: () => { deleting.value = null; busy.value = false; } });
}

const ICON_CATS = computed(() => props.categories.map((c) => ({ key: c.value, name: t(c.label) })));
const cats = ICON_CATS;
const BELONGS = { both: 'Sold and rented', sold: 'Sold units', rented: 'Rented units' };
const byBase = (p) => p.amount_type === 'pct_sales' || p.amount_type === 'pct_collection';
function baseWords(p) {
    if (!byBase(p)) return '';
    const sales = p.amount_type === 'pct_sales';
    if (p.applies_to === 'sold') return sales ? t('on sales') : t('on cash from buyers');
    if (p.applies_to === 'rented') return sales ? t('on rent') : t('on rent cash');
    return sales ? t('on sales and on rent') : t('on cash from buyers and rent cash');
}
const typeLabel = (p) => t(amountTypes(p.category).find((x) => x.key === p.amount_type)?.name || p.amount_type);
function monthsWords(p) {
    const from = Number(p.start_month || 0) + 1;
    const to = from + Math.max(1, Number(p.duration_months || 1)) - 1;
    if (byBase(p) && p.applies_to === 'rented') return t('From :a, while rent lasts', { a: from });
    return t(':a to :b', { a: from, b: to });
}
const rows = computed(() => props.plans.map((p, i) => {
    const plan = planForm(p);
    const r = props.result.plans?.[i] || {};
    return {
        i, plan, name: planName(plan, props.items, t('New plan')), category: cats.value.find((c) => c.key === plan.category)?.name || plan.category,
        total: r.total || 0, sales: r.sales_total || 0, rent: r.rent_total || 0,
        warn: (props.result.warnings?.[i] || []).some((c) => c !== 'base_fallback'),
    };
}));
const shownRows = computed(() => rows.value.filter((r) => (!search.value || r.name.toLowerCase().includes(search.value.trim().toLowerCase()))
    && (!onlyCategory.value || r.plan.category === onlyCategory.value)
    && (!onlyBelongs.value || (r.plan.applies_to || 'both') === onlyBelongs.value)));
const shownTotal = computed(() => shownRows.value.reduce((a, r) => a + r.total, 0));
const grandTotal = computed(() => (summary.value.service_total || 0) + (summary.value.sga_total || 0));

// ── the results ─────────────────────────────────────────────────
const bars = computed(() => yearly(props.result.monthly || {}, props.project.start_month));
const phaseRows = computed(() => props.result.phases || []);
const typeName = (c) => t(c.charAt(0).toUpperCase() + c.slice(1));
</script>

<template>
    <Head :title="t('Soft Cost & Expenses')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
            <h1 class="mrp-header-title">{{ t('Soft Cost & Expenses') }}</h1>
            <p class="mrp-header-sub">{{ t('Design and consultants, marketing, sales and general expenses: what each costs, where it applies, when and how it is paid.') }}</p>
        </template>

        <ProjectNav :project="project" active="soft_costs" :section-status="sectionStatus" />

                    <div class="cn-toolbar">
                <Link :href="open({ new: 1 })" class="mrp-btn mrp-btn--primary" data-test="add-plan">+ {{ t('Add expense') }}</Link>
            </div>

            <div class="cn-kpis" data-test="kpis">
                <div class="mrp-card cn-kpi mrp-card--blue">
                    <p class="mrp-body-sm cn-kpi__label">{{ t('Soft cost and other OPEX') }}</p>
                    <p class="cn-kpi__value mrp-num" data-test="kpi-service">{{ money(summary.service_total || 0) }} <span class="cn-kpi__unit">{{ project.currency }}</span></p>
                </div>
                <div class="mrp-card cn-kpi mrp-card--amber">
                    <p class="mrp-body-sm cn-kpi__label">{{ t('Marketing, sales and general (SG&A)') }}</p>
                    <p class="cn-kpi__value mrp-num" data-test="kpi-sga">{{ money(summary.sga_total || 0) }}</p>
                </div>
                <div class="mrp-card cn-kpi mrp-card--teal">
                    <p class="mrp-body-sm cn-kpi__label">{{ t('Of which charged on rent') }}</p>
                    <p class="cn-kpi__value mrp-num" data-test="kpi-rent">{{ money(summary.rent_total || 0) }}</p>
                </div>
                <div class="mrp-card cn-kpi mrp-card--violet">
                    <p class="mrp-body-sm cn-kpi__label">{{ t('Total of all expenses') }}</p>
                    <p class="cn-kpi__value mrp-num" data-test="kpi-total">{{ money(grandTotal) }}</p>
                </div>
            </div>

            <!-- Empty -->
            <div v-if="plans.length === 0" class="mrp-card mrp-empty" data-test="empty">
                <i class="ti ti-receipt-2 mrp-empty__icon" aria-hidden="true"></i>
                <p class="mrp-empty__title">{{ t('No soft cost or expense yet') }}</p>
                <p class="mrp-empty__sub">{{ t('Add a plan for each item — architectural design, supervision, a marketing campaign, brokers’ commission … — and say what it costs and when.') }}</p>
                <Link :href="open({ new: 1 })" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);" data-test="add-first">+ {{ t('Add a soft cost or expense') }}</Link>
            </div>

            <section v-else class="mrp-card cn-list" data-test="list">
                <div class="cn-filters">
                    <input v-model="search" type="search" class="mrp-input cn-search" :placeholder="t('Search by name')" :aria-label="t('Search by name')" data-test="search" />
                    <select v-model="onlyCategory" class="mrp-input mrp-select" :aria-label="t('Category')" data-test="filter-category">
                        <option value="">{{ t('All categories') }}</option>
                        <option v-for="c in cats" :key="c.key" :value="c.key">{{ c.name }}</option>
                    </select>
                    <select v-model="onlyBelongs" class="mrp-input mrp-select" :aria-label="t('This cost belongs to')" data-test="filter-belongs">
                        <option value="">{{ t('Belongs to: all') }}</option>
                        <option v-for="(label, key) in BELONGS" :key="key" :value="key">{{ t(label) }}</option>
                    </select>
                </div>
                <div class="cn-list__scroll">
                    <table class="cn-table cn-table--list">
                        <thead><tr>
                            <th>{{ t('Name') }}</th><th>{{ t('Category') }}</th><th>{{ t('Belongs to') }}</th><th>{{ t('Type') }}</th>
                            <th class="cn-num">{{ t('Amount or %') }}</th><th>{{ t('Months') }}</th><th class="cn-num">{{ t('Total') }}</th><th>{{ t('Actions') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="r in shownRows" :key="r.plan.id" data-test="plan-row">
                                <td><strong>{{ r.name }}</strong> <i v-if="r.warn" class="ti ti-alert-triangle cn-row__warn" :title="t('Open it to see the warning')" aria-hidden="true"></i></td>
                                <td>{{ r.category }}</td>
                                <td>{{ t(BELONGS[r.plan.applies_to || 'both']) }}</td>
                                <td>{{ typeLabel(r.plan) }}<span v-if="baseWords(r.plan)" class="cn-sub">{{ baseWords(r.plan) }}</span></td>
                                <td class="cn-num">{{ isPercent(r.plan.amount_type) ? (Number(r.plan.amount) || 0) + '%' : money(r.plan.amount) }}</td>
                                <td>{{ monthsWords(r.plan) }}<span v-if="r.rent > 0 && r.plan.applies_to !== 'rented'" class="cn-sub">{{ t('Rent: from :a, while it lasts', { a: Number(r.plan.start_month || 0) + 1 }) }}</span></td>
                                <td class="cn-num" data-test="row-total">{{ money(r.total) }}<span v-if="r.rent > 0" class="cn-sub">{{ t('Sales :a · Rent :b', { a: money(r.sales), b: money(r.rent) }) }}</span></td>
                                <td class="cn-row__actions">
                                    <Link :href="open({ plan: r.plan.id })" class="mrp-icon-btn" :title="t('Edit')" :aria-label="t('Edit')" data-test="edit-row"><i class="ti ti-pencil" aria-hidden="true"></i></Link>
                                    <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" :aria-label="t('Delete')" data-test="delete-row" @click="deleting = r"><i class="ti ti-trash" aria-hidden="true"></i></button>
                                </td>
                            </tr>
                            <tr v-if="shownRows.length === 0"><td colspan="8" class="cn-note" data-test="no-match">{{ t('No expense matches the search.') }}</td></tr>
                        </tbody>
                        <tfoot><tr><td colspan="6">{{ t('Total (:n expenses)', { n: shownRows.length }) }}</td><td class="cn-num" data-test="list-total">{{ money(shownTotal) }}</td><td></td></tr></tfoot>
                    </table>
                </div>
                <p class="mrp-body-sm cn-note">{{ t('Rent amounts cover all the months the study calculates.') }}</p>
            </section>

        <template v-if="plans.length">
            <!-- Results -->
            <section class="mrp-card cn-results" data-test="results">
                <header class="cn-card__head"><span class="cn-step"><i class="ti ti-report-analytics" aria-hidden="true"></i></span><div class="cn-card__title"><h2 class="mrp-card-title">{{ t('Cost per m² by use') }}</h2><p class="mrp-body-sm cn-note">{{ t('Construction cost plus soft cost and other OPEX, shared down to every use. Marketing, sales and general expenses are shown apart.') }}</p></div></header>
                <div class="cn-table-wrap">
                    <table class="cn-table cn-table--results" data-test="type-table">
                        <thead><tr>
                            <th>{{ t('Phase / use') }}</th><th class="cn-num">{{ t('Built m²') }}</th><th class="cn-num">{{ t('Construction') }}</th><th class="cn-num">{{ t('Soft cost') }}</th>
                            <th class="cn-num">{{ t('Total') }}</th><th class="cn-num">{{ t('Per built m²') }}</th><th class="cn-num">{{ t('Per saleable m²') }}</th><th class="cn-num">{{ t('SG&A') }}</th>
                        </tr></thead>
                        <tbody>
                            <template v-for="ph in phaseRows" :key="ph.id ?? 0">
                                <tr class="cn-row--phase" data-test="phase-row">
                                    <td>{{ ph.name }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(ph.bua) }}</td><td class="cn-num" :data-label="t('Construction')">{{ money(ph.construction) }}</td><td class="cn-num" :data-label="t('Soft cost')">{{ money(ph.soft) }}</td>
                                    <td class="cn-num" :data-label="t('Total')">{{ money(ph.total) }}</td><td class="cn-num" :data-label="t('Per built m²')">{{ ph.cost_per_bua ? money(ph.cost_per_bua) : '—' }}</td><td class="cn-num" :data-label="t('Per saleable m²')">{{ ph.cost_per_sellable ? money(ph.cost_per_sellable) : '—' }}</td><td class="cn-num" :data-label="t('SG&A')">{{ money(ph.sga) }}</td>
                                </tr>
                                <tr v-for="x in ph.types" :key="x.category" class="cn-row--prop" data-test="type-row">
                                    <td>{{ typeName(x.category) }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(x.bua) }}</td><td class="cn-num" :data-label="t('Construction')">{{ money(x.construction) }}</td><td class="cn-num" :data-label="t('Soft cost')">{{ money(x.soft) }}</td>
                                    <td class="cn-num" :data-label="t('Total')">{{ money(x.total) }}</td><td class="cn-num" :data-label="t('Per built m²')">{{ x.cost_per_bua ? money(x.cost_per_bua) : '—' }}</td><td class="cn-num" :data-label="t('Per saleable m²')">{{ x.cost_per_sellable ? money(x.cost_per_sellable) : '—' }}</td><td class="cn-num" :data-label="t('SG&A')">{{ money(x.sga) }}</td>
                                </tr>
                            </template>
                            <template v-if="phaseRows.length > 1">
                                <tr class="cn-row--phase" data-test="all-row"><td>{{ t('All phases') }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(summary.bua || 0) }}</td><td class="cn-num" :data-label="t('Construction')">{{ money(summary.construction || 0) }}</td><td class="cn-num" :data-label="t('Soft cost')">{{ money(summary.service_total || 0) }}</td>
                                    <td class="cn-num" :data-label="t('Total')">{{ money(summary.cost || 0) }}</td><td class="cn-num" :data-label="t('Per built m²')">{{ summary.cost_per_bua ? money(summary.cost_per_bua) : '—' }}</td><td class="cn-num" :data-label="t('Per saleable m²')">{{ summary.cost_per_sellable ? money(summary.cost_per_sellable) : '—' }}</td><td class="cn-num" :data-label="t('SG&A')">{{ money(summary.sga_total || 0) }}</td></tr>
                                <tr v-for="x in result.types || []" :key="'all' + x.category" class="cn-row--prop" data-test="all-type-row">
                                    <td>{{ typeName(x.category) }}</td><td class="cn-num" :data-label="t('Built m²')">{{ money(x.bua) }}</td><td class="cn-num" :data-label="t('Construction')">{{ money(x.construction) }}</td><td class="cn-num" :data-label="t('Soft cost')">{{ money(x.soft) }}</td>
                                    <td class="cn-num" :data-label="t('Total')">{{ money(x.total) }}</td><td class="cn-num" :data-label="t('Per built m²')">{{ x.cost_per_bua ? money(x.cost_per_bua) : '—' }}</td><td class="cn-num" :data-label="t('Per saleable m²')">{{ x.cost_per_sellable ? money(x.cost_per_sellable) : '—' }}</td><td class="cn-num" :data-label="t('SG&A')">{{ money(x.sga) }}</td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <div class="cn-chart">
                    <div class="cn-chart__head">
                        <h3 class="mrp-card-title">{{ t('Expense and cash paid, by year') }}</h3>
                        <button type="button" class="mrp-btn mrp-btn--outline" data-test="expand" @click="expanded = true"><i class="ti ti-arrows-maximize" aria-hidden="true"></i> {{ t('Expand') }}</button>
                    </div>
                    <SalesBars :years="bars" :currency="project.currency" :first-label="t('Expense')" :second-label="t('Cash paid')" :empty-text="t('Nothing to show yet — add an amount to a plan.')" />
                </div>
            </section>
        </template>

        <div v-if="expanded" v-window class="cn-overlay" role="dialog" aria-modal="true" data-test="overlay" @click.self="expanded = false">
            <div class="cn-overlay__card mrp-card">
                <div class="cn-chart__head"><h3 class="mrp-card-title">{{ t('Expense and cash paid, by year') }}</h3><button type="button" class="mrp-btn mrp-btn--outline" data-test="collapse" @click="expanded = false">{{ t('Close') }}</button></div>
                <SalesBars :years="bars" :currency="project.currency" size="xl" :first-label="t('Expense')" :second-label="t('Cash paid')" />
            </div>
        </div>

        <ConfirmDelete v-if="deleting" :title="t('Delete this expense?')" :message="t('“:name” will be deleted.', { name: deleting.name })" :note="t('This cannot be undone.')" :busy="busy" @confirm="deletePlan" @cancel="deleting = null" />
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
