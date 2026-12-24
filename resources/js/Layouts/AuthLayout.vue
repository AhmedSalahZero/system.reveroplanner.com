<script setup>
// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — AuthLayout.vue
//  Location: resources/js/Layouts/AuthLayout.vue
//
//  Shell for Login, Register, and ForgotPassword pages.
//
//  Features:
//    - Centered card layout on all screen sizes
//    - Magic ReveroPlanner brand header
//    - Theme toggle (so user can pick theme before registering)
//    - RTL-aware for Arabic
//    - Gradient background using brand colors
// ══════════════════════════════════════════════════════════════════

// 1. Imports
import { onMounted, computed } from 'vue';
import { Link }                from '@inertiajs/vue3';
import { useAuthStore }        from '@/stores/useAuthStore';

// 2. Props
defineProps({
    title: {
        type: String,
        default: '',
    },
    subtitle: {
        type: String,
        default: '',
    },
});

// 3. Stores
const authStore = useAuthStore();

// 4. Computed
const isDark   = computed(() => authStore.isDark);
const isRtl    = computed(() => authStore.isRtl);

// 5. Methods
function toggleTheme() {
    const next = authStore.theme === 'navy' ? 'dark' : 'navy';
    // Local only — user hasn't registered yet, no server call
    authStore.setThemeLocal(next);
}

function toggleLocale() {
    const next = authStore.locale === 'en' ? 'ar' : 'en';
    // Apply to DOM immediately so RTL works on the auth form
    document.documentElement.setAttribute('lang', next);
    document.documentElement.setAttribute('dir', next === 'ar' ? 'rtl' : 'ltr');
    authStore.locale = next;
}

// 6. Lifecycle
onMounted(() => {
    // Apply the stored theme (defaults to 'navy' if not yet set)
    const savedTheme = localStorage.getItem('rvp_theme') ?? 'navy';
    authStore.setThemeLocal(savedTheme);
});
</script>

<template>
    <div class="mrp-auth-shell" :data-theme="authStore.theme">

        <!-- ═══════════════════════════════════════════════════════
             BACKGROUND DECORATION
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-auth-bg" aria-hidden="true">
            <div class="mrp-auth-bg__circle mrp-auth-bg__circle--1" />
            <div class="mrp-auth-bg__circle mrp-auth-bg__circle--2" />
        </div>

        <!-- ═══════════════════════════════════════════════════════
             HEADER — brand + controls
        ════════════════════════════════════════════════════════════ -->
        <header class="mrp-auth-header">
            <Link :href="route('home')" class="mrp-auth-brand">
                REVERO
            </Link>

            <div class="mrp-auth-header__controls">
                <!-- Locale toggle -->
                <button class="mrp-auth-ctrl-btn" @click="toggleLocale" :title="authStore.locale === 'en' ? 'العربية' : 'English'">
                    <span class="mrp-auth-ctrl-label">
                        {{ authStore.locale === 'en' ? 'ع' : 'EN' }}
                    </span>
                </button>

                <!-- Theme toggle -->
        <!-- Theme toggle hidden for now (dark theme not offered yet) -->
            </div>
        </header>

        <!-- ═══════════════════════════════════════════════════════
             AUTH CARD
        ════════════════════════════════════════════════════════════ -->
        <main class="mrp-auth-main">
            <div class="mrp-auth-card">

                <!-- Card header (title + subtitle from page) -->
                <div v-if="title || subtitle" class="mrp-auth-card__header">
                    <h1 v-if="title" class="mrp-auth-card__title">{{ title }}</h1>
                    <p v-if="subtitle" class="mrp-auth-card__subtitle">{{ subtitle }}</p>
                </div>

                <!-- Page content (form, etc.) -->
                <slot />

            </div>
        </main>

        <!-- ═══════════════════════════════════════════════════════
             FOOTER
        ════════════════════════════════════════════════════════════ -->
        <footer class="mrp-auth-footer">
            <p class="mrp-auth-footer__text">
                © {{ new Date().getFullYear() }} Real Estate Vero Planner (REVERO)
            </p>
        </footer>

    </div>
</template>

<style scoped>
/* ── Shell ───────────────────────────────────────────────────── */
.mrp-auth-shell {
    min-height: 100vh;
    background: var(--mrp-bg);
    display: flex;
    flex-direction: column;
    position: relative;
    overflow: hidden;
    transition: var(--transition-theme);
}

/* ── Background decoration ───────────────────────────────────── */
.mrp-auth-bg {
    position: fixed;
    inset: 0;
    pointer-events: none;
    z-index: 0;
}

.mrp-auth-bg__circle {
    position: absolute;
    border-radius: 50%;
    opacity: 0.06;
}

.mrp-auth-bg__circle--1 {
    width: 480px;
    height: 480px;
    background: var(--mrp-primary);
    top: -160px;
    right: -160px;
}

.mrp-auth-bg__circle--2 {
    width: 320px;
    height: 320px;
    background: var(--mrp-header-bg);
    bottom: -100px;
    left: -100px;
}

/* ── Header ──────────────────────────────────────────────────── */
.mrp-auth-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: var(--space-4) var(--space-5);
    position: relative;
    z-index: 1;
}

.mrp-auth-brand {
    font-size: var(--text-lg);
    font-weight: var(--fw-bold);
    color: var(--mrp-text-primary);
    text-decoration: none;
    letter-spacing: -0.01em;
}

.mrp-auth-brand span {
    color: var(--mrp-primary);
}

.mrp-auth-header__controls {
    display: flex;
    align-items: center;
    gap: var(--space-2);
}

/* ── Control buttons ─────────────────────────────────────────── */
.mrp-auth-ctrl-btn {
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
    transition: border-color var(--transition-fast), color var(--transition-fast), background var(--transition-fast);
}

.mrp-auth-ctrl-btn:hover {
    border-color: var(--mrp-primary);
    color: var(--mrp-primary);
}

.mrp-auth-ctrl-label {
    font-size: 13px;
    font-weight: var(--fw-bold);
}

/* ── Main / card ─────────────────────────────────────────────── */
.mrp-auth-main {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-6) var(--space-4);
    position: relative;
    z-index: 1;
}

.mrp-auth-card {
    background: var(--mrp-surface);
    border: 1px solid var(--mrp-border);
    border-radius: var(--radius-xl);
    padding: var(--space-6) var(--space-6);
    width: 100%;
    max-width: 420px;
    box-shadow: var(--shadow-float);
    transition: var(--transition-theme);
}

.mrp-auth-card__header {
    margin-bottom: var(--space-5);
    text-align: center;
}

.mrp-auth-card__title {
    font-size: var(--text-xl);
    font-weight: var(--fw-bold);
    color: var(--mrp-text-primary);
    margin-bottom: var(--space-2);
    letter-spacing: -0.01em;
}

.mrp-auth-card__subtitle {
    font-size: var(--text-sm);
    color: var(--mrp-text-secondary);
    line-height: 1.5;
}

/* ── Footer ──────────────────────────────────────────────────── */
.mrp-auth-footer {
    padding: var(--space-4) var(--space-5);
    text-align: center;
    position: relative;
    z-index: 1;
}

.mrp-auth-footer__text {
    font-size: var(--text-xs);
    color: var(--mrp-text-muted);
}
</style>
