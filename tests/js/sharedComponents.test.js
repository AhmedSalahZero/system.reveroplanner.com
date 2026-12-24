// ══════════════════════════════════════════════════════════════════
//  sharedComponents.test.js
//
//  The small building blocks that many pages share, tested directly
//  (page tests only ever see them stubbed or half-used):
//    PaymentTermsPicker, SettingsModal, Modal, Dropdown, DropdownLink,
//    Checkbox, TextInput, FeatureIntroModal, ProjectNav, PwaInstallBanner,
//    AuthLayout, GuestLayout.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { reactive } from 'vue';
import { mount, flushPromises, config } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

// The install-prompt logic is tested elsewhere; here the banner is driven by fake switches.
const pwa = vi.hoisted(() => ({ calls: [] }));
vi.mock('@/composables/usePwaInstall', async () => {
    const { ref: r } = await import('vue');
    pwa.showBanner = r(false);
    pwa.showIosBanner = r(false);
    pwa.choice = { outcome: 'accepted' };
    return {
        initPwaInstallListener: () => pwa.calls.push('init'),
        usePwaInstall: () => ({
            showBanner: pwa.showBanner,
            showIosBanner: pwa.showIosBanner,
            install: async () => { pwa.calls.push('install'); return pwa.choice; },
            dismiss: () => pwa.calls.push('dismiss'),
            dismissIos: () => pwa.calls.push('dismissIos'),
        }),
    };
});

import axios from 'axios';
import { router, resetRecorders } from './_pageHelpers.js';
import { useAuthStore } from '@/stores/useAuthStore';
import PaymentTermsPicker from '@/Components/PaymentTermsPicker.vue';
import SettingsModal from '@/Components/SettingsModal.vue';
import Modal from '@/Components/Modal.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import Checkbox from '@/Components/Checkbox.vue';
import TextInput from '@/Components/TextInput.vue';
import FeatureIntroModal from '@/Components/FeatureIntroModal.vue';
import ProjectNav from '@/Components/ProjectNav.vue';
import PwaInstallBanner from '@/Components/PwaInstallBanner.vue';
import AuthLayout from '@/Layouts/AuthLayout.vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';

beforeEach(() => {
    config.global.mocks = { route: (...a) => globalThis.route(...a) };
    resetRecorders();
    axios.post.mockReset();
    pwa.calls.length = 0;
    pwa.showBanner.value = false;
    pwa.showIosBanner.value = false;
    pwa.choice = { outcome: 'accepted' };
});
afterEach(() => { document.body.innerHTML = ''; });

const btn = (w, text) => w.findAll('button').find((b) => b.text().trim() === text);

// ───────────────────────── PaymentTermsPicker ─────────────────────────
describe('PaymentTermsPicker', () => {
    const plans = [{ id: 1, name: 'Gold' }, { id: 2, name: 'Silver' }];
    const make = (terms = {}, props = {}) => {
        const state = reactive({ payment_mode: 'cash', cash_month_offset: 0, installment_plan_id: null, installment_start_month_offset: 0, loan_down_payment_percent: null, loan_annual_rate: null, loan_term_months: null, loan_installment_interval: 'monthly', loan_disbursement_month_offset: 0, customized_rows: [], ...terms });
        const w = mount(PaymentTermsPicker, { props: { terms: state, installmentPlans: plans, anchorMonth: '2027-01', totalAmount: 1000, ...props } });
        return { w, state };
    };
    const pick = async (w, mode) => { await w.find(`input[type="radio"][value="${mode}"]`).setValue(); };

    it('offers Cash, Installments, Loan and Customized — no Loan when not allowed', () => {
        expect(make().w.text()).toMatch(/Cash[\s\S]*Installments[\s\S]*Loan[\s\S]*Customized/);
        const noLoan = make({}, { allowLoan: false }).w;
        expect(noLoan.find('input[type="radio"][value="loan"]').exists()).toBe(false);
        expect(noLoan.find('input[type="radio"][value="cash"]').exists()).toBe(true);
    });

    it('selector layout: one drop-down for the method, only the boxes it needs beside it', async () => {
        const { w, state } = make({}, { selector: true, allowLoan: false });
        expect(w.find('input[type="radio"]').exists()).toBe(false);
        const mode = w.find('[data-test="pt-mode"]');
        expect(mode.findAll('option').map((o) => o.text())).toEqual(['Cash', 'Installments', 'Customized']);
        // cash: one month box, no schedule button
        expect(w.findAll('input[type="number"]')).toHaveLength(1);
        expect(w.find('[data-test="pt-schedule"]').exists()).toBe(false);
        await w.findAll('input[type="number"]')[0].setValue(4);
        expect(state.cash_month_offset).toBe(4);
        // installments: plan + start month + schedule button
        await mode.setValue('installments');
        expect(w.findAll('select')).toHaveLength(2);
        expect(w.find('[data-test="pt-schedule"]').exists()).toBe(true);
        await w.findAll('select')[1].setValue(2);
        expect(state.installment_plan_id).toBe(2);
        // customized: the rows table comes under the line
        await mode.setValue('customized');
        expect(w.text()).toContain('Add Payment Row');
        expect(w.find('[data-test="pt-schedule"]').exists()).toBe(true);
    });

    it('switching the mode switches the boxes and every box writes to the terms', async () => {
        const { w, state } = make();
        await w.find('input[type="number"]').setValue('4');
        expect(state.cash_month_offset).toBe(4);

        await pick(w, 'installments');
        expect(state.payment_mode).toBe('installments');
        await w.find('select').setValue(2);
        await w.find('input[type="number"]').setValue('3');
        expect(state.installment_plan_id).toBe(2);
        expect(state.installment_start_month_offset).toBe(3);

        await pick(w, 'loan');
        const nums = w.findAll('input[type="number"]');
        for (const [i, v] of ['20', '12.5', '60', '1'].entries()) await nums[i].setValue(v);
        await w.find('select').setValue('quarterly');
        expect(state).toMatchObject({ loan_down_payment_percent: 20, loan_annual_rate: 12.5, loan_term_months: 60, loan_disbursement_month_offset: 1 });
    });

    it('shows the down payment and loan amount worked out from the total', async () => {
        const { w } = make({ payment_mode: 'loan', loan_down_payment_percent: 25 });
        expect(w.text()).toContain('250');
        expect(w.text()).toContain('750');
    });

    it('Customized: Add row, typing a % fills the amount, typing an amount fills the %, Remove deletes', async () => {
        const { w, state } = make({ payment_mode: 'customized' });
        await w.find('.mrp-link-btn').trigger('click');
        await w.find('.mrp-link-btn').trigger('click');
        expect(state.customized_rows).toHaveLength(2);

        const first = () => w.findAll('tbody tr')[0];
        await first().findAll('input')[1].setValue('10');          // percent
        expect(state.customized_rows[0].amount).toBe(100);

        const amount = first().findAllComponents({ name: 'FormattedNumberInput' })[0] ?? w.findComponent('tbody tr .mrp-table-num:nth-child(3) input');
        if (amount.exists?.() !== false && amount.vm) amount.vm.$emit('update:modelValue', 400);
        else await first().findAll('input')[2].setValue('400');
        await flushPromises();
        expect(state.customized_rows[0].percent).toBe(40);

        await w.find('button[title="Remove"]').trigger('click');
        expect(state.customized_rows).toHaveLength(1);
    });

    it('a percent is not turned into an amount when there is no total', async () => {
        const { w, state } = make({ payment_mode: 'customized', customized_rows: [{ month_offset: 0, percent: null, amount: 0 }] }, { totalAmount: 0 });
        await w.findAll('tbody tr')[0].findAll('input')[1].setValue('10');
        expect(state.customized_rows[0].amount).toBe(0);
    });

    it('See Payment Schedule sends the terms, shows the rows, and Close hides them', async () => {
        axios.post.mockResolvedValue({ data: { rows: [{ due_type: 'installment', month: 3, amount: 125 }] } });
        const { w } = make({ payment_mode: 'installments', installment_plan_id: 1 });
        const open = w.findAll('button').find((b) => /schedule/i.test(b.text()));
        await open.trigger('click');
        await flushPromises();

        expect(axios.post).toHaveBeenCalledWith('/payment-terms.preview', expect.objectContaining({ mode: 'installments', anchor_month: '2027-01', total_amount: 1000, installment_plan_id: 1 }));
        expect(w.text()).toContain('125');
        await btn(w, 'Close').trigger('click');
        expect(w.find('.mrp-modal-overlay').exists()).toBe(false);
    });

    it('there is no schedule button for Cash', () => {
        expect(make().w.findAll('button').some((b) => /schedule/i.test(b.text()))).toBe(false);
    });
});

// ───────────────────────── SettingsModal ─────────────────────────
describe('SettingsModal', () => {
    it('is empty when closed; open shows title, content and footer', () => {
        expect(mount(SettingsModal, { props: { show: false } }).find('.mrp-modal-overlay').exists()).toBe(false);
        const w = mount(SettingsModal, { props: { show: true, title: 'Add item', wide: true }, slots: { default: '<p>BODY</p>', footer: '<button>OK</button>' } });
        expect(w.text()).toMatch(/Add item[\s\S]*BODY[\s\S]*OK/);
        expect(w.find('.mrp-modal-card').attributes('style')).toContain('680px');
    });

    it('clicking the dark area or pressing Escape asks to close; clicking inside does not', async () => {
        const w = mount(SettingsModal, { props: { show: true, title: 'T' }, slots: { default: '<p class="in">x</p>' }, attachTo: document.body });
        await w.find('.in').trigger('click');
        expect(w.emitted('close')).toBeUndefined();
        await w.find('.mrp-modal-overlay').trigger('click');
        expect(w.emitted('close')).toHaveLength(1);
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('close')).toHaveLength(2);
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'a' }));
        expect(w.emitted('close')).toHaveLength(2);
        const closes = w.emitted('close').length;
        w.unmount();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(closes).toBe(2);
    });

    it('Escape does nothing while it is closed', () => {
        const w = mount(SettingsModal, { props: { show: false }, attachTo: document.body });
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('close')).toBeUndefined();
        w.unmount();
    });
});

// ───────────────────────── Modal (dialog) ─────────────────────────
describe('Modal', () => {
    beforeEach(() => {
        HTMLDialogElement.prototype.showModal = vi.fn();
        HTMLDialogElement.prototype.close = vi.fn();
        vi.useFakeTimers();
    });
    afterEach(() => vi.useRealTimers());

    it('opens: locks page scrolling and shows the content; closing unlocks after a moment', async () => {
        const w = mount(Modal, { props: { show: false, maxWidth: 'lg' }, slots: { default: '<p>HELLO</p>' }, attachTo: document.body });
        expect(w.text()).not.toContain('HELLO');

        await w.setProps({ show: true });
        expect(document.body.style.overflow).toBe('hidden');
        expect(HTMLDialogElement.prototype.showModal).toHaveBeenCalled();
        expect(w.text()).toContain('HELLO');
        expect(w.html()).toContain('sm:max-w-lg');

        await w.setProps({ show: false });
        expect(document.body.style.overflow).toBe('');
        vi.advanceTimersByTime(250);
        await w.vm.$nextTick();
        expect(HTMLDialogElement.prototype.close).toHaveBeenCalled();
        w.unmount();
    });

    it('every width name gives a class', () => {
        for (const size of ['sm', 'md', 'lg', 'xl', '2xl']) {
            const w = mount(Modal, { props: { show: true, maxWidth: size } });
            expect(w.html()).toContain(`sm:max-w-${size}`);
        }
    });

    it('clicking the dark area or Escape closes it — unless it is not closeable', async () => {
        const w = mount(Modal, { props: { show: true }, attachTo: document.body });
        await w.find('.fixed.inset-0.transform').trigger('click');
        expect(w.emitted('close')).toHaveLength(1);
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(w.emitted('close')).toHaveLength(2);
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'x' }));
        expect(w.emitted('close')).toHaveLength(2);

        await w.setProps({ closeable: false });
        await w.find('.fixed.inset-0.transform').trigger('click');
        expect(w.emitted('close')).toHaveLength(2);

        w.unmount();
        expect(document.body.style.overflow).toBe('');
    });
});

// ───────────────────────── Dropdown / DropdownLink ─────────────────────────
describe('Dropdown', () => {
    const make = (props = {}) => mount(Dropdown, { props, slots: { trigger: '<button class="t">Menu</button>', content: '<a class="c">Item</a>' }, attachTo: document.body });
    const shown = (w) => w.find('.absolute.z-50').element.style.display !== 'none';

    it('opens on the trigger, closes on the dark overlay, on the menu itself and on Escape', async () => {
        const w = make();
        expect(shown(w)).toBe(false);
        await w.find('.t').trigger('click');
        expect(shown(w)).toBe(true);
        await w.find('.fixed.inset-0').trigger('click');
        expect(shown(w)).toBe(false);

        await w.find('.t').trigger('click');
        await w.find('.c').trigger('click');
        expect(shown(w)).toBe(false);

        await w.find('.t').trigger('click');
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await w.vm.$nextTick();
        expect(shown(w)).toBe(false);

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })); // closed already: nothing happens
        w.unmount();
    });

    it('aligns left, right or centred and has a width class', () => {
        expect(make({ align: 'left' }).find('.absolute.z-50').classes().join(' ')).toContain('start-0');
        expect(make({ align: 'right' }).find('.absolute.z-50').classes().join(' ')).toContain('end-0');
        expect(make({ align: 'top' }).find('.absolute.z-50').classes()).toContain('origin-top');
        expect(make().find('.absolute.z-50').classes()).toContain('w-48');
    });
});

describe('DropdownLink', () => {
    it('is a link to its address with its text', () => {
        const w = mount(DropdownLink, { props: { href: '/somewhere' }, slots: { default: 'Go' } });
        expect(w.text()).toBe('Go');
        expect(w.html()).toContain('/somewhere');
    });
});

// ───────────────────────── Checkbox / TextInput ─────────────────────────
describe('Checkbox', () => {
    it('shows its state and flips on every click', async () => {
        const w = mount(Checkbox, { props: { checked: false } });
        expect(w.attributes('aria-checked')).toBe('false');
        expect(w.find('svg').exists()).toBe(false);
        await w.trigger('click');
        expect(w.emitted('update:checked')[0]).toEqual([true]);

        await w.setProps({ checked: true });
        expect(w.attributes('aria-checked')).toBe('true');
        expect(w.find('svg').exists()).toBe(true);
        expect(w.classes()).toContain('fk-checkbox--checked');
        await w.trigger('click');
        expect(w.emitted('update:checked')[1]).toEqual([false]);
    });
});

describe('TextInput', () => {
    it('shows the value, reports typing, and can be focused from outside', async () => {
        const w = mount(TextInput, { props: { modelValue: 'abc' }, attachTo: document.body });
        expect(w.find('input').element.value).toBe('abc');
        await w.find('input').setValue('xyz');
        expect(w.emitted('update:modelValue')[0]).toEqual(['xyz']);
        w.vm.focus();
        expect(document.activeElement).toBe(w.find('input').element);
        w.unmount();
    });

    it('takes the cursor by itself when it has autofocus', () => {
        const w = mount(TextInput, { props: { modelValue: '' }, attrs: { autofocus: true }, attachTo: document.body });
        expect(document.activeElement).toBe(w.find('input').element);
        w.unmount();
    });
});

// ───────────────────────── FeatureIntroModal ─────────────────────────
describe('FeatureIntroModal', () => {
    // It teleports itself to <body>, so look there.
    const base = { title: 'Welcome', body: 'Read me', storageKey: 'intro_x' };
    const overlay = () => document.body.querySelector('.mrp-intro-overlay');
    const gotIt = async () => { document.body.querySelector('.mrp-intro-btn').click(); await flushPromises(); };
    const mountIt = async (props) => { const w = mount(FeatureIntroModal, { props, attachTo: document.body }); await flushPromises(); return w; };

    it('appears the first time, "Got it" remembers it and the next visit stays quiet', async () => {
        const w = await mountIt(base);
        expect(document.body.textContent).toContain('Welcome');
        expect(document.body.textContent).toContain('Read me');
        await gotIt();
        expect(localStorage.getItem('intro_x')).toBe('1');
        expect(w.emitted('close')).toHaveLength(1);
        expect(w.emitted('ready')).toHaveLength(1);
        w.unmount();

        const again = await mountIt(base);
        await flushPromises();
        expect(overlay()).toBeNull();
        expect(again.emitted('ready')).toHaveLength(1);
        again.unmount();
    });

    it('clicking the dark area also dismisses; without persist nothing is remembered', async () => {
        const w = await mountIt({ ...base, persist: false });
        overlay().click();
        await flushPromises();
        expect(localStorage.getItem('intro_x')).toBeNull();
        expect(w.emitted('close')).toHaveLength(1);
        w.unmount();
    });

    it('with no key it shows every time', async () => {
        const w = await mountIt({ title: 'T', body: 'B' });
        expect(overlay()).not.toBeNull();
        w.unmount();
    });

    it('controlled by the page: follows "open", says ready when closed, never hides itself', async () => {
        const w = await mountIt({ ...base, controlled: true, open: true });
        expect(overlay()).not.toBeNull();
        expect(w.emitted('ready')).toBeUndefined();

        await gotIt();
        expect(w.emitted('close')).toHaveLength(1);
        expect(overlay()).not.toBeNull();

        await w.setProps({ open: false });
        await flushPromises();
        expect(w.emitted('ready').length).toBeGreaterThan(0);
        expect(overlay()).toBeNull();
        w.unmount();

        const closed = await mountIt({ ...base, controlled: true, open: false });
        expect(closed.emitted('ready')).toHaveLength(1);
        closed.unmount();
    });

    it('works even when the browser refuses to store things', async () => {
        const spy = vi.spyOn(localStorage, 'getItem').mockImplementation(() => { throw new Error('blocked'); });
        const w = await mountIt(base);
        expect(overlay()).not.toBeNull();
        spy.mockRestore();
        w.unmount();
    });
});

// ───────────────────────── ProjectNav ─────────────────────────
describe('ProjectNav', () => {
    it('lists the study steps, marks the active tab and the saved sections', () => {
        const project = { id: 5, setup_type: 'multi_building', project_types: ['residential'] };
        const w = mount(ProjectNav, { props: { project, active: 'study_info', sectionStatus: { study_info: true } } });
        expect(w.find('.mrp-project-nav__tab--active').exists()).toBe(true);
        expect(w.find('.mrp-project-nav__dot--on').exists()).toBe(true);
        expect(w.findAll('.mrp-project-nav__tab').length).toBeGreaterThan(3);
    });

    it('steps that are not built yet are shown but cannot be opened', () => {
        const project = { id: 5, setup_type: 'compound', project_types: ['residential'] };
        const w = mount(ProjectNav, { props: { project, active: 'study_info' } });
        expect(w.findAll('.mrp-project-nav__tab--disabled').length + w.findAll('.mrp-project-nav__tab--output').length).toBeGreaterThan(0);
        expect(w.findAll('a').length).toBeGreaterThan(0);
    });
});

// ───────────────────────── PwaInstallBanner ─────────────────────────
describe('PwaInstallBanner', () => {
    const open = () => mount(PwaInstallBanner, { attachTo: document.body });

    it('is invisible until the browser says the app can be installed', () => {
        const w = open();
        expect(w.find('.pwa-banner').exists()).toBe(false);
        expect(pwa.calls).toContain('init');
    });

    it('Install: runs the install; when accepted it goes to the dashboard, when refused it stays', async () => {
        pwa.showBanner.value = true;
        const w = open();
        await w.find('.pwa-banner__btn--install').trigger('click');
        await flushPromises();
        expect(pwa.calls).toContain('install');
        expect(router.visit).toHaveBeenCalledWith('/app/dashboard', { replace: true });

        router.visit.mockClear();
        pwa.choice = { outcome: 'dismissed' };
        await w.find('.pwa-banner__btn--install').trigger('click');
        await flushPromises();
        expect(router.visit).not.toHaveBeenCalled();
    });

    it('Dismiss hides it for a while', async () => {
        pwa.showBanner.value = true;
        const w = open();
        await w.find('.pwa-banner__btn--dismiss').trigger('click');
        expect(pwa.calls).toContain('dismiss');
    });

    it('iPhone banner shows the steps (English and Arabic) and can be dismissed', async () => {
        pwa.showIosBanner.value = true;
        const w = open();
        expect(w.find('.pwa-banner--ios').exists()).toBe(true);
        expect(w.find('.pwa-banner__steps').exists()).toBe(true);
        await w.find('.pwa-banner--ios .pwa-banner__btn--dismiss').trigger('click');
        expect(pwa.calls).toContain('dismissIos');

        useAuthStore().locale = 'ar';
        const ar = open();
        expect(ar.find('.pwa-banner--ios .pwa-banner__steps').exists()).toBe(true);
    });

    it('Samsung browser: shows "open in Chrome" instead, which can be dismissed', async () => {
        const ua = vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('Mozilla/5.0 SamsungBrowser/22.0');
        pwa.showBanner.value = true;
        const w = open();
        expect(w.find('.pwa-banner--chrome').exists()).toBe(true);
        expect(w.findAll('.pwa-banner').length).toBe(1);

        await w.find('.pwa-banner--chrome .pwa-banner__btn--dismiss').trigger('click');
        expect(w.find('.pwa-banner--chrome').exists()).toBe(false);
        ua.mockRestore();
    });

    it('Samsung "Open in Chrome" sends the page to Chrome through an intent address', async () => {
        const ua = vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue('SamsungBrowser');
        const original = window.location;
        const loc = { href: 'https://app.test/dash' };
        Object.defineProperty(window, 'location', { value: loc, configurable: true, writable: true });
        const w = open();
        await w.find('.pwa-banner--chrome .pwa-banner__btn--install').trigger('click');
        expect(loc.href).toContain('intent://app.test/dash');
        expect(loc.href).toContain('com.android.chrome');
        Object.defineProperty(window, 'location', { value: original, configurable: true, writable: true });
        ua.mockRestore();
    });
});

// ───────────────────────── AuthLayout / GuestLayout ─────────────────────────
describe('AuthLayout', () => {
    it('shows the page inside it, uses the saved theme and flips theme and language', async () => {
        localStorage.setItem('rvp_theme', 'dark');
        const w = mount(AuthLayout, { slots: { default: '<p class="page">LOGIN FORM</p>' }, attachTo: document.body });
        const store = useAuthStore();
        expect(w.find('.page').exists()).toBe(true);
        expect(store.theme).toBe('navy'); // the dark theme is switched off in the app

        const buttons = w.findAll('.mrp-auth-ctrl-btn');
        expect(buttons).toHaveLength(1); // only the language button; the dark-theme button is hidden

        const locale = buttons[0];
        await locale.trigger('click');
        expect(store.locale).toBe('ar');
        expect(document.documentElement.getAttribute('dir')).toBe('rtl');
        await locale.trigger('click');
        expect(store.locale).toBe('en');
        expect(document.documentElement.getAttribute('dir')).toBe('ltr');

        w.unmount();
    });

    it('starts on the navy theme when nothing was saved', () => {
        mount(AuthLayout);
        expect(useAuthStore().theme).toBe('navy');
    });
});

describe('GuestLayout', () => {
    it('always shows the navy, English, left-to-right public look and has Home and Login links', () => {
        document.documentElement.setAttribute('dir', 'rtl');
        const w = mount(GuestLayout, { props: { title: 'Welcome' }, slots: { default: '<p class="x">content</p>' } });
        expect(document.documentElement.getAttribute('dir')).toBe('ltr');
        expect(document.documentElement.getAttribute('data-theme')).toBe('navy');
        expect(w.find('.x').exists()).toBe(true);
        expect(w.html()).toContain('/home');
        expect(w.html()).toContain('/login');
    });
});
