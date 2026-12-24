<script setup>
/**
 * Settings/InstallmentPlans/SchedulePreview.vue
 *
 * Shows the generated schedule for a plan against a reference price
 * of 100 — so every "amount" shown is directly readable as a
 * percentage of whatever real price this plan gets attached to
 * later. Used by both Create.vue and Edit.vue via the preview()
 * endpoint (InstallmentCollectionPlanController::preview).
 */
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    rows: { type: Array, default: null },
    loading: { type: Boolean, default: false },
    error: { type: String, default: null },
});

const { t } = useTranslate();

const DUE_TYPE_LABELS = {
    signing: 'Signing',
    reservation: 'Reservation',
    installment: 'Installment',
    annual: 'Annual',
    delivery: 'Delivery',
    maintenance: 'Maintenance',
};
const DUE_TYPE_BADGE = {
    signing: 'mrp-badge--info',
    reservation: 'mrp-badge--info',
    installment: 'mrp-badge--primary',
    annual: 'mrp-badge--warning',
    delivery: 'mrp-badge--success',
    maintenance: 'mrp-badge--danger',
};

function fmt(val) {
    return Number(val ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
</script>

<template>
    <div v-if="error" class="mrp-alert mrp-alert--danger">
        <i class="ti ti-alert-circle mrp-alert__icon" aria-hidden="true"></i>
        <span class="mrp-alert__message">{{ error }}</span>
    </div>

    <template v-else-if="rows">
        <p class="mrp-body-sm mrp-muted" style="margin-bottom: var(--space-3);">
            {{ t('Amounts shown are per 100 units of price — read them directly as percentages.') }}
        </p>
        <div class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table">
                    <thead>
                        <tr>
                            <th>{{ t('Type') }}</th>
                            <th>{{ t('Month') }}</th>
                            <th class="mrp-table-num">{{ t('% of price') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, i) in rows" :key="i">
                            <td><span class="mrp-badge" :class="DUE_TYPE_BADGE[row.due_type]">{{ t(DUE_TYPE_LABELS[row.due_type] ?? row.due_type) }}</span></td>
                            <td style="color: var(--mrp-text-secondary);">{{ t('Month :n', { n: row.month }) }}</td>
                            <td class="mrp-num mrp-table-num" style="font-weight: 600;">{{ fmt(row.amount) }}%</td>
                        </tr>
                        <tr v-if="rows.length === 0">
                            <td colspan="3" style="padding: 24px 16px; text-align: center; color: var(--mrp-text-muted);">
                                {{ t('No payment rows yet — fill in a section and preview again.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </template>

    <div v-else class="mrp-empty mrp-card">
        <i class="ti ti-calendar-time mrp-empty__icon" aria-hidden="true"></i>
        <p class="mrp-empty__title">{{ t('No preview yet') }}</p>
        <p class="mrp-empty__sub">{{ t('Fill in the plan and click Preview Schedule.') }}</p>
    </div>
</template>
