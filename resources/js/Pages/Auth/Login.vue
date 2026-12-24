<script setup>
// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Login.vue
//  Location: resources/js/Pages/Auth/Login.vue
//
//  Layout:
//    Mobile  → full-screen background photo + dark overlay,
//              form card floats over it
//    Desktop → two columns: photo left (60%) | form right (40%)
//
//  Wired to Laravel Breeze's existing auth routes.
//  No Socialite — standard email/password only.
// ══════════════════════════════════════════════════════════════════

// 1. Imports
import { computed, onMounted } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { useAuthStore }             from '@/stores/useAuthStore';
import { useAuthTranslations }      from '@/composables/useAuthTranslations';
import PasswordInput                from '@/Components/PasswordInput.vue';

// 2. No layout — this page manages its own full-screen shell
//    so the background photo can fill the entire viewport

// 3. Props from Laravel Breeze
const props = defineProps({
    canResetPassword: {
        type: Boolean,
        default: true,
    },
    status: {
        type: String,
        default: null,
    },
});

// 4. Store
const authStore = useAuthStore();
const { t } = useAuthTranslations();

// 5. Reactive state (none needed currently)

// 6. Inertia form
const form = useForm({
    email:    '',
    password: '',
    remember: false,
    locale:   authStore.locale,
});

// 7. Computed
const isDark  = computed(() => authStore.isDark);
const isRtl   = computed(() => authStore.isRtl);
const locale  = computed(() => authStore.locale);

// ── Marketing copy (English / Arabic) ──────────────────────────
const copy = computed(() => locale.value === 'ar'
    ? {
        nameMain: 'فيـرو للدراسات المالية للمشاريع العقارية',
        nameShort: '(ريفيرو)',
        eyebrow: 'دراسات الجدوى العقارية.. أسهل وأدق',
        title: 'من الأرض إلى الربح - دراسات الجدوى في دقائق',
        lines: ['قرارك أوضح', 'وبناؤك أضمن'],
        tagline: 'محدَّثة دائمًا.. وجاهزة لعرضها على مستثمريك',
    }
    : {
        nameMain: 'Real Estate Vero Planner',
        nameShort: '(REVERO)',
        eyebrow: 'Real estate feasibility, simplified',
        title: 'From Land To Profit - Feasibility Studies In Minutes',
        lines: ['Decide with confidence', 'Build with certainty'],
        tagline: 'Always up to date, and Ready to Show Your Investors',
    });

const features = computed(() => {
    const ar = locale.value === 'ar';
    return [
        { key: 'cf',   name: ar ? 'التدفقات النقدية' : 'Cash Flow',          desc: ar ? 'جداول تحصيل شهرية' : 'Month-by-month schedules',
          svg: '<rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"/>' },
        { key: 'irr',  name: ar ? 'العائد والحساسية' : 'IRR & Sensitivity',  desc: ar ? 'اختبر افتراضاتك' : 'Stress-test your assumptions',
          svg: '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>' },
        { key: 'pf',   name: ar ? 'نظرة شاملة' : 'Portfolio View',           desc: ar ? 'كل المشاريع في شاشة واحدة' : 'All projects in one view',
          svg: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>' },
        { key: 'lang', name: ar ? 'عربي / إنجليزي' : 'Arabic & English',     desc: ar ? 'واجهة كاملة بلغتين' : 'Fully bilingual, right to left',
          svg: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/><path d="M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>' },
    ];
});

const verificationMessage = computed(() => {
    if (!form.errors.needs_verification) {
        return '';
    }

    return form.errors.verification_code_sent === '1'
        ? t('verification_required_code_sent')
        : t('verification_required');
});

// 8. Methods
function toggleTheme() {
    const next = authStore.theme === 'navy' ? 'dark' : 'navy';
    authStore.setThemeLocal(next);
    localStorage.setItem('rvp_theme', next);
}

function toggleLocale() {
    const next = locale.value === 'en' ? 'ar' : 'en';
    authStore.setLocaleLocal(next);
    router.post(route('guest.locale'), { locale: next });
}

function submit() {
    form.locale = authStore.locale;
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
}

// 9. Lifecycle
onMounted(() => {
    authStore.setThemeLocal(localStorage.getItem('rvp_theme') ?? 'navy');
    authStore.showGuestLocale();
});
</script>

<template>
    <Head title="Sign In" />

    <div class="mrp-login" :data-theme="authStore.theme" :dir="isRtl ? 'rtl' : 'ltr'">

        <!-- ═══════════════════════════════════════════════════════
             BACKGROUND PHOTO — fills entire page
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-login__bg">
            <!-- Dark overlay so text is readable -->
            <div class="mrp-login__bg-overlay" />
        </div>

        <!-- ═══════════════════════════════════════════════════════
             CONTROLS — top right (theme + locale)
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-login__controls">
            <button class="mrp-login__ctrl-btn" @click="toggleLocale" :title="locale === 'en' ? 'العربية' : 'English'">
                <span class="mrp-login__ctrl-label">{{ locale === 'en' ? 'ع' : 'EN' }}</span>
            </button>
        <!-- Theme toggle hidden for now (dark theme not offered yet) -->
        </div>

        <!-- ═══════════════════════════════════════════════════════
             LEFT PANEL — brand + tagline (desktop only)
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-login__left">

            <!-- Brand: logo + the full app name, big and proud -->
            <div class="mrp-login__brand">
                <img src="/images/logo.png" alt="REVERO" class="mrp-login__brand-img" />
                <h2 class="mrp-login__brand-name">
                    <span class="mrp-login__brand-main">{{ copy.nameMain }}</span>
                    <span class="mrp-login__brand-short">{{ copy.nameShort }}</span>
                </h2>
            </div>

            <!-- Headline -->
            <div class="mrp-login__hero">
                <p class="mrp-login__hero-label">{{ copy.eyebrow }}</p>
                <h1 class="mrp-login__hero-title">{{ copy.title }}</h1>
                <p v-for="line in copy.lines" :key="line" class="mrp-login__hero-line" data-test="hero-line">{{ line }}</p>
            </div>

            <!-- Feature cards -->
            <div class="mrp-login__feature-grid">
                <div v-for="f in features" :key="f.key" class="mrp-login__feature-card">
                    <div class="mrp-login__feature-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" v-html="f.svg"></svg>
                    </div>
                    <div>
                        <p class="mrp-login__feature-name">{{ f.name }}</p>
                        <p class="mrp-login__feature-desc">{{ f.desc }}</p>
                    </div>
                </div>
            </div>

            <!-- Bottom tagline -->
            <p class="mrp-login__tagline">{{ copy.tagline }}</p>

        </div>

        <!-- ═══════════════════════════════════════════════════════
             MOBILE HERO — logo + name + slogan (phones only)
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-login__m-hero">
            <img src="/images/logo.png" alt="REVERO" class="mrp-login__m-logo" />
            <h2 class="mrp-login__m-name">
                <span class="mrp-login__brand-main">{{ copy.nameMain }}</span>
                <span class="mrp-login__brand-short">{{ copy.nameShort }}</span>
            </h2>
            <p class="mrp-login__m-title">{{ copy.title }}</p>
        </div>

        <!-- ═══════════════════════════════════════════════════════
             RIGHT PANEL — the actual login form
        ════════════════════════════════════════════════════════════ -->
        <div class="mrp-login__right">
            <div class="mrp-login__card">

                <!-- Mobile brand — logo-dark on white card background -->
                <div class="mrp-login__mobile-brand">
                    <img
                        src="/images/logo.png"
                        alt="REVERO"
                        class="mrp-login__mobile-brand-img"
                    />
                </div>

                <!-- Card heading -->
                <div class="mrp-login__card-header">
                    <h2 class="mrp-login__card-title">
                        {{ locale === 'ar' ? 'أهلاً بعودتك!' : 'Welcome Back!' }}
                    </h2>
                    <p class="mrp-login__card-sub">
                        {{ locale === 'ar' ? 'سجّل دخولك للمتابعة' : 'Sign in to continue' }}
                    </p>
                </div>

                <!-- Status message (password reset success etc.) -->
                <div v-if="status" class="mrp-login__status">
                    {{ status }}
                </div>

                <!-- ── FORM ─────────────────────────────────── -->
                <form @submit.prevent="submit" class="mrp-login__form" novalidate>

                    <!-- Email -->
                    <div class="mrp-form-group">
                        <label class="mrp-login__label" for="email">
                            {{ locale === 'ar' ? 'البريد الإلكتروني' : 'Email Address' }}
                        </label>
                        <div class="mrp-login__input-wrap">
                            <svg class="mrp-login__input-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
                            </svg>
                            <input
                                id="email"
                                v-model="form.email"
                                type="email"
                                class="mrp-login__input"
                                :class="{ 'mrp-login__input--error': form.errors.email }"
                                :placeholder="locale === 'ar' ? 'بريدك الإلكتروني' : 'your@email.com'"
                                autocomplete="username"
                                required
                                autofocus
                            />
                        </div>
                        <p v-if="form.errors.email && !form.errors.needs_verification" class="mrp-login__error">{{ form.errors.email }}</p>
                        <div
                            v-if="form.errors.needs_verification"
                            class="mrp-login__status mrp-login__status--warn"
                        >
                            <p>{{ verificationMessage }}</p>
                            <Link
                                :href="route('verification.notice', { email: form.email })"
                                class="mrp-login__forgot"
                                style="display:inline-block;margin-top:8px;"
                            >
                                {{ t('go_to_verification') }}
                            </Link>
                        </div>
                    </div>

                    <!-- Password -->
                    <div class="mrp-form-group">
                        <label class="mrp-login__label" for="password">
                            {{ locale === 'ar' ? 'كلمة المرور' : 'Password' }}
                        </label>
                        <PasswordInput
                            id="password"
                            v-model="form.password"
                            :has-error="!!form.errors.password"
                            :placeholder="locale === 'ar' ? 'كلمة المرور' : 'Enter password'"
                            autocomplete="current-password"
                            required
                        />
                        <p v-if="form.errors.password" class="mrp-login__error">{{ form.errors.password }}</p>
                    </div>

                    <!-- Remember me + Forgot password -->
                    <div class="mrp-login__row">
                        <label class="mrp-login__remember">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="mrp-login__checkbox"
                            />
                            <span>{{ locale === 'ar' ? 'تذكّرني' : 'Remember me' }}</span>
                        </label>

                        <Link
                            v-if="canResetPassword"
                            :href="route('password.request')"
                            class="mrp-login__forgot"
                        >
                            {{ locale === 'ar' ? 'نسيت كلمة المرور؟' : 'Forgot password?' }}
                        </Link>
                    </div>

                    <!-- Submit button -->
                    <button
                        type="submit"
                        class="mrp-btn mrp-btn--primary mrp-btn--full mrp-login__submit"
                        :disabled="form.processing"
                    >
                        <svg v-if="form.processing" class="mrp-login__spinner" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="2" x2="12" y2="6"/><line x1="12" y1="18" x2="12" y2="22"/><line x1="4.93" y1="4.93" x2="7.76" y2="7.76"/><line x1="16.24" y1="16.24" x2="19.07" y2="19.07"/><line x1="2" y1="12" x2="6" y2="12"/><line x1="18" y1="12" x2="22" y2="12"/><line x1="4.93" y1="19.07" x2="7.76" y2="16.24"/><line x1="16.24" y1="7.76" x2="19.07" y2="4.93"/>
                        </svg>
                        <span>{{ locale === 'ar' ? 'تسجيل الدخول' : 'Sign In' }}</span>
                    </button>

                </form>

                <!-- No self-registration — accounts are provisioned by
                     a Super Admin or Company Admin -->
                <div class="mrp-login__divider">
                    <span>{{ locale === 'ar' ? 'تحتاج إلى حساب؟' : 'Need an account?' }}</span>
                </div>
                <p class="mrp-login__hint" style="text-align:center;">
                    {{ locale === 'ar'
                        ? 'تواصل مع مسؤول شركتك للحصول على دعوة.'
                        : 'Contact your company administrator for an invite.' }}
                </p>

            </div>
        </div>


        <!-- MOBILE FEATURES — shown under the card on phones -->
        <div class="mrp-login__m-features">
            <div v-for="f in features" :key="f.key" class="mrp-login__feature-card">
                <div class="mrp-login__feature-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" v-html="f.svg"></svg>
                </div>
                <div>
                    <p class="mrp-login__feature-name">{{ f.name }}</p>
                    <p class="mrp-login__feature-desc">{{ f.desc }}</p>
                </div>
            </div>
            <p class="mrp-login__tagline mrp-login__tagline--m">{{ copy.tagline }}</p>
        </div>
    </div>
</template>

<style scoped>
/* ══════════════════════════════════════════════════════════════
   LOGIN PAGE — full-screen, two-column on desktop
══════════════════════════════════════════════════════════════ */

/* ── Root shell ──────────────────────────────────────────────── */
.mrp-login {
    position: relative;
    min-height: 100vh;
    width: 100%;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}

/* ── Background photo ────────────────────────────────────────── */
.mrp-login__bg {
    position: fixed;
    inset: 0;
    z-index: 0;
    background-image: url('/images/login-bg.jpg');
    background-size: cover;          /* photo now fills the full page width */
    background-position: center center;
    background-repeat: no-repeat;
    background-color: #14304D;
    
}

.mrp-login__bg-overlay {
    position: absolute;
    inset: 0;
    /* Lighter blue tint (was a heavy dark navy layer) so the photo shows clearly */
    background: linear-gradient(
        105deg,
        rgba(29, 84, 216, 0.58) 0%,
        rgba(29, 84, 216, 0.42) 40%,
        rgba(29, 84, 216, 0.16) 65%,
        rgba(29, 84, 216, 0.00) 100%
    );
}

/* Dark theme overlay is deeper */
[data-theme="dark"] .mrp-login__bg-overlay {
    background: linear-gradient(
        105deg,
        rgba(29, 84, 216, 0.58) 0%,
        rgba(29, 84, 216, 0.42) 40%,
        rgba(29, 84, 216, 0.16) 65%,
        rgba(29, 84, 216, 0.00) 100%
    );
}

/* ── Top-right controls ──────────────────────────────────────── */
.mrp-login__controls {
    position: fixed;
    top: var(--space-4);
    right: var(--space-4);
    z-index: 10;
    display: flex;
    gap: var(--space-2);
}

[dir="rtl"] .mrp-login__controls {
    right: auto;
    left: var(--space-4);
}

.mrp-login__ctrl-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: var(--radius-md);
    background: rgba(255, 255, 255, 0.12);
    border: 1px solid rgba(255, 255, 255, 0.20);
    color: #FFFFFF;
    cursor: pointer;
    transition: background var(--transition-fast);
    backdrop-filter: blur(8px);
}

.mrp-login__ctrl-btn:hover {
    background: rgba(255, 255, 255, 0.22);
}

.mrp-login__ctrl-label {
    font-size: 13px;
    font-weight: var(--fw-bold);
}

/* ── Left panel — desktop only ───────────────────────────────── */
.mrp-login__left {
    display: none; /* hidden on mobile */
}

/* ── Right panel — the form ──────────────────────────────────── */
.mrp-login__right {
    position: relative;
    z-index: 1;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: var(--space-6) var(--space-4);
    /* On mobile add safe area at top for notch */
    padding-top: max(var(--space-12), env(safe-area-inset-top));
    padding-bottom: max(var(--space-6), env(safe-area-inset-bottom));
    
}

/* ── Login card ──────────────────────────────────────────────── */
.mrp-login__card {
    background: var(--mrp-surface);
    border: 1px solid var(--mrp-border);
    border-radius: var(--radius-xl);
    padding: var(--space-6);
    width: 100%;
    max-width: 400px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.35);
    backdrop-filter: blur(10px);
}

[data-theme="dark"] .mrp-login__card {
    background: rgba(27, 37, 55, 0.95);
    border-color: rgba(45, 62, 87, 0.80);
}

/* ── Mobile brand (shows inside card on mobile) ──────────────── */
.mrp-login__mobile-brand {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    margin-bottom: var(--space-5);
    justify-content: center;
}

/* ── Brand logo — desktop left panel ─────────────────────────── */
.mrp-login__brand {
    display: flex;
    align-items: flex-start;
    
}

.mrp-login__brand-img {
    height: 104px;
    width: auto;
    object-fit: contain;
    /* the blue logo sits on a soft frosted tile so it stays readable on the photo */
    background: rgba(255, 255, 255, 0.92);
    padding: 8px 12px;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
}

/* ── Mobile brand inside card ────────────────────────────────── */
.mrp-login__mobile-brand {
    display: flex;
    justify-content: center;
    margin-bottom: var(--space-5);
}

.mrp-login__mobile-brand-img {
    height: 84px;
    width: auto;
    object-fit: contain;
}

/* ── Card header ─────────────────────────────────────────────── */
.mrp-login__card-header {
    margin-bottom: var(--space-5);
    text-align: center;
}

.mrp-login__card-title {
    font-size: var(--text-xl);
    font-weight: var(--fw-bold);
    color: var(--mrp-text-primary);
    margin-bottom: var(--space-1);
    letter-spacing: -0.01em;
}

.mrp-login__card-sub {
    font-size: var(--text-sm);
    color: var(--mrp-text-muted);
}

.mrp-login__about-trigger {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    margin-top: var(--space-3);
    padding: 0;
    border: none;
    background: none;
    font-size: var(--text-sm);
    font-weight: var(--fw-semibold);
    color: var(--mrp-primary);
    cursor: pointer;
    text-decoration: underline;
    text-underline-offset: 3px;
    transition: opacity var(--transition-fast);
}

.mrp-login__about-trigger:hover {
    opacity: 0.8;
}

.mrp-login__about-trigger i {
    font-size: 1rem;
    text-decoration: none;
}

/* ── Status bar ──────────────────────────────────────────────── */
.mrp-login__status {
    background: var(--mrp-success-soft);
    color: var(--mrp-success);
    border-radius: var(--radius-md);
    padding: var(--space-3) var(--space-4);
    font-size: var(--text-sm);
    font-weight: var(--fw-medium);
    margin-bottom: var(--space-4);
    text-align: center;
}

/* ── Form ────────────────────────────────────────────────────── */
.mrp-login__form {
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
}

/* ── Label ───────────────────────────────────────────────────── */
.mrp-login__label {
    display: block;
    font-size: var(--text-xs);
    font-weight: var(--fw-semibold);
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: var(--mrp-text-muted);
    margin-bottom: var(--space-2);
}

/* ── Input wrapper ───────────────────────────────────────────── */
.mrp-login__input-wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.mrp-login__input-icon {
    position: absolute;
    left: var(--space-3);
    color: var(--mrp-text-muted);
    pointer-events: none;
    flex-shrink: 0;
}

[dir="rtl"] .mrp-login__input-icon {
    left: auto;
    right: var(--space-3);
}

/* ── Input ───────────────────────────────────────────────────── */
.mrp-login__input {
    width: 100%;
    min-height: var(--touch-target);
    background: var(--mrp-surface-alt);
    border: 1px solid var(--mrp-border-input);
    border-radius: var(--radius-md);
    padding: 0 var(--space-4) 0 calc(var(--space-3) + 16px + var(--space-3));
    font-family: inherit;
    font-size: var(--text-base);
    color: var(--mrp-text-primary);
    outline: none;
    transition: border-color var(--transition-fast), box-shadow var(--transition-fast);
}

[dir="rtl"] .mrp-login__input {
    padding: 0 calc(var(--space-3) + 16px + var(--space-3)) 0 var(--space-4);
}

.mrp-login__input--with-toggle {
    padding-right: calc(var(--space-3) + 16px + var(--space-3));
}

[dir="rtl"] .mrp-login__input--with-toggle {
    padding-right: calc(var(--space-3) + 16px + var(--space-3));
    padding-left: calc(var(--space-3) + 16px + var(--space-3));
}

.mrp-login__input:focus {
    border-color: var(--mrp-primary);
    box-shadow: 0 0 0 3px var(--mrp-primary-soft);
}

.mrp-login__input--error {
    border-color: var(--mrp-danger);
}

.mrp-login__input--error:focus {
    box-shadow: 0 0 0 3px var(--mrp-danger-soft);
}

.mrp-login__input::placeholder {
    color: var(--mrp-text-muted);
}

/* ── Password toggle ─────────────────────────────────────────── */
.mrp-login__toggle-pw {
    position: absolute;
    right: var(--space-3);
    color: var(--mrp-text-muted);
    background: none;
    border: none;
    cursor: pointer;
    display: flex;
    align-items: center;
    padding: 4px;
    border-radius: var(--radius-sm);
    transition: color var(--transition-fast);
}

[dir="rtl"] .mrp-login__toggle-pw {
    right: auto;
    left: var(--space-3);
}

.mrp-login__toggle-pw:hover {
    color: var(--mrp-text-primary);
}

/* ── Error text ──────────────────────────────────────────────── */
.mrp-login__error {
    font-size: var(--text-xs);
    color: var(--mrp-danger);
    margin-top: var(--space-1);
}

/* ── Remember + forgot row ───────────────────────────────────── */
.mrp-login__row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin: var(--space-2) 0 var(--space-4);
    gap: var(--space-3);
}

.mrp-login__remember {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    font-size: var(--text-sm);
    color: var(--mrp-text-secondary);
    cursor: pointer;
}

.mrp-login__checkbox {
    width: 16px;
    height: 16px;
    accent-color: var(--mrp-primary);
    cursor: pointer;
    flex-shrink: 0;
}

.mrp-login__forgot {
    font-size: var(--text-sm);
    color: var(--mrp-primary);
    font-weight: var(--fw-medium);
    text-decoration: none;
    white-space: nowrap;
    transition: opacity var(--transition-fast);
}

.mrp-login__forgot:hover {
    opacity: 0.75;
}

/* ── Submit button ───────────────────────────────────────────── */
.mrp-login__submit {
    font-size: var(--text-md);
    letter-spacing: 0.02em;
    gap: var(--space-2);
}

/* ── Spinner ─────────────────────────────────────────────────── */
.mrp-login__spinner {
    animation: mrp-spin 0.8s linear infinite;
}

@keyframes mrp-spin {
    from { transform: rotate(0deg); }
    to   { transform: rotate(360deg); }
}

/* ── Divider ─────────────────────────────────────────────────── */
.mrp-login__divider {
    display: flex;
    align-items: center;
    gap: var(--space-3);
    margin: var(--space-5) 0 var(--space-4);
}

.mrp-login__hint {
    font-size: var(--text-xs);
    color: var(--mrp-text-muted);
    margin-top: calc(-1 * var(--space-2));
}

.mrp-login__divider::before,
.mrp-login__divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: var(--mrp-border);
}

.mrp-login__divider span {
    font-size: var(--text-xs);
    color: var(--mrp-text-muted);
    white-space: nowrap;
}

/* ══════════════════════════════════════════════════════════════
   DESKTOP LAYOUT — two columns at 768px+
══════════════════════════════════════════════════════════════ */
@media (min-width: 768px) {

    /* Switch to row layout */
    .mrp-login {
        flex-direction: row;
    }

    /* Show the left panel */
    .mrp-login__left {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        z-index: 1;
        flex: 0 0 55%;
        padding: var(--space-8) var(--space-10);
    }

    /* Right panel becomes fixed width */
    .mrp-login__right {
        flex: 0 0 45%;
        background: transparent;
        backdrop-filter: none;
        border-left: none;
        padding: var(--space-8) var(--space-8);
    }

    [data-theme="dark"] .mrp-login__right {
        background: transparent;
    }

    /* Hide mobile brand inside card */
    .mrp-login__mobile-brand {
        display: none;
    }

    /* Card on desktop — no card shadow needed, panel provides depth */
    .mrp-login__card {
        background: var(--mrp-surface);
        max-width: 340px;
        box-shadow: var(--shadow-float);
    }
}

/* ── Brand block ─────────────────────────────────────────────── */
.mrp-login__brand {
    display: flex;
    align-items: center;
    gap: var(--space-3);
}

/* ── Hero text ───────────────────────────────────────────────── */
.mrp-login__hero {
    flex: 0 0 auto;
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: var(--space-6) 0 var(--space-5);
}

.mrp-login__hero-label {
    font-size: 1.5rem;
    font-weight: var(--fw-semibold);
    text-transform: uppercase;
    letter-spacing: 0.12em;
    color: #4FC3E8;
    margin-bottom: var(--space-4);
    margin-top: 0px;
}

.mrp-login__hero-title {
    font-size: 46px;
    font-weight: var(--fw-bold);
    color: #FFFFFF;
    text-shadow: 0 2px 10px rgba(10, 30, 90, 0.45);
    line-height: 1.02;
    letter-spacing: -0.03em;
    margin-bottom: var(--space-4);
}

.mrp-login__hero-sub {
    font-size: var(--text-md);
    color: rgba(255, 255, 255, 0.95);
    text-shadow: 0 1px 6px rgba(10, 30, 90, 0.45);
    line-height: 1.7;
    max-width: 440px;
}

/* ── Feature card grid ───────────────────────────────────────── */
.mrp-login__feature-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
    margin-bottom: var(--space-6);
}

.mrp-login__feature-card {
    display: flex;
    flex-direction: column;
    gap: 8px;
    padding: 12px 12px 10px;
    border-radius: 10px;
    border: 1px solid rgba(255, 255, 255, 0.13);
    background: transparent;
    backdrop-filter: blur(1px);
    -webkit-backdrop-filter: blur(1px);
    transition: border-color 0.2s ease, background 0.2s ease;
}

.mrp-login__feature-card:hover {
    border-color: rgba(29, 158, 117, 0.50);
    background: rgba(29, 158, 117, 0.06);
}

.mrp-login__feature-icon {
    width: 30px;
    height: 30px;
    border-radius: 7px;
    background: rgba(29, 158, 117, 0.18);
    display: flex;
    align-items: center;
    justify-content: center;
    color: #4FC3E8;
    flex-shrink: 0;
}

.mrp-login__feature-name {
    font-size: 12px;
    font-weight: var(--fw-semibold);
    color: #FFFFFF;
    line-height: 1.3;
    margin: 0;
}

.mrp-login__feature-desc {
    font-size: 11px;
    color: rgba(255, 255, 255, 0.50);
    line-height: 1.4;
    margin: 0;
}

/* ── Bottom tagline ──────────────────────────────────────────── */
.mrp-login__tagline {
    font-size: var(--text-lg);
    font-weight: var(--fw-bold);
    color: #FFFFFF;
    letter-spacing: 0.02em;
    opacity: 0.90;
}

/* ══════════════════════════════════════════════════════════════
   LOGIN v2 — big app name, clear feature boxes, wide photo,
   card pushed right, proper phone layout
══════════════════════════════════════════════════════════════ */
.mrp-login__bg-overlay {
    background: linear-gradient(105deg,
        rgba(18, 62, 190, 0.70) 0%,
        rgba(24, 76, 205, 0.52) 38%,
        rgba(29, 84, 216, 0.18) 70%,
        rgba(29, 84, 216, 0.04) 100%);
}

/* Arabic (right-to-left): the text sits on the right, so the tint flips too */
[dir="rtl"] .mrp-login__bg-overlay {
    background: linear-gradient(255deg,
        rgba(18, 62, 190, 0.70) 0%,
        rgba(24, 76, 205, 0.52) 38%,
        rgba(29, 84, 216, 0.18) 70%,
        rgba(29, 84, 216, 0.04) 100%);
}

.mrp-login__brand {
    display: flex;
    align-items: center;
    gap: var(--space-5);
}
.mrp-login__brand-img { height: 110px; }

.mrp-login__brand-name,
.mrp-login__m-name {
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    color: #FFFFFF;
    text-shadow: 0 2px 12px rgba(8, 30, 110, 0.60);
}
.mrp-login__brand-main {
    font-size: clamp(1.7rem, 2.6vw, 2.5rem);
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: -0.01em;
}
.mrp-login__brand-short {
    font-size: clamp(1.3rem, 2vw, 1.9rem);
    font-weight: 800;
    letter-spacing: 0.08em;
    color: #FFD66B;
}

.mrp-login__hero-label {
    font-size: 0.95rem;
    letter-spacing: 0.12em;
    color: #FFFFFF;
    text-shadow: 0 1px 8px rgba(8, 30, 110, 0.6);
}
.mrp-login__hero-title {
    font-size: clamp(2rem, 3.4vw, 3.1rem);
    line-height: 1.12;
    max-width: 640px;
}
.mrp-login__hero-sub {
    font-size: 1.05rem;
    max-width: 560px;
}
.mrp-login__hero-line {
    margin: 0;
    font-size: 1.25rem;
    font-weight: 600;
    line-height: 1.5;
    color: #FFFFFF;
    text-shadow: 0 1px 8px rgba(8, 30, 110, 0.6);
}

/* Feature boxes — solid dark-blue glass so they are always readable */
.mrp-login__feature-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));   /* two boxes a row */
    gap: 12px;
    max-width: 560px;
}
.mrp-login__feature-card {
    flex-direction: row;
    align-items: center;
    gap: 12px;
    padding: 14px 14px;
    border-radius: 14px;
    background: rgba(66, 118, 238, 0.62);
    border: 1px solid rgba(255, 255, 255, 0.5);
    box-shadow: 0 6px 18px rgba(6, 24, 90, 0.22);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}
.mrp-login__feature-card:hover {
    background: rgba(66, 118, 238, 0.8);
    border-color: #FFD66B;
}
.mrp-login__feature-icon {
    width: 40px;
    height: 40px;
    border-radius: 11px;
    background: #FFFFFF;
    color: #1D54D8;
}
.mrp-login__feature-name {
    font-size: 14.5px;
    font-weight: 700;
    color: #FFFFFF;
}
.mrp-login__feature-desc {
    font-size: 12.5px;
    color: rgba(255, 255, 255, 0.92);
    margin-top: 2px;
}
.mrp-login__tagline {
    font-size: 1.35rem;
    text-shadow: 0 2px 10px rgba(8, 30, 110, 0.6);
    opacity: 1;
}

/* the card-top logo is replaced by the phone hero below */
.mrp-login__mobile-brand { display: none !important; }

/* phone-only blocks are hidden on desktop */
.mrp-login__m-hero,
.mrp-login__m-features { display: none; }

/* ── Desktop: card moved to the right ───────────────────────── */
@media (min-width: 768px) {
    .mrp-login__left  { flex: 0 0 62%; }
    .mrp-login__right {
        flex: 1 1 38%;
        justify-content: flex-end;
        padding-right: clamp(28px, 6vw, 110px);
    }
    [dir="rtl"] .mrp-login__right {
        justify-content: flex-start;
        padding-right: var(--space-8);
        padding-left: clamp(28px, 6vw, 110px);
    }
    .mrp-login__card { max-width: 350px; }
}
@media (min-width: 768px) and (max-width: 1100px) {
    .mrp-login__brand-img { height: 84px; }
}

/* ── Phones ─────────────────────────────────────────────────── */
@media (max-width: 767px) {
    .mrp-login { min-height: 100dvh; }
    .mrp-login__bg { background-position: 62% top; }
    .mrp-login__bg-overlay {
        background: linear-gradient(180deg,
            rgba(18, 62, 190, 0.72) 0%,
            rgba(24, 76, 205, 0.48) 45%,
            rgba(29, 84, 216, 0.30) 100%);
    }
    .mrp-login__m-hero {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 10px;
        padding: max(56px, env(safe-area-inset-top)) 20px 4px;
    }
    .mrp-login__m-logo {
        height: 92px;
        width: auto;
        background: rgba(255, 255, 255, 0.94);
        padding: 8px 12px;
        border-radius: 14px;
        box-shadow: 0 4px 14px rgba(6, 24, 90, 0.25);
    }
    .mrp-login__m-name { align-items: center; }
    .mrp-login__m-name .mrp-login__brand-main { font-size: 1.75rem; }
    .mrp-login__m-name .mrp-login__brand-short { font-size: 1.3rem; }
    .mrp-login__m-title {
        margin: 0;
        font-size: 1.02rem;
        font-weight: 600;
        line-height: 1.5;
        color: #FFFFFF;
        text-shadow: 0 1px 8px rgba(8, 30, 110, 0.6);
        max-width: 340px;
    }
    .mrp-login__right {
        flex: 0 0 auto;
        padding: var(--space-4) var(--space-4) var(--space-4);
    }
    .mrp-login__card {
        max-width: 440px;
        padding: var(--space-5);
        box-shadow: 0 14px 40px rgba(6, 24, 90, 0.35);
    }
    .mrp-login__m-features {
        position: relative;
        z-index: 1;
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
        padding: 6px var(--space-4) max(var(--space-8), env(safe-area-inset-bottom));
        max-width: 480px;
        width: 100%;
        margin: 0 auto;
    }
    .mrp-login__m-features .mrp-login__feature-card { padding: 11px 10px; gap: 9px; }
    .mrp-login__m-features .mrp-login__feature-icon { width: 34px; height: 34px; }
    .mrp-login__m-features .mrp-login__feature-name { font-size: 12.5px; }
    .mrp-login__m-features .mrp-login__feature-desc { font-size: 11px; }
    .mrp-login__tagline--m {
        grid-column: 1 / -1;
        text-align: center;
        font-size: 1.05rem;
        margin: 6px 0 0;
    }
}
</style>
