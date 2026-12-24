<script setup>
/**
 * Settings/InstallmentPlans/Create.vue
 *
 * Thin wrapper around the shared PlanForm — empty useForm(), posts to
 * installment-plans.store. The right-hand preview panel calls the
 * separate preview() JSON endpoint (not an Inertia visit) so the
 * user can iterate before ever saving, same reasoning as the
 * Installment Calculator tool's calculate() button.
 */
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import PlanForm from '@/Pages/Settings/InstallmentPlans/PlanForm.vue';
import SchedulePreview from '@/Pages/Settings/InstallmentPlans/SchedulePreview.vue';
import { useTranslate } from '@/composables/useTranslate';
import { problemText } from '@/Utils/serverProblem';

const { t } = useTranslate();

const form = useForm({
    name: '',
    description: '',
    signing_pct: null,
    signing_month: 0,
    reservation_pct: null,
    reservation_month: 0,
    installment_rows: [
        { pct: null, count: null, start_month: 0, interval: 'monthly' },
    ],
    has_annual: false,
    annual_pct: null,
    annual_start_month: 12,
    annual_count: null,
    has_delivery: false,
    delivery_pct: null,
    delivery_start_month: 0,
    delivery_count: null,
    delivery_interval: 'monthly',
    has_maintenance: false,
    maintenance_pct: null,
    maintenance_start_month: 0,
    maintenance_count: null,
    maintenance_interval: 'monthly',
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
    form.post(route('installment-plans.store'));
}
</script>

<template>
    <Head :title="t('New Installment Plan')" />

    <AppLayout>
        <template #header>
            <Link :href="route('installment-plans.index')" class="mrp-header-back">
                ← {{ t('Back to Installment Plans') }}
            </Link>
            <h1 class="mrp-header-title">{{ t('New Installment Plan') }}</h1>
            <p class="mrp-header-sub">{{ t('A reusable payment-plan template you can attach to any project later.') }}</p>
        </template>

        <div class="mrp-form-side" style="--side: 480px;">
            <div>
                <PlanForm :form="form" @submit="submit" @preview="preview" />
            </div>
            <div>
                <SchedulePreview :rows="previewRows" :loading="previewLoading" :error="previewError" />
            </div>
        </div>
    </AppLayout>
</template>
