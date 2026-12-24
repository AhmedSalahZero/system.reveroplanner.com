<script setup>
/**
 * Companies/CompanyForm.vue
 *
 * Shared form for both creating and editing a company — per our
 * create/edit rule, Create.vue and Edit.vue are thin wrappers around
 * this component. Ported from vero-property's Companies/CompanyForm.vue
 * (601 lines, 7 sections) with two deliberate exclusions confirmed
 * with the business owner:
 *   - Parent Company field / hierarchy — Magic ReveroPlanner companies
 *     are standalone, not holding-company structures
 *   - Module Subscriptions section — a vero-property-specific
 *     module-gating concept that doesn't apply here
 *
 * One adaptation: vero's "Company is Active" toggle wrote to an
 * `is_active` boolean. This app already had `status` enum
 * ('active'|'suspended') doing the same job since Phase 2 — the
 * toggle here writes to that instead of introducing a duplicate
 * column.
 */
import { computed } from 'vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    form: { type: Object, required: true },
    isEdit: { type: Boolean, default: false },
});

defineEmits(['submit']);

const { t } = useTranslate();

const legalStructures = [
    'S.A.E. (Joint Stock)', 'S.A.R.L. (LLC)', 'Branch', 'Holding Company',
    'Sole Proprietorship', 'Partnership', 'Cooperative', 'Other',
];

const currencies = [
    { value: 'EGP', label: 'EGP — Egyptian Pound' },
    { value: 'USD', label: 'USD — US Dollar' },
    { value: 'EUR', label: 'EUR — Euro' },
    { value: 'GBP', label: 'GBP — British Pound' },
    { value: 'SAR', label: 'SAR — Saudi Riyal' },
    { value: 'AED', label: 'AED — UAE Dirham' },
];

const months = [
    { value: '01', label: 'January' },   { value: '02', label: 'February' },
    { value: '03', label: 'March' },     { value: '04', label: 'April' },
    { value: '05', label: 'May' },       { value: '06', label: 'June' },
    { value: '07', label: 'July' },      { value: '08', label: 'August' },
    { value: '09', label: 'September' }, { value: '10', label: 'October' },
    { value: '11', label: 'November' },  { value: '12', label: 'December' },
];

const calculatedEndDate = computed(() => {
    const startDate = props.form.subscription_start_date;
    const durationMonths = Number(props.form.subscription_duration_months);

    if (!startDate || !durationMonths || durationMonths < 1) return null;

    // Same rule as the server (add months, never overflow into the next
    // month) — and built from local date parts so the time zone can't
    // shift the result by a day.
    const [y, m, d] = startDate.split('-').map(Number);
    if (!y || !m || !d) return null;

    const targetMonthIndex = (m - 1) + durationMonths;
    const endYear  = y + Math.floor(targetMonthIndex / 12);
    const endMonth = ((targetMonthIndex % 12) + 12) % 12;          // 0–11
    const lastDay  = new Date(endYear, endMonth + 1, 0).getDate();
    const endDay   = Math.min(d, lastDay);

    const pad = (n) => String(n).padStart(2, '0');
    return `${endYear}-${pad(endMonth + 1)}-${pad(endDay)}`;
});
</script>

<template>
    <div>

        <!-- ── Basic Information ─────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-building" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Basic Information') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Legal name, trade name, and structure') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-2">
                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                    <label class="mrp-form-label">{{ t('Legal Name') }} *</label>
                    <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Cairo Nile Developments S.A.E.')" />
                    <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Trade / Brand Name') }}</label>
                    <input v-model="form.trade_name" type="text" class="mrp-input" />
                    <p v-if="form.errors.trade_name" class="mrp-form-error">{{ form.errors.trade_name }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Legal Structure') }}</label>
                    <select v-model="form.legal_structure" class="mrp-input mrp-select">
                        <option value="">— {{ t('Select') }} —</option>
                        <option v-for="ls in legalStructures" :key="ls" :value="ls">{{ t(ls) }}</option>
                    </select>
                    <p v-if="form.errors.legal_structure" class="mrp-form-error">{{ form.errors.legal_structure }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Established Year') }}</label>
                    <input v-model.number="form.established_year" type="number" class="mrp-input" min="1900" max="2100" placeholder="2015" />
                    <p v-if="form.errors.established_year" class="mrp-form-error">{{ form.errors.established_year }}</p>
                </div>
            </div>
        </div>

        <!-- ── Tax Configuration ─────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-receipt-tax" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Tax Configuration') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Select the applicable tax regime for this company') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-2">
                <label class="mrp-option-card" :class="{ 'mrp-option-card--active': form.tax_type === 'corporate_income_tax' }">
                    <input type="radio" value="corporate_income_tax" v-model="form.tax_type" class="sr-only" />
                    <p class="mrp-option-card__title">{{ t('Corporate Income Tax') }}</p>
                    <p class="mrp-option-card__desc">{{ t('Standard corporate tax — applies to most companies') }}</p>
                </label>

                <label class="mrp-option-card" :class="{ 'mrp-option-card--active': form.tax_type === 'zakat' }">
                    <input type="radio" value="zakat" v-model="form.tax_type" class="sr-only" />
                    <p class="mrp-option-card__title">{{ t('Zakat') }}</p>
                    <p class="mrp-option-card__desc">{{ t('Islamic tax regime — applies to qualifying entities') }}</p>
                </label>
            </div>

            <p v-if="form.errors.tax_type" class="mrp-form-error">{{ form.errors.tax_type }}</p>
            <p v-if="!form.tax_type" class="mrp-form-hint">
                <i class="ti ti-alert-circle" aria-hidden="true"></i>
                {{ t('No tax type selected — affects tax calculation modules') }}
            </p>
        </div>

        <!-- ── Financial Settings ────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-currency-dollar" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Financial Settings') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Currency, fiscal year, and registration details') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Currency') }}</label>
                    <select v-model="form.currency" class="mrp-input mrp-select">
                        <option value="">— {{ t('Select') }} —</option>
                        <option v-for="c in currencies" :key="c.value" :value="c.value">{{ t(c.label) }}</option>
                    </select>
                    <p v-if="form.errors.currency" class="mrp-form-error">{{ form.errors.currency }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Fiscal Year Start') }}</label>
                    <select v-model="form.fiscal_year_start" class="mrp-input mrp-select">
                        <option :value="null">— {{ t('Select Month') }} —</option>
                        <option v-for="m in months" :key="m.value" :value="m.value">{{ t(m.label) }}</option>
                    </select>
                    <p v-if="form.errors.fiscal_year_start" class="mrp-form-error">{{ form.errors.fiscal_year_start }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Registration Number') }}</label>
                    <input v-model="form.registration_number" type="text" class="mrp-input" />
                    <p v-if="form.errors.registration_number" class="mrp-form-error">{{ form.errors.registration_number }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Tax ID') }}</label>
                    <input v-model="form.tax_id" type="text" class="mrp-input" />
                    <p v-if="form.errors.tax_id" class="mrp-form-error">{{ form.errors.tax_id }}</p>
                </div>
            </div>
        </div>

        <!-- ── Subscription ──────────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Subscription') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Start date and duration drive automatic end date') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Subscription Start Date') }}</label>
                    <input v-model="form.subscription_start_date" type="date" class="mrp-input" />
                    <p v-if="form.errors.subscription_start_date" class="mrp-form-error">{{ form.errors.subscription_start_date }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Subscription Duration (Months)') }}</label>
                    <input v-model.number="form.subscription_duration_months" type="number" min="1" class="mrp-input" placeholder="12" />
                    <p v-if="form.errors.subscription_duration_months" class="mrp-form-error">{{ form.errors.subscription_duration_months }}</p>
                </div>
            </div>

            <p v-if="calculatedEndDate" class="mrp-muted" style="margin-top: var(--space-3);">
                {{ t('Calculated End Date') }}: <span class="mrp-num-blue" style="font-weight: 600;">{{ calculatedEndDate }}</span>
            </p>
        </div>

        <!-- ── Contact & Location ────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-map-pin" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Contact & Location') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Address, contact details and online presence') }}</p>
                </div>
            </div>

            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Country') }}</label>
                    <input v-model="form.country" type="text" class="mrp-input" />
                    <p v-if="form.errors.country" class="mrp-form-error">{{ form.errors.country }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('City') }}</label>
                    <input v-model="form.city" type="text" class="mrp-input" />
                    <p v-if="form.errors.city" class="mrp-form-error">{{ form.errors.city }}</p>
                </div>
                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                    <label class="mrp-form-label">{{ t('Address') }}</label>
                    <input v-model="form.address" type="text" class="mrp-input" />
                    <p v-if="form.errors.address" class="mrp-form-error">{{ form.errors.address }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Phone') }}</label>
                    <input v-model="form.phone" type="text" class="mrp-input" />
                    <p v-if="form.errors.phone" class="mrp-form-error">{{ form.errors.phone }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Email') }}</label>
                    <input v-model="form.email" type="email" class="mrp-input" />
                    <p v-if="form.errors.email" class="mrp-form-error">{{ form.errors.email }}</p>
                </div>
                <div class="mrp-form-group" style="grid-column: 1 / -1;">
                    <label class="mrp-form-label">{{ t('Website') }}</label>
                    <input v-model="form.website" type="url" class="mrp-input" placeholder="https://" />
                    <p v-if="form.errors.website" class="mrp-form-error">{{ form.errors.website }}</p>
                </div>
            </div>
        </div>

        <!-- ── Notes & Status ─────────────────────────────────────── -->
        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--neutral"><i class="ti ti-notes" aria-hidden="true"></i></span>
                <div>
                    <p class="mrp-form-section__title">{{ t('Notes & Status') }}</p>
                    <p class="mrp-form-section__sub">{{ t('Internal notes and activation state') }}</p>
                </div>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Internal Notes') }}</label>
                <textarea v-model="form.notes" rows="3" class="mrp-input mrp-textarea" :placeholder="t('Any internal notes about this company…')"></textarea>
                <p v-if="form.errors.notes" class="mrp-form-error">{{ form.errors.notes }}</p>
            </div>

            <div class="mrp-form-group" style="max-width: 320px;">
                <label class="mrp-form-label">{{ t('Company Status') }}</label>
                <select v-model="form.status" class="mrp-input mrp-select">
                    <option value="active">{{ t('Active — visible to its team') }}</option>
                    <option value="suspended">{{ t('Deactivated — its users cannot log in') }}</option>
                </select>
                <p v-if="form.errors.status" class="mrp-form-error">{{ form.errors.status }}</p>
            </div>
        </div>

        <div class="mrp-form-actions">
            <slot name="extra-actions" />
            <button
                type="button"
                class="mrp-btn mrp-btn--primary"
                :disabled="form.processing"
                @click="$emit('submit')"
            >
                {{ form.processing ? t('Saving…') : (isEdit ? t('Save Changes') : t('Create Company')) }}
            </button>
        </div>

    </div>
</template>
