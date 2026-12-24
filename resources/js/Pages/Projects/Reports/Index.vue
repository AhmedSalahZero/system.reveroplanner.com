<script setup>
/**
 * Projects/Reports/Index.vue
 *
 * Reports — the whole study in one Excel file: Funding, Project Cash Flow, Project Results, Income Statement,
 * Balance Sheet and Valuation, one sheet each. The user chooses how to show the periods (Monthly / Quarterly /
 * Annually, calendar years), the language (English, or Arabic as a right-to-left workbook) and how the interest
 * during construction is treated (as in the Income Statement). The file is built on the server.
 * The PDF report comes next.
 */
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    locale: { type: String, default: 'en' },
    fundingSaved: { type: Boolean, default: false },
    sectionStatus: { type: Object, default: () => ({}) },
});

const { t } = useTranslate();

const view = ref('annual');
const lang = ref(props.locale === 'ar' ? 'ar' : 'en');
const interest = ref('capitalise');

const VIEWS = [
    { key: 'monthly', label: 'Monthly' },
    { key: 'quarterly', label: 'Quarterly' },
    { key: 'annual', label: 'Annually' },
];
const LANGS = [
    { key: 'en', label: 'English' },
    { key: 'ar', label: 'العربية' },
];
const INTEREST = [
    { key: 'capitalise', label: 'Add to the cost of the units' },
    { key: 'expense', label: 'Charge it as finance cost' },
];
const SHEETS = [
    { icon: 'ti-building-bank', label: 'Funding', note: 'The need, the equity, the loan and the cushion' },
    { icon: 'ti-cash', label: 'Project Cash Flow', note: 'Cash in and out, financing, cash in the bank' },
    { icon: 'ti-report-money', label: 'Project Results', note: 'Revenue, cost, expenses, profit' },
    { icon: 'ti-file-invoice', label: 'Income Statement', note: 'Revenue at delivery, cost of sales, tax' },
    { icon: 'ti-scale', label: 'Balance Sheet', note: 'Assets, liabilities, equity, with a balance check for every period' },
    { icon: 'ti-chart-infographic', label: 'Valuation', note: 'Cash flow to the owners, NPV and IRR' },
];

const href = computed(() => {
    const q = new URLSearchParams({ view: view.value, lang: lang.value, interest: interest.value });
    return route('projects.reports.excel', props.project.id) + '?' + q.toString();
});
</script>

<template>
    <Head :title="t('Reports')" />

    <AppLayout>
        <template #header>
            <Link :href="route('projects.edit', project.id)" class="mrp-header-back">
                ← {{ project.name }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Reports') }}</h1>
            <p class="mrp-header-sub">{{ t('Take the whole study out as one Excel file, to keep, print or send.') }}</p>
        </template>

        <ProjectNav :project="project" active="reports" :section-status="sectionStatus" />

        <div v-if="!fundingSaved" class="mrp-alert mrp-alert--info rp-alert" data-test="funding-note">
            <i class="ti ti-info-circle mrp-alert__icon" aria-hidden="true"></i>
            <div class="mrp-alert__body">
                <p class="mrp-alert__message">{{ t('The funding is not saved yet, so the standard split is used. Choose your equity and loan first.') }}</p>
                <Link :href="route('projects.funding.edit', project.id)" class="mrp-link-btn">{{ t('Go to Funding') }} →</Link>
            </div>
        </div>

        <div class="rp-grid">
            <div class="mrp-card rp-card" data-test="card-options">
                <p class="mrp-form-section__title">{{ t('Excel report') }}</p>

                <p class="mrp-form-label rp-label">{{ t('Show the periods') }}</p>
                <div class="rp-choices" role="group" :aria-label="t('Show the periods')">
                    <button
                        v-for="v in VIEWS" :key="v.key" type="button" class="mrp-btn mrp-btn--sm" :class="view === v.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'view-' + v.key" :aria-pressed="view === v.key" @click="view = v.key"
                    >{{ t(v.label) }}</button>
                </div>
                <p class="mrp-body-sm rp-note">{{ t('Years are calendar years.') }}</p>

                <p class="mrp-form-label rp-label">{{ t('Language of the file') }}</p>
                <div class="rp-choices" role="group" :aria-label="t('Language of the file')">
                    <button
                        v-for="l in LANGS" :key="l.key" type="button" class="mrp-btn mrp-btn--sm" :class="lang === l.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'lang-' + l.key" :aria-pressed="lang === l.key" @click="lang = l.key"
                    >{{ l.label }}</button>
                </div>
                <p class="mrp-body-sm rp-note">{{ t('The Arabic file is a right-to-left workbook.') }}</p>

                <p class="mrp-form-label rp-label">{{ t('Interest during construction') }}</p>
                <div class="rp-choices" role="group" :aria-label="t('Interest during construction')">
                    <button
                        v-for="i in INTEREST" :key="i.key" type="button" class="mrp-btn mrp-btn--sm" :class="interest === i.key ? 'mrp-btn--primary' : 'mrp-btn--outline'"
                        :data-test="'interest-' + i.key" :aria-pressed="interest === i.key" @click="interest = i.key"
                    >{{ t(i.label) }}</button>
                </div>
                <p class="mrp-body-sm rp-note">{{ t('The same choice as in the Income Statement and the Balance Sheet.') }}</p>

                <a :href="href" class="mrp-btn mrp-btn--primary rp-download" data-test="download" download>
                    <i class="ti ti-download" aria-hidden="true"></i> {{ t('Download the Excel file') }}
                </a>
                <p class="mrp-body-sm rp-note" data-test="wait-note">{{ t('A big study can take a few seconds to prepare.') }}</p>
            </div>

            <div class="mrp-card rp-card" data-test="card-sheets">
                <p class="mrp-form-section__title">{{ t('What is in the file') }}</p>
                <ul class="rp-sheets">
                    <li v-for="(s, i) in SHEETS" :key="s.label" class="rp-sheet" data-test="sheet">
                        <span class="rp-sheet__icon"><i class="ti" :class="s.icon" aria-hidden="true"></i></span>
                        <span>
                            <strong>{{ i + 1 }}. {{ t(s.label) }}</strong>
                            <span class="mrp-body-sm rp-note rp-block">{{ t(s.note) }}</span>
                        </span>
                    </li>
                </ul>
            </div>
        </div>

        <div class="mrp-card rp-card rp-soon" data-test="card-pdf">
            <i class="ti ti-file-type-pdf rp-soon__icon" aria-hidden="true"></i>
            <div>
                <p class="mrp-form-section__title">{{ t('PDF report') }}</p>
                <p class="mrp-body-sm rp-note">{{ t('Coming next: the same statements as a printable PDF, in English and Arabic.') }}</p>
            </div>
        </div>
    </AppLayout>
</template>

<style scoped>
.rp-alert { margin-bottom: var(--space-4); }
.rp-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-4); margin-bottom: var(--space-4); }
.rp-card { padding: var(--space-4); }
.rp-label { margin: var(--space-4) 0 var(--space-2); }
.rp-choices { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.rp-note { color: var(--mrp-text-secondary); margin: var(--space-1) 0; }
.rp-block { display: block; }
.rp-download { margin-top: var(--space-5); display: inline-flex; align-items: center; gap: var(--space-2); text-decoration: none; }
.rp-sheets { list-style: none; margin: var(--space-3) 0 0; padding: 0; display: grid; gap: var(--space-3); }
.rp-sheet { display: flex; gap: var(--space-3); align-items: flex-start; padding: var(--space-3); border: 1px solid var(--mrp-border); border-radius: var(--radius-lg); background: var(--mrp-surface-alt); }
.rp-sheet__icon { display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border-radius: 999px; background: color-mix(in srgb, var(--mrp-primary) 12%, transparent); color: var(--mrp-primary); font-size: 1.15rem; flex: none; }
.rp-soon { display: flex; gap: var(--space-4); align-items: center; opacity: 0.85; }
.rp-soon__icon { font-size: 2rem; color: var(--mrp-text-muted); }

@media (max-width: 900px) { .rp-grid { grid-template-columns: minmax(0, 1fr); } }
</style>
