<script setup>
/**
 * ExpensePlanner/Index.vue
 *
 * Standalone calculator for ExpenseScheduleEngine — ported logic from
 * zavero-service-pro's ExpensesProjectionController (percentage /
 * fixed_recurring / one_time / per_employee / cost_per_unit expense
 * types). Same
 * input-panel + results-table shape as the Loan Calculator and
 * Installment Calculator, and the same standalone-tool reasoning:
 * this is a scratch calculation, called directly via axios rather
 * than an Inertia page-state visit.
 *
 * "Monthly Revenue" here is a flat figure + a simple monthly growth %
 * — a stand-in for real project revenue, since Magic ReveroPlanner's
 * Projects/Saleable Areas module (Phase 3) doesn't exist yet. Once it
 * does, this tool's monthly_revenue array can be swapped for a real
 * project's revenue schedule without touching the engine itself.
 *
 * Collection is NOT a second typed-in number — it's derived from
 * Revenue by running it through a Collection Terms config (the same
 * shape PaymentTermsEngine takes), so "Percentage of Collection" rows
 * are testing against what's actually collected in cash under a real
 * payment term, not an unrelated guess.
 */
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';
import { monthInWords } from '@/Utils/dateOffset';

const { t, locale } = useTranslate();

const TYPES = [
    { value: 'percentage_revenue', label: 'Percentage of Revenue' },
    { value: 'percentage_collection', label: 'Percentage of Collection' },
    { value: 'fixed_recurring', label: 'Fixed Recurring' },
    { value: 'one_time', label: 'One-Time' },
    { value: 'per_employee', label: 'Per Employee' },
    { value: 'cost_per_unit', label: 'Cost Per Unit' },
];

const COLLECTION_PRESETS = [
    { value: 'cash', label: 'Cash (collected same month)' },
    { value: 'advance', label: 'Advance + Remainder' },
    { value: 'net30', label: 'Net 30' },
    { value: 'net60', label: 'Net 60' },
    { value: 'net90', label: 'Net 90' },
    { value: 'quarterly', label: 'Quarterly Batch' },
    { value: 'semi_annual', label: 'Semi-Annual Batch' },
    { value: 'annual', label: 'Annual Batch' },
    { value: 'custom', label: 'Custom Tranches' },
];

const FREQUENCIES = [
    { value: 'monthly', label: 'Monthly' },
    { value: 'quarterly', label: 'Quarterly' },
    { value: 'semi_annual', label: 'Semi-Annually' },
    { value: 'annual', label: 'Annually' },
];

const TYPE_BADGE = {
    percentage_revenue: 'mrp-badge--info',
    percentage_collection: 'mrp-badge--info',
    fixed_recurring: 'mrp-badge--primary',
    one_time: 'mrp-badge--warning',
    per_employee: 'mrp-badge--success',
    cost_per_unit: 'mrp-badge--success',
};

function blankRow() {
    return {
        label: '',
        type: 'fixed_recurring',
        rate: null,
        amount: null,
        headcount: null,
        quantity: null,
        unit_label: '',
        frequency: 'monthly',
        amortization_months: 1,
        start_month: '',
        end_month: '',
        annual_increase_pct: null,
    };
}

function blankTranche() {
    return { pct: null, days: null };
}

const form = ref({
    months: 12,
    start_month: '',
    monthly_revenue_flat: null,
    monthly_revenue_growth_pct: 0,
    collection_preset: 'cash',
    collection_advance_pct: null,
    collection_tranches: [blankTranche()],
    rows: [blankRow()],
});

const result = ref(null);
const loading = ref(false);
const error = ref(null);

function addRow() {
    form.value.rows.push(blankRow());
}
function removeRow(i) {
    form.value.rows.splice(i, 1);
}
function addTranche() {
    form.value.collection_tranches.push(blankTranche());
}
function removeTranche(i) {
    form.value.collection_tranches.splice(i, 1);
}

function buildMonthlyRevenue() {
    const months = Number(form.value.months) || 12;
    const base = Number(form.value.monthly_revenue_flat) || 0;
    const growth = Number(form.value.monthly_revenue_growth_pct) || 0;
    const out = [];
    for (let m = 0; m < months; m++) {
        out.push(base * Math.pow(1 + growth / 100, Math.floor(m / 12)));
    }
    return out;
}

async function calculate() {
    loading.value = true;
    error.value = null;
    result.value = null;

    const payload = {
        months: form.value.months,
        start_month: form.value.start_month,
        monthly_revenue: buildMonthlyRevenue(),
        collection_terms: {
            preset: form.value.collection_preset,
            advance_pct: form.value.collection_advance_pct,
            tranches: form.value.collection_tranches,
        },
        rows: form.value.rows,
    };

    try {
        const res = await axios.post(route('expense-planner.calculate'), payload);
        if (res.data.success) {
            result.value = res.data.data;
        } else {
            error.value = res.data.error || t('Calculation failed');
        }
    } catch (e) {
        error.value = problemText(e, t);
    } finally {
        loading.value = false;
    }
}

function fmt(val) {
    if (val === null || val === undefined) return '—';
    return Number(val).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
</script>

<template>
    <Head :title="t('Expense Planner')" />

    <AppLayout>
        <template #header>
            <p class="mrp-header-eyebrow">{{ t('Tools') }}</p>
            <h1 class="mrp-header-title">{{ t('Expense Planner') }}</h1>
            <p class="mrp-header-sub">{{ t('Model recurring, one-time, percentage, and per-employee expenses over time.') }}</p>
        </template>

        <div class="mrp-grid-2col">

            <!-- ── Input panel ─────────────────────────────────────── -->
            <div style="display: flex; flex-direction: column; gap: var(--space-4);">

                <div class="mrp-card mrp-form-section">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-calendar" aria-hidden="true"></i></span>
                        <div>
                            <p class="mrp-form-section__title">{{ t('Schedule Settings') }}</p>
                        </div>
                    </div>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Start Month') }}</label>
                            <input v-model="form.start_month" type="month" class="mrp-input" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Number of Months') }}</label>
                            <input v-model.number="form.months" type="number" min="1" max="120" class="mrp-input" />
                        </div>
                    </div>
                </div>

                <div class="mrp-card mrp-form-section">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-chart-line" aria-hidden="true"></i></span>
                        <div>
                            <p class="mrp-form-section__title">{{ t('Monthly Revenue') }}</p>
                            <p class="mrp-form-section__sub">{{ t('Used as the base for Percentage of Revenue rows.') }}</p>
                        </div>
                    </div>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Flat Monthly Revenue') }}</label>
                            <input v-model.number="form.monthly_revenue_flat" type="number" min="0" class="mrp-input" placeholder="0.00" />
                        </div>
                        <div class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Annual Growth %') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
                            <input v-model.number="form.monthly_revenue_growth_pct" type="number" class="mrp-input" placeholder="0" />
                        </div>
                    </div>
                </div>

                <div class="mrp-card mrp-form-section">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-cash" aria-hidden="true"></i></span>
                        <div>
                            <p class="mrp-form-section__title">{{ t('Collection Terms') }}</p>
                            <p class="mrp-form-section__sub">{{ t('How Revenue above actually turns into cash — drives Percentage of Collection rows.') }}</p>
                        </div>
                    </div>
                    <div class="mrp-form-grid-2">
                        <div class="mrp-form-group" style="grid-column: 1 / -1;">
                            <label class="mrp-form-label">{{ t('Preset') }}</label>
                            <select v-model="form.collection_preset" class="mrp-input mrp-select">
                                <option v-for="p in COLLECTION_PRESETS" :key="p.value" :value="p.value">{{ t(p.label) }}</option>
                            </select>
                        </div>

                        <div v-if="form.collection_preset === 'advance'" class="mrp-form-group">
                            <label class="mrp-form-label">{{ t('Advance %') }}</label>
                            <input v-model.number="form.collection_advance_pct" type="number" min="0" max="100" class="mrp-input" placeholder="0" />
                        </div>
                    </div>

                    <div v-if="form.collection_preset === 'custom'" style="margin-top: var(--space-3);">
                        <div v-for="(tranche, ti) in form.collection_tranches" :key="ti" class="mrp-form-grid-2" style="margin-bottom: var(--space-2); align-items: end;">
                            <div class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Tranche %') }}</label>
                                <input v-model.number="tranche.pct" type="number" min="0" max="100" class="mrp-input" placeholder="0" />
                            </div>
                            <div class="mrp-form-group" style="display: flex; gap: var(--space-2); align-items: end;">
                                <div style="flex: 1;">
                                    <label class="mrp-form-label">{{ t('Days After') }}</label>
                                    <input v-model.number="tranche.days" type="number" min="0" class="mrp-input" placeholder="0" />
                                </div>
                                <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm" :title="t('Remove')" :aria-label="t('Remove')" @click="removeTranche(ti)">
                                    <i class="ti ti-trash" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                        <button type="button" class="mrp-btn mrp-btn--outline mrp-btn--sm" @click="addTranche">
                            <i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add Tranche') }}
                        </button>
                    </div>
                </div>

                <div class="mrp-card mrp-form-section">
                    <div class="mrp-form-section__header">
                        <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-receipt-2" aria-hidden="true"></i></span>
                        <div>
                            <p class="mrp-form-section__title">{{ t('Expense Rows') }}</p>
                        </div>
                    </div>

                    <div v-for="(row, i) in form.rows" :key="i" class="mrp-card" style="background: var(--mrp-surface-alt); margin-bottom: var(--space-3);">
                        <div class="mrp-form-grid-2">
                            <div class="mrp-form-group" style="grid-column: 1 / -1;">
                                <label class="mrp-form-label">{{ t('Label') }}</label>
                                <input v-model="row.label" type="text" class="mrp-input" :placeholder="t('e.g. Marketing, Office Rent')" />
                            </div>

                            <div class="mrp-form-group" style="grid-column: 1 / -1;">
                                <label class="mrp-form-label">{{ t('Type') }}</label>
                                <select v-model="row.type" class="mrp-input mrp-select">
                                    <option v-for="ty in TYPES" :key="ty.value" :value="ty.value">{{ t(ty.label) }}</option>
                                </select>
                            </div>

                            <div v-if="row.type === 'percentage_revenue' || row.type === 'percentage_collection'" class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Rate %') }}</label>
                                <input v-model.number="row.rate" type="number" step="0.01" class="mrp-input" placeholder="0.00" />
                            </div>

                            <template v-if="row.type === 'fixed_recurring'">
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Amount') }}</label>
                                    <input v-model.number="row.amount" type="number" class="mrp-input" placeholder="0.00" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Frequency') }}</label>
                                    <select v-model="row.frequency" class="mrp-input mrp-select">
                                        <option v-for="f in FREQUENCIES" :key="f.value" :value="f.value">{{ t(f.label) }}</option>
                                    </select>
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Annual Increase %') }}</label>
                                    <input v-model.number="row.annual_increase_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                                </div>
                            </template>

                            <template v-if="row.type === 'one_time'">
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Amount') }}</label>
                                    <input v-model.number="row.amount" type="number" class="mrp-input" placeholder="0.00" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Amortize Over (Months)') }}</label>
                                    <input v-model.number="row.amortization_months" type="number" min="1" class="mrp-input" placeholder="1" />
                                </div>
                            </template>

                            <template v-if="row.type === 'per_employee'">
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Amount per Employee') }}</label>
                                    <input v-model.number="row.amount" type="number" class="mrp-input" placeholder="0.00" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Headcount') }}</label>
                                    <input v-model.number="row.headcount" type="number" min="0" class="mrp-input" placeholder="0" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Annual Increase %') }}</label>
                                    <input v-model.number="row.annual_increase_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                                </div>
                            </template>

                            <template v-if="row.type === 'cost_per_unit'">
                                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                                    <label class="mrp-form-label">{{ t('Unit Label') }}</label>
                                    <input v-model="row.unit_label" type="text" class="mrp-input" :placeholder="t('e.g. Square Meter, Product Unit')" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Amount per Unit') }}</label>
                                    <input v-model.number="row.amount" type="number" class="mrp-input" placeholder="0.00" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Quantity') }}</label>
                                    <input v-model.number="row.quantity" type="number" min="0" class="mrp-input" placeholder="0" />
                                </div>
                                <div class="mrp-form-group">
                                    <label class="mrp-form-label">{{ t('Annual Increase %') }}</label>
                                    <input v-model.number="row.annual_increase_pct" type="number" step="0.01" class="mrp-input" placeholder="0" />
                                </div>
                            </template>

                            <div v-if="row.type !== 'percentage_revenue' && row.type !== 'percentage_collection'" class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('Start Month') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
                                <input v-model="row.start_month" type="month" class="mrp-input" />
                            </div>
                            <div v-if="row.type === 'fixed_recurring' || row.type === 'per_employee' || row.type === 'cost_per_unit'" class="mrp-form-group">
                                <label class="mrp-form-label">{{ t('End Month') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
                                <input v-model="row.end_month" type="month" class="mrp-input" />
                            </div>
                        </div>

                        <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm" style="margin-top: var(--space-2);" @click="removeRow(i)">
                            <i class="ti ti-trash" aria-hidden="true"></i> {{ t('Remove Row') }}
                        </button>
                    </div>

                    <button type="button" class="mrp-btn mrp-btn--outline" @click="addRow">
                        <i class="ti ti-plus" aria-hidden="true"></i> {{ t('Add Expense Row') }}
                    </button>
                </div>

                <button type="button" class="mrp-btn mrp-btn--primary" :disabled="loading" @click="calculate">
                    {{ loading ? t('Calculating…') : t('Calculate Schedule') }}
                </button>
                <p v-if="error" class="mrp-form-error">{{ error }}</p>
            </div>

            <!-- ── Results panel ───────────────────────────────────── -->
            <div style="display: flex; flex-direction: column; gap: var(--space-4);">

                <template v-if="result">
                    <div class="mrp-stats" style="grid-template-columns: repeat(4, 1fr);">
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Total Revenue') }}</p>
                            <p class="mrp-num-green" style="font-size: 20px; font-weight: 700;">{{ fmt(result.monthly_revenue.reduce((a, b) => a + b, 0)) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Total Collection') }}</p>
                            <p class="mrp-num-green" style="font-size: 20px; font-weight: 700;">{{ fmt(result.monthly_collection.reduce((a, b) => a + b, 0)) }}</p>
                            <p v-if="result.collected_after > 0" class="mrp-body-sm mrp-muted" data-test="collected-after">{{ t('Collected after the plan') }}: {{ fmt(result.collected_after) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Grand Total') }}</p>
                            <p class="mrp-num-blue" style="font-size: 20px; font-weight: 700;">{{ fmt(result.annual_total) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Rows') }}</p>
                            <p class="mrp-num" style="font-size: 20px; font-weight: 700;">{{ result.lines.length }}</p>
                        </div>
                    </div>

                    <div class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table mrp-table--compact">
                                <thead>
                                    <tr>
                                        <th>{{ t('Month') }}</th>
                                        <th v-for="(line, li) in result.lines" :key="li" class="mrp-table-num">
                                            {{ !line.label || line.label === 'Expense' ? t('Expense') : line.label }}
                                            <span class="mrp-badge" :class="TYPE_BADGE[line.type]" style="margin-inline-start: 4px;">
                                                {{ line.unit_label || t(TYPES.find(ty => ty.value === line.type)?.label ?? line.type) }}
                                            </span>
                                        </th>
                                        <th class="mrp-table-num">{{ t('Total') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(label, mi) in result.month_labels" :key="mi">
                                        <td>{{ monthInWords(label, locale) }}</td>
                                        <td v-for="(line, li) in result.lines" :key="li" class="mrp-table-num">{{ fmt(line.monthly[mi]) }}</td>
                                        <td class="mrp-num-blue mrp-table-num" style="font-weight: 600;">{{ fmt(result.grand_total[mi]) }}</td>
                                    </tr>
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td>{{ t('TOTAL') }}</td>
                                        <td v-for="(line, li) in result.lines" :key="li" class="mrp-table-num">{{ fmt(line.annual) }}</td>
                                        <td class="mrp-num-blue mrp-table-num">{{ fmt(result.annual_total) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </template>

                <div v-else class="mrp-empty mrp-card">
                    <i class="ti ti-receipt-2 mrp-empty__icon" aria-hidden="true"></i>
                    <p class="mrp-empty__title">{{ t('No schedule yet') }}</p>
                    <p class="mrp-empty__sub">{{ t('Add at least one expense row on the left and click Calculate Schedule.') }}</p>
                </div>
            </div>

        </div>
    </AppLayout>
</template>

<style scoped>
.mrp-grid-2col {
    display: grid;
    grid-template-columns: minmax(320px, 400px) minmax(0, 1fr);
    gap: var(--space-5);
    align-items: start;
}
@media (max-width: 1023px) {
    .mrp-grid-2col { grid-template-columns: 1fr; }
}
</style>
