<script setup>
/**
 * Settings/InstallmentPlans/Index.vue
 *
 * Lists the company's reusable Installment Collection Plans. Each
 * row shows a computed summary (event count, total % collected,
 * duration in months) from InstallmentCollectionPlanController::summarize()
 * — so this list itself is "the results of the installment plan
 * collection", not just a list of names.
 *
 * Real <table> with a sticky <thead> (.mrp-table, already used by
 * PriceTest's schedule table) instead of the unlabeled stat-row
 * pattern this used before — four unlabeled numbers in a row read as
 * noise; column headers make it scannable at a glance, especially
 * once there are more than one or two plans.
 */
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    plans: { type: Array, required: true },
});

const { t } = useTranslate();

function destroy(plan) {
    if (confirm(t('Delete ":name"? This cannot be undone.', { name: plan.name }))) {
        router.delete(route('installment-plans.destroy', plan.id));
    }
}

// 100% exactly reads as "fully specified" (green); anything else is
// still a valid, saveable plan (a partial down-payment schedule is
// legitimate), just flagged so it's not mistaken for complete.
function pctBadgeClass(pct) {
    return pct === 100 ? 'mrp-badge--success' : 'mrp-badge--warning';
}
</script>

<template>
    <Head :title="t('Installment Plans')" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow">{{ t('Settings') }}</p>
                    <h1 class="mrp-header-title">{{ t('Installment Plans') }}</h1>
                    <p class="mrp-header-sub">{{ t('Named payment-plan templates, reusable across every project.') }}</p>
                </div>
                <div class="mrp-header-actions">
                    <Link :href="route('installment-plans.create')" class="mrp-btn mrp-btn--primary">
                        + {{ t('New Plan') }}
                    </Link>
                </div>
            </div>
        </template>

        <div v-if="plans.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-calendar-time mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No installment plans yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Create one to reuse across every project\'s saleable areas.') }}</p>
        </div>

        <div v-else class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table">
                    <thead>
                        <tr>
                            <th>{{ t('Plan') }}</th>
                            <th class="mrp-table-num">{{ t('Events') }}</th>
                            <th class="mrp-table-num">{{ t('Total Collected') }}</th>
                            <th class="mrp-table-num">{{ t('Duration') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="plan in plans"
                            :key="plan.id"
                            class="mrp-table-row--link"
                            @click="router.visit(route('installment-plans.edit', plan.id))"
                        >
                            <td>
                                <div class="mrp-table-cell-main">
                                    <span class="mrp-avatar mrp-avatar--sm"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
                                    <div>
                                        <Link :href="route('installment-plans.edit', plan.id)" class="mrp-row-open" @click.stop>{{ plan.name }}</Link>
                                        <div v-if="plan.description" class="mrp-body-sm mrp-muted" style="font-weight: 400;">{{ plan.description }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="mrp-table-num">
                                <span class="mrp-badge mrp-badge--info">{{ t(':n events', { n: plan.summary.event_count }) }}</span>
                            </td>
                            <td class="mrp-table-num">
                                <span class="mrp-badge" :class="pctBadgeClass(plan.summary.total_pct)">{{ plan.summary.total_pct }}%</span>
                            </td>
                            <td class="mrp-table-num">{{ t(':n mo', { n: plan.summary.duration_months }) }}</td>
                            <td @click.stop>
                                <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" @click="destroy(plan)">
                                    {{ t('Delete') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
