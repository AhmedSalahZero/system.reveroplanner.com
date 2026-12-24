// ══════════════════════════════════════════════════════════════════
//  authPages.test.js
//
//  Sign-in and account-recovery screens: Login, Forgot Password, Reset
//  Password, Verify Email (6-digit code) and Confirm Password.
//   - typing and pressing the button/Enter sends the right request
//   - the password is wiped after a login attempt, errors are shown
//   - the language button switches English ↔ Arabic (text and direction)
//   - the verification code boxes: typing, Backspace, paste, resend
// ══════════════════════════════════════════════════════════════════
import { readFileSync } from 'node:fs';
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);

import { saved, router, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import { useAuthStore } from '@/stores/useAuthStore';
import Login from '@/Pages/Auth/Login.vue';
import ForgotPassword from '@/Pages/Auth/ForgotPassword.vue';
import ResetPassword from '@/Pages/Auth/ResetPassword.vue';
import VerifyEmail from '@/Pages/Auth/VerifyEmail.vue';
import ConfirmPassword from '@/Pages/Auth/ConfirmPassword.vue';

beforeEach(() => resetRecorders());
const submitForm = (w) => w.find('form').trigger('submit');

describe('Login', () => {
    it('shows the app name and the sign-in form in English', () => {
        const w = openPage(Login);
        expect(w.text()).toContain('Real Estate Vero Planner');
        expect(w.text()).toContain('(REVERO)');
        expect(w.text()).toContain('Sign In');
        expect(w.text()).toContain('Remember me');
        expect(w.text()).toContain('Forgot password?');
    });

    it('typing the email and password then Sign In posts them to login', async () => {
        const w = openPage(Login);
        await w.find('input#email').setValue('admin@magic-reveroplanner.test');
        await w.find('input#password').setValue('password');
        await submitForm(w);
        expect(saved).toHaveLength(1);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/login' });
        expect(saved[0].data).toMatchObject({ email: 'admin@magic-reveroplanner.test', password: 'password', remember: false, locale: 'en' });
    });

    it('Remember me is sent when ticked', async () => {
        const w = openPage(Login);
        await w.find('input[type="checkbox"]').setValue(true);
        await submitForm(w);
        expect(saved[0].data.remember).toBe(true);
    });

    it('the password box is emptied after the attempt, the email stays', async () => {
        const w = openPage(Login);
        await w.find('input#email').setValue('a@b.com');
        await w.find('input#password').setValue('secret');
        await submitForm(w);
        await flushPromises();
        expect(w.find('input#password').element.value).toBe('');
        expect(w.find('input#email').element.value).toBe('a@b.com');
    });

    it('the eye button shows and hides the password', async () => {
        const w = openPage(Login);
        expect(w.find('input#password').attributes('type')).toBe('password');
        await w.find('button.us-password-toggle').trigger('click');
        expect(w.find('input#password').attributes('type')).toBe('text');
        await w.find('button.us-password-toggle').trigger('click');
        expect(w.find('input#password').attributes('type')).toBe('password');
    });

    it('shows the wrong-password error under the email box', async () => {
        const w = openPage(Login);
        w.vm.$.setupState.form.setError('email', 'These credentials do not match our records.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('These credentials do not match our records.');
    });

    it('an unverified account shows the "verify first" message with a link to the verification page', async () => {
        const w = openPage(Login);
        await w.find('input#email').setValue('new@user.com');
        w.vm.$.setupState.form.setError('needs_verification', '1');
        await w.vm.$nextTick();
        expect(w.text()).toContain('Please verify your email address before signing in.');
        const link = w.findAll('a').find((a) => a.text().includes('Go to email verification'));
        expect(link.attributes('href')).toContain('/verification.notice?email=new%40user.com');
    });

    it('a status message (e.g. "password reset") is shown', () => {
        expect(openPage(Login, { status: 'Your password has been reset.' }).text()).toContain('Your password has been reset.');
    });

    it('hides the Forgot password link when resetting is switched off', () => {
        expect(openPage(Login, { canResetPassword: false }).text()).not.toContain('Forgot password?');
    });

    it('the language button switches to Arabic: Arabic name, right-to-left, tells the server', async () => {
        const w = openPage(Login);
        await w.find('button.mrp-login__ctrl-btn').trigger('click');
        expect(useAuthStore().locale).toBe('ar');
        expect(document.documentElement.getAttribute('dir')).toBe('rtl');
        expect(router.post).toHaveBeenCalledWith('/guest.locale', { locale: 'ar' });
        expect(w.text()).toContain('فيـرو للدراسات المالية للمشاريع العقارية');
        expect(w.text()).toContain('(ريفيرو)');
        expect(w.text()).toContain('تسجيل الدخول');
    });

    it('signing in while in Arabic sends locale ar', async () => {
        const w = openPage(Login);
        await w.find('button.mrp-login__ctrl-btn').trigger('click');
        await submitForm(w);
        expect(saved[0].data.locale).toBe('ar');
    });

    it('remembers the language chosen earlier', async () => {
        localStorage.setItem('rvp_locale', 'ar');
        const w = openPage(Login);
        await w.vm.$nextTick();
        expect(useAuthStore().locale).toBe('ar');
        expect(w.text()).toContain('(ريفيرو)');
    });

    it('opening the page is not a choice of language: an Arabic account still opens in Arabic', async () => {
        openPage(Login);
        expect(useAuthStore().locale).toBe('en');
        useAuthStore().init({ id: 1, role: 'user', locale: 'ar' });
        expect(useAuthStore().locale).toBe('ar');
    });

    it('the dark theme is switched off: the page always uses the light blue theme', () => {
        localStorage.setItem('rvp_theme', 'dark');
        openPage(Login);
        expect(document.documentElement.getAttribute('data-theme')).toBe('navy');
    });

    it('shows the new headline, the two promise lines and the closing line — and no long paragraph', () => {
        const w = openPage(Login);
        expect(w.find('.mrp-login__hero-title').text()).toBe('From Land To Profit - Feasibility Studies In Minutes');
        expect(w.findAll('[data-test="hero-line"]').map((l) => l.text())).toEqual(['Decide with confidence', 'Build with certainty']);
        expect(w.find('.mrp-login__tagline').text()).toBe('Always up to date, and Ready to Show Your Investors');
        expect(w.text()).not.toContain('Build bulletproof');
        expect(w.text()).not.toContain('From land to profit');
        expect(w.find('.mrp-login__hero-sub').exists()).toBe(false);
    });

    it('has the same headline, lines and closing line in Arabic', async () => {
        const w = openPage(Login);
        await w.find('button.mrp-login__ctrl-btn').trigger('click');
        expect(w.find('.mrp-login__hero-title').text()).toBe('من الأرض إلى الربح - دراسات الجدوى في دقائق');
        expect(w.findAll('[data-test="hero-line"]').map((l) => l.text())).toEqual(['قرارك أوضح', 'وبناؤك أضمن']);
        expect(w.find('.mrp-login__tagline').text()).toBe('محدَّثة دائمًا.. وجاهزة لعرضها على مستثمريك');
    });

    it('lays the boxes out two a row, lighter blue, with a narrower sign-in card', () => {
        const css = readFileSync('resources/js/Pages/Auth/Login.vue', 'utf8');
        expect(css).toContain('grid-template-columns: repeat(2, minmax(0, 1fr));   /* two boxes a row */');
        expect(css).not.toMatch(/\.mrp-login__feature-grid \{\s*grid-template-columns: repeat\(3/);
        expect(css).toContain('background: rgba(66, 118, 238, 0.62);');
        expect(css).not.toContain('rgba(10, 38, 130, 0.72)');
        expect(css).toContain('max-width: 340px;\n        box-shadow: var(--shadow-float);');
        expect(css).toContain('.mrp-login__card { max-width: 350px; }');
    });

    it('lists the four feature boxes — Secure Sharing and Team Management are gone', () => {
        const w = openPage(Login);
        ['Cash Flow', 'IRR & Sensitivity', 'Portfolio View', 'Arabic & English'].forEach((f) => expect(w.text()).toContain(f));
        expect(w.text()).not.toContain('Secure Sharing');
        expect(w.text()).not.toContain('Team Management');
        expect(w.findAll('.mrp-login__left .mrp-login__feature-card')).toHaveLength(4);
    });

    it('does not offer the two removed boxes in Arabic either', async () => {
        const w = openPage(Login);
        await w.find('button.mrp-login__ctrl-btn').trigger('click');
        expect(w.text()).not.toContain('مشاركة آمنة');
        expect(w.text()).not.toContain('إدارة الفريق');
    });
});

describe('Forgot password', () => {
    it('Send Reset Link posts the email', async () => {
        const w = openPage(ForgotPassword);
        await w.find('input#email').setValue('a@b.com');
        await submitForm(w);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/password.email' });
        expect(saved[0].data).toMatchObject({ email: 'a@b.com', locale: 'en' });
    });

    it('does not send twice while a request is in progress', async () => {
        const w = openPage(ForgotPassword);
        w.vm.$.setupState.form.processing = true;
        await submitForm(w);
        expect(saved).toHaveLength(0);
    });

    it('shows the status line and an email error', async () => {
        const w = openPage(ForgotPassword, { status: 'We have emailed your password reset link.' });
        expect(w.text()).toContain('We have emailed your password reset link.');
        w.vm.$.setupState.form.setError('email', 'We can\'t find a user with that email address.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('We can\'t find a user with that email address.');
    });
});

describe('Reset password', () => {
    it('posts the token, email and both passwords, then clears the passwords', async () => {
        const w = openPage(ResetPassword, { email: 'a@b.com', token: 'tok123' });
        await w.find('input#password').setValue('NewPass123!');
        await w.find('input#password_confirmation').setValue('NewPass123!');
        await submitForm(w);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/password.store' });
        expect(saved[0].data).toMatchObject({ token: 'tok123', email: 'a@b.com', password: 'NewPass123!', password_confirmation: 'NewPass123!' });
        await flushPromises();
        expect(w.find('input#password').element.value).toBe('');
    });

    it('shows password errors', async () => {
        const w = openPage(ResetPassword, { email: 'a@b.com', token: 't' });
        w.vm.$.setupState.form.setError('password', 'The password must be at least 8 characters.');
        w.vm.$.setupState.form.setError('password_confirmation', 'The passwords do not match.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The password must be at least 8 characters.');
        expect(w.text()).toContain('The passwords do not match.');
    });
});

describe('Verify email', () => {
    const open = (props = {}) => openPage(VerifyEmail, { email: 'new@user.com', ...props });
    const digits = (w) => w.findAll('.mrp-verify-digits input');

    it('has six code boxes', () => expect(digits(open())).toHaveLength(6));

    it('typing six digits builds the code and Verify posts it', async () => {
        const w = open();
        for (let i = 0; i < 6; i++) await digits(w)[i].setValue(String(i + 1));
        await submitForm(w);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/verification.verify-code' });
        expect(saved[0].data).toMatchObject({ email: 'new@user.com', code: '123456' });
    });

    it('letters are ignored — only the last digit typed in a box counts', async () => {
        const w = open();
        await digits(w)[0].setValue('a');
        await digits(w)[1].setValue('47');
        await submitForm(w);
        expect(saved[0].data.code).toBe('7');
    });

    it('pasting a code fills the boxes (extra characters and non-digits dropped)', async () => {
        const w = open();
        await w.find('.mrp-verify-digits').trigger('paste', { clipboardData: { getData: () => '12-34 5678' } });
        await submitForm(w);
        expect(saved[0].data.code).toBe('123456');
    });

    it('Resend posts the email to verification.resend and shows the "sent" notice when the server says so', async () => {
        const w = open({ status: 'verification-code-sent' });
        expect(w.text()).toContain('A new verification code has been sent');
        await findButton(w, 'Resend Verification Code').trigger('click');
        expect(saved[0]).toMatchObject({ method: 'post', url: '/verification.resend' });
        expect(saved[0].data.email).toBe('new@user.com');
    });

    it('shows a wrong-code error', async () => {
        const w = open();
        w.vm.$.setupState.form.setError('code', 'The code is invalid.');
        await w.vm.$nextTick();
        expect(w.text()).toContain('The code is invalid.');
    });
});

describe('Confirm password', () => {
    it('Confirm posts the password to password.confirm and clears it', async () => {
        const w = openPage(ConfirmPassword, {}, { stubs: { GuestLayout: { template: '<div><slot /></div>' } } });
        await w.find('input#password').setValue('mypassword');
        await submitForm(w);
        expect(saved[0]).toMatchObject({ method: 'post', url: '/password.confirm' });
        expect(saved[0].data.password).toBe('mypassword');
        await flushPromises();
        expect(w.find('input#password').element.value).toBe('');
    });
});
