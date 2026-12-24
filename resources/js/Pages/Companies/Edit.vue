<script setup>
/**
 * Companies/Edit.vue
 *
 * Thin wrapper around the shared CompanyForm — same component as
 * Create.vue's form, pre-filled with the existing company and
 * PUTting to companies.update. No admin-bootstrap fields here (see
 * Create.vue for why those are create-only).
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CompanyForm from '@/Pages/Companies/CompanyForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    company: { type: Object, required: true },
});

const { t } = useTranslate();

const form = useForm({
    name: props.company.name,
    trade_name: props.company.trade_name ?? '',
    legal_structure: props.company.legal_structure ?? '',
    established_year: props.company.established_year,
    tax_type: props.company.tax_type ?? '',
    currency: props.company.currency ?? '',
    fiscal_year_start: props.company.fiscal_year_start,
    registration_number: props.company.registration_number ?? '',
    tax_id: props.company.tax_id ?? '',
    subscription_start_date: props.company.subscription_start_date ?? '',
    subscription_duration_months: props.company.subscription_duration_months,
    country: props.company.country ?? '',
    city: props.company.city ?? '',
    address: props.company.address ?? '',
    phone: props.company.phone ?? '',
    email: props.company.email ?? '',
    website: props.company.website ?? '',
    notes: props.company.notes ?? '',
    status: props.company.status,
});

function submit() {
    form.put(route('companies.update', props.company.id));
}
</script>

<template>
    <Head :title="t('Edit Company')" />

    <AppLayout>
        <template #header>
            <Link :href="route('companies.index')" class="mrp-header-back">
                ← {{ t('Back to Companies') }}
            </Link>
            <p class="mrp-header-eyebrow">{{ t('Companies') }} · {{ t('Edit') }}</p>
            <h1 class="mrp-header-title">{{ t('Edit Company') }}</h1>
            <p class="mrp-header-sub"><bdi>{{ company.name }}</bdi></p>
        </template>

        <div style="max-width: 880px;">
            <CompanyForm :form="form" :is-edit="true" @submit="submit">
                <template #extra-actions>
                    <Link :href="route('companies.index')" class="mrp-btn mrp-btn--ghost">{{ t('Cancel') }}</Link>
                </template>
            </CompanyForm>
        </div>
    </AppLayout>
</template>
