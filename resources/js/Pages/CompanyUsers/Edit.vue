<script setup>
/**
 * CompanyUsers/Edit.vue
 *
 * Thin wrapper around the shared UserForm — pre-filled with the
 * existing user, PUTs to company-users.update. password/
 * password_confirmation start empty; the backend only changes the
 * password if one was actually typed (see CompanyUserController::update).
 */
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import UserForm from '@/Pages/CompanyUsers/UserForm.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    company: { type: Object, required: true },
    user: { type: Object, required: true },
    can_set_user_limit: { type: Boolean, default: true },
});

const { t } = useTranslate();

const form = useForm({
    name: props.user.name,
    email: props.user.email,
    phone: props.user.phone ?? '',
    job_title: props.user.job_title ?? '',
    role: props.user.role,
    is_active: props.user.is_active,
    admin_user_limit: props.user.admin_user_limit ?? null,
    password: '',
    password_confirmation: '',
});

function submit() {
    form.put(route('company-users.update', props.user.id));
}
</script>

<template>
    <Head :title="t('Edit User')" />

    <AppLayout>
        <template #header>
            <Link :href="route('company-users.index')" class="mrp-header-back">
                ← {{ t('Back to :company Users', { company: company.name }) }}
            </Link>
            <h1 class="mrp-header-title">{{ t('Edit User') }}</h1>
            <p class="mrp-header-sub">{{ user.name }} — {{ company.name }}</p>
        </template>

        <div class="mrp-card" style="max-width: 720px;">
            <UserForm :form="form" :company="company" :is-edit="true" :users-created="user.users_created" :can-set-limit="can_set_user_limit" @submit="submit" />
        </div>
    </AppLayout>
</template>
