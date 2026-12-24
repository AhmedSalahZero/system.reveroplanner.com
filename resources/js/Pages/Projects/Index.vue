<script setup>
/**
 * Projects/Index.vue
 *
 * The Project Financial Feasibility Index — adapted from the
 * reference screenshot (Plan Name / Active / Basis / Period /
 * Progress / Created / Actions, grouped by year) to this domain:
 * Project Type badges instead of "Basis", Setup Type shown alongside
 * currency, and a Duplicate action ("Create Modified Plan") so a
 * user can branch a new scenario off an existing study without
 * rebuilding it — flagged as essential in the workflow discussion.
 *
 * Year groups are collapsible; each starts expanded.
 */
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ConfirmDelete from '@/Components/ConfirmDelete.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    yearGroups: { type: Array, required: true },
});

const { t } = useTranslate();

const expanded = ref(Object.fromEntries(props.yearGroups.map((g) => [g.year, true])));
function toggle(year) {
    expanded.value[year] = !expanded.value[year];
}

const TYPE_LABELS = {
    residential: 'Residential', commercial: 'Commercial',
    administrative: 'Administrative', medical: 'Medical',
};
const SETUP_LABELS = {
    single_building: 'Single Building', multi_building: 'Multi-Building',
    compound: 'Compound', complex: 'Complex',
};
const STATUS_BADGE = {
    draft: 'mrp-badge--info', in_progress: 'mrp-badge--warning', completed: 'mrp-badge--success',
};
const STATUS_LABEL = {
    draft: 'Draft', in_progress: 'In Progress', completed: 'Completed',
};

function period(plan) {
    if (!plan.start_month) return '—';
    return `${plan.start_month} → ${plan.end_month ?? '—'}`;
}

function duplicate(plan) {
    if (confirm(t('Create a modified copy of ":name" to explore a new scenario?', { name: plan.name }))) {
        router.post(route('projects.duplicate', plan.id));
    }
}

const deleting = ref(null);        // the study asked about, while the box is open
const busy = ref(false);
function destroy() {
    busy.value = true;
    router.delete(route('projects.destroy', deleting.value.id), { onFinish: () => { deleting.value = null; busy.value = false; } });
}
</script>

<template>
    <Head :title="t('Feasibility Studies')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Feasibility Studies') }}</p>
                    <h1 class="mrp-header-title">{{ t('Projects') }}</h1>
                    <p class="mrp-header-sub">{{ t('Every feasibility study, grouped by start year.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('projects.create')" class="mrp-btn mrp-btn--primary">
                        + {{ t('New Project') }}
                    </Link>
                </div>
            </div>
        </template>

        <div v-if="yearGroups.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-building-skyscraper mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No feasibility studies yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Start your first project to build out its financial feasibility.') }}</p>
            <Link :href="route('projects.create')" class="mrp-btn mrp-btn--primary" style="margin-top: var(--space-4);">
                + {{ t('New Project') }}
            </Link>
        </div>

        <div v-else style="display: flex; flex-direction: column; gap: var(--space-5);">
            <div v-for="group in yearGroups" :key="group.year" class="mrp-card" style="padding: 0; overflow: hidden;">
                <button
                    type="button"
                    style="width: 100%; display: flex; align-items: center; gap: var(--space-3); padding: var(--space-4); background: transparent; border: none; cursor: pointer; text-align: left;"
                    @click="toggle(group.year)"
                >
                    <i class="ti" :class="expanded[group.year] ? 'ti-chevron-down' : 'ti-chevron-right'" aria-hidden="true"></i>
                    <span class="mrp-badge mrp-badge--primary" style="font-size: var(--text-sm);">{{ group.year }}</span>
                    <span class="mrp-body-sm mrp-muted">{{ t(':n plans', { n: group.plans.length }) }}</span>
                    <span style="flex: 1;"></span>
                    <span v-if="group.in_progress > 0" class="mrp-badge mrp-badge--warning">
                        {{ t(':n In Progress', { n: group.in_progress }) }}
                    </span>
                </button>

                <div v-if="expanded[group.year]" class="mrp-table-wrap" style="border-radius: 0; border-left: none; border-right: none; border-bottom: none;">
                    <div class="mrp-table-scroll">
                        <table class="mrp-table">
                            <thead>
                                <tr>
                                    <th>{{ t('Plan Name') }}</th>
                                    <th>{{ t('Project Type') }}</th>
                                    <th>{{ t('Setup') }}</th>
                                    <th>{{ t('Period') }}</th>
                                    <th>{{ t('Status') }}</th>
                                    <th>{{ t('Created') }}</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="plan in group.plans" :key="plan.id" class="mrp-table-row--link" @click="router.visit(route('projects.edit', plan.id))">
                                    <td>
                                        <div class="mrp-table-cell-main">
                                            <Link :href="route('projects.edit', plan.id)" class="mrp-row-open" @click.stop>{{ plan.name }}</Link>
                                            <span v-if="plan.is_modified_plan" class="mrp-badge mrp-badge--info" style="font-weight: 400;">{{ t('Modified') }}</span>
                                        </div>
                                        <div class="mrp-body-sm mrp-muted" style="font-weight: 400;">{{ plan.currency }}</div>
                                    </td>
                                    <td>
                                        <div style="display: flex; gap: var(--space-1); flex-wrap: wrap;">
                                            <span v-for="pt in plan.project_types" :key="pt" class="mrp-badge mrp-badge--info">{{ t(TYPE_LABELS[pt] ?? pt) }}</span>
                                        </div>
                                    </td>
                                    <td class="mrp-muted">{{ t(SETUP_LABELS[plan.setup_type] ?? plan.setup_type) }}</td>
                                    <td class="mrp-muted" style="white-space: nowrap;">{{ period(plan) }}</td>
                                    <td>
                                        <span class="mrp-badge" :class="STATUS_BADGE[plan.status]">{{ t(STATUS_LABEL[plan.status]) }}</span>
                                    </td>
                                    <td class="mrp-muted">
                                        <div>{{ plan.created_at }}</div>
                                        <div class="mrp-body-sm">{{ plan.creator_name }}</div>
                                    </td>
                                    <td @click.stop>
                                        <div style="display: flex; gap: var(--space-2); justify-content: flex-end;">
                                            <button type="button" class="mrp-icon-btn" :title="t('Create Modified Plan')" @click="duplicate(plan)">
                                                <i class="ti ti-copy" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="mrp-icon-btn mrp-icon-btn--danger" :title="t('Delete')" data-test="delete-study" @click="deleting = plan">
                                                <i class="ti ti-x" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <ConfirmDelete v-if="deleting" :title="t('Delete this study?')" :message="t('Study “:name” will be deleted.', { name: deleting.name })" :note="t('It is removed permanently, with everything entered in it. Modified copies of it stay. This cannot be undone.')" :busy="busy" @confirm="destroy" @cancel="deleting = null" />
    </AppLayout>
</template>
