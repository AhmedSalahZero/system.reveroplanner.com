<script setup>
/**
 * CompanyUsers/Index.vue
 *
 * Lists Users/Company Admins in the active company, each row linking
 * to Edit.vue (added alongside the new create/edit UserForm — this
 * page previously had no way to reach an edit screen at all since
 * one didn't exist yet). Works the same whether viewed by a real
 * Company Admin/User, or a Super Admin who has opened this company.
 */
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    company: { type: Object, required: true },
    users: { type: Array, required: true },
    can_manage: { type: Boolean, required: true },
});

const { t } = useTranslate();

function roleLabel(role) {
    return { super_admin: t('Super Admin'), company_admin: t('Company Admin'), user: t('User') }[role] ?? role;
}
</script>

<template>
    <Head title="Company Users" />

    <AppLayout>
        <template #header>
            <div class="mrp-header-row">
                <div>
                    <p class="mrp-header-eyebrow"><bdi>{{ company.name }}</bdi></p>
                    <h1 class="mrp-header-title">{{ t('Users') }}</h1>
                    <p class="mrp-header-sub">{{ t('People with access to this company.') }}</p>
                </div>
                <div v-if="can_manage" class="mrp-header-actions">
                    <Link :href="route('company-users.create')" class="mrp-btn mrp-btn--primary">
                        + {{ t('New User') }}
                    </Link>
                </div>
            </div>
        </template>

        <div class="mrp-card" style="padding: 0; overflow: hidden;">
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--mrp-surface-alt);">
                            <th style="text-align: start; padding: 12px 16px; font-size: 12px; text-transform: uppercase; color: var(--mrp-text-muted);">{{ t('Name') }}</th>
                            <th style="text-align: start; padding: 12px 16px; font-size: 12px; text-transform: uppercase; color: var(--mrp-text-muted);">{{ t('Email') }}</th>
                            <th style="text-align: start; padding: 12px 16px; font-size: 12px; text-transform: uppercase; color: var(--mrp-text-muted);">{{ t('Role') }}</th>
                            <th style="text-align: start; padding: 12px 16px; font-size: 12px; text-transform: uppercase; color: var(--mrp-text-muted);">{{ t('Status') }}</th>
                            <th style="padding: 12px 16px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="user in users"
                            :key="user.id"
                            style="border-top: 1px solid var(--mrp-border);"
                            :style="can_manage ? 'cursor: pointer;' : ''"
                            v-on="can_manage ? { click: () => $inertia.visit(route('company-users.edit', user.id)) } : {}"
                        >
                            <td style="padding: 12px 16px; font-weight: 600;">
                                <Link v-if="can_manage" :href="route('company-users.edit', user.id)" class="mrp-row-open" @click.stop>{{ user.name }}</Link>
                                <template v-else>{{ user.name }}</template>
                            </td>
                            <td style="padding: 12px 16px; color: var(--mrp-text-secondary);">{{ user.email }}</td>
                            <td style="padding: 12px 16px;">
                                <span
                                    class="mrp-badge"
                                    :class="user.role === 'company_admin' ? 'mrp-badge--info' : 'mrp-badge--primary'"
                                >
                                    {{ roleLabel(user.role) }}
                                </span>
                            </td>
                            <td style="padding: 12px 16px;">
                                <span class="mrp-badge" :class="user.is_active ? 'mrp-badge--success' : 'mrp-badge--danger'">
                                    {{ user.is_active ? t('Active') : t('Suspended') }}
                                </span>
                            </td>
                            <td style="padding: 12px 16px; text-align: end;">
                                <Link v-if="can_manage" :href="route('company-users.edit', user.id)" class="mrp-btn mrp-btn--ghost mrp-btn--sm" @click.stop>
                                    {{ t('Edit') }}
                                </Link>
                            </td>
                        </tr>
                        <tr v-if="users.length === 0">
                            <td colspan="5" style="padding: 32px 16px; text-align: center; color: var(--mrp-text-muted);">
                                {{ t('No users yet.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
