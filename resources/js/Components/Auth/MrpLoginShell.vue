<script setup>
import { computed, onMounted } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { useAuthStore } from '@/stores/useAuthStore';

defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    backHref: { type: String, default: null },
    backLabel: { type: String, default: '' },
});

const authStore = useAuthStore();
const isRtl = computed(() => authStore.isRtl);
const locale = computed(() => authStore.locale);
const isDark = computed(() => authStore.isDark);

function toggleTheme() {
    authStore.setThemeLocal(authStore.theme === 'navy' ? 'dark' : 'navy');
}

function toggleLocale() {
    const next = locale.value === 'en' ? 'ar' : 'en';
    authStore.setLocaleLocal(next);
    router.post(route('guest.locale'), { locale: next });
}

onMounted(() => {
    authStore.setThemeLocal(localStorage.getItem('rvp_theme') ?? 'navy');
    authStore.showGuestLocale();
});
</script>

<template>
    <div class="mrp-shell" :data-theme="authStore.theme" :dir="isRtl ? 'rtl' : 'ltr'">

        <!-- ═══════════════════════════════════════════════════════
             HEADER — brand (left) + theme/locale controls (right)
        ════════════════════════════════════════════════════════════ -->
        <header class="mrp-shell__header">
            <Link :href="route('home')" class="mrp-shell__brand">
                REVERO
            </Link>

            <div class="mrp-shell__controls">
                <button
                    type="button"
                    class="mrp-shell__ctrl-btn"
                    @click="toggleLocale"
                    :title="locale === 'en' ? 'العربية' : 'English'"
                >
                    <span class="mrp-shell__ctrl-label">{{ locale === 'en' ? 'ع' : 'EN' }}</span>
                </button>
        <!-- Theme toggle hidden for now (dark theme not offered yet) -->
            </div>
        </header>

        <!-- ═══════════════════════════════════════════════════════
             CARD — back link / title / subtitle / page content
        ════════════════════════════════════════════════════════════ -->
        <main class="mrp-shell__main">
            <div class="mrp-shell__card">

                <!-- backLabel already carries its own arrow glyph
                     (see authTranslations.js: '← Back to Sign In') -->
                <Link v-if="backHref" :href="backHref" class="mrp-shell__back">
                    {{ backLabel }}
                </Link>

                <div class="mrp-shell__card-header">
                    <h1 class="mrp-shell__title">{{ title }}</h1>
                    <p v-if="subtitle" class="mrp-shell__subtitle">{{ subtitle }}</p>
                </div>

                <slot />

            </div>
        </main>

        <footer class="mrp-shell__footer">
            <p>© {{ new Date().getFullYear() }} Real Estate Vero Planner (REVERO)</p>
        </footer>

    </div>
</template>

<style scoped>
/* ══════════════════════════════════════════════════════════════
   MrpLoginShell — shared centered-card shell for the simpler auth
   pages (Forgot Password, Reset Password, Verify Email, etc).
   This file previously had no <template> or <style> at all, which
   is why every page using it rendered a completely blank screen
   with zero console errors.

   Login.vue / Register.vue manage their own full-screen layout and
   are NOT affected by anything in this file.
══════════════════════════════════════════════════════════════ */

.mrp-shell {
    min-height: 100vh;
    background: var(--mrp-bg);
    display: flex;
    flex-direction: column;
    transition: var(--transition-theme);
}

/* ── Header ── */
.mrp-shell__header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--space-4) var(--space-5);
}

.mrp-shell__brand {
    font-size: var(--text-lg);
    font-weight: var(--fw-bold);
    color: var(--mrp-text-primary);
    text-decoration: none;
    letter-spacing: -0.01em;
}

.mrp-shell__brand span { color: var(--mrp-primary); }

.mrp-shell__controls {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

.mrp-shell__ctrl-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: var(--radius-md);
    border: 1px solid var(--mrp-border);
    background: var(--mrp-surface);
    color: var(--mrp-text-secondary);
    cursor: pointer;
    transition: border-color var(--transition-fast), color var(--transition-fast);
}

.mrp-shell__ctrl-btn:hover {
    border-color: var(--mrp-primary);
    color: var(--mrp-primary);
}

.mrp-shell__ctrl-label {
    font-size: 13px;
    font-weight: var(--fw-bold);
}

/* ── Main / card ── */
.mrp-shell__main {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-6) var(--space-4);
}

.mrp-shell__card {
    background: var(--mrp-surface);
    border: 1px solid var(--mrp-border);
    border-radius: var(--radius-xl);
    padding: var(--space-6);
    width: 100%;
    max-width: 420px;
    box-shadow: var(--shadow-float);
}

.mrp-shell__back {
    display: inline-block;
    font-size: var(--text-sm);
    font-weight: var(--fw-medium);
    color: var(--mrp-primary);
    text-decoration: none;
    margin-bottom: var(--space-4);
    transition: opacity var(--transition-fast);
}

.mrp-shell__back:hover { opacity: 0.75; }

.mrp-shell__card-header {
    margin-bottom: var(--space-5);
    text-align: center;
}

.mrp-shell__title {
    font-size: var(--text-xl);
    font-weight: var(--fw-bold);
    color: var(--mrp-text-primary);
    margin-bottom: var(--space-1);
    letter-spacing: -0.01em;
}

.mrp-shell__subtitle {
    font-size: var(--text-sm);
    color: var(--mrp-text-muted);
    line-height: 1.5;
}

/* ── Footer ── */
.mrp-shell__footer {
    padding: var(--space-4) var(--space-5);
    text-align: center;
}

.mrp-shell__footer p {
    font-size: var(--text-xs);
    color: var(--mrp-text-muted);
}
</style>