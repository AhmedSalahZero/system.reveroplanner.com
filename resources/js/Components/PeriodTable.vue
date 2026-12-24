<script setup>
/**
 * A schedule or collections table of the Sales Plan or the Rent Plan: what to show (whole study, a phase,
 * one sales plan), monthly or yearly, and the same table as an Excel file. The figures come from the server.
 */
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { fmt } from '@/Utils/salesPlan';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    project: { type: Object, required: true },
    table: { type: Object, required: true },
    base: { type: String, required: true },         // 'sales-plan' or 'rent-plan'
    report: { type: String, required: true },       // 'schedule' or 'collections'
    note: { type: String, default: '' },
});

const { t, locale } = useTranslate();

const HEADINGS = {
    units: 'Units sold', area: 'Area sold m²', value: 'Sales value',
    down: 'Down payments', installments: 'Instalments', delivery: 'Delivery payments', maintenance: 'Maintenance', collected: 'Total collected',
    units_leased: 'Units leased at period end', area_leased: 'Area leased m²', earned: 'Rent earned',
    received: 'Rent received', deposit_in: 'Insurance received', deposit_out: 'Insurance paid back', net: 'Net cash received',
};

const query = (change) => ({ scope: props.table.scope, view: props.table.view, ...change });
function show(change) {
    router.get(route(`projects.${props.base}.${props.report}`, props.project.id), query(change), { preserveScroll: true, preserveState: true });
}
const excelHref = computed(() => route(`projects.${props.base}.excel`, {
    project: props.project.id, report: props.report, ...query({ lang: locale?.value === 'ar' ? 'ar' : 'en' }),
}));
const cell = (v) => (v === null || v === undefined ? '' : fmt(v));
</script>

<template>
    <section class="mrp-card">
        <div class="ls-filters">
            <select :value="table.scope" class="mrp-input mrp-select" :aria-label="t('Show')" data-test="scope" @change="show({ scope: $event.target.value })">
                <option v-for="s in table.scopes" :key="s.value" :value="s.value">{{ s.label ?? t('Whole study') }}</option>
            </select>
            <button v-for="v in ['monthly', 'yearly']" :key="v" type="button" class="mrp-btn" :class="table.view === v ? 'mrp-btn--primary' : 'mrp-btn--outline'" :aria-pressed="table.view === v" :data-test="`view-${v}`" @click="show({ view: v })">
                {{ v === 'monthly' ? t('Monthly') : t('Yearly') }}
            </button>
            <a :href="excelHref" class="mrp-btn mrp-btn--outline ls-filters__end" data-test="excel" download><i class="ti ti-file-spreadsheet" aria-hidden="true"></i> {{ t('Download to Excel') }}</a>
        </div>

        <p v-if="table.rows.length === 0" class="ls-empty-cell" data-test="nothing">{{ t('Nothing to show yet. Save the plan first.') }}</p>
        <div v-else class="mrp-table-wrap">
            <div class="mrp-table-scroll">
                <table class="mrp-table" data-test="period-table">
                    <thead><tr>
                        <th>{{ table.view === 'monthly' ? t('Month') : t('Year') }}</th>
                        <th v-for="c in table.columns" :key="c" class="ls-num">{{ t(HEADINGS[c]) }}</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="r in table.rows" :key="r.period" data-test="period-row">
                            <td><strong>{{ r.period }}</strong></td>
                            <td v-for="c in table.columns" :key="c" class="ls-num">{{ cell(r.values[c]) }}</td>
                        </tr>
                    </tbody>
                    <tfoot><tr data-test="period-total">
                        <td><strong>{{ t('Total') }}</strong></td>
                        <td v-for="c in table.columns" :key="c" class="ls-num"><strong>{{ cell(table.total[c]) }}</strong></td>
                    </tr></tfoot>
                </table>
            </div>
        </div>
        <p v-if="note" class="mrp-body-sm" style="margin-bottom: 0;">{{ note }}</p>
    </section>
</template>
