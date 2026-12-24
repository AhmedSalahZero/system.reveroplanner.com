<script setup>
// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — AppLayout.vue
//  Location: resources/js/Layouts/AppLayout.vue
//
//  Phase 0 note: this is the InPractice reference layout's shell
//  (header, sidebar, mobile bottom nav, flash toast, theme/locale
//  toggles) with all InPractice-specific navigation, the notification
//  bell, and the drop-up sheets removed — those depended on routes
//  and a notification backend that no longer exist.
//
//  Magic ReveroPlanner's real navigation (Projects, Sharing, etc.) will
//  replace the placeholder "Dashboard" link below in Phase 3.
//
//  Mobile  (<768px): sticky header + fixed bottom nav
//  Desktop (≥768px): sticky header with search + left sidebar
//
//  Both themes handled entirely by CSS variables from app.css.
//  data-theme is set on <html> by useAuthStore — this layout
//  just reads authStore.theme for the toggle button icon.
// ══════════════════════════════════════════════════════════════════

import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue';
import { usePage, Link, router } from '@inertiajs/vue3';
import { useAuthStore }     from '@/stores/useAuthStore';
import { useTranslate }     from '@/composables/useTranslate';
import { vWindow }          from '@/composables/useWindowFocus';
import { getStudySteps, activeStepKey, STUDY_GROUP_LABELS } from '@/Utils/studySteps';

const props = defineProps({
    title: { type: String, default: '' },
});

const authStore   = useAuthStore();
const { t }       = useTranslate();
const page        = usePage();
const avatarOpen  = ref(false);
const avatarButton = ref(null);

// ── Sidebar collapse — remembered across visits, same pattern as
//    Vero Property's fv_sidebar / CashVero's cvr_sidebar ────────────
const sidebarCollapsed = ref(false);

// On a phone the same menu opens over the page (its bar at the bottom has no room for the steps of a study).
const phoneMenu = ref(false);
const narrow = computed(() => sidebarCollapsed.value && !phoneMenu.value);
const onPhone = () => !!window.matchMedia?.('(max-width: 767px)').matches;

function toggleSidebar() {
    if (onPhone()) { phoneMenu.value = !phoneMenu.value; return; }
    sidebarCollapsed.value = !sidebarCollapsed.value;
    localStorage.setItem('mrp_sidebar', sidebarCollapsed.value ? '1' : '0');
}

// ── Flash toast ───────────────────────────────────────────────────
const showFlash    = ref(false);
const flashMessage = ref('');
const flashType    = ref('success');

// ── Computed ──────────────────────────────────────────────────────
const auth   = computed(() => page.props.auth);
const locale = computed(() => authStore.locale);
const isDark = computed(() => authStore.theme === 'dark');
const role   = computed(() => auth.value?.user?.role ?? null);

// Only set for Super Admin while they've opened a company — drives
// the "Viewing: [Company] — Exit" banner below the header, and
// whether the sidebar shows company-scoped nav.
const activeCompany = computed(() => page.props.activeCompany ?? null);

// The company the person is working in — its name sits in the top bar, next to the logo.
const companyName = computed(() => page.props.currentCompany?.name ?? activeCompany.value?.name ?? null);

// A real Company Admin/User is always "in" their own company, even
// though activeCompany (the shared prop) only ever gets a value for
// Super Admin. This decides whether the company-scoped sidebar shows.
const inCompanyContext = computed(() =>
    role.value === 'company_admin' || role.value === 'user' || !!activeCompany.value
);

// ── Sidebar navigation — grouped sections, built from what's
//    actually shipped so far. Add new items here as Phase 3 lands
//    real project/reporting screens — never invent placeholder links.
const navSections = computed(() => {
    const sections = [];

    if (role.value === 'super_admin') {
        sections.push({
            label: locale.value === 'ar' ? 'المنصة' : 'Platform',
            items: [
                {
                    href: route('companies.index'),
                    active: route().current('companies.*'),
                    icon: 'ti-building-skyscraper',
                    label: locale.value === 'ar' ? 'الشركات' : 'Companies',
                },
            ],
        });
    }

    if (inCompanyContext.value) {
        sections.push({
            id: 'company',
            label: locale.value === 'ar' ? 'الشركة' : 'Company',
            items: [
                {
                    href: route('quick-studies.index'),
                    active: route().current('quick-studies.*'),
                    icon: 'ti-bolt',
                    label: locale.value === 'ar' ? 'دراسة أولية' : 'Quick Study',
                },
                {
                    href: route('home'),
                    active: route().current('home') || route().current('projects.*'),
                    icon: 'ti-building-skyscraper',
                    label: locale.value === 'ar' ? 'الدراسة الكاملة' : 'Full Study',
                },
            ],
        });

        sections.push({
            label: locale.value === 'ar' ? 'الأدوات' : 'Tools',
            items: [
                {
                    href: route('loan-engine.index'),
                    active: route().current('loan-engine.*'),
                    icon: 'ti-calculator',
                    label: locale.value === 'ar' ? 'حاسبة القروض' : 'Loan Calculator',
                },
                {
                    href: route('installment-calculator.index'),
                    active: route().current('installment-calculator.*'),
                    icon: 'ti-calendar-dollar',
                    label: locale.value === 'ar' ? 'حاسبة التقسيط' : 'Installment Calculator',
                },
                {
                    href: route('expense-planner.index'),
                    active: route().current('expense-planner.*'),
                    icon: 'ti-receipt-2',
                    label: locale.value === 'ar' ? 'مخطط المصروفات' : 'Expense Planner',
                },
                {
                    href: route('price-test.index'),
                    active: route().current('price-test.*'),
                    icon: 'ti-tag',
                    label: locale.value === 'ar' ? 'اختبار السعر' : 'Price Test',
                },
            ],
        });

        sections.push({
            label: locale.value === 'ar' ? 'الإعدادات' : 'Settings',
            items: [
                {
                    href: route('statistica.index'),
                    active: route().current('statistica.*'),
                    icon: 'ti-chart-line',
                    label: locale.value === 'ar' ? 'الإحصاءات والأسعار' : 'Statistica',
                },
                {
                    href: route('installment-plans.index'),
                    active: route().current('installment-plans.*'),
                    icon: 'ti-calendar-time',
                    label: locale.value === 'ar' ? 'خطط التقسيط' : 'Installment Plans',
                },
                {
                    href: route('property-bank.index'),
                    active: route().current('property-bank.*'),
                    icon: 'ti-building-community',
                    label: locale.value === 'ar' ? 'بنك العقارات' : 'Property Bank',
                },
                {
                    href: route('construction-activities.index'),
                    active: route().current('construction-activities.*'),
                    icon: 'ti-hammer',
                    label: locale.value === 'ar' ? 'أنشطة البناء' : 'Construction Activities',
                },
                {
                    href: route('service-types.index'),
                    active: route().current('service-types.*'),
                    icon: 'ti-road',
                    label: locale.value === 'ar' ? 'أنواع الخدمات والمرافق' : 'Service & Common Areas',
                },
                {
                    href: route('governmental-expense-types.index'),
                    active: route().current('governmental-expense-types.*'),
                    icon: 'ti-file-invoice',
                    label: locale.value === 'ar' ? 'المصروفات الحكومية والتأسيسية' : 'Governmental & Setup Expenses',
                },
                {
                    href: route('expense-items.index'),
                    active: route().current('expense-items.*'),
                    icon: 'ti-category',
                    label: locale.value === 'ar' ? 'التكاليف والمصروفات' : 'Costs & Expenses',
                },
                {
                    href: route('property-types.index'),
                    active: route().current('property-types.*'),
                    icon: 'ti-category-2',
                    label: locale.value === 'ar' ? 'فئات وأنواع العقارات' : 'Property Categories & Types',
                },
                {
                    href: route('floor-types.index'),
                    active: route().current('floor-types.*'),
                    icon: 'ti-stack-2',
                    label: locale.value === 'ar' ? 'أنواع الأدوار' : 'Floor Types',
                },
            ],
        });
    }

    // Team / Users — now the LAST group of the sidebar
    if (inCompanyContext.value) {
        sections.push({
            label: locale.value === 'ar' ? 'الفريق' : 'Team',
            items: [
                {
                    href: route('company-users.index'),
                    active: route().current('company-users.*'),
                    icon: 'ti-users',
                    label: locale.value === 'ar' ? 'المستخدمون' : 'Users',
                },
            ],
        });
    }

    return sections;
});

// ── Study steps in the sidebar (collapsible) ──────────────────────
// Shown only while a saved study is open (Study Info, Land, Buildings,
// Price Cards ...). Open/closed state is remembered in the browser.
const studyProject = computed(() => {
    const p = page.props.project;
    return (p && p.id && route().current('projects.*')) ? p : null;
});
const studySectionStatus = computed(() => page.props.sectionStatus ?? {});
const studyActiveKey = computed(() => activeStepKey((n) => route().current(n)));

const studyOpen = ref(true);
const studyGroupOpen = ref({ setup: true, revenue: false, results: false });

function loadStudyState() {
    try {
        const saved = JSON.parse(localStorage.getItem('mrp_study_nav') || 'null');
        if (saved) {
            studyOpen.value = saved.open !== false;
            studyGroupOpen.value = { ...studyGroupOpen.value, ...(saved.groups || {}) };
        }
    } catch (e) { /* ignore bad saved state */ }
}
function saveStudyState() {
    try {
        localStorage.setItem('mrp_study_nav', JSON.stringify({ open: studyOpen.value, groups: studyGroupOpen.value }));
    } catch (e) { /* storage not available */ }
}
function toggleStudy() { studyOpen.value = !studyOpen.value; saveStudyState(); }
function toggleStudyGroup(key) {
    studyGroupOpen.value = { ...studyGroupOpen.value, [key]: !studyGroupOpen.value[key] };
    saveStudyState();
}

const studyGroups = computed(() => {
    if (!studyProject.value) return [];
    const steps = getStudySteps(studyProject.value);
    return Object.keys(STUDY_GROUP_LABELS).map((key) => ({
        key,
        label: t(STUDY_GROUP_LABELS[key]),
        steps: steps.filter((st) => st.group === key).map((st) => ({
            ...st,
            label: t(st.label),
            href: st.built ? route(st.routeName, studyProject.value.id) : null,
            active: studyActiveKey.value === st.key,
            done: !!studySectionStatus.value[st.key],
        })),
    }));
});

// Icon shown in the page header — taken from the sidebar item that is
// active (or the study step that is open), so every page gets one.
const pageIcon = computed(() => {
    if (studyProject.value && studyActiveKey.value) {
        const step = getStudySteps(studyProject.value).find((st) => st.key === studyActiveKey.value);
        if (step) return step.icon;
    }
    const active = navSections.value.flatMap((sec) => sec.items).find((i) => i.active);
    return active?.icon ?? 'ti-layout-dashboard';
});

// ── Subscription (start / end date + days-left counter) ───────────
const subscription = computed(() => page.props.subscription ?? null);
const subState     = computed(() => subscription.value?.state ?? 'ok');
const showSubBanner = computed(() => subscription.value && subState.value !== 'ok');
const subDaysText = computed(() => {
    const d = subscription.value?.remaining_days;
    if (d == null) return '';
    const ar = locale.value === 'ar';
    if (d < 0)  return ar ? `انتهى الاشتراك منذ ${Math.abs(d)} يوم` : `Expired ${Math.abs(d)} day${Math.abs(d) === 1 ? '' : 's'} ago`;
    if (d === 0) return ar ? 'ينتهي الاشتراك اليوم' : 'Ends today';
    return ar ? `باقي ${d} يوم` : `${d} day${d === 1 ? '' : 's'} left`;
});

function exitCompany() {
    router.post(route('company.exit'));
}

const avatarInitials = computed(() => {
    const name  = auth.value?.user?.name ?? '';
    const parts = name.trim().split(' ').filter(Boolean);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return 'RP';
});

const roleLabel = computed(() => {
    return { super_admin: 'Super Admin', company_admin: 'Company Admin', user: 'User' }[role.value] ?? '';
});

// ── Methods ───────────────────────────────────────────────────────
function closeAllDropdowns(e) {
    if (!e.target.closest('.l-avatar-wrap')) avatarOpen.value = false;
}

function toggleTheme() {
    authStore.setTheme(isDark.value ? 'navy' : 'dark');
}

function toggleLocale() {
    authStore.setLocale(locale.value === 'en' ? 'ar' : 'en');
}

function showFlashToast(message, type = 'success') {
    flashMessage.value = message;
    flashType.value    = type;
    showFlash.value    = true;
    setTimeout(() => { showFlash.value = false; }, 3500);
}

function onEscape(e) {
    if (e.key !== 'Escape') return;
    if (avatarOpen.value) avatarButton.value?.focus();
    avatarOpen.value = false;
    phoneMenu.value = false;
}
// a link of the menu was followed
watch(() => page.url, () => { phoneMenu.value = false; showCurrentPage(); });

/** The bar at the bottom of the phone slides sideways: it opens on the page the person is in. */
const bottomBar = ref(null);
function showCurrentPage() {
    nextTick(() => {
        const bar = bottomBar.value, at = bar?.querySelector('.l-nav-item--active')?.getBoundingClientRect();
        if (at) bar.scrollLeft += at.left + at.width / 2 - bar.getBoundingClientRect().left - bar.clientWidth / 2;
    });
}

// ── Lifecycle ─────────────────────────────────────────────────────
onMounted(() => {
    showCurrentPage();
    loadStudyState();
    if (auth.value?.user) authStore.init(auth.value.user);
    sidebarCollapsed.value = localStorage.getItem('mrp_sidebar') === '1';

    const flash = page.props.flash ?? {};
    if (flash.success) showFlashToast(flash.success, 'success');
    if (flash.error)   showFlashToast(flash.error,   'error');

    document.addEventListener('click', closeAllDropdowns);
    document.addEventListener('keydown', onEscape);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', closeAllDropdowns);
    document.removeEventListener('keydown', onEscape);
});

watch(() => page.props.flash, (flash) => {
    if (!flash) return;
    if (flash.success) showFlashToast(flash.success, 'success');
    if (flash.error)   showFlashToast(flash.error,   'error');
});
</script>

<template>
    <div class="mrp-app">

        <!-- ══════════════════════════════════════════════════════
             HEADER — sticky, both mobile and desktop
        ═══════════════════════════════════════════════════════════ -->
        <header class="l-header">
            <!-- Folds the menu on a computer, opens it on a phone -->
            <button type="button" class="l-hdr-btn l-hdr-btn--menu" @click="toggleSidebar"
                    :title="sidebarCollapsed ? t('Expand sidebar') : t('Collapse sidebar')" :aria-label="t('Menu')">
                <i class="ti ti-menu-2" aria-hidden="true"></i>
            </button>

            <!-- Logo -->
            <Link :href="route('home')" class="l-logo">
                <div class="l-logo-box">
                    <img src="/images/logo-mark.png" alt="REVERO" />
                </div>
                <span class="l-logo-text">REVERO</span>
            </Link>

            <!-- Company name (plain text) -->
            <span v-if="companyName" class="l-company" dir="auto" :title="companyName" data-test="company-name">{{ companyName }}</span>

            <!-- Spacer -->
            <div class="l-header-spacer"></div>

            <!-- Header actions -->
            <div class="l-header-right">
                <!-- Subscription counter -->
                <div v-if="subscription" class="l-sub-chip" :class="'l-sub-chip--' + subState"
                     :title="(locale === 'ar' ? 'الاشتراك: ' : 'Subscription: ') + subscription.start_date + ' → ' + subscription.end_date">
                    <i class="ti ti-calendar-time" aria-hidden="true"></i>
                    <span class="l-sub-chip__text">{{ subDaysText }}</span>
                    <span class="l-sub-chip__date">{{ subscription.end_date }}</span>
                </div>

                <!-- Locale toggle -->
                <button class="l-hdr-btn" @click="toggleLocale"
                        :title="locale === 'en' ? 'Switch to Arabic' : 'Switch to English'">
                    <span class="l-locale-lbl">{{ locale === 'en' ? 'ع' : 'EN' }}</span>
                </button>

                <!-- Theme toggle -->
        <!-- Theme toggle hidden for now (dark theme not offered yet) -->

                <!-- Avatar + name + dropdown -->
                <div class="l-avatar-wrap">
                    <button ref="avatarButton" type="button" class="l-avatar-btn" :aria-expanded="avatarOpen" :title="auth?.user?.name" @click.stop="avatarOpen = !avatarOpen">
                        <span class="l-avatar">{{ avatarInitials }}</span>
                        <span class="l-avatar-name">{{ auth?.user?.name }}</span>
                        <i class="ti ti-chevron-down l-avatar-chevron" aria-hidden="true"></i>
                    </button>

                    <transition name="avatar-drop">
                        <div v-if="avatarOpen" class="l-avatar-menu">
                            <div class="l-avatar-menu__name">{{ auth?.user?.name }}</div>
                            <div class="l-avatar-menu__role">{{ roleLabel }}</div>
                            <div class="l-avatar-menu__divider"></div>
                            <Link :href="route('logout')" method="post" as="button" class="l-avatar-menu__item l-avatar-menu__item--danger">
                                <i class="ti ti-logout"></i>
                                {{ locale === 'ar' ? 'تسجيل الخروج' : 'Log Out' }}
                            </Link>
                        </div>
                    </transition>
                </div>
            </div>
        </header>

        <!-- ══════════════════════════════════════════════════════
             ACTIVE COMPANY BANNER — Super Admin only, shown while
             they've opened a company (see ActiveCompanyController)
        ═══════════════════════════════════════════════════════════ -->
        <div v-if="activeCompany" class="l-company-banner">
            <span>
                {{ locale === 'ar' ? 'عرض:' : 'Viewing:' }}
                <strong><bdi>{{ activeCompany.name }}</bdi></strong>
            </span>
            <button type="button" class="l-company-banner__exit" @click="exitCompany">
                {{ locale === 'ar' ? 'خروج إلى الشركات' : 'Exit to Companies' }}
            </button>
        </div>

        <!-- ══════════════════════════════════════════════════════
             SUBSCRIPTION BANNER — appears when 30 days or fewer are
             left (or the subscription has ended)
        ═══════════════════════════════════════════════════════════ -->
        <div v-if="showSubBanner" class="l-sub-banner" :class="'l-sub-banner--' + subState" role="alert">
            <i class="ti ti-alert-triangle" aria-hidden="true"></i>
            <span>
                <strong>{{ subDaysText }}</strong>
                —
                <template v-if="subState === 'expired'">
                    {{ locale === 'ar' ? 'انتهى الاشتراك بتاريخ' : 'The subscription ended on' }} <strong>{{ subscription.end_date }}</strong>.
                    {{ locale === 'ar' ? 'يرجى التواصل معنا للتجديد.' : 'Please contact us to renew.' }}
                </template>
                <template v-else>
                    {{ locale === 'ar' ? 'ينتهي الاشتراك بتاريخ' : 'The subscription ends on' }} <strong>{{ subscription.end_date }}</strong>.
                    {{ locale === 'ar' ? 'يرجى التجديد لضمان استمرار الخدمة.' : 'Please renew to keep your access.' }}
                </template>
            </span>
        </div>

        <!-- ══════════════════════════════════════════════════════
             BODY — sidebar on desktop, plain on mobile
        ═══════════════════════════════════════════════════════════ -->
        <div class="l-body">

            <!-- SIDEBAR — on a phone it opens over the page with the menu button -->
            <div v-if="phoneMenu" class="l-menu-back" data-test="menu-back" @click="phoneMenu = false"></div>
            <aside :key="phoneMenu ? 'phone' : 'side'" v-window="phoneMenu" class="l-sidebar" :class="{ 'l-sidebar--collapsed': narrow, 'l-sidebar--phone': phoneMenu }"
                   :role="phoneMenu ? 'dialog' : null" :aria-modal="phoneMenu ? 'true' : null" :aria-label="t('Menu')">
                <button v-if="phoneMenu" type="button" class="l-menu-close" :aria-label="t('Close')" data-test="menu-close" @click="phoneMenu = false"><i class="ti ti-x" aria-hidden="true"></i></button>
                <!-- Real-estate picture at the top of the menu (hidden when the menu is collapsed) -->
                <div v-if="!narrow" class="l-sb-art" aria-hidden="true" data-test="sidebar-art">
                    <img src="/images/sidebar-realestate.jpg" srcset="/images/sidebar-realestate.jpg 1x, /images/sidebar-realestate@2x.jpg 2x" width="220" height="160" alt="" loading="lazy" />
                </div>

                <div class="l-sb-scroll">
                <template v-for="section in navSections" :key="section.label">
                    <div class="l-sb-section">
                        <div v-if="!narrow" class="l-sb-label">{{ section.label }}</div>

                        <Link
                            v-for="item in section.items"
                            :key="item.href"
                            :href="item.href"
                            class="l-sb-nav"
                            :class="{ 'l-sb-nav--active': item.active }"
                            :title="narrow ? item.label : null"
                        >
                            <i :class="'ti ' + item.icon" aria-hidden="true"></i>
                            <span v-if="!narrow">{{ item.label }}</span>
                        </Link>
                    </div>

                    <!-- ── STUDY STEPS — collapsible, shown while a study is open ── -->
                    <div v-if="section.id === 'company' && studyProject" class="l-sb-section l-sb-study">
                        <div v-if="!narrow" class="l-sb-label">{{ t('Study') }}</div>

                        <button v-if="!narrow" type="button" class="l-sb-nav l-sb-nav--group l-sb-study__head"
                                @click="toggleStudy" :aria-expanded="studyOpen">
                            <i class="ti ti-clipboard-list" aria-hidden="true"></i>
                            <span class="l-sb-group-label l-sb-study__name" :title="studyProject.name">{{ studyProject.name }}</span>
                            <i :class="'ti l-sb-chevron ' + (studyOpen ? 'ti-chevron-up' : 'ti-chevron-down')" aria-hidden="true"></i>
                        </button>

                        <template v-if="studyOpen || narrow">
                            <div v-for="g in studyGroups" :key="g.key" class="l-sb-study__group">
                                <button v-if="!narrow" type="button" class="l-sb-study__group-head"
                                        @click="toggleStudyGroup(g.key)" :aria-expanded="studyGroupOpen[g.key]">
                                    <span>{{ g.label }}</span>
                                    <i :class="'ti ' + (studyGroupOpen[g.key] ? 'ti-chevron-up' : 'ti-chevron-down')" aria-hidden="true"></i>
                                </button>

                                <div v-if="narrow || studyGroupOpen[g.key]" class="l-sb-sub l-sb-study__steps">
                                    <template v-for="st in g.steps" :key="st.key">
                                        <Link v-if="st.built" :href="st.href" class="l-sb-sub-link"
                                              :class="{ 'l-sb-sub-link--active': st.active }"
                                              :title="narrow ? st.label : null">
                                            <i :class="'ti ' + st.icon" aria-hidden="true"></i>
                                            <span v-if="!narrow" class="l-sb-study__label">{{ st.label }}</span>
                                            <span v-if="!narrow && st.done" class="l-sb-study__dot" aria-hidden="true"></span>
                                        </Link>
                                        <span v-else class="l-sb-sub-link l-sb-sub-link--disabled"
                                              :title="st.label + ' — ' + t('coming soon')">
                                            <i :class="'ti ' + st.icon" aria-hidden="true"></i>
                                            <span v-if="!narrow" class="l-sb-study__label">{{ st.label }}</span>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>
                </div>
            </aside>

            <!-- MAIN CONTENT -->
            <main class="l-main">
                <!-- Page header — back link, eyebrow, title, subtitle,
                     right-side actions. Supplied per-page via #header. -->
                <div v-if="$slots.header" class="l-page-header">
                    <span class="l-page-header__icon" aria-hidden="true"><i :class="'ti ' + pageIcon"></i></span>
                    <div class="l-page-header__body"><slot name="header" /></div>
                </div>

                <div class="l-page-body">
                    <slot />
                </div>
            </main>
        </div>

        <!-- ══════════════════════════════════════════════════════
             MOBILE BOTTOM NAV — hidden on desktop via CSS
        ═══════════════════════════════════════════════════════════ -->
        <nav ref="bottomBar" class="l-nav" role="navigation"
             :aria-label="locale === 'ar' ? 'القائمة الرئيسية' : 'Main navigation'">

            <Link
                v-for="item in navSections.flatMap(s => s.items)"
                :key="item.href"
                :href="item.href"
                class="l-nav-item"
                :class="{ 'l-nav-item--active': item.active }"
            >
                <div class="l-nav-box">
                    <i :class="'ti ' + item.icon" aria-hidden="true"></i>
                </div>
                <span class="l-nav-lbl">{{ item.label }}</span>
            </Link>
        </nav>

        <!-- ══════════════════════════════════════════════════════
             FLASH TOAST
        ═══════════════════════════════════════════════════════════ -->
        <Transition name="toast">
            <div v-if="showFlash" class="l-toast"
                 :class="flashType === 'error' ? 'l-toast--error' : 'l-toast--success'"
                 role="alert" aria-live="polite">
                <i :class="flashType === 'error' ? 'ti ti-x' : 'ti ti-check'" aria-hidden="true"></i>
                <span>{{ flashMessage }}</span>
            </div>
        </Transition>

    </div>
</template>

<style scoped>
/* ── App shell ───────────────────────────────────────────────── */
.mrp-app {
    display: flex;
    flex-direction: column;
    min-height: 100dvh;
}

/* ── Header ──────────────────────────────────────────────────── */
.l-header {
    background: var(--mrp-header-bg);
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    position: sticky;
    top: 0;
    z-index: var(--z-dropdown);
    box-shadow: var(--shadow-header);
    transition: background var(--transition-slow);
}

.l-company-banner {
    background: var(--mrp-banner-bg);
    color: var(--mrp-banner-text);
    padding: 8px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    font-size: 13px;
    font-weight: 600;
    border-bottom: 1px solid var(--mrp-banner-border);
}
.l-company-banner__exit {
    background: none;
    border: 1px solid currentColor;
    color: inherit;
    font-size: 12px;
    font-weight: 700;
    padding: 3px 10px;
    border-radius: var(--radius-sm);
    cursor: pointer;
    transition: background-color var(--transition-fast);
    flex-shrink: 0;
}
.l-company-banner__exit:hover {
    background: rgba(0, 0, 0, 0.06);
}

.l-logo {
    display: flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
    flex-shrink: 0;
}

.l-logo-box {
    width: 34px;
    height: 34px;
    background: #FFFFFF;
    padding: 4px;
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.18);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 800;
    color: #fff;
    letter-spacing: -0.3px;
    flex-shrink: 0;
}

.l-logo-text {
    font-size: 13px;
    font-weight: 700;
    color: #fff;
    letter-spacing: 0.07em;
}

.l-logo-box img { width: 100%; height: 100%; object-fit: contain; display: block; }

/* ── Company name in the top bar ──────────────────────────────── */
.l-company {
    margin-inline-start: 14px;
    padding-inline-start: 14px;
    border-inline-start: 1px solid rgba(255, 255, 255, 0.35);
    color: #fff;
    font-size: 14px;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
    max-width: 320px;
}
@media (max-width: 767px) { .l-company { max-width: 30vw; font-size: 12px; margin-inline-start: 8px; padding-inline-start: 8px; } }
@media (max-width: 420px) { .l-company { display: none; } }

/* ── Real-estate picture at the top of the sidebar ────────────── */
.l-sb-art {
    position: relative;
    flex-shrink: 0;
    line-height: 0;
}
.l-sb-art img { display: block; width: 100%; height: auto; aspect-ratio: 11 / 8; object-fit: cover; }
/* the sky melts up into the top bar, the lawn melts down into the menu */
.l-sb-art::before,
.l-sb-art::after { content: ''; position: absolute; inset-inline: 0; pointer-events: none; }
.l-sb-art::before { top: 0; height: 45%; background: linear-gradient(to bottom, var(--mrp-header-bg), transparent); }
.l-sb-art::after { bottom: 0; height: 22%; background: linear-gradient(to top, var(--mrp-header-bg), transparent); }

/* ── Subscription counter (header chip + banner) ──────────────── */
.l-sub-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    color: #FFFFFF;
    background: rgba(255, 255, 255, 0.16);
    border: 1px solid rgba(255, 255, 255, 0.28);
    white-space: nowrap;
}
.l-sub-chip__date { opacity: 0.8; font-weight: 500; }
.l-sub-chip--warning { background: #FFC94D; color: #5B3B00; border-color: #E7A91A; }
.l-sub-chip--expired { background: #D9382C; color: #FFFFFF; border-color: #B32C21; }
@media (max-width: 767px) { .l-sub-chip__date { display: none; } }

.l-sub-banner {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 16px;
    font-size: 13px;
    border-bottom: 1px solid transparent;
}
.l-sub-banner i { font-size: 18px; flex-shrink: 0; }
.l-sub-banner--warning { background: #FFF1CC; color: #6B4500; border-color: #F0D48A; }
.l-sub-banner--expired { background: #FDE8E6; color: #8E1F16; border-color: #F3B8B2; }

.l-hdr-btn--menu {
    flex-shrink: 0;
}

.l-header-spacer {
    flex: 1;
}

.l-header-right {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-shrink: 0;
}

.l-hdr-btn {
    width: 28px;
    height: 28px;
    background: rgba(255,255,255,0.08);
    border: none;
    border-radius: 7px;
    color: #9aafc9;
    font-size: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: color var(--transition-fast), background var(--transition-fast);
}

.l-hdr-btn:hover { color: #fff; background: rgba(255,255,255,0.14); }

.l-locale-lbl {
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.02em;
}

.l-bell-wrap {
    position: relative;
}

.l-bell {
    position: relative;
    width: 28px;
    height: 28px;
    background: rgba(255,255,255,0.08);
    border: none;
    border-radius: 7px;
    color: #9aafc9;
    font-size: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: color var(--transition-fast);
}

.l-bell:hover { color: #fff; }

.l-bell-badge {
    position: absolute;
    top: -3px;
    right: -3px;
    min-width: 16px;
    height: 16px;
    padding: 0 4px;
    border-radius: 999px;
    background: var(--mrp-primary);
    color: #fff;
    font-size: 9px;
    font-weight: 700;
    line-height: 16px;
    text-align: center;
    border: 1.5px solid var(--mrp-header-bg);
}

.l-notif-panel {
    position: absolute;
    top: calc(100% + 8px);
    right: 0;
    width: min(92vw, 320px);
    max-height: min(70vh, 400px);
    background: var(--mrp-surface);
    border: 1px solid var(--mrp-border);
    border-radius: 12px;
    box-shadow: 0 12px 40px rgba(0, 0, 0, 0.18);
    overflow: hidden;
    z-index: 220;
    display: flex;
    flex-direction: column;
}

.l-notif-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 12px 14px;
    border-bottom: 1px solid var(--mrp-border);
}

.l-notif-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--mrp-text-primary);
}

.l-notif-read-all {
    background: transparent;
    border: none;
    color: var(--mrp-primary);
    font-size: 11px;
    cursor: pointer;
    padding: 0;
    white-space: nowrap;
}

.l-notif-read-all:hover {
    text-decoration: underline;
}

.l-notif-empty {
    padding: 28px 16px;
    text-align: center;
    font-size: 13px;
    color: var(--mrp-text-muted);
}

.l-notif-list {
    list-style: none;
    margin: 0;
    padding: 4px 0;
    overflow-y: auto;
}

.l-notif-item {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 4px;
    width: 100%;
    padding: 11px 14px;
    background: transparent;
    border: none;
    border-bottom: 1px solid var(--mrp-border);
    cursor: pointer;
    text-align: start;
    transition: background var(--transition-fast);
}

.l-notif-item:hover {
    background: var(--mrp-surface-hover, rgba(0, 0, 0, 0.04));
}

.l-notif-item--unread {
    background: rgba(29, 158, 117, 0.08);
}

.l-notif-item-title {
    font-size: 11px;
    font-weight: 700;
    color: var(--mrp-primary);
}

.l-notif-item-body {
    font-size: 13px;
    line-height: 1.5;
    color: var(--mrp-text-primary);
}

.l-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--mrp-primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 10px;
    font-weight: 800;
    color: #fff;
    flex-shrink: 0;
    letter-spacing: 0.02em;
}

/* ── Body layout ─────────────────────────────────────────────── */
.l-body {
    flex: 1;
    display: flex;
    /* clip, not hidden: "hidden" turns this into a scroll container and silently
       breaks every position: sticky inside a page (the floating totals cards). */
    overflow: clip;
}

/* ── Sidebar — desktop only ──────────────────────────────────── */
.l-sidebar {
    display: none; /* mobile: hidden */
    width: 220px;
    flex-shrink: 0;
    /* Same navy as the header, in both light and dark mode — the
       sidebar previously used --mrp-surface (white), which is why it
       never actually matched the header. Fixed dark "chrome" shell,
       same pattern as the reference app. */
    background: var(--mrp-header-bg);
    border-right: 1px solid var(--mrp-header-border);
    overflow-y: auto;
    overflow-x: hidden;
    flex-direction: column;
    transition: background var(--transition-theme), border-color var(--transition-theme), width var(--transition-base);
}
[dir="rtl"] .l-sidebar {
    border-right: none;
    border-left: 1px solid var(--mrp-header-border);
}

.l-sidebar--collapsed {
    width: 64px;
}

/* The menu is one long list that moves with the page — no scroll bar of its own. */
.l-sb-scroll { flex: 0 0 auto; }
.l-sidebar--collapsed .l-sb-nav {
    justify-content: center;
    padding-inline: 0;
}
.l-sidebar--collapsed .l-sb-nav--active {
    border-inline-start: none;
    border-radius: var(--radius-md);
}
.l-sidebar--collapsed .l-sb-nav i {
    font-size: 18px;
}

.l-sb-section {
    padding: 14px 10px 8px;
}

.l-sb-label {
    font-size: 9px;
    font-weight: 700;
    color: var(--mrp-nav-label);
    opacity: 0.75;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    padding: 0 8px;
    margin-bottom: 6px;
}

.l-sb-nav {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 8px 10px;
    border-radius: var(--radius-md);
    cursor: pointer;
    font-size: 12px;
    font-weight: 500;
    color: var(--mrp-nav-label);
    text-decoration: none;
    transition: background var(--transition-fast), color var(--transition-fast);
    margin-bottom: 2px;
}

.l-sb-nav i { font-size: 16px; flex-shrink: 0; }

.l-sb-nav:hover {
    background: rgba(255, 255, 255, 0.07);
    color: #FFFFFF;
}

.l-sb-nav--active {
    background: var(--mrp-nav-active-bg);
    color: var(--mrp-nav-label-active);
    font-weight: 700;
    border-inline-start: 3px solid var(--mrp-nav-icon-active);
    padding-inline-start: 7px;
}

/* ── Sidebar expandable group ────────────────────────────────── */
.l-sb-nav--group {
    width: 100%;
    background: transparent;
    border: none;
    text-align: left;
    cursor: pointer;
}
[dir="rtl"] .l-sb-nav--group { text-align: right; }

.l-sb-group-label {
    flex: 1;
    text-align: left;
}
[dir="rtl"] .l-sb-group-label { text-align: right; }

.l-sb-chevron {
    font-size: 12px !important;
    color: var(--mrp-nav-label);
    opacity: 0.75;
    flex-shrink: 0;
}

/* Sub-links container */
.l-sb-sub {
    display: flex;
    flex-direction: column;
    gap: 1px;
    margin-bottom: 2px;
    padding-left: 14px;
}
[dir="rtl"] .l-sb-sub { padding-left: 0; padding-right: 14px; }

.l-sb-sub-link {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 10px;
    border-radius: var(--radius-md);
    font-size: 11px;
    font-weight: 500;
    color: var(--mrp-nav-label);
    text-decoration: none;
    transition: background var(--transition-fast), color var(--transition-fast);
    border-left: 2px solid transparent;
}
[dir="rtl"] .l-sb-sub-link { border-left: none; border-right: 2px solid transparent; }

.l-sb-sub-link i { font-size: 14px; flex-shrink: 0; }

.l-sb-sub-link:hover {
    background: rgba(255, 255, 255, 0.07);
    color: #FFFFFF;
}

.l-sb-sub-link--active {
    color: var(--mrp-nav-label-active);
    font-weight: 700;
    border-left-color: var(--mrp-nav-icon-active);
    background: var(--mrp-nav-active-bg);
}
[dir="rtl"] .l-sb-sub-link--active {
    border-left-color: transparent;
    border-right-color: var(--mrp-nav-icon-active);
}

/* ── Study steps group ───────────────────────────────────────── */
.l-sb-study__head { margin-bottom: 4px; background: rgba(255, 255, 255, 0.10); }
.l-sb-study__name {
    font-weight: 700;
    color: #FFFFFF;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.l-sb-study__group { margin-top: 2px; }
.l-sb-study__group-head {
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 6px;
    background: transparent;
    border: none;
    cursor: pointer;
    padding: 6px 10px 4px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--mrp-nav-label);
    opacity: 0.85;
}
.l-sb-study__group-head:hover { color: #FFFFFF; opacity: 1; }
.l-sb-study__group-head i { font-size: 12px; }
.l-sb-study__steps { padding-left: 4px; }
[dir="rtl"] .l-sb-study__steps { padding-right: 4px; padding-left: 0; }
.l-sb-study__label { flex: 1; min-width: 0; }
.l-sb-study__dot {
    width: 7px; height: 7px; border-radius: 50%;
    background: #6EE7B7;
    flex-shrink: 0;
}
.l-sb-sub-link--disabled { opacity: 0.45; cursor: default; }
.l-sb-sub-link--disabled:hover { background: transparent; color: var(--mrp-nav-label); }
.l-sidebar--collapsed .l-sb-sub { padding: 0; align-items: center; }
.l-sidebar--collapsed .l-sb-sub-link { justify-content: center; padding: 8px; }
.l-sidebar--collapsed .l-sb-sub-link i { font-size: 18px; }

.l-sb-divider {
    height: 1px;
    background: var(--mrp-header-border);
    margin: 4px 10px;
}

/* ── Main content ─────────────────────────────────────────────── */
.l-main {
    flex: 1;
    min-width: 0;
    /* visible, not auto: the page itself scrolls (the shell only has a min-height),
       and an auto/hidden overflow here would stop sticky cards from following the user. */
    overflow-y: visible;
    /* Mobile: add bottom padding for fixed nav */
    padding-bottom: 72px;
}

/* ── Page header — eyebrow/breadcrumb, title, subtitle, actions ──
   Supplied per-page via <template #header> in AppLayout's consumer.
   Keeps every page's header row visually identical instead of each
   page inventing its own spacing/typography. ────────────────────── */
.l-page-header {
    padding: 20px 24px 16px;
    border-bottom: 1px solid var(--mrp-border);
    background: var(--mrp-surface);
    display: flex;
    align-items: flex-start;
    gap: 14px;
}
.l-page-header__body { flex: 1; min-width: 0; }
.l-page-header__icon {
    flex-shrink: 0;
    width: 46px;
    height: 46px;
    border-radius: 13px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: #FFFFFF;
    background: linear-gradient(135deg, var(--mrp-primary), var(--mrp-primary-light));
    box-shadow: 0 4px 12px rgba(33, 88, 214, 0.28);
}
@media (max-width: 767px) {
    .l-page-header { padding: 14px 16px 12px; gap: 10px; }
    .l-page-header__icon { width: 38px; height: 38px; font-size: 20px; border-radius: 10px; }
}

.l-page-body {
    padding: 24px;
}

/* ── Mobile bottom nav ───────────────────────────────────────── */
.l-nav {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: var(--mrp-nav-bg);
    border-top: 1px solid var(--mrp-header-border);
    display: flex;
    align-items: stretch;
    overflow-x: auto;          /* more pages than fit: the bar moves sideways, the menu button shows them all */
    scrollbar-width: none;
    padding: 6px 4px;
    padding-bottom: max(6px, env(safe-area-inset-bottom));
    z-index: var(--z-dropdown);
    transition: background var(--transition-theme);
}

.l-nav-item {
    flex: 1 0 68px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
    cursor: pointer;
    text-decoration: none;
    background: transparent;
    border: none;
    padding: 2px 0;
}

.l-nav-box {
    width: 34px;
    height: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    font-size: 19px;
    color: var(--mrp-nav-icon);
    transition: color var(--transition-fast), background var(--transition-fast);
}

.l-nav-lbl {
    font-size: 8px;
    font-weight: 600;
    color: var(--mrp-nav-label);
    text-align: center;
    line-height: 1.2;
    letter-spacing: 0.01em;
    transition: color var(--transition-fast);
}

/* Active state: amber box behind icon — matches the sidebar's
   active-tab treatment so mobile and desktop nav agree */
.l-nav-item--active .l-nav-box {
    background: var(--mrp-nav-icon-active);
    color: var(--mrp-header-bg);
}

.l-nav-item--active .l-nav-lbl {
    color: var(--mrp-nav-icon-active);
}

/* ── Drop-up overlay ─────────────────────────────────────────── */
.l-dropup-overlay {
    position: fixed;
    inset: 0;
    background: rgba(15, 32, 68, 0.52);
    z-index: var(--z-modal);
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
}

.l-dropup-sheet {
    background: var(--mrp-surface);
    border-radius: 20px 20px 0 0;
    padding: 8px 0 32px;
    transition: background var(--transition-theme);
}

.l-dropup-handle {
    width: 36px;
    height: 4px;
    background: var(--mrp-border);
    border-radius: 2px;
    margin: 10px auto 14px;
}

.l-dropup-title {
    font-size: 10px;
    font-weight: 700;
    color: var(--mrp-text-muted);
    letter-spacing: 0.07em;
    text-transform: uppercase;
    padding: 0 20px 8px;
}

.l-dropup-item {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 20px;
    cursor: pointer;
    text-decoration: none;
    transition: background var(--transition-fast);
}

.l-dropup-item:hover { background: var(--mrp-surface-alt); }

.l-di-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
}

/* Icon color variants */
.l-di-icon--teal   { background: #FBEAE2; color: #C1552C; }
.l-di-icon--blue   { background: #E5F4FC; color: #2D9CDB; }
.l-di-icon--coral  { background: #FBEAE2; color: #C1552C; }
.l-di-icon--purple { background: #F3F0FE; color: #7c3aed; }

.l-di-text { flex: 1; min-width: 0; }

.l-di-title {
    font-size: 14px;
    font-weight: 600;
    color: var(--mrp-text-primary);
    margin-bottom: 2px;
}

.l-di-sub {
    font-size: 12px;
    color: var(--mrp-text-muted);
    line-height: 1.4;
}

/* Coming soon items */
.l-dropup-item--soon {
    opacity: 0.55;
    cursor: default;
    pointer-events: none;
}

.l-di-soon-badge {
    font-size: 10px;
    font-weight: 700;
    color: var(--mrp-text-muted);
    background: var(--mrp-surface-alt);
    border: 1px solid var(--mrp-border);
    border-radius: 6px;
    padding: 2px 7px;
    flex-shrink: 0;
    letter-spacing: 0.03em;
}

/* ── Drop-up transition ──────────────────────────────────────── */
.dropup-enter-active { transition: opacity 0.2s ease; }
.dropup-leave-active { transition: opacity 0.18s ease; }
.dropup-enter-from,
.dropup-leave-to     { opacity: 0; }

.dropup-enter-active .l-dropup-sheet { transition: transform 0.25s cubic-bezier(0.32,0.72,0,1); }
.dropup-leave-active .l-dropup-sheet { transition: transform 0.2s ease; }
.dropup-enter-from .l-dropup-sheet,
.dropup-leave-to   .l-dropup-sheet   { transform: translateY(100%); }

/* ── Flash toast ─────────────────────────────────────────────── */
.l-toast {
    position: fixed;
    bottom: 88px;
    left: 50%;
    transform: translateX(-50%);
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 10px 18px;
    border-radius: var(--radius-md);
    font-size: 13px;
    font-weight: 600;
    z-index: var(--z-toast);
    white-space: nowrap;
    box-shadow: var(--shadow-float);
}

.l-toast--success { background: var(--mrp-primary); color: #fff; }
.l-toast--error   { background: var(--mrp-danger);  color: #fff; }

.toast-enter-active, .toast-leave-active { transition: all 0.25s ease; }
.toast-enter-from,   .toast-leave-to     {
    opacity: 0;
    transform: translateX(-50%) translateY(10px) scale(0.95);
}

/* ── Avatar dropdown ─────────────────────────────────────────── */
.l-avatar-wrap { position: relative; }
.l-avatar-btn {
    border: 0;
    background: transparent;
    font: inherit;
    display: flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    padding: 4px 8px 4px 4px;
    border-radius: 999px;
    transition: background-color var(--transition-fast);
}
.l-avatar-btn:hover { background: rgba(255,255,255,0.08); }

.l-avatar-name {
    font-size: 13px;
    font-weight: 600;
    color: #fff;
    display: none;
    white-space: nowrap;
}
@media (min-width: 560px) {
    .l-avatar-name { display: inline; }
}

.l-avatar-chevron {
    font-size: 12px !important;
    color: #9aafc9;
    display: none;
}
@media (min-width: 560px) {
    .l-avatar-chevron { display: inline-block; }
}

.l-avatar-menu {
    position: absolute;
    top: calc(100% + 10px);
    right: 0;
    min-width: 200px;
    background: var(--mrp-surface);
    border: 1px solid var(--mrp-border);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow-float);
    z-index: var(--z-dropdown);
    overflow: hidden;
}

[dir="rtl"] .l-avatar-menu {
    right: auto;
    left: 0;
}

.l-avatar-menu__name {
    font-size: 13px;
    font-weight: 700;
    color: var(--mrp-text-primary);
    padding: 12px 16px 2px;
}

.l-avatar-menu__role {
    font-size: 12px;
    color: var(--mrp-text-muted);
    padding: 0 16px 10px;
}

.l-avatar-menu__divider {
    height: 1px;
    background: var(--mrp-border);
    margin: 0;
}

.l-avatar-menu__item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 11px 16px;
    font-size: 13px;
    font-weight: 500;
    color: var(--mrp-text-primary);
    text-decoration: none;
    background: transparent;
    border: none;
    width: 100%;
    cursor: pointer;
    transition: background var(--transition-fast);
}

.l-avatar-menu__item:hover {
    background: var(--mrp-surface-alt);
}

.l-avatar-menu__item--danger {
    color: var(--mrp-danger);
}

.l-avatar-menu__item i {
    font-size: 16px;
    flex-shrink: 0;
}

/* Dropdown animation */
.avatar-drop-enter-active { transition: all 0.15s ease; }
.avatar-drop-leave-active { transition: all 0.12s ease; }
.avatar-drop-enter-from,
.avatar-drop-leave-to {
    opacity: 0;
    transform: translateY(-6px) scale(0.97);
}

/* ── Help sidebar link — subtle teal tint to stand out ───────── */
.l-sb-nav--help {
    color: var(--mrp-primary);
    opacity: 0.75;
    margin-top: 4px;
}

.l-sb-nav--help:hover {
    opacity: 1;
    background: var(--mrp-primary-soft);
    color: var(--mrp-primary);
}

/* ══════════════════════════════════════════════════════════════
   THE MENU ON A PHONE — the same menu, over the page
════════════════════════════════════════════════════════════════ */
.l-menu-back { position: fixed; inset: 0; z-index: var(--z-modal); background: rgba(15, 32, 68, 0.52); }
.l-sidebar--phone { display: flex; position: fixed; inset-block: 0; inset-inline-start: 0; z-index: var(--z-modal); width: min(290px, 84vw); overscroll-behavior: contain; padding-bottom: env(safe-area-inset-bottom); }
.l-sidebar--phone .l-sb-nav { font-size: 14px; padding-block: 11px; }
.l-sidebar--phone .l-sb-sub-link { font-size: 13px; padding-block: 10px; }
.l-sidebar--phone .l-sb-label, .l-sidebar--phone .l-sb-study__group-head { font-size: 11px; }
.l-menu-close { position: absolute; top: 10px; inset-inline-end: 10px; z-index: 1; width: 36px; height: 36px; border: 0; border-radius: 10px; background: rgba(15, 32, 68, 0.7); color: #fff; font-size: 18px; cursor: pointer; }

/* On paper only the page itself. */
@media print {
    .l-header, .l-sidebar, .l-nav, .l-menu-back, .l-toast, .l-company-banner, .l-sub-banner { display: none !important; }
    .l-main { padding-bottom: 0; }
    .l-page-body { padding: 12px 0; }
    .l-page-header { padding: 0 0 12px; }
}

/* ══════════════════════════════════════════════════════════════
   DESKTOP BREAKPOINT ≥768px
   - Show sidebar
   - Hide mobile nav
   - Remove bottom padding from main (nav gone)
   - Show search bar
   - Sidebar becomes flex column
════════════════════════════════════════════════════════════════ */
@media (min-width: 768px) {
    /* The sidebar stays in view under the header while the page scrolls. */
    .l-sidebar { display: flex; }
    .l-nav     { display: none; }
    .l-main    { padding-bottom: 0; }
    .l-toast   { bottom: 24px; }
}
</style>