<script setup>
/**
 * Components/ProblemNotice.vue
 *
 * Mounted once, over every page. Says why the last save did not go through
 * when the page itself does not: the session ended, the server broke, there
 * is no connection, or a box was refused and its message is not in view.
 * It stays until it is closed or the next thing is sent.
 */
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import { useTranslate } from '@/composables/useTranslate';
import { SESSION_ENDED, NO_CONNECTION, SERVER_BROKE, isSessionEnded, refusal } from '@/Utils/serverProblem';

const { t } = useTranslate();
const lines = ref([]);
const signIn = ref(false);

function say(list, withSignIn = false) {
    lines.value = list;
    signIn.value = withSignIn;
}

function inView(el) {
    const box = el.getBoundingClientRect();
    return box.top >= 0 && box.bottom <= window.innerHeight;
}

function onRefused(errors) {
    const messages = [...new Set(Object.values(errors ?? {}).flat().map(String))].filter(Boolean);
    // after the page has drawn its own messages
    setTimeout(() => {
        const text = document.body.textContent;
        const missing = messages.filter((m) => !text.includes(m));
        if (missing.length) return say([t('Not saved.'), ...missing]);
        const shown = [...document.querySelectorAll('.mrp-form-error')].filter((el) => messages.some((m) => el.textContent.includes(m)));
        if (shown.length && !shown.some(inView)) say([t('Not saved. Check the messages in red on this page.')]);
    });
}

const stop = [];
onMounted(() => {
    stop.push(
        router.on('start', () => say([])),
        router.on('error', (e) => onRefused(e.detail.errors)),
        // an answer that is not a page of ours; the default is a bare page in a box
        router.on('invalid', (e) => {
            const status = e.detail.response?.status;
            if (isSessionEnded(status)) { e.preventDefault(); say([t(SESSION_ENDED)], true); }
            else if (status >= 500) { e.preventDefault(); say([t(SERVER_BROKE)]); }
            else if (refusal(status)) {
                e.preventDefault();
                const saving = ['post', 'put', 'patch'].includes(e.detail.response.config?.method?.toLowerCase());
                say([...(saving ? [t('Not saved.')] : []), t(refusal(status))]);
            }
        }),
        router.on('exception', (e) => {
            if (e.detail.exception?.code !== 'ERR_NETWORK') return;
            e.preventDefault();
            say([t(NO_CONNECTION)]);
        }),
    );
});
onBeforeUnmount(() => stop.forEach((off) => off()));
</script>

<template>
    <div v-if="lines.length" class="problem-notice" role="alert" data-test="problem-notice">
        <i class="ti ti-alert-triangle" aria-hidden="true"></i>
        <div class="problem-notice__text">
            <p v-for="line in lines" :key="line">{{ line }}</p>
            <a v-if="signIn" href="/login" target="_blank" rel="noopener" data-test="sign-in-again">{{ t('Sign in again in a new tab') }}</a>
        </div>
        <button type="button" :aria-label="t('Close')" :title="t('Close')" @click="say([])"><i class="ti ti-x" aria-hidden="true"></i></button>
    </div>
</template>

<style scoped>
.problem-notice {
    position: fixed; bottom: 88px; inset-inline: 0; margin-inline: auto; width: min(560px, calc(100vw - 32px)); z-index: 10000;
    display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border-radius: var(--radius-md);
    background: var(--mrp-danger); color: #fff; font-size: 14px; line-height: 1.5; box-shadow: var(--shadow-float);
}
.problem-notice__text { flex: 1; min-width: 0; max-height: 40vh; overflow-y: auto; }
.problem-notice p { margin: 0; overflow-wrap: anywhere; }
.problem-notice a { display: inline-block; margin-top: 4px; color: #fff; font-weight: 700; text-decoration: underline; }
.problem-notice button { flex: none; min-width: 32px; min-height: 32px; border: 0; border-radius: 6px; background: rgb(255 255 255 / .16); color: #fff; cursor: pointer; }
.problem-notice :focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
@media (min-width: 1024px) { .problem-notice { bottom: 24px; } }
</style>
