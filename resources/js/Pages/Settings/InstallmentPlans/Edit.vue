<script setup>
/**
 * Settings/InstallmentPlans/Edit.vue
 *
 * Same shape as Create.vue, seeded from the saved plan. Runs an
 * initial preview on mount so the schedule is visible immediately —
 * this is the "see the results of the installment plan collection"
 * view for a plan that already exists, not just at save time.
 */
import { onMounted, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import PlanForm from '@/Pages/Settings/InstallmentPlans/PlanForm.vue';
import SchedulePreview from '@/Pages/Settings/InstallmentPlans/SchedulePreview.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';

const props = defineProps({
    plan: { type: Object, required: true },
});

const { t } = useTranslate();

const form = useForm({
    name: props.plan.name,
    description: props.plan.description ?? '',
    signing_pct: props.plan.signing_pct,
    signing_month: props.plan.signing_month ?? 0,
    reservation_pct: props.plan.reservation_pct,
    reservation_month: props.plan.reservation_month ?? 0,
    installment_rows: props.plan.installment_rows?.length
        ? props.plan.installment_rows.map((r) => ({ ...r }))      // a copy: the form must never edit the page's own data
        : [{ pct: null, count: null, start_month: 0, interval: 'monthly' }],
    has_annual: props.plan.has_annual,
    annual_pct: props.plan.annual_pct,
    annual_start_month: props.plan.annual_start_month ?? 12,
    annual_count: props.plan.annual_count,
    has_delivery: props.plan.has_delivery,
    delivery_pct: props.plan.delivery_pct,
    delivery_start_month: props.plan.delivery_start_month ?? 0,
    delivery_count: props.plan.delivery_count,
    delivery_interval: props.plan.delivery_interval ?? 'monthly',
    has_maintenance: props.plan.has_maintenance,
    maintenance_pct: props.plan.maintenance_pct,
    maintenance_start_month: props.plan.maintenance_start_month ?? 0,
    maintenance_count: props.plan.maintenance_count,
    maintenance_interval: props.plan.maintenance_interval ?? 'monthly',
});

const previewRows = ref(null);
const previewLoading = ref(false);
const previewError = ref(null);

async function preview() {
    previewLoading.value = true;
    previewError.value = null;
    try {
        const res = await axios.post(route('installment-plans.preview'), form.data());
        if (res.data.success) {
            previewRows.value = res.data.rows;
        } else {
            previewError.value = res.data.error || t('Calculation failed');
        }
    } catch (e) {
        previewError.value = problemText(e, t);
    } finally {
        previewLoading.value = false;
    }
}

function submit() {
    form.put(route('installment-plans.update', props.plan.id));
}

onMounted(preview);
</script>

<template>
    <Head :title="t('Edit Installment Plan')" />

    <AppLayout>
        <template #header>
            <Link :href="route('installment-plans.index')" class="mrp-header-back">
                ← {{ t('Back to Installment Plans') }}
            </Link>
            <h1 class="mrp-header-title">{{ plan.name }}</h1>
            <p class="mrp-header-sub">{{ t('Edit this reusable payment-plan template.') }}</p>
        </template>

        <div class="mrp-form-side" style="--side: 480px;">
            <div>
                <PlanForm :form="form" :is-edit="true" @submit="submit" @preview="preview" />
            </div>
            <div>
                <SchedulePreview :rows="previewRows" :loading="previewLoading" :error="previewError" />
            </div>
        </div>
    </AppLayout>
</template>
