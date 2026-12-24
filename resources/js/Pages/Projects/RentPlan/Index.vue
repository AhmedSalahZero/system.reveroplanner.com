<script setup>
/**
 * Projects/RentPlan/Index.vue — every rent plan of the study, one line each (a phase can have several).
 * Adding and editing open the form (Edit.vue); each line has its own schedule and collections, the buttons
 * on top are for the whole study.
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
const MAX_PLANS = 12;
const onlyPhase = ref('');
const addTo = ref(props.phases[0]?.id ?? 0);
const deleting = ref(null);        // the plan asked about, while the box is open
const busy = ref(false);
const hasPhases = computed(() => props.phases.length > 1);

const shown = computed(() => props.plans.filter((p) => onlyPhase.value === '' || p.phase_id === onlyPhase.value));
const sum = (list, key) => list.reduce((a, p) => a + (Number(p[key]) || 0), 0);
const date = (m) => (m === null || m === undefined ? '—' : dateOf(props.project.start_month, m));
const firstRent = computed(() => {
    const months = props.plans.filter((p) => p.units > 0).map((p) => p.first_rent).filter((m) => m !== null && m !== undefined);
    return months.length ? dateOf(props.project.start_month, Math.min(...months)) : '—';
});

const addPhase = computed(() => (hasPhases.value ? addTo.value : (props.phases[0]?.id ?? null)));
const isFull = computed(() => props.plans.filter((p) => (p.phase_id ?? 0) === (addPhase.value ?? 0)).length >= MAX_PLANS);
const open = (query) => route('projects.rent-plan.edit', { project: props.project.id, ...query });
const addHref = computed(() => open({ new: 1, ...(addPhase.value ? { phase: addPhase.value } : {}) }));
const editHref = (p) => open({ ...(p.phase_id ? { phase: p.phase_id } : {}), plan: p.id });
const tableOf = (report, p) => route('projects.rent-plan.' + report, { project: props.project.id, scope: 'plan-' + p.id });

const confirmText = computed(() => {
    const p = deleting.value;
    if (!p) return '';
    return hasPhases.value
        ? t('Rent plan “:name” in :phase will be deleted.', { name: p.name, phase: p.phase_name })
        : t('Rent plan “:name” will be deleted.', { name: p.name });
});
function remove() {
    busy.value = true;
    router.delete(route('projects.rent-plan.destroy', [props.project.id, deleting.value.id]), { preserveScroll: true, onFinish: () => { deleting.value = null; busy.value = false; } });
}
</script>

<template>
    <Head :title="t('Rent Plan')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">← {{ project.name }}</Link>
            <h1 class="mrp-header-title">{{ t('Rent Plan') }}</h1>
            <p class="mrp-header-sub">{{ t('All the rent plans of the study in one list.') }}</p>
        </template>

        <ProjectNav :project="project" active="rent_plan" :section-status="sectionStatus" />

        <div class="ls-toolbar">
            <Link :href="route('projects.rent-plan.schedule', project.id)" class="mrp-btn mrp-btn--outline" data-test="go-schedule">{{ t('Rent schedule') }}</Link>
            <Link :href="route('projects.rent-plan.collections', project.id)" class="mrp-btn mrp-btn--outline" data-test="go-collections">{{ t('Rent collections') }}</Link>
            <select v-if="hasPhases" v-model="addTo" class="mrp-input mrp-select" :aria-label="t('Phase')" data-test="add-phase">
                <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
            </select>
            <span v-if="isFull" class="mrp-body-sm" data-test="full">{{ t('This phase has the most rent plans it can hold.') }}</span>
            <Link v-else :href="addHref" class="mrp-btn mrp-btn--primary" data-test="add-plan">+ {{ t('Add rent plan') }}</Link>
        </div>

        <div v-if="plans.length === 0" class="mrp-card mrp-empty" data-test="empty">
            <i class="ti ti-home-dollar mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No rent plan is saved yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Add a rent plan, check the numbers and save it.') }}</p>
        </div>

        <template v-else>
            <div class="ls-kpis">
                <div class="mrp-card ls-kpi mrp-card--blue"><p class="mrp-body-sm">{{ t('Rent plans') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-plans">{{ plans.length }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--teal"><p class="mrp-body-sm">{{ t('Units for rent') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-units">{{ fmt(sum(plans, 'units')) }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--amber"><p class="mrp-body-sm">{{ t('Yearly rent at today’s prices') }} ({{ project.currency }})</p><p class="ls-kpi__value mrp-num" data-test="kpi-rent">{{ fmt(sum(plans, 'yearly_rent')) }}</p></div>
                <div class="mrp-card ls-kpi mrp-card--violet"><p class="mrp-body-sm">{{ t('First rent') }}</p><p class="ls-kpi__value mrp-num" data-test="kpi-first">{{ firstRent }}</p></div>
            </div>

            <section class="mrp-card">
                <div v-if="hasPhases" class="ls-filters">
                    <select v-model="onlyPhase" class="mrp-input mrp-select" :aria-label="t('Phase')" data-test="filter-phase">
                        <option value="">{{ t('All phases') }}</option>
                        <option v-for="p in phases" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>
                <div class="mrp-table-wrap"><div class="mrp-table-scroll">
                    <table class="mrp-table ls-table">
                        <thead><tr>
                            <th>{{ t('Rent plan') }}</th><th v-if="hasPhases">{{ t('Phase') }}</th><th class="ls-num">{{ t('Units for rent') }}</th><th class="ls-num">{{ t('Yearly rent today') }}</th><th>{{ t('First rent') }}</th>
                            <th>{{ t('Fully leased') }}</th><th>{{ t('Rent is collected') }}</th><th class="ls-num">{{ t('Yearly increase') }}</th><th>{{ t('Actions') }}</th>
                        </tr></thead>
                        <tbody>
                            <tr v-for="p in shown" :key="p.id" data-test="plan-row">
                                <td class="ls-wrap"><strong>{{ p.name }}</strong></td>
                                <td v-if="hasPhases" class="ls-wrap">{{ p.phase_name }}</td>
                                <td class="ls-num">{{ fmt(p.units) }}</td>
                                <td class="ls-num">{{ fmt(p.yearly_rent) }}</td>
                                <td>{{ p.units > 0 ? date(p.first_rent) : '—' }}</td>
                                <td>{{ date(p.fully_leased) }}</td>
                                <td class="ls-wrap">{{ p.collection === 'quarterly' ? t('Quarterly in advance') : t('Monthly') }}</td>
                                <td class="ls-num">{{ p.increase }}%</td>
                                <td class="ls-actions">
                                    <div class="ls-row-actions">
                                        <Link :href="tableOf('schedule', p)" class="mrp-btn mrp-btn--outline mrp-btn--sm" :title="t('Rent schedule')" data-test="row-schedule">{{ t('Schedule') }}</Link>
                                        <Link :href="tableOf('collections', p)" class="mrp-btn mrp-btn--outline mrp-btn--sm" :title="t('Rent collections')" data-test="row-collections">{{ t('Collections') }}</Link>
                                        <Link :href="editHref(p)" class="mrp-icon-btn" :title="t('Edit')" :aria-label="t('Edit')" data-test="edit-row"><i class="ti ti-pencil" aria-hidden="true"></i></Link>
                                        <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" :aria-label="t('Delete')" data-test="delete-row" @click="deleting = p"><i class="ti ti-trash" aria-hidden="true"></i></button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="shown.length === 0"><td :colspan="hasPhases ? 9 : 8" class="ls-empty-cell">{{ t('This phase has no rent plan yet.') }}</td></tr>
                        </tbody>
                        <tfoot><tr>
                            <td :colspan="hasPhases ? 2 : 1"><strong>{{ t('Total') }}</strong></td>
                            <td class="ls-num"><strong>{{ fmt(sum(shown, 'units')) }}</strong></td>
                            <td class="ls-num"><strong data-test="list-total">{{ fmt(sum(shown, 'yearly_rent')) }}</strong></td>
                            <td colspan="5"></td>
                        </tr></tfoot>
                    </table>
                </div></div>
            </section>
        </template>

        <ConfirmDelete v-if="deleting" :title="t('Delete this rent plan?')" :message="confirmText" :note="t('Its units are free again for another rent plan. This cannot be undone.')" :busy="busy" @confirm="remove" @cancel="deleting = null" />
    </AppLayout>
</template>
