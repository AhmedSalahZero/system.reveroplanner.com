// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — useAuthStore.js
//  Location: resources/js/Stores/useAuthStore.js
//
//  Global state for the authenticated user.
//  Holds: user data, active role, theme preference, locale.
//
//  Theme is applied to <html data-theme="..."> so every CSS
//  custom property in app.css switches instantly.
//
//  Locale is applied to <html lang="..."> and <html dir="...">
//  so RTL/LTR and font-family switch for Arabic/English.
//
//  localStorage is used as the source of truth for theme and locale
//  so preferences survive Inertia navigation without a server round trip.
// ══════════════════════════════════════════════════════════════════

import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { router } from '@inertiajs/vue3';

export const useAuthStore = defineStore('auth', () => {

    // ── State ──────────────────────────────────────────────────────
    const user   = ref(null);    // Full user object from Inertia shared data
    const theme  = ref('navy');  // 'navy' | 'dark'
    const locale = ref('en');    // 'en' | 'ar'

    // ── Computed ───────────────────────────────────────────────────
    const isSuperAdmin   = computed(() => user.value?.role === 'super_admin');
    const isCompanyAdmin = computed(() => user.value?.role === 'company_admin');
    const isUser         = computed(() => user.value?.role === 'user');
    const canManageCompanyUsers = computed(() => isCompanyAdmin.value || isSuperAdmin.value);
    const isRtl    = computed(() => locale.value === 'ar');

    const isDark = computed(() =>
        theme.value === 'dark' ||
        document.documentElement.getAttribute('data-theme') === 'dark'
    );

    // ── Actions ────────────────────────────────────────────────────

    /**
     * Initialise the store from the Inertia shared auth prop.
     * Called on every page mount via AppLayout.
     *
     * A language chosen on this device (kept in localStorage) wins over
     * the server value. With no choice made here, each person gets the
     * language of their own account, and it is not stored: the next person
     * on the same computer gets theirs.
     */
    function init(authUser) {
        if (!authUser) return;

        user.value = authUser;

        const savedTheme  = localStorage.getItem('rvp_theme')  ?? authUser.theme  ?? 'navy';

        applyTheme(savedTheme);
        showLocale(localStorage.getItem('rvp_locale') ?? authUser.locale ?? 'en');
    }

    /**
     * Set theme and apply it to the <html> element.
     * The CSS custom properties in app.css do the rest automatically.
     *
     * The DOM/localStorage update happens first and is NOT rolled
     * back on a failed save — a rejected server round trip should
     * never undo what the person just saw happen on screen. onError
     * only logs; without it, a failed request (e.g. an expired
     * session) falls through to Inertia's default behavior, which is
     * a hard browser redirect to whatever the server returned —
     * this is what was reported as the theme toggle "kicking out"
     * of the page. That redirect is Inertia's normal, correct
     * response to a truly expired session (there's no page to stay
     * on if you're logged out) — but logging here at least makes a
     * real bug, if there is one, visible in the console instead of
     * silently landing on the login screen with no explanation.
     */
    function setTheme(newTheme) {
        applyTheme(newTheme);

        // Persist to server — fire and forget (no page reload)
        if (user.value) {
            router.patch(
                route('preferences.theme'),
                { theme: newTheme },
                {
                    preserveState: true,
                    preserveScroll: true,
                    onError: (errors) => console.error('[theme] failed to save preference', errors),
                }
            );
        }
    }

    /**
     * Set locale and apply it to the <html> element.
     * Triggers RTL direction and Cairo font for Arabic.
     */
    function setLocale(newLocale) {
        applyLocale(newLocale);

        if (user.value) {
            router.patch(
                route('preferences.locale'),
                { locale: newLocale },
                {
                    preserveState: true,
                    preserveScroll: true,
                    onError: (errors) => console.error('[locale] failed to save preference', errors),
                }
            );
        }
    }

    /**
     * For a pre-login theme picker — sets theme locally only,
     * before the user has an account. Saved to server on registration.
     */
    function setThemeLocal(newTheme) {
        applyTheme(newTheme);
    }

    function setLocaleLocal(newLocale) {
        applyLocale(newLocale);
    }

    /** The sign-in pages: the language chosen here before, else English. Opening a page is not a choice, so nothing is stored. */
    function showGuestLocale() {
        showLocale(localStorage.getItem('rvp_locale') ?? 'en');
    }

    /**
     * Clear store on logout.
     */
    function clear() {
        user.value = null;
        localStorage.removeItem('rvp_theme');
        localStorage.removeItem('rvp_locale');
    }

    // ── Private helpers ────────────────────────────────────────────

    /**
     * Apply theme to DOM and persist to localStorage immediately.
     * localStorage write is synchronous — no race condition possible.
     */
    function applyTheme(newTheme) {
        // Dark theme is switched off for now — always use the default light theme.
        newTheme = 'navy';
        theme.value = newTheme;
        localStorage.setItem('rvp_theme', newTheme);
        document.documentElement.setAttribute('data-theme', newTheme);
    }

    /**
     * A choice made by the person: show it and keep it on this device.
     */
    function applyLocale(newLocale) {
        localStorage.setItem('rvp_locale', newLocale);
        showLocale(newLocale);
    }

    function showLocale(newLocale) {
        locale.value = newLocale;
        document.documentElement.setAttribute('lang', newLocale);
        document.documentElement.setAttribute('dir', newLocale === 'ar' ? 'rtl' : 'ltr');
    }

    // ── Return ─────────────────────────────────────────────────────
    return {
        // State
        user,
        theme,
        locale,

        // Computed
        isSuperAdmin,
        isCompanyAdmin,
        isUser,
        canManageCompanyUsers,
        isRtl,
        isDark,

        // Actions
        init,
        setTheme,
        setLocale,
        setThemeLocal,
        setLocaleLocal,
        showGuestLocale,
        clear,
    };
});
