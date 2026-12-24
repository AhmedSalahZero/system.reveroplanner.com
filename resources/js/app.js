import '../css/app.css';
import '@tabler/icons-webfont/dist/tabler-icons.min.css';
import './bootstrap';

import { createApp, h, Fragment } from 'vue';
import PwaInstallBanner from '@/Components/PwaInstallBanner.vue';
import ProblemNotice from '@/Components/ProblemNotice.vue';
import { createPinia } from 'pinia';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from '../../vendor/tightenco/ziggy';
import { createI18n } from 'vue-i18n';
import { initPwaInstallListener, registerServiceWorker, setPwaLoginContext } from '@/composables/usePwaInstall';
import { markPwaColdStart, routePwaEntry } from '@/composables/usePwaEntry';
import { forceScrollToTop, shouldResetScroll } from '@/composables/useScrollToTop';
import { syncCsrfMetaFromPage } from '@/Utils/csrf';
import { acceptArabicDigits } from '@/Utils/arabicDigits';
import { watchFieldNames } from '@/Utils/fieldNames';
import { refreshAfterBack } from '@/Utils/freshAfterBack';

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Main JS Entry Point
//
//  Boots the Vue application with:
//    - Inertia.js  → connects Vue to Laravel
//    - Pinia       → global state management
//    - ZiggyVue    → Laravel named routes in Vue
//    - vue-i18n    → English / Arabic language switching
//    - PWA prompt  → captures install event for the install banner
// ══════════════════════════════════════════════════════════════════

const appName = 'Real Estate Vero Planner (REVERO)';

let lastVisitPreserveScroll = false;

function syncPwaAuthContext(page) {
    setPwaLoginContext(page?.props?.auth?.user?.login_count ?? 0);
}

function resetMobileScrollAfterVisit(visit) {
    if (!shouldResetScroll(visit)) return;

    forceScrollToTop();
}

router.on('before', (event) => {
    const visit = event.detail.visit;

    lastVisitPreserveScroll = visit.preserveScroll === true;

    if (!lastVisitPreserveScroll) {
        visit.preserveScroll = false;
    }
});

// ── Apply theme and locale before Vue boots ────────────────────
const savedTheme  = 'navy';   // dark theme switched off for now
const savedLocale = localStorage.getItem('rvp_locale') ?? (document.documentElement.lang === 'ar' ? 'ar' : 'en');   // the server writes the language of the account
document.documentElement.setAttribute('data-theme', savedTheme);
document.documentElement.setAttribute('lang', savedLocale);
document.documentElement.setAttribute('dir', savedLocale === 'ar' ? 'rtl' : 'ltr');

// ── PWA — service worker + install prompt (before Vue mounts) ───
registerServiceWorker();

window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    window.__rvp_pwa_prompt = e;
    window.dispatchEvent(new CustomEvent('rvp-pwa-installable'));
});

acceptArabicDigits();
watchFieldNames();
refreshAfterBack();

markPwaColdStart();
initPwaInstallListener();

// ── i18n Setup ─────────────────────────────────────────────────
const i18n = createI18n({
    legacy: false,
    locale: savedLocale,
    fallbackLocale: 'en',
    messages: {},
});

// ── Inertia App ────────────────────────────────────────────────
createInertiaApp({
    title: (title) => `${title} — ${appName}`,

    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),

    setup({ el, App, props, plugin }) {
        const pinia = createPinia();

        const vueApp = createApp({
            render: () => h(Fragment, null, [
                h(App, props),
                h(PwaInstallBanner),
                h(ProblemNotice),
            ]),
        })
            .use(plugin)
            .use(ZiggyVue)
            .use(pinia)
            .use(i18n)
            .mount(el);

        syncPwaAuthContext(props.initialPage);
        syncCsrfMetaFromPage(props.initialPage);
        routePwaEntry(props.initialPage);

        document.addEventListener('inertia:finish', (event) => {
            const page = event.detail?.page;
            const visit = event.detail?.visit;

            syncCsrfMetaFromPage(page);
            syncPwaAuthContext(page);
            resetMobileScrollAfterVisit(visit);
        });

        document.addEventListener('inertia:success', () => {
            if (!lastVisitPreserveScroll) {
                resetMobileScrollAfterVisit({ preserveScroll: false });
            }
        });

        return vueApp;
    },

    progress: {
        color: '#C1552C',
    },
});
