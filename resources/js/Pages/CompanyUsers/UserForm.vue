<script setup>
/**
 * CompanyUsers/UserForm.vue
 *
 * Shared form for both creating and editing a company user. Rebuilt
 * to match vero-property's real UserForm.vue after direct feedback
 * that the earlier version — invite-email-only, no password field —
 * didn't match how any of the reference apps actually work. The
 * admin creating/editing the account now sets the password directly,
 * same as vero-property.
 *
 * One adaptation from vero-property: vero's "Company" field is an
 * editable dropdown (Super Admin can create a user for any company;
 * Company Admins get it disabled, locked to their own company).
 * Magic ReveroPlanner's Users screen only ever exists inside an
 * already-opened company (see ResolveActiveCompany) — there's no
 * route here that lets you pick a different one — so this shows the
 * active company as a read-only field for everyone, rather than a
 * dropdown that would have nothing else to select from.
 */
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { useTranslate } from '@/composables/useTranslate';

const props = defineProps({
    form: { type: Object, required: true },
    company: { type: Object, required: true },
    isEdit: { type: Boolean, default: false },
    usersCreated: { type: Number, default: null },
    // Only a super admin may set how many users an admin can create.
    canSetLimit: { type: Boolean, default: true },
});

defineEmits(['submit']);

const { t } = useTranslate();

const roleDescriptions = {
    company_admin: 'Full access — can manage this company\'s projects and users.',
    user: 'Can create and manage this company\'s projects.',
};
const selectedRoleDescription = computed(() => roleDescriptions[props.form.role] ?? '');

const showPassword = ref(false);
</script>

<template>
    <div class="mrp-form-grid-2">

        <div class="mrp-form-group">
            <label class="mrp-form-label">{{ t('Full Name') }} *</label>
            <input v-model="form.name" type="text" class="mrp-input" :placeholder="t('e.g. Ahmed Hassan')" />
            <p v-if="form.errors.name" class="mrp-form-error">{{ form.errors.name }}</p>
        </div>

        <div class="mrp-form-group">
            <label class="mrp-form-label">{{ t('Email Address') }} *</label>
            <input v-model="form.email" type="email" class="mrp-input" placeholder="name@company.com" />
            <p v-if="form.errors.email" class="mrp-form-error">{{ form.errors.email }}</p>
        </div>

        <div class="mrp-form-group">
            <label class="mrp-form-label">{{ t('Job Title') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
            <input v-model="form.job_title" type="text" class="mrp-input" :placeholder="t('e.g. Financial Analyst')" />
            <p v-if="form.errors.job_title" class="mrp-form-error">{{ form.errors.job_title }}</p>
        </div>

        <div class="mrp-form-group">
            <label class="mrp-form-label">{{ t('Phone') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
            <input v-model="form.phone" type="text" class="mrp-input" placeholder="+20 10 xxxx xxxx" />
            <p v-if="form.errors.phone" class="mrp-form-error">{{ form.errors.phone }}</p>
        </div>
    </div>

    <!-- ── Company & Role ─────────────────────────────────────── -->
    <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
        <div class="mrp-form-section__header">
            <span class="mrp-form-section__icon mrp-form-section__icon--blue"><i class="ti ti-building" aria-hidden="true"></i></span>
            <div>
                <p class="mrp-form-section__title">{{ t('Company & Role') }}</p>
            </div>
        </div>

        <div class="mrp-form-grid-2">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Company') }}</label>
                <input :value="company.name" type="text" class="mrp-input" disabled style="opacity: 0.7; cursor: not-allowed;" />
            </div>

            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Role') }} *</label>
                <select v-model="form.role" class="mrp-input mrp-select">
                    <option value="user">{{ t('User') }}</option>
                    <option value="company_admin">{{ t('Company Admin') }}</option>
                </select>
                <p v-if="form.errors.role" class="mrp-form-error">{{ form.errors.role }}</p>
            </div>
        </div>

        <p v-if="selectedRoleDescription" class="mrp-form-hint" style="color: var(--mrp-blue-dark);">
            <i class="ti ti-info-circle" aria-hidden="true"></i>
            {{ t(selectedRoleDescription) }}
        </p>

        <div v-if="form.role === 'company_admin' && canSetLimit" class="mrp-form-group" style="margin-top: var(--space-4); max-width: 320px;">
            <label class="mrp-form-label">{{ t('Max Users This Admin Can Create') }} <span class="mrp-muted">({{ t('Optional') }})</span></label>
            <input v-model.number="form.admin_user_limit" type="number" min="1" class="mrp-input" :placeholder="t('Leave blank for unlimited')" />
            <p v-if="form.errors.admin_user_limit" class="mrp-form-error">{{ form.errors.admin_user_limit }}</p>
            <p v-if="isEdit && usersCreated !== null" class="mrp-form-hint">
                <i class="ti ti-users" aria-hidden="true"></i>
                {{ t('Has created :count user(s) so far.', { count: usersCreated }) }}
            </p>
        </div>
    </div>

    <!-- ── Password ───────────────────────────────────────────── -->
    <div class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
        <div class="mrp-form-section__header">
            <span class="mrp-form-section__icon"><i class="ti ti-lock" aria-hidden="true"></i></span>
            <div>
                <p class="mrp-form-section__title">{{ isEdit ? t('Reset Password') : t('Password') }}</p>
                <p v-if="isEdit" class="mrp-form-section__sub">{{ t('Leave blank to keep the current password.') }}</p>
            </div>
        </div>

        <div class="mrp-form-grid-2">
            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ isEdit ? t('New Password') : t('Password') }} {{ !isEdit ? '*' : '' }}</label>
                <div style="position: relative;">
                    <input
                        v-model="form.password"
                        :type="showPassword ? 'text' : 'password'"
                        class="mrp-input"
                        style="width: 100%; padding-inline-end: 48px;"
                        :placeholder="t('Min 8 characters')"
                    />
                    <button type="button" class="mrp-btn mrp-btn--ghost mrp-btn--sm"
                            style="position: absolute; inset-inline-end: 4px; top: 4px; padding: 0 8px; min-height: 30px;"
                            :aria-label="showPassword ? t('Hide password') : t('Show password')" @click="showPassword = !showPassword">
                        <i :class="showPassword ? 'ti ti-eye-off' : 'ti ti-eye'" aria-hidden="true"></i>
                    </button>
                </div>
                <p v-if="form.errors.password" class="mrp-form-error">{{ form.errors.password }}</p>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-form-label">{{ t('Confirm Password') }} {{ !isEdit ? '*' : '' }}</label>
                <input
                    v-model="form.password_confirmation"
                    :type="showPassword ? 'text' : 'password'"
                    class="mrp-input"
                    :placeholder="t('Repeat password')"
                />
            </div>
        </div>
    </div>

    <!-- ── Status (edit only — a brand-new account is always active) -->
    <div v-if="isEdit" class="mrp-card mrp-form-section" style="margin-top: var(--space-5);">
        <div class="mrp-form-section__header">
            <span class="mrp-form-section__icon mrp-form-section__icon--green"><i class="ti ti-shield-check" aria-hidden="true"></i></span>
            <div>
                <p class="mrp-form-section__title">{{ t('Status') }}</p>
            </div>
        </div>

        <label style="display: flex; align-items: center; gap: var(--space-3); cursor: pointer; width: fit-content;">
            <input type="checkbox" v-model="form.is_active" class="sr-only" />
            <span style="width: 40px; height: 22px; border-radius: 999px; position: relative; transition: background var(--transition-fast);"
                  :style="{ background: form.is_active ? 'var(--mrp-primary)' : 'var(--mrp-border-input)' }">
                <span style="position: absolute; top: 2px; width: 18px; height: 18px; border-radius: 999px; background: white; transition: transform var(--transition-fast);"
                      :style="{ transform: form.is_active ? 'translateX(20px)' : 'translateX(2px)' }"></span>
            </span>
            <span class="mrp-body-sm">{{ form.is_active ? t('Active — user can log in') : t('Inactive — login blocked') }}</span>
        </label>
    </div>

    <div class="mrp-form-actions">
        <Link :href="route('company-users.index')" class="mrp-btn mrp-btn--ghost">
            {{ t('Cancel') }}
        </Link>
        <button
            type="button"
            class="mrp-btn mrp-btn--primary"
            :disabled="form.processing"
            @click="$emit('submit')"
        >
            {{ form.processing ? t('Saving…') : (isEdit ? t('Save Changes') : t('Create User')) }}
        </button>
    </div>
</template>
