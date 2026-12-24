<script setup>
/**
 * CompanyUsers/Create.vue
 *
 * Thin wrapper around the shared UserForm — sets up an empty
 * useForm() (including password/password_confirmation, now that the
 * admin sets the password directly — see ProvisionAccountService)
 * and posts to company-users.store.
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import UserForm from '@/Pages/CompanyUsers/UserForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    company: { type: Object, required: true },
    can_set_user_limit: { type: Boolean, default: true },
});

const { t } = useTranslate();

const form = useForm({
    name: '',
    email: '',
    phone: '',
    job_title: '',
    role: 'user',
    admin_user_limit: null,
    password: '',
    password_confirmation: '',
});

function submit() {
    form.post(route('company-users.store'));
}
</script>

<template>
    <Head :title="t('New User')" />

    <AppLayout>
        <template #header>
            <Link :href="route('company-users.index')" class="mrp-header-back">
                ← {{ t('Back to :company Users', { company: company.name }) }}
            </Link>
            <h1 class="mrp-header-title">{{ t('New User') }}</h1>
            <p class="mrp-header-sub">{{ t('Adds someone to :company.', { company: company.name }) }}</p>
        </template>

        <div class="mrp-card" style="max-width: 720px;">
            <UserForm :form="form" :company="company" :can-set-limit="can_set_user_limit" @submit="submit" />
        </div>
    </AppLayout>
</template>
