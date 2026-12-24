<script setup>
/**
 * Settings/InstallmentPlans/PlanForm.vue
 *
 * Shared form for creating and editing a named Installment Collection
 * Plan. Every amount here is a PERCENTAGE of price and every date is
 * a MONTH OFFSET from the unit's own sale/contract date — not a fixed
 * amount + calendar date like InstallmentScheduleGenerator's own
 * fields — because this plan is meant to be saved once and reused
 * across any project, any unit, any price. See the migration and
 * App\Services\InstallmentCollectionPlanScheduler for the adapter
 * that converts this shape into the ported engine's real schedule.
 *
 * Mirrors InstallmentCalculator/Index.vue's section layout (Signing &
 * Reservation / Installments / Annual / Delivery / Maintenance) so
 * anyone who knows that tool recognizes this immediately — just pct
 * + month fields instead of amount + date.
 */
import { computed, watch } from 'vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    form: { type: Object, required: true },
    isEdit: { type: Boolean, default: false },
});

defineEmits(['submit', 'preview']);

const { t } = useTranslate();

const INTERVALS = [
    { value: 'monthly', label: 'Monthly' },
    { value: 'quarterly', label: 'Quarterly' },
    { value: 'semi_annually', label: 'Semi-Annually' },
];

// Mirrors InstallmentCollectionPlanController::summarize() /
// InstallmentCollectionPlanScheduler::expandToWeightedPeriods() —
// an installment row's pct is PER OCCURRENCE, so it counts count
// times, same as the backend expanding it into that many events.
// This is a live, client-side echo of that same total so the user
// sees where they stand while typing, not just after a round trip.
const totalPct = computed(() => {
    const f = props.form;
    let total = Number(f.signing_pct || 0) + Number(f.reservation_pct || 0);

    for (const row of f.installment_rows) {
        total += Number(row.pct || 0) * Number(row.count || 0);
    }
    if (f.has_annual) total += Number(f.annual_pct || 0) * Number(f.annual_count || 0);
    if (f.has_delivery) total += Number(f.delivery_pct || 0) * Number(f.delivery_count || 0);
    if (f.has_maintenance) total += Number(f.maintenance_pct || 0) * Number(f.maintenance_count || 0);

    return Math.round(total * 100) / 100;
});

const totalState = computed(() => {
    const pct = totalPct.value;
    if (pct === 100) return 'ok';
    if (pct > 100) return 'over';
    return 'under';
});

// The user types ONE number — "% of all installments" (e.g. 60% of the price paid
// over 24 installments); the app divides it by the count to get the % of each
// installment, which is what is stored and what the schedule engine uses.
// Opening an older plan works backwards: total = % per installment x count.
const r6 = (n) => Math.round(n * 1e6) / 1e6;

function perInstallment(row) {
    const count = Number(row.count) || 0;
    const total = Number(row.total_pct);
    return count > 0 && row.total_pct !== null && row.total_pct !== '' && !Number.isNaN(total) ? r6(total / count) : null;
}

function syncRow(row) {
    row.pct = perInstallment(row);
}

// Whenever the user changes a row's total or its count, the per-installment % follows.
watch(
    () => props.form.installment_rows.map((r) => [r.total_pct, r.count]),
    (now, before) => {
        props.form.installment_rows.forEach((row, i) => {
            if (!before || !before[i] || before[i][0] !== now[i][0] || before[i][1] !== now[i][1]) syncRow(row);
        });
    },
    { deep: true },
);

props.form.installment_rows.forEach((row) => {
    if (row.total_pct === undefined) {
        row.total_pct = row.pct !== null && row.pct !== undefined && row.count ? Math.round(Number(row.pct) * Number(row.count) * 100) / 100 : null;
    }
});

function addInstallmentRow() {
    props.form.installment_rows.push({ total_pct: null, pct: null, count: null, start_month: 0, interval: 'monthly' });
}
function removeInstallmentRow(i) {
    props.form.installment_rows.splice(i, 1);
}
</script>

<template>
    <div>
        <!-- Running total — floats (sticky) just under the top bar, so the user always
             sees how close to 100% the plan is, whichever section they are filling in.
             It only works because AppLayout's .l-body / .l-main do not clip scrolling. -->
        <p v-if="form.errors.plan_total" class="mrp-form-error" data-test="plan-total-error">{{ form.errors.plan_total }}</p>
        <div class="mrp-card mrp-plan-total" :class="`mrp-plan-total--${totalState}`">
            <div class="mrp-plan-total__row">
                <div>
                    <p class="mrp-body-sm" style="margin: 0; color: var(--mrp-text-secondary);">{{ t('Total collected so far') }}</p>
                    <p class="mrp-num" style="font-size: 26px; font-weight: 700; line-height: 1.2;">{{ totalPct }}%</p>
                </div>
                <span
                    class="mrp-badge"
                    :class="{
                        'mrp-badge--success': totalState === 'ok',
                        'mrp-badge--danger': totalState === 'over',
                        'mrp-badge--warning': totalState === 'under',
                    }"
                >
                    <i class="ti" :class="totalState === 'ok' ? 'ti-check' : (totalState === 'over' ? 'ti-alert-triangle' : 'ti-hourglass')" aria-hidden="true"></i>
                    {{ totalState === 'ok' ? t('Fully specified') : (totalState === 'over' ? t('Over 100%') : t('Under 100%')) }}
                </span>
            </div>
            <div class="mrp-progress mrp-progress--md" style="margin-top: var(--space-2);">
                <div
                    class="mrp-progress__fill"
                    :style="{
                        width: Math.min(totalPct, 100) + '%',
                        background: totalState === 'over' ? 'var(--mrp-danger)' : (totalState === 'ok' ? 'var(--mrp-success)' : undefined),
                    }"
                ></div>
            </div>
        </div>

        <!-- Name & description -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Plan Details') }}</p>
            </div>
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Name') }} *</label>
                <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. 5-Year Standard Plan')" />
                <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
            </div>
            <div class="mrp-form-group" style="margin-bottom: 0;">
                <label class="mrp-form-label">{{ t('Description') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
                <textarea v-model="form.description" class="mrp-input" rows="2" :placeholder="t('When to use this plan')"></textarea>
                <p v-if="form.errors.description" class="mrp-form-error">{{ form.errors.description }}</p>
            </div>
        </div>

        <!-- Signing & Reservation -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-signature" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Signing & Reservation') }}</p>
            </div>
            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Signing %') }}</label>
                    <input v-model.number="form.signing_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.signing_pct" class="mrp-form-error">{{ form.errors.signing_pct }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Signing — Month') }}</label>
                    <input v-model.number="form.signing_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.signing_month" class="mrp-form-error">{{ form.errors.signing_month }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Reservation %') }}</label>
                    <input v-model.number="form.reservation_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.reservation_pct" class="mrp-form-error">{{ form.errors.reservation_pct }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Reservation — Month') }}</label>
                    <input v-model.number="form.reservation_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.reservation_month" class="mrp-form-error">{{ form.errors.reservation_month }}</p>
                </div>
            </div>
        </div>

        <!-- Installment rows -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--primary"><i class="ti ti-calendar-repeat" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Installments') }}</p>
            </div>
            <div v-for="(row, i) in form.installment_rows" :key="i" class="mrp-form-grid-2" style="margin-bottom: var(--space-3); padding-bottom: var(--space-3); border-bottom: 1px dashed var(--mrp-border);">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('% of all installments') }}</label>
                    <input v-model.number="row.total_pct" type="number" step="0.01" min="0" max="100" class="mrp-input" placeholder="0" data-test="row-total" />
                    <p v-if="form.errors[`installment_rows.${i}.pct`]" class="mrp-form-error">{{ form.errors[`installment_rows.${i}.pct`] }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Count') }}</label>
                    <input v-model.number="row.count" type="number" min="0" class="mrp-input" placeholder="0" data-test="row-count" />
                    <p v-if="form.errors[`installment_rows.${i}.count`]" class="mrp-form-error">{{ form.errors[`installment_rows.${i}.count`] }}</p>
                    <p v-if="row.pct !== null && row.pct !== undefined" class="mrp-body-sm" style="margin: var(--space-1) 0 0; color: var(--mrp-text-secondary);" data-test="row-each">
                        {{ t('= :pct% per installment', { pct: Number(row.pct).toLocaleString('en-US', { maximumFractionDigits: 4 }) }) }}
                    </p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Start — Month') }}</label>
                    <input v-model.number="row.start_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors[`installment_rows.${i}.start_month`]" class="mrp-form-error">{{ form.errors[`installment_rows.${i}.start_month`] }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0; display: flex; gap: var(--space-2); align-items: flex-end;">
                    <div style="flex: 1;">
                        <label class="mrp-form-label">{{ t('Interval') }}</label>
                        <select v-model="row.interval" class="mrp-input mrp-select">
                            <option v-for="iv in INTERVALS" :key="iv.value" :value="iv.value">{{ t(iv.label) }}</option>
                        </select>
                        <p v-if="form.errors[`installment_rows.${i}.interval`]" class="mrp-form-error">{{ form.errors[`installment_rows.${i}.interval`] }}</p>
                    </div>
                    <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm" :title="t('Remove')" :aria-label="t('Remove')" @click="removeInstallmentRow(i)">
                        <i class="ti ti-trash" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" @click="addInstallmentRow">
                + {{ t('Add Installment Row') }}
            </button>
        </div>

        <!-- Annual -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--warning"><i class="ti ti-calendar-event" aria-hidden="true"></i></span>
                <label style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                    <input type="checkbox" v-model="form.has_annual" />
                    <p class="mrp-form-section__title" style="margin: 0;">{{ t('Annual Payment') }}</p>
                </label>
            </div>
            <div v-if="form.has_annual" class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('% per year') }}</label>
                    <input v-model.number="form.annual_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.annual_pct" class="mrp-form-error">{{ form.errors.annual_pct }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Count (years)') }}</label>
                    <input v-model.number="form.annual_count" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.annual_count" class="mrp-form-error">{{ form.errors.annual_count }}</p>
                </div>
                <div class="mrp-form-group" style="grid-column: 1 / -1; margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Start — Month') }}</label>
                    <input v-model.number="form.annual_start_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.annual_start_month" class="mrp-form-error">{{ form.errors.annual_start_month }}</p>
                </div>
            </div>
        </div>

        <!-- Delivery -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-key" aria-hidden="true"></i></span>
                <label style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                    <input type="checkbox" v-model="form.has_delivery" />
                    <p class="mrp-form-section__title" style="margin: 0;">{{ t('Delivery Payment') }}</p>
                </label>
            </div>
            <div v-if="form.has_delivery" class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('%') }}</label>
                    <input v-model.number="form.delivery_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.delivery_pct" class="mrp-form-error">{{ form.errors.delivery_pct }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Count') }}</label>
                    <input v-model.number="form.delivery_count" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.delivery_count" class="mrp-form-error">{{ form.errors.delivery_count }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Start — Month') }}</label>
                    <input v-model.number="form.delivery_start_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.delivery_start_month" class="mrp-form-error">{{ form.errors.delivery_start_month }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Interval') }}</label>
                    <select v-model="form.delivery_interval" class="mrp-input mrp-select">
                        <option v-for="iv in INTERVALS" :key="iv.value" :value="iv.value">{{ t(iv.label) }}</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Maintenance -->
        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--neutral"><i class="ti ti-tool" aria-hidden="true"></i></span>
                <label style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                    <input type="checkbox" v-model="form.has_maintenance" />
                    <p class="mrp-form-section__title" style="margin: 0;">{{ t('Maintenance Payment') }}</p>
                </label>
            </div>
            <div v-if="form.has_maintenance" class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('%') }}</label>
                    <input v-model.number="form.maintenance_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.maintenance_pct" class="mrp-form-error">{{ form.errors.maintenance_pct }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Count') }}</label>
                    <input v-model.number="form.maintenance_count" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.maintenance_count" class="mrp-form-error">{{ form.errors.maintenance_count }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Start — Month') }}</label>
                    <input v-model.number="form.maintenance_start_month" type="number" min="0" class="mrp-input" placeholder="0" />
                    <p v-if="form.errors.maintenance_start_month" class="mrp-form-error">{{ form.errors.maintenance_start_month }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Interval') }}</label>
                    <select v-model="form.maintenance_interval" class="mrp-input mrp-select">
                        <option v-for="iv in INTERVALS" :key="iv.value" :value="iv.value">{{ t(iv.label) }}</option>
                    </select>
                </div>
            </div>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <button type="button" class="mrp-btn mrp-btn--outline" :disabled="form.processing" @click="$emit('preview')">
                <i class="ti ti-eye" aria-hidden="true"></i> {{ t('Preview Schedule') }}
            </button>
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="$emit('submit')">
                {{ form.processing ? t('Saving…') : (isEdit ? t('Save Changes') : t('Create Plan')) }}
            </button>
        </div>
    </div>
</template>
