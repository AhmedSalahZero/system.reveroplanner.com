<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { useAuthStore } from '@/stores/useAuthStore';
import { useAuthTranslations } from '@/composables/useAuthTranslations';
import MrpLoginShell from '@/Components/Auth/MrpLoginShell.vue';
import PasswordInput from '@/Components/PasswordInput.vue';

const props = defineProps({
    email: { type: String, required: true },
    token: { type: String, required: true },
});

const authStore = useAuthStore();
const { t } = useAuthTranslations();

const form = useForm({
    token: props.token,
    email: props.email,
    password: '',
    password_confirmation: '',
    locale: authStore.locale,
});

function submit() {
    form.locale = authStore.locale;
    form.post(route('password.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head :title="t('reset_password')" />

    <MrpLoginShell
        :title="t('new_password')"
        :subtitle="t('reset_password_subtitle')"
        :back-href="route('login')"
        :back-label="t('back_to_sign_in')"
    >
        <form class="mrp-login__form" @submit.prevent="submit">
            <input type="hidden" v-model="form.token" />
            <input type="hidden" v-model="form.email" />

            <div class="mrp-form-group">
                <label class="mrp-login__label" for="password">{{ t('new_password') }}</label>
                <PasswordInput
                    id="password"
                    v-model="form.password"
                    :has-error="!!form.errors.password"
                    autocomplete="new-password"
                    required
                />
                <p v-if="form.errors.password" class="mrp-login__error">{{ form.errors.password }}</p>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-login__label" for="password_confirmation">{{ t('confirm_new_password') }}</label>
                <PasswordInput
                    id="password_confirmation"
                    v-model="form.password_confirmation"
                    :has-error="!!form.errors.password_confirmation"
                    autocomplete="new-password"
                    required
                />
                <p v-if="form.errors.password_confirmation" class="mrp-login__error">{{ form.errors.password_confirmation }}</p>
            </div>

            <button
                type="submit"
                class="mrp-btn mrp-btn--primary mrp-btn--full mrp-login__submit"
                :disabled="form.processing"
            >
                {{ t('reset_password') }}
            </button>
        </form>
    </MrpLoginShell>
</template>
