<script setup>
// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — GuestLayout.vue
//  Location: resources/js/Layouts/GuestLayout.vue
//
//  Minimal shell for public pages (landing, about, error pages).
//  No auth required. No nav bar. Just brand header + slot + footer.
//  Always defaults to Navy theme for the public face of Magic ReveroPlanner.
// ══════════════════════════════════════════════════════════════════

// 1. Imports
import { onMounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useAuthStore } from '@/stores/useAuthStore';
import { useTranslate } from '@/composables/useTranslate';

const { t } = useTranslate();
const authStore = useAuthStore();

// 2. Props
defineProps({
    title: {
        type: String,
        default: '',
    },
});

// 3. Lifecycle
onMounted(() => {
    authStore.init(usePage().props.auth?.user);       // the language of the person signed in
    // Public pages always show navy — authoritative, trustworthy
    document.documentElement.setAttribute('data-theme', 'navy');
});
</script>

<template>
    <div class="mrp-guest-shell" data-theme="navy">

        <!-- ═══════════════════════════════════════════════════════
             HEADER
        ════════════════════════════════════════════════════════════ -->
        <header class="mrp-guest-header">
            <div class="mrp-guest-header__inner">
                <Link :href="route('home')" class="mrp-guest-brand">
                    REVERO
                </Link>

                <nav class="mrp-guest-nav">
                    <Link :href="route('login')" class="mrp-guest-nav__link mrp-btn mrp-btn--primary mrp-btn--sm mrp-btn--pill">
                        {{ t('Sign In') }}
                    </Link>
                </nav>
            </div>
        </header>

        <!-- ═══════════════════════════════════════════════════════
             PAGE CONTENT
        ════════════════════════════════════════════════════════════ -->
        <main class="mrp-guest-main">
            <slot />
        </main>

        <!-- ═══════════════════════════════════════════════════════
             FOOTER
        ════════════════════════════════════════════════════════════ -->
        <footer class="mrp-guest-footer">
            <div class="mrp-guest-footer__inner">
                <span class="mrp-guest-footer__brand">Real Estate Vero Planner (REVERO)</span>
                <span class="mrp-guest-footer__tagline">{{ t('Learn. Connect. Earn.') }}</span>
                <span class="mrp-guest-footer__copy">© {{ new Date().getFullYear() }}</span>
            </div>
        </footer>

    </div>
</template>

<style scoped>
/* ── Shell ───────────────────────────────────────────────────── */
.mrp-guest-shell {
    min-height: 100vh;
    background: var(--mrp-bg);
    display: flex;
    flex-direction: column;
    transition: var(--transition-theme);
}

/* ── Header ──────────────────────────────────────────────────── */
.mrp-guest-header {
    background: var(--mrp-header-bg);
    border-bottom: 1px solid var(--mrp-header-border);
    box-shadow: var(--shadow-header);
    padding: 0 var(--space-5);
    height: 60px;
    position: sticky;
    top: 0;
    z-index: var(--z-dropdown);
}

.mrp-guest-header__inner {
    max-width: 1024px;
    margin: 0 auto;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.mrp-guest-brand {
    font-size: var(--text-lg);
    font-weight: var(--fw-bold);
    color: var(--mrp-header-text);
    text-decoration: none;
    letter-spacing: -0.01em;
}

.mrp-guest-brand span {
    color: var(--mrp-primary);
}

/* ── Guest nav ───────────────────────────────────────────────── */
.mrp-guest-nav {
    display: flex;
    align-items: center;
    gap: var(--space-4);
}

.mrp-guest-nav__link {
    font-size: var(--text-sm);
    font-weight: var(--fw-medium);
    color: rgba(255,255,255,0.70);
    text-decoration: none;
    transition: color var(--transition-fast);
}

.mrp-guest-nav__link:hover {
    color: #FFFFFF;
    opacity: 1;
}

/* ── Main ────────────────────────────────────────────────────── */
.mrp-guest-main {
    flex: 1;
}

/* ── Footer ──────────────────────────────────────────────────── */
.mrp-guest-footer {
    background: var(--mrp-header-bg);
    border-top: 1px solid var(--mrp-header-border);
    padding: var(--space-5);
}

.mrp-guest-footer__inner {
    max-width: 1024px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    gap: var(--space-4);
    flex-wrap: wrap;
}

.mrp-guest-footer__brand {
    font-size: var(--text-sm);
    font-weight: var(--fw-bold);
    color: var(--mrp-header-text);
}

.mrp-guest-footer__tagline {
    font-size: var(--text-sm);
    color: var(--mrp-primary);
    font-weight: var(--fw-medium);
}

.mrp-guest-footer__copy {
    font-size: var(--text-xs);
    color: rgba(255,255,255,0.40);
    margin-left: auto;
}
</style>
