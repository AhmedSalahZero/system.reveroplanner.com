<script setup>
/**
 * Companies/Create.vue
 *
 * Thin wrapper around the shared CompanyForm — company fields only.
 * No admin-bootstrap fields here anymore: an earlier pass bundled a
 * "First Company Admin" section into this page, but that isn't how
 * the company gets its first admin in vero-property (or in Magic
 * ReveroPlanner's own Phase 2 design) — the Super Admin creates the
 * company here, opens it, then adds the first Company Admin from the
 * Users screen like any other user. See CompanyUsers/Create.vue.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CompanyForm from '@/Pages/Companies/CompanyForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const { t } = useTranslate();

const form = useForm({
    // Basic
    name: '',
    trade_name: '',
    legal_structure: '',
    established_year: null,
    // Tax
    tax_type: '',
    // Financial
    currency: 'EGP',
    fiscal_year_start: null,
    registration_number: '',
    tax_id: '',
    // Subscription
    subscription_start_date: '',
    subscription_duration_months: null,
    // Contact
    country: '',
    city: '',
    address: '',
    phone: '',
    email: '',
    website: '',
    // Meta
    notes: '',
    status: 'active',
});

function submit() {
    form.post(route('companies.store'));
}
</script>

<template>
    <Head :title="t('New Company')" />

    <AppLayout>
        <template #header>
            <Link :href="route('companies.index')" class="mrp-header-back">
                ← {{ t('Back to Companies') }}
            </Link>
            <p class="mrp-header-eyebrow">{{ t('Companies') }} · {{ t('New') }}</p>
            <h1 class="mrp-header-title">{{ t('New Company') }}</h1>
            <p class="mrp-header-sub">
                {{ t('Add its first Company Admin from the Users screen once created.') }}
            </p>
        </template>

        <div style="max-width: 880px;">
            <CompanyForm :form="form" @submit="submit">
                <template #extra-actions>
                    <Link :href="route('companies.index')" class="mrp-btn mrp-btn--ghost">{{ t('Cancel') }}</Link>
                </template>
            </CompanyForm>
        </div>
    </AppLayout>
</template>
