<script setup>
/**
 * Tools/PriceTest/Index.vue
 *
 * "If I sell for X cash, and the buyer picks this saved installment
 * plan, and I assume this annual rate — what should I actually
 * charge?" Backed by InstallmentPricingEngine::recommendedPrice(),
 * which PV-solves the nominal price so the installment cash flows,
 * discounted at the given rate, equal the cash price. See that
 * class's docblock for the important caveat about project-level IRR.
 */
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';

const props = defineProps({
    plans: { type: Array, required: true },
});

const { t } = useTranslate();

const form = ref({
    plan_id: props.plans[0]?.id ?? null,
    cash_price: null,
    annual_rate: 12,
});

const result = ref(null);
const loading = ref(false);
const error = ref(null);

const DUE_TYPE_LABELS = {
    signing: 'Signing', reservation: 'Reservation', installment: 'Installment',
    annual: 'Annual', delivery: 'Delivery', maintenance: 'Maintenance',
};
const DUE_TYPE_BADGE = {
    signing: 'mrp-badge--info', reservation: 'mrp-badge--info', installment: 'mrp-badge--primary',
    annual: 'mrp-badge--warning', delivery: 'mrp-badge--success', maintenance: 'mrp-badge--danger',
};

function fmt(val) {
    return Number(val ?? 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

async function calculate() {
    loading.value = true;
    error.value = null;
    result.value = null;
    try {
        const res = await axios.post(route('price-test.calculate'), form.value);
        if (res.data.success) {
            result.value = res.data;
        } else {
            error.value = res.data.error || t('Calculation failed');
        }
    } catch (e) {
        error.value = problemText(e, t);
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <Head :title="t('Price Test')" />

    <AppLayout>
        <template #header>
            <p class="mrp-header-eyebrow">{{ t('Tools') }}</p>
            <h1 class="mrp-header-title">{{ t('Price Test') }}</h1>
            <p class="mrp-header-sub">{{ t('Cash price + an installment plan + an assumed rate — get the price/m² you should actually charge.') }}</p>
        </template>

        <div v-if="plans.length === 0" class="mrp-empty mrp-card">
            <i class="ti ti-calendar-time mrp-empty__icon" aria-hidden="true"></i>
            <p class="mrp-empty__title">{{ t('No installment plans yet') }}</p>
            <p class="mrp-empty__sub">{{ t('Create one under Settings → Installment Plans first.') }}</p>
        </div>

        <div v-else class="mrp-form-side">

            <!-- ══════════════ LEFT — Input Panel ══════════════ -->
            <div class="mrp-card mrp-form-section">
                <div class="mrp-form-section__header">
                    <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-tag" aria-hidden="true"></i></span>
                    <p class="mrp-form-section__title">{{ t('Inputs') }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Cash Price') }}</label>
                    <input v-model.number="form.cash_price" type="number" step="0.01" class="mrp-input" placeholder="0" />
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Installment Plan') }}</label>
                    <select v-model="form.plan_id" class="mrp-input mrp-select">
                        <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select>
                </div>

                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Annual Rate (%)') }}</label>
                    <input v-model.number="form.annual_rate" type="number" step="0.01" class="mrp-input" placeholder="12" />
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">
                        {{ t('The rate the installment cash flows are discounted at to stay PV-equal to the cash price.') }}
                    </p>
                </div>

                <button type="button" class="mrp-btn mrp-btn--primary mrp-btn--full" style="margin-top: var(--space-5);" :disabled="loading" @click="calculate">
                    {{ loading ? t('Calculating…') : t('Calculate Recommended Price') }}
                </button>

                <div v-if="error" class="mrp-alert mrp-alert--danger" style="margin-top: var(--space-4);">
                    <i class="ti ti-alert-circle mrp-alert__icon" aria-hidden="true"></i>
                    <span class="mrp-alert__message">{{ error }}</span>
                </div>
            </div>

            <!-- ══════════════ RIGHT — Results ══════════════ -->
            <div>
                <template v-if="result">
                    <div class="mrp-kpi-row-4" style="margin-bottom: var(--space-4);">
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Cash Price') }}</p>
                            <p class="mrp-num" style="font-size: 22px; font-weight: 700;">{{ fmt(result.cash_price) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Recommended Price') }}</p>
                            <p class="mrp-num-blue" style="font-size: 22px; font-weight: 700;">{{ fmt(result.pricing.recommended_price) }}</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('Uplift') }}</p>
                            <p class="mrp-num-green" style="font-size: 22px; font-weight: 700;">+{{ fmt(result.pricing.uplift_pct) }}%</p>
                        </div>
                        <div class="mrp-card">
                            <p class="mrp-body-sm mrp-muted">{{ t('PV Factor') }}</p>
                            <p class="mrp-num" style="font-size: 22px; font-weight: 700;">{{ result.pricing.pv_factor }}</p>
                        </div>
                    </div>

                    <div class="mrp-table-wrap">
                        <div class="mrp-table-scroll">
                            <table class="mrp-table">
                                <thead>
                                    <tr>
                                        <th>{{ t('Type') }}</th>
                                        <th>{{ t('Month') }}</th>
                                        <th class="mrp-table-num">{{ t('Amount') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(row, i) in result.rows" :key="i">
                                        <td><span class="mrp-badge" :class="DUE_TYPE_BADGE[row.due_type]">{{ t(DUE_TYPE_LABELS[row.due_type] ?? row.due_type) }}</span></td>
                                        <td style="color: var(--mrp-text-secondary);">{{ t('Month :n', { n: row.month }) }}</td>
                                        <td class="mrp-num mrp-table-num" style="font-weight: 600;">{{ fmt(row.amount) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>

                <div v-else class="mrp-empty mrp-card">
                    <i class="ti ti-tag mrp-empty__icon" aria-hidden="true"></i>
                    <p class="mrp-empty__title">{{ t('No result yet') }}</p>
                    <p class="mrp-empty__sub">{{ t('Fill in the inputs on the left and click Calculate.') }}</p>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
