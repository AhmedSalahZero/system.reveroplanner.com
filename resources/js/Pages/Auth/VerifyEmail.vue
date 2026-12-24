<script setup>
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { useAuthStore } from '@/stores/useAuthStore';
import { useAuthTranslations } from '@/composables/useAuthTranslations';
import MrpLoginShell from '@/Components/Auth/MrpLoginShell.vue';

const props = defineProps({
    status: { type: String, default: null },
    email: { type: String, default: '' },
});

const authStore = useAuthStore();
const { t } = useAuthTranslations();
const codeLength = 6;
const digits = ref(Array(codeLength).fill(''));
const inputRefs = ref([]);

const form = useForm({
    email: props.email || '',
    code: '',
    locale: authStore.locale,
});

const resendForm = useForm({
    email: props.email || '',
    locale: authStore.locale,
});

const codeSent = computed(() => props.status === 'verification-code-sent');

watch(digits, (vals) => {
    form.code = vals.join('');
}, { deep: true });

watch(() => props.email, (val) => {
    if (val) {
        form.email = val;
        resendForm.email = val;
    }
});

function onDigitInput(index, event) {
    const value = event.target.value.replace(/\D/g, '').slice(-1);
    digits.value[index] = value;
    if (value && index < codeLength - 1) {
        inputRefs.value[index + 1]?.focus();
    }
}

function onDigitKeydown(index, event) {
    if (event.key === 'Backspace' && !digits.value[index] && index > 0) {
        inputRefs.value[index - 1]?.focus();
    }
}

function onPaste(event) {
    event.preventDefault();
    const pasted = event.clipboardData.getData('text').replace(/\D/g, '').slice(0, codeLength);
    pasted.split('').forEach((char, i) => { digits.value[i] = char; });
    inputRefs.value[Math.min(pasted.length, codeLength - 1)]?.focus();
}

function submit() {
    form.locale = authStore.locale;
    form.post(route('verification.verify-code'));
}

function resend() {
    resendForm.email = form.email;
    resendForm.locale = authStore.locale;
    resendForm.post(route('verification.resend'), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('verify_email')" />

    <MrpLoginShell
        :title="t('verify_email')"
        :subtitle="t('verify_email_check')"
        :back-href="route('login')"
        :back-label="t('back_to_sign_in')"
    >
        <div v-if="codeSent" class="mrp-login__status">
            {{ t('verify_resend_sent') }}
        </div>

        <form class="mrp-login__form" @submit.prevent="submit">
            <div class="mrp-form-group">
                <label class="mrp-login__label" for="email">{{ t('email') }}</label>
                <div class="mrp-login__input-wrap">
                    <svg class="mrp-login__input-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
                    </svg>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        class="mrp-login__input"
                        :class="{ 'mrp-login__input--error': form.errors.email }"
                        required
                        autocomplete="username"
                    />
                </div>
                <p v-if="form.errors.email" class="mrp-login__error">{{ form.errors.email }}</p>
            </div>

            <div class="mrp-form-group">
                <label class="mrp-login__label">{{ t('verification_code') }}</label>
                <div class="mrp-verify-digits" @paste="onPaste">
                    <input
                        v-for="(_, index) in digits"
                        :key="index"
                        :ref="el => inputRefs[index] = el"
                        type="text"
                        inputmode="numeric"
                        maxlength="1"
                        class="mrp-verify-digit"
                        :class="{ 'mrp-verify-digit--error': form.errors.code }"
                        :value="digits[index]"
                        @input="onDigitInput(index, $event)"
                        @keydown="onDigitKeydown(index, $event)"
                    />
                </div>
                <p v-if="form.errors.code" class="mrp-login__error">{{ form.errors.code }}</p>
            </div>

            <button
                type="submit"
                class="mrp-btn mrp-btn--primary mrp-btn--full mrp-login__submit"
                :disabled="form.processing || form.code.length < codeLength"
            >
                {{ t('verify_submit') }}
            </button>

            <div class="mrp-login__row-actions">
                <button
                    type="button"
                    class="mrp-login__link-btn"
                    :disabled="resendForm.processing || !form.email"
                    @click="resend"
                >
                    {{ t('verify_resend') }}
                </button>
                <p v-if="resendForm.errors.email" class="mrp-login__error">{{ resendForm.errors.email }}</p>
            </div>
        </form>
    </MrpLoginShell>
</template>

<style scoped>
.mrp-verify-digits {
    display: flex;
    gap: 8px;
    justify-content: center;
    margin: var(--space-2) 0;
}
.mrp-verify-digit {
    width: 44px;
    height: 52px;
    text-align: center;
    font-size: 22px;
    font-weight: var(--fw-bold);
    border: 1px solid var(--mrp-border-input);
    border-radius: var(--radius-md);
    background: var(--mrp-surface-alt);
    color: var(--mrp-text-primary);
    outline: none;
    font-family: 'Courier New', Courier, monospace;
}
.mrp-verify-digit:focus {
    border-color: var(--mrp-primary);
    box-shadow: 0 0 0 3px var(--mrp-primary-soft);
}
.mrp-verify-digit--error { border-color: var(--mrp-danger); }
</style>
