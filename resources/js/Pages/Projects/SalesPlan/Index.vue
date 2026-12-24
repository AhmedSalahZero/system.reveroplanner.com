<script setup>
/**
 * Projects/SalesPlan/Index.vue — every sales plan of the study, one line each. Adding and editing open the form
 * (Edit.vue); each line has its own schedule and collections, the buttons on top are for the whole study.
 */
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import ConfirmDelete from '@/Components/ConfirmDelete.vue';
import { fmt, dateOf } from '@/Utils/salesPlan';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    phases: { type: Array, default: () => [] },
    plans: { type: Array, default: () => [] },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();
const search = ref('');
const onlyPhase = ref('');
const addTo = ref(props.phases[0]?.id ?? 0);
const deleting = ref(null);        // the plan asked about, while the box is open
const busy = ref(false);
const hasPhases = computed(() => props.phases.length > 1);

const shown = computed(() => props.plans.filter((p) => (!search.value || p.name.toLowerCase().includes(search.value.trim().toLowerCase()))
    && (onlyPhase.value === '' || p.phase_id === onlyPhase.value)));
const sum = (list, key) => list.reduce((a, p) => a + (Number(p[key]) || 0), 0);
const MAX_PLANS = 12;
const isFull = (phaseId) => props.plans.filter((p) => (p.phase_id ?? 0) === (phaseId ?? 0)).length >= MAX_PLANS;
const open = (query) => route('projects.sales-plan.edit', { project: props.project.id, ...query });
const addHref = computed(() => open({ new: 1, ...(hasPhases.value ? { phase: addTo.value } : {}) }));
const at = (plan, extra) => open({ ...(plan.phase_id ? { phase: plan.phase_id } : {}), ...extra });
const tableOf = (report, plan) => route('projects.sales-plan.' + report, { project: props.project.id, scope: 'plan-' + plan.id });
const confirmText = computed(() => {
    const p = deleting.value;
    if (!p) return '';
    return hasPhases.value
        ? t('Sales plan “:name” in :phase will be deleted.', { name: p.name, phase: p.phase_name })
        : t('Sales plan “:name” will be deleted.', { name: p.name });
});
const confirmNote = computed(() => {
    const p = deleting.value;
    if (!p) return '';
    const last = props.plans.filter((x) => (x.phase_id ?? 0) === (p.phase_id ?? 0)).length === 1;
    return last
        ? t('It is the only sales plan here: there will be no sales in the results until you add one again.')
        : t('This cannot be undone.');
});
function remove() {
    busy.value = true;
    router.delete(route('projects.sales-plan.destroy', [props.project.id, deleting.value.id]), { preserveScroll: true, onFinish: () => { deleting.value = null; busy.value = false; } });
}
</script>

<template>
    <Head :title="t('Sales Plan')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
            <h1 class="mrp-header-title">{{ t('Sales Plan') }}</h1>
            <p class="mrp-header-sub">{{ t('All the sales plans of the study in one list.') }}</p>
        </template>

        <ProjectNav :project="project" active="sales_plan" :section-status="sectionStatus" />

        <div class="ls-toolbar">
            <Link :href="route('projects.sales-plan.schedule', project.id)" class="mrp-btn mrp-btn--outline" data-test="go-schedule">{{ t('Sales schedule') }}</Link>
            <Link :href="route('projects.sales-plan.collections', project.id)" class="mrp-btn mrp-btn--outline" data-test="go-collections">{{ t('Sales collections') }}</Link>
            <select v-if="hasPhases" v-model="addTo" class="mrp-input mrp-select" :aria-label="t('Phase')" data-test="add-phase">
                <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
            <span v-if="isFull(hasPhases ? addTo : (phases[0]?.id ?? 0))" class="mrp-body-sm" data-test="full">{{ t('This phase has the most sales plans it can hold.') }}</span>
            <Link v-else :href="addHref" class="mrp-btn mrp-btn--primary" data-test="add-plan">+ {{ t('Add a sales plan') }}</Link>
        </div>

        <div v-if="plans.length === 0" class="mrp-card mrp-empty" data-test="empty">
            <i class="ti ti-chart-line mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No sales plan is saved yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add a sales plan, check the numbers and save it.') }}</p>
        </div>

        <template v-else>
            <div class="ls-kpis">
                <div class="mrp-card ls-kpi mrp-card--blue"><p class="mrp-body-sm">{{ t('Sales plans') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-plans">{{ plans.length }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--teal"><p class="mrp-body-sm">{{ t('Units for sale') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-units">{{ fmt(sum(plans, 'units')) }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--amber"><p class="mrp-body-sm">{{ t('Total sales value') }} ({{ project.currency }})</p><p class="ls-kpi__value mrp-num" data-test="kpi-value">{{ fmt(sum(plans, 'value')) }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--violet"><p class="mrp-body-sm">{{ t('Total to be collected') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-collected">{{ fmt(sum(plans, 'collected')) }}</p></div>
            </div>

            <section class="mrp-card">
                <div class="ls-filters">
                    <input v-model="search" type="search" class="mrp-input ls-search" :placeholder="t('Search by name')" :aria-label="t('Search by name')" data-test="search" />
                    <select v-if="hasPhases" v-model="onlyPhase" class="mrp-input mrp-select" :aria-label="t('Phase')" data-test="filter-phase">
                        <option value="">{{ t('All phases') }}</option>
                        <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
                <div class="mrp-table-wrap"><div class="mrp-table-scroll">
                    <table class="mrp-table ls-table">
                        <thead><tr>
                            <th>{{ t('Sales plan') }}</th><th v-if="hasPhases">{{ t('Phase') }}</th><th class="ls-num">{{ t('Units') }}</th><th class="ls-num">{{ t('Sales value') }}</th>
                            <th>{{ t('First sale') }}</th><th>{{ t('Last sale') }}</th><th>{{ t('Payment plan') }}</th><th>{{ t('Actions') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="p in shown" :key="p.id" data-test="plan-row">
                                <td class="ls-wrap"><strong>{{ p.name }}</strong></td>
                                <td v-if="hasPhases" class="ls-wrap">{{ p.phase_name }}</td>
                                <td class="ls-num">{{ fmt(p.units) }}</td>
                                <td class="ls-num">{{ fmt(p.value) }}</td>
                                <td>{{ p.value > 0 ? dateOf(project.start_month, p.first_sale) : '—' }}</td>
                                <td>{{ p.value > 0 ? dateOf(project.start_month, p.last_sale) : '—' }}</td>
                                <td class="ls-wrap">{{ p.payment_plan ?? t('Paid in full when sold') }}</td>
                                <td class="ls-actions">
                                    <div class="ls-row-actions">
                                        <Link :href="tableOf('schedule', p)" class="mrp-btn mrp-btn--outline mrp-btn--sm" :title="t('Sales schedule')" data-test="row-schedule">{{ t('Schedule') }}</Link>
                                        <Link :href="tableOf('collections', p)" class="mrp-btn mrp-btn--outline mrp-btn--sm" :title="t('Sales collections')" data-test="row-collections">{{ t('Collections') }}</Link>
                                        <Link :href="at(p, { plan: p.id })" class="mrp-icon-btn" :title="t('Edit')" :aria-label="t('Edit')" data-test="edit-row"><i class="ti ti-pencil" aria-hidden="true"></i></Link>
                                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" :aria-label="t('Delete')" data-test="delete-row" @click="deleting = p"><i class="ti ti-trash" aria-hidden="true"></i></button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="shown.length === 0"><td :colspan="hasPhases ? 8 : 7" class="ls-empty-cell">{{ t('No sales plan matches the search.') }}</td></tr>
                        </tbody>
                        <tfoot><tr>
                            <td :colspan="hasPhases ? 2 : 1"><strong>{{ t('Total') }}</strong></td>
                            <td class="ls-num"><strong>{{ fmt(sum(shown, 'units')) }}</strong></td>
                            <td class="ls-num"><strong data-test="list-total">{{ fmt(sum(shown, 'value')) }}</strong></td>
                            <td colspan="4"></td>
                        </tr></tfoot>
                    </table>
                </div></div>
            </section>
        </template>

        <ConfirmDelete v-if="deleting" :title="t('Delete this sales plan?')" :message="confirmText" :note="confirmNote" :busy="busy" @confirm="remove" @cancel="deleting = null" />
    </AppLayout>
</template>
