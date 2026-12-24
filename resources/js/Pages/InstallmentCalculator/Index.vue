<script setup>
/**
 * InstallmentCalculator/Index.vue
 *
 * Standalone calculator for InstallmentScheduleGenerator — new to
 * Magic ReveroPlanner (see the reply that shipped this file: vero-
 * property has the engine but never built a standalone page for it,
 * only used it inside a Property's installment-plan CRUD). Built to
 * match the Loan Calculator's input-panel + results-table shape, but
 * uses Magic ReveroPlanner's own mrp-* design system directly rather
 * than a separate local theme — there's no vero original to preserve
 * here, so no reason to isolate it the way the ported Loan Calculator
 * page was.
 *
 * Date fields use native <input type="month"> (value "YYYY-MM") —
 * InstallmentScheduleGenerator::parseMonthYear() accepts that format
 * directly (its "no slash" branch), no conversion needed before send.
 */
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';
import { monthAndYear } from '@/Utils/dateOffset';

const { t, locale } = useTranslate();

const INTERVALS = [
    { value: 'monthly', label: 'Monthly' },
    { value: 'quarterly', label: 'Quarterly' },
    { value: 'semi_annually', label: 'Semi-Annually' },
];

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

const form = ref({
    signing_amount: null,
    signing_date: '',
    reservation_amount: null,
    reservation_date: '',
    installment_rows: [
        { amount: null, count: null, start_date: '', interval: 'monthly' },
    ],
    has_annual: false,
    annual_amount: null,
    annual_start_date: '',
    annual_count: null,
    has_delivery: false,
    delivery_amount: null,
    delivery_start_date: '',
    delivery_count: null,
    delivery_interval: 'monthly',
    has_maintenance: false,
    maintenance_amount: null,
    maintenance_start_date: '',
    maintenance_count: null,
    maintenance_interval: 'monthly',
});

const rows = ref(null);
const loading = ref(false);
const error = ref(null);

function addInstallmentRow() {
    form.value.installment_rows.push({ amount: null, count: null, start_date: '', interval: 'monthly' });
}
function removeInstallmentRow(i) {
    form.value.installment_rows.splice(i, 1);
}

async function calculate() {
    loading.value = true;
    error.value = null;
    rows.value = null;

    try {
        const res = await axios.post(route('installment-calculator.calculate'), form.value);
        if (res.data.success) {
            // The engine returns rows in generation order (signing,
            // reservation, installments, annual, delivery, maintenance)
            // — not chronological. A payment schedule always reads by
            // date, so sort here rather than changing the engine's
            // return order (other callers may rely on generation order).
            rows.value = [...res.data.rows].sort((a, b) => a.due_date.localeCompare(b.due_date));
        } else {
            error.value = res.data.error || t('Calculation failed');
        }
    } catch (e) {
        error.value = problemText(e, t);
    } finally {
        loading.value = false;
    }
}

const totalsByType = computed(() => {
    if (!rows.value) return {};
    const totals = {};
    for (const row of rows.value) {
        totals[row.due_type] = (totals[row.due_type] || 0) + row.amount;
    }
    return totals;
});

const grandTotal = computed(() =>
    rows.value ? rows.value.reduce((sum, row) => sum + row.amount, 0) : 0
);

function fmt(val) {
    if (val === null || val === undefined) return '—';
    return Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtDate(dateStr) {
    return monthAndYear(dateStr, locale.value);
}
</script>

<template>
    <Head :title="t('Installment Calculator')" />

    <AppLayout>
        <template #header>
            <p class="mrp-header-eyebrow">{{ t('Tools') }}</p>
            <h1 class="mrp-header-title">{{ t('Installment Calculator') }}</h1>
            <p class="mrp-header-sub">{{ t('Build a payment plan — signing, reservation, installments, annual, delivery, and maintenance.') }}</p>
        </template>

        <div class="mrp-form-grid-2 ic-layout">

            <!-- ══════════════ LEFT — Input Panel ══════════════ -->
            <div>

                <!-- Signing & Reservation -->
                <div class="mrp-card mrp-form-section">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-signature" aria-hidden="true"></i></span>
                        <p class="mrp-form-section__title">{{ t('Signing & Reservation') }}</p>
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Signing Amount') }}</label>
                        <input v-model.number="form.signing_amount" type="number" class="mrp-input" placeholder="0" />
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Signing Date') }}</label>
                        <input v-model="form.signing_date" type="month" class="mrp-input" />
                    </div>
                    <div class="mrp-form-group">
                        <label class="mrp-form-label">{{ t('Reservation Amount') }}</label>
                        <input v-model.number="form.reservation_amount" type="number" class="mrp-input" placeholder="0" />
                    </div>
                    <div class="mrp-form-group" style="margin-bottom: 0;">
                        <label class="mrp-form-label">{{ t('Reservation Date') }}</label>
                        <input v-model="form.reservation_date" type="month" class="mrp-input" />
                    </div>
                </div>

                <!-- Installment Rows -->
                <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon"><i class="ti ti-calendar-repeat" aria-hidden="true"></i></span>
                        <p class="mrp-form-section__title">{{ t('Installment Plan') }}</p>
                        <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm" style="margin-inline-start: auto;" @click="addInstallmentRow">
                            + {{ t('Add') }}
                        </button>
                    </div>

                    <div v-for="(row, i) in form.installment_rows" :key="i"
                         style="border: 1px solid var(--mrp-border); border-radius: var(--radius-md); padding: var(--space-3); margin-bottom: var(--space-3);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: var(--space-2);">
                            <span class="mrp-label">{{ t('Row') }} {{ i + 1 }}</span>
                            <button v-if="form.installment_rows.length > 1" type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm" @click="removeInstallmentRow(i)">
                                <i class="ti ti-trash" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="mrp-form-grid-2">
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Amount') }}</label>
                                <input v-model.number="row.amount" type="number" class="mrp-input" placeholder="0" />
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Count') }}</label>
                                <input v-model.number="row.count" type="number" class="mrp-input" placeholder="0" />
                            </div>
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Start') }}</label>
                                <input v-model="row.start_date" type="month" class="mrp-input" />
                            </div>
                            <div class="mrp-form-group" style="margin-bottom: 0;">
                                <label class="mrp-form-label">{{ t('Interval') }}</label>
                                <select v-model="row.interval" class="mrp-input mrp-select">
                                    <option v-for="iv in INTERVALS" :key="iv.value" :value="iv.value">{{ t(iv.label) }}</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Annual -->
                <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-calendar-event" aria-hidden="true"></i></span>
                        <label style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                            <input type="checkbox" v-model="form.has_annual" />
                            <p class="mrp-form-section__title" style="margin: 0;">{{ t('Annual Payment') }}</p>
                        </label>
                    </div>
                    <div v-if="form.has_annual" class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Amount') }}</label>
                            <input v-model.number="form.annual_amount" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Count (years)') }}</label>
                            <input v-model.number="form.annual_count" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group" style="grid-column: 1 / -1; margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('Start') }}</label>
                            <input v-model="form.annual_start_date" type="month" class="mrp-input" />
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
                            <label class="mrp-form-label">{{ t('Amount') }}</label>
                            <input v-model.number="form.delivery_amount" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Count') }}</label>
                            <input v-model.number="form.delivery_count" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Start') }}</label>
                            <input v-model="form.delivery_start_date" type="month" class="mrp-input" />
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
                            <label class="mrp-form-label">{{ t('Amount') }}</label>
                            <input v-model.number="form.maintenance_amount" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Count') }}</label>
                            <input v-model.number="form.maintenance_count" type="number" class="mrp-input" placeholder="0" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Start') }}</label>
                            <input v-model="form.maintenance_start_date" type="month" class="mrp-input" />
                        </div>
                        <div class="mrp-form-group" style="margin-bottom: 0;">
                            <label class="mrp-form-label">{{ t('Interval') }}</label>
                            <select v-model="form.maintenance_interval" class="mrp-input mrp-select">
                                <option v-for="iv in INTERVALS" :key="iv.value" :value="iv.value">{{ t(iv.label) }}</option>
                            </select>
                        </div>
                    </div>
                </div>

                <button type="button" class="mrp-btn mrp-btn--primary mrp-btn--full" style="margin-top: var(--space-5);" :disabled="loading" @click="calculate">
                    {{ loading ? t('Calculating…') : t('Calculate Schedule') }}
                </button>

                <div v-if="error" class="mrp-alert mrp-alert--danger" style="margin-top: var(--space-4);">
                    <i class="ti ti-alert-circle mrp-alert__icon" aria-hidden="true"></i>
                    <span class="mrp-alert__message">{{ error }}</span>
                </div>
            </div>

            <!-- ══════════════ RIGHT — Results ══════════════ -->
            <div>
                <template v-if="rows">
                    <div class="mrp-kpi-row-4" style="margin-bottom: var(--space-4);">
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Signing + Reservation') }}</p>
                            <p class="mrp-num-blue" style="font-size: 22px; font-weight: 700;">
                                {{ fmt((totalsByType.signing || 0) + (totalsByType.reservation || 0)) }}
                            </p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Installments') }}</p>
                            <p class="mrp-num" style="font-size: 22px; font-weight: 700;">{{ fmt(totalsByType.installment || 0) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Delivery + Maintenance') }}</p>
                            <p class="mrp-num-green" style="font-size: 22px; font-weight: 700;">
                                {{ fmt((totalsByType.delivery || 0) + (totalsByType.maintenance || 0)) }}
                            </p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Grand Total') }}</p>
                            <p class="mrp-num-blue" style="font-size: 22px; font-weight: 700;">{{ fmt(grandTotal) }}</p>
                        </div>
                    </div>

                    <div class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table">
                                <thead>
                                    <tr>
                                        <th style="width: 44px;">#</th>
                                        <th>{{ t('Type') }}</th>
                                        <th>{{ t('Due Date') }}</th>
                                        <th class="mrp-table-num">{{ t('Amount') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in rows" :key="i">
                                        <td style="color: var(--mrp-text-muted); font-size: var(--text-xs);">{{ i + 1 }}</td>
                                        <td>
                                            <span class="mrp-badge" :class="DUE_TYPE_BADGE[row.due_type]">{{ t(DUE_TYPE_LABELS[row.due_type] ?? row.due_type) }}</span>
                                        </td>
                                        <td style="color: var(--mrp-text-secondary);">{{ fmtDate(row.due_date) }}</td>
                                        <td class="mrp-num mrp-table-num" style="font-weight: 600;">{{ fmt(row.amount) }}</td>
                                    </tr>
                                    <tr v-if="rows.length === 0">
                                        <td colspan="4" style="padding: 24px 16px; text-align: center; color: var(--mrp-text-muted);">
                                            {{ t('No payment rows — fill in at least one section on the left.') }}
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot v-if="rows.length > 0">
                                    <tr>
                                        <td colspan="3">{{ t('TOTAL') }}</td>
                                        <td class="mrp-num-blue mrp-table-num">{{ fmt(grandTotal) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </template>

                <div v-else class="mrp-empty mrp-card">
                    <i class="ti ti-calendar-dollar mrp-empty__icon" aria-hidden="true"></i>
                    <p class="mrp-empty__title">{{ t('No schedule yet') }}</p>
                    <p class="mrp-empty__sub">{{ t('Fill in the plan on the left and click Calculate Schedule.') }}</p>
                </div>
            </div>

        </div>
    </AppLayout>
</template>

<style scoped>
.ic-layout { align-items: start; grid-template-columns: 380px minmax(0, 1fr); }
.ic-layout > * { min-width: 0; }
@media (max-width: 900px) { .ic-layout { grid-template-columns: minmax(0, 1fr); } }
</style>
