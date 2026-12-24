<script setup>
/**
 * Projects/Form.vue
 *
 * Project Information — the first page of a Feasibility Study.
 * ONE file serves both create and edit (no separate Create/Edit
 * wrappers), matching the "no need for three files" rule. `project`
 * prop is null when creating.
 *
 * Plan End Month is computed live, client-side, mirroring
 * ProjectController::validated()'s exact formula (start + duration
 * - 1 month, inclusive) — never a separate editable field, matching
 * the "(auto)" pattern from the reference image and the "everything
 * shifts from one anchor" rule from the workflow discussion.
 *
 * Tax & Payroll Rates are per-project (confirmed explicitly) — plain
 * fields on this same form, not a separate Settings page. The first
 * rate's label switches between "Corporate Tax" and "Zakat" based on
 * the company's own tax_type, set when the Super Admin created it.
 */
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';
import { monthAndYear } from '@/Utils/dateOffset';

const props = defineProps({
    project: { type: Object, default: null },
    countries: { type: Array, required: true },
    company: { type: Object, required: true },
    sectionStatus: { type: Object, default: () => ({}) },
    lock: { type: Object, default: () => ({ hasData: false }) },
});

const { t, locale } = useTranslate();
const isEdit = !!props.project;

const CURRENCIES = ['EGP', 'USD', 'EUR', 'SAR', 'AED', 'QAR'];
const PROJECT_TYPES = [
    { value: 'residential', label: 'Residential' },
    { value: 'commercial', label: 'Commercial' },
    { value: 'administrative', label: 'Administrative' },
    { value: 'medical', label: 'Medical' },
];
const SETUP_TYPES = [
    { value: 'single_building', label: 'Single Building', hint: 'One building, one land parcel.' },
    { value: 'multi_building', label: 'Multi-Buildings', hint: 'Several buildings, same use, one land parcel.' },
    { value: 'compound', label: 'Compound', hint: 'Phased, master-planned, may include villas.' },
    { value: 'complex', label: 'Complex', hint: 'Mixed-use small buildings — gas stations, cafés, kiosks.' },
];

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const form = useForm({
    name: props.project?.name ?? '',
    currency: props.project?.currency ?? 'EGP',
    country_id: props.project?.country_id ?? null,
    state_id: props.project?.state_id ?? null,
    city_id: props.project?.city_id ?? null,
    location: props.project?.location ?? '',
    project_types: props.project?.project_types ?? [],
    setup_type: props.project?.setup_type ?? 'single_building',
    start_month: props.project?.start_month ?? '',
    duration_years: props.project?.duration_years ?? 1.5,
    corporate_tax_rate: props.project?.corporate_tax_rate ?? null,
    tax_payment_month: props.project?.tax_payment_month ?? 4,
    salary_tax_rate: props.project?.salary_tax_rate ?? null,
    social_insurance_rate: props.project?.social_insurance_rate ?? null,
});

const setupLocked = computed(() => !!props.lock?.hasData);

const corporateTaxLabel = computed(() => (
    props.company.tax_type === 'zakat' ? t('Zakat %') : t('Corporate Tax %')
));

// ── Region/Province depends on Country; City depends on Region ────
// Cities belong to States (Regions/Provinces), not directly to
// Countries — so the chain is Country → State → City, three levels,
// not a shortcut straight from Country to City.
const states = ref(props.project?.state ? [props.project.state] : []);
const statesLoading = ref(false);
const cities = ref(props.project?.city ? [props.project.city] : []);
const citiesLoading = ref(false);
const placesProblem = ref('');

async function loadStates(countryId, keepState = false) {
    if (!keepState) { form.state_id = null; form.city_id = null; cities.value = []; }
    if (!countryId) { states.value = []; return; }

    statesLoading.value = true;
    try {
        const res = await axios.get(route('countries.states', countryId));
        states.value = res.data.states;
        placesProblem.value = '';
    } catch (e) {
        placesProblem.value = problemText(e, t);
    } finally {
        statesLoading.value = false;
    }
}

async function loadCities(stateId, keepCity = false) {
    if (!keepCity) form.city_id = null;
    if (!stateId) { cities.value = []; return; }

    citiesLoading.value = true;
    try {
        const res = await axios.get(route('states.cities', stateId));
        cities.value = res.data.cities;
        placesProblem.value = '';
    } catch (e) {
        placesProblem.value = problemText(e, t);
    } finally {
        citiesLoading.value = false;
    }
}

if (props.project?.country_id) {
    loadStates(props.project.country_id, true);
}
if (props.project?.state_id) {
    loadCities(props.project.state_id, true);
}

watch(() => form.country_id, (val, oldVal) => {
    if (val !== oldVal) loadStates(val);
});
watch(() => form.state_id, (val, oldVal) => {
    if (val !== oldVal) loadCities(val);
});

// ── Plan End Month — live, client-side, mirrors the backend formula
const endMonth = computed(() => {
    if (!form.start_month || !form.duration_years) return null;

    const months = Math.round(Number(form.duration_years) * 12);
    if (months <= 0) return null;

    const [y, m] = form.start_month.split('-').map(Number);
    const total = (y * 12 + (m - 1)) + (months - 1);
    const endY = Math.floor(total / 12);
    const endM = (total % 12) + 1;

    return `${endY}-${String(endM).padStart(2, '0')}`;
});

function monthLabel(ym) {
    return monthAndYear(ym, locale.value, true);
}

function submit() {
    // a new duration does not move what was already planned month by month
    if (isEdit && props.lock?.hasData && Number(form.duration_years) !== Number(props.project.duration_years)
        && !window.confirm(t('You changed the duration of a study that has data. Plans entered for the old duration may need checking. Save anyway?'))) {
        return;
    }
    if (isEdit) {
        form.put(route('projects.update', props.project.id));
    } else {
        form.post(route('projects.store'));
    }
}
</script>

<template>
    <Head :title="isEdit ? t('Edit Project') : t('New Project')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.index')" class="mrp-header-back">
                ← {{ t('Back to Projects') }}
            </Link>
            <h1 class="mrp-header-title">{{ isEdit ? project.name : t('New Project') }}</h1>
            <p class="mrp-header-sub">{{ t('Project Information') }}</p>
        </template>

        <ProjectNav v-if="isEdit" :project="project" active="study_info" :section-status="sectionStatus" />

        <div class="mrp-card mrp-form-section">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-building-skyscraper" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Plan Info') }}</p>
            </div>

            <div class="mrp-form-grid-2">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Plan Name') }} *</label>
                    <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Sheraton Plus Compound')" />
                    <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Currency') }} *</label>
                    <select v-model="form.currency" class="mrp-input mrp-select">
                        <option v-for="c in CURRENCIES" :key="c" :value="c">{{ c }}</option>
                    </select>
                    <p v-if="form.errors.currency" class="mrp-form-error">{{ form.errors.currency }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Country') }}</label>
                    <select v-model="form.country_id" class="mrp-input mrp-select">
                        <option :value="null">{{ t('Select a country') }}</option>
                        <option v-for="c in countries" :key="c.id" :value="c.id">{{ c.name_en }}</option>
                    </select>
                    <p v-if="form.errors.country_id" class="mrp-form-error">{{ form.errors.country_id }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Region/Province') }}</label>
                    <select v-model="form.state_id" class="mrp-input mrp-select" :disabled="!form.country_id || statesLoading">
                        <option :value="null">{{ statesLoading ? t('Loading…') : t('Select a region') }}</option>
                        <option v-for="s in states" :key="s.id" :value="s.id">{{ s.name_en }}</option>
                    </select>
                    <p v-if="placesProblem" class="mrp-form-error" data-test="places-problem">{{ placesProblem }}</p>
                    <p v-if="form.errors.state_id" class="mrp-form-error">{{ form.errors.state_id }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('City') }}</label>
                    <select v-model="form.city_id" class="mrp-input mrp-select" :disabled="!form.state_id || citiesLoading">
                        <option :value="null">{{ citiesLoading ? t('Loading…') : t('Select a city') }}</option>
                        <option v-for="c in cities" :key="c.id" :value="c.id">{{ c.name_en }}</option>
                    </select>
                    <p v-if="form.errors.city_id" class="mrp-form-error">{{ form.errors.city_id }}</p>
                </div>

                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Location') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
                    <input v-model="form.location" type="text" class="mrp-input" :placeholder="t('e.g. Fifth Settlement, near the American University')" />
                    <p v-if="form.errors.location" class="mrp-form-error">{{ form.errors.location }}</p>
                </div>

                <div class="mrp-form-group" style="grid-column: 1 / -1; margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Project Type') }} *</label>
                    <div style="display: flex; gap: var(--space-4); flex-wrap: wrap; margin-top: var(--space-2);">
                        <label v-for="pt in PROJECT_TYPES" :key="pt.value" style="display: flex; align-items: center; gap: var(--space-2); cursor: pointer;">
                            <input type="checkbox" :value="pt.value" v-model="form.project_types" />
                            <span>{{ t(pt.label) }}</span>
                        </label>
                    </div>
                    <p v-if="form.errors.project_types" class="mrp-form-error">{{ form.errors.project_types }}</p>
                </div>
            </div>
        </div>

        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon"><i class="ti ti-stack-2" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Project Set-up') }}</p>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-3);">
                <label
                    v-for="st in SETUP_TYPES" :key="st.value"
                    class="mrp-card"
                    style="margin: 0; cursor: pointer; padding: var(--space-3);"
                    :style="form.setup_type === st.value ? 'border-color: var(--mrp-primary); box-shadow: 0 0 0 2px var(--mrp-primary-soft);' : ''"
                >
                    <div style="display: flex; align-items: center; gap: var(--space-2);">
                        <input type="radio" :value="st.value" v-model="form.setup_type" :disabled="setupLocked && st.value !== props.project.setup_type" />
                        <span style="font-weight: var(--fw-semibold);">{{ t(st.label) }}</span>
                    </div>
                    <p class="mrp-body-sm mrp-muted" style="margin: var(--space-1) 0 0 22px;">{{ t(st.hint) }}</p>
                </label>
            </div>
            <p v-if="setupLocked" class="mrp-body-sm mrp-muted" style="margin-top: var(--space-2);" data-test="setup-locked">
                <i class="ti ti-lock" aria-hidden="true"></i> {{ t('The set-up type is locked because data has been entered in this study.') }}
            </p>
            <p v-if="form.errors.setup_type" class="mrp-form-error">{{ form.errors.setup_type }}</p>
        </div>

        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--amber"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Timeline') }}</p>
            </div>
            <div class="mrp-form-grid-3">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Plan Start Month') }} *</label>
                    <input v-model="form.start_month" type="month" class="mrp-input" />
                    <p v-if="form.errors.start_month" class="mrp-form-error">{{ form.errors.start_month }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Duration (years)') }} *</label>
                    <input v-model.number="form.duration_years" type="number" step="0.1" min="0.1" max="50" class="mrp-input" placeholder="1.5" />
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">{{ t('Decimals allowed — e.g. 1.5 for an 18-month single building.') }}</p>
                    <p v-if="form.errors.duration_years" class="mrp-form-error" data-test="duration-error">{{ form.errors.duration_years }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Plan End Month') }} <span class="mrp-muted">({{ t('auto') }})</span></label>
                    <div class="mrp-input" style="display: flex; align-items: center; color: var(--mrp-primary); font-weight: 600; background: var(--mrp-surface-alt);">
                        <i class="ti ti-lock" style="margin-inline-end: var(--space-2); font-size: 14px; color: var(--mrp-text-muted);" aria-hidden="true"></i>
                        {{ endMonth ? monthLabel(endMonth) : '—' }}
                    </div>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">{{ t('Recalculates automatically if you change the start date or duration later — nothing downstream needs re-entering.') }}</p>
                </div>
            </div>
        </div>

        <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
            <div class="mrp-form-section__header">
                <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-receipt-tax" aria-hidden="true"></i></span>
                <p class="mrp-form-section__title">{{ t('Tax & Payroll Rates') }}</p>
            </div>
            <div class="mrp-form-grid-3">
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ corporateTaxLabel }}</label>
                    <input v-model.number="form.corporate_tax_rate" type="number" step="0.01" class="mrp-input" placeholder="22.50" />
                    <p v-if="form.errors.corporate_tax_rate" class="mrp-form-error">{{ form.errors.corporate_tax_rate }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Tax payment month') }}</label>
                    <select v-model.number="form.tax_payment_month" class="mrp-input" data-test="tax-month">
                        <option v-for="(name, i) in MONTHS" :key="name" :value="i + 1">{{ i + 1 }} — {{ t(name) }}</option>
                    </select>
                    <p class="mrp-body-sm mrp-muted" style="margin-top: var(--space-1);">{{ t('The tax of one year is paid in this month of the next year.') }}</p>
                    <p v-if="form.errors.tax_payment_month" class="mrp-form-error">{{ form.errors.tax_payment_month }}</p>
                </div>
                <div class="mrp-form-group">
                    <label class="mrp-form-label">{{ t('Salary Tax Rate %') }}</label>
                    <input v-model.number="form.salary_tax_rate" type="number" step="0.01" class="mrp-input" placeholder="20.00" />
                    <p v-if="form.errors.salary_tax_rate" class="mrp-form-error">{{ form.errors.salary_tax_rate }}</p>
                </div>
                <div class="mrp-form-group" style="margin-bottom: 0;">
                    <label class="mrp-form-label">{{ t('Social Insurance Rate %') }}</label>
                    <input v-model.number="form.social_insurance_rate" type="number" step="0.01" class="mrp-input" placeholder="12.00" />
                    <p v-if="form.errors.social_insurance_rate" class="mrp-form-error">{{ form.errors.social_insurance_rate }}</p>
                </div>
            </div>
        </div>

        <div style="display: flex; gap: var(--space-3); margin-top: var(--space-5);">
            <button type="button" class="mrp-btn mrp-btn--primary" :disabled="form.processing" @click="submit">
                {{ form.processing ? t('Saving…') : (isEdit ? t('Save and Next') : t('Create Project')) }}
            </button>
        </div>
    </AppLayout>
</template>
