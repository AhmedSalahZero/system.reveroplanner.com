// ══════════════════════════════════════════════════════════════════
//  remainingGaps.test.js
//
//  The last pieces that had no test of their own:
//   - the Property Bank pop-up (BankPicker) opened on its own
//   - the small old building blocks: Primary / Secondary / Danger button,
//     InputError, InputLabel
//   - the login screen frame (MrpLoginShell): title, back link, language
//     and theme buttons
//   - scroll-to-top after a page change, and the app-icon (PWA) start rules
//   - edge cases of the land and fit arithmetic that the page tests skip
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);

import { saved, router, openPage, resetRecorders, findButton } from './_pageHelpers.js';
import { useAuthStore } from '@/stores/useAuthStore';
import BankPicker from '@/Components/BankPicker.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import MrpLoginShell from '@/Components/Auth/MrpLoginShell.vue';
import { shouldResetScroll, forceScrollToTop } from '@/composables/useScrollToTop';
import { isPwaStandalone, resolvePwaEntryUrl, markPwaColdStart } from '@/composables/usePwaEntry';
import { permitFor, totalShare, shareStatus, defaultRows, fmtArea } from '@/Utils/landUse';
import { splitFor, costPerSqm, phaseShareStatus } from '@/Utils/landSplit';

beforeEach(() => { resetRecorders(); });

// ── Property Bank pop-up ─────────────────────────────────────────

const villa = { id: 3, name: 'Villa Super', categories: ['residential'], plot_area_sqm: 500 };
const tower = { id: 4, name: 'Tower X', categories: ['commercial'], plot_area_sqm: 1000 };
const bank = (over = {}) => ({ show: true, templates: [villa, tower], postUrl: '/projects/5/buildings/from-bank', ...over });

describe('BankPicker (Add from Property Bank pop-up)', () => {
    it('an empty bank says so and links to the Property Bank instead of showing a form', () => {
        const w = openPage(BankPicker, bank({ templates: [] }));
        expect(w.find('[data-test="bank-empty"]').exists()).toBe(true);
        expect(w.find('[data-test="bank-select"]').exists()).toBe(false);
        expect(w.find('a[href="/property-bank.index"]').exists()).toBe(true);
        expect(findButton(w, 'Add property')).toBeFalsy();
    });

    it('lists every design and keeps Add property off until one is chosen', async () => {
        const w = openPage(BankPicker, bank());
        const options = w.find('[data-test="bank-select"]').findAll('option').map((o) => o.text());
        expect(options).toEqual(['Choose a design…', 'Villa Super', 'Tower X']);
        expect(w.find('[data-test="bank-add"]').attributes('disabled')).toBeDefined();
        expect(w.find('[data-test="fit-box"]').exists()).toBe(false);

        await w.find('[data-test="bank-select"]').setValue(3);
        expect(w.find('[data-test="bank-add"]').attributes('disabled')).toBeUndefined();
    });

    it('shows no plot-vs-land sentence; a permit refusal from the server is shown instead', async () => {
        const w = openPage(BankPicker, bank());
        await w.find('[data-test="bank-select"]').setValue(3);
        await w.find('[data-test="bank-count"]').setValue('20');
        expect(w.find('[data-test="fit-sentence"]').exists()).toBe(false);
        w.vm.$.setupState.form.setError('permit', 'Residential: 5,600 m² built, 5,000 m² permitted.');
        await w.vm.$nextTick();
        expect(w.find('[data-test="permit-error"]').text()).toContain('5,000 m² permitted');
        expect(w.find('[data-test="bank-add"]').attributes('disabled')).toBeUndefined();
    });

    it('Add property posts the chosen design and copies to the given address, then closes', async () => {
        const w = openPage(BankPicker, bank());
        await w.find('[data-test="bank-select"]').setValue(3);
        await w.find('[data-test="bank-count"]').setValue('4');
        await w.find('[data-test="bank-add"]').trigger('click');
        expect(saved).toHaveLength(1);
        expect(saved[0].method).toBe('post');
        expect(saved[0].url).toBe('/projects/5/buildings/from-bank');
        expect(saved[0].data).toMatchObject({ property_bank_id: 3, count: 4 });
        expect(w.emitted('close')).toBeTruthy();
    });

    it('Cancel closes without saving anything', async () => {
        const w = openPage(BankPicker, bank());
        await findButton(w, 'Cancel').trigger('click');
        expect(saved).toHaveLength(0);
        expect(w.emitted('close')).toBeTruthy();
    });

    it('shows nothing while closed and works in Arabic', async () => {
        expect(openPage(BankPicker, bank({ show: false })).find('[data-test="bank-select"]').exists()).toBe(false);
        useAuthStore().locale = 'ar';
        const w = openPage(BankPicker, bank());
        await w.find('[data-test="bank-select"]').setValue(3);
        expect(w.text()).toContain('Villa Super');
        expect(w.find('[data-test="bank-add"]').exists()).toBe(true);
    });
});

// ── small building blocks ────────────────────────────────────────

describe('Primary / Secondary / Danger buttons', () => {
    it.each([
        ['PrimaryButton', PrimaryButton, 'submit', 'mm-btn--primary'],
        ['SecondaryButton', SecondaryButton, 'button', 'mm-btn--outline'],
        ['DangerButton', DangerButton, 'button', 'mm-btn--danger'],
    ])('%s shows its text, has the right default type and style, and can be disabled', (_n, comp, type, cls) => {
        const w = mount(comp, { slots: { default: 'Save it' } });
        expect(w.text()).toBe('Save it');
        expect(w.attributes('type')).toBe(type);
        expect(w.classes()).toContain(cls);
        expect(w.attributes('disabled')).toBeUndefined();
        expect(mount(comp, { props: { disabled: true } }).attributes('disabled')).toBeDefined();
        expect(mount(comp, { props: { type: 'reset' } }).attributes('type')).toBe('reset');
    });

    it('a click reaches the parent', async () => {
        const onClick = vi.fn();
        const w = mount(SecondaryButton, { attrs: { onClick }, slots: { default: 'Go' } });
        await w.trigger('click');
        expect(onClick).toHaveBeenCalledTimes(1);
    });
});

describe('InputError and InputLabel', () => {
    it('InputError shows its message and hides itself when there is none', () => {
        const some = mount(InputError, { props: { message: 'The name is required.' } });
        expect(some.text()).toBe('The name is required.');
        expect(some.isVisible()).toBe(true);
        expect(mount(InputError, { props: { message: '' } }).element.style.display).toBe('none');
        expect(mount(InputError).element.style.display).toBe('none');
    });

    it('InputLabel prefers the value, otherwise shows what is inside it', () => {
        expect(mount(InputLabel, { props: { value: 'Email' } }).text()).toBe('Email');
        expect(mount(InputLabel, { slots: { default: 'Password' } }).text()).toBe('Password');
        expect(mount(InputLabel, { props: { value: 'A' }, slots: { default: 'B' } }).text()).toBe('A');
    });
});

// ── login screen frame ───────────────────────────────────────────

describe('MrpLoginShell', () => {
    beforeEach(() => { localStorage.clear(); });

    it('shows the title, the subtitle, the page inside and a back link when given', () => {
        const w = mount(MrpLoginShell, {
            props: { title: 'Sign in', subtitle: 'Welcome back', backHref: '/login', backLabel: 'Back to login' },
            slots: { default: '<p>FORM HERE</p>' },
            global: { mocks: { route: globalThis.route } },
        });
        expect(w.text()).toContain('REVERO');
        expect(w.text()).toContain('Sign in');
        expect(w.text()).toContain('Welcome back');
        expect(w.text()).toContain('FORM HERE');
        expect(w.find('a[href="/login"]').exists()).toBe(true);
    });

    it('the language button switches the page direction and tells the server', async () => {
        const w = openPage(MrpLoginShell, { title: 'Sign in' });
        expect(w.attributes('dir')).toBe('ltr');
        await w.find('.mrp-shell__ctrl-btn').trigger('click');
        expect(router.post).toHaveBeenCalledWith('/guest.locale', { locale: 'ar' });
        expect(useAuthStore().locale).toBe('ar');
        expect(w.attributes('dir')).toBe('rtl');
    });

    it('opening it is not a choice of language', () => {
        openPage(MrpLoginShell, { title: 'Sign in' });
        useAuthStore().init({ id: 1, role: 'user', locale: 'ar' });
        expect(useAuthStore().locale).toBe('ar');
    });

    it('remembers the saved language when it opens; the dark theme is switched off, so the light one stays', () => {
        localStorage.setItem('rvp_locale', 'ar');
        localStorage.setItem('rvp_theme', 'dark');
        openPage(MrpLoginShell, { title: 'Sign in' });
        expect(useAuthStore().locale).toBe('ar');
        expect(useAuthStore().theme).toBe('navy');
    });
});

// ── scroll to top and app-icon start ─────────────────────────────

describe('useScrollToTop', () => {
    afterEach(() => { vi.useRealTimers(); vi.restoreAllMocks(); });

    it('a normal page change scrolls to the top, one that asks to keep the scroll does not', () => {
        expect(shouldResetScroll({})).toBe(true);
        expect(shouldResetScroll(undefined)).toBe(true);
        expect(shouldResetScroll({ preserveScroll: false })).toBe(true);
        expect(shouldResetScroll({ preserveScroll: true })).toBe(false);
    });

    it('forceScrollToTop jumps to the top at once and puts the smooth scrolling back afterwards', () => {
        vi.useFakeTimers();
        window.scrollTo = vi.fn();
        document.documentElement.style.scrollBehavior = 'smooth';
        forceScrollToTop();
        expect(window.scrollTo).toHaveBeenCalledWith(0, 0);
        expect(document.documentElement.style.scrollBehavior).toBe('auto');
        vi.advanceTimersByTime(200);
        expect(document.documentElement.style.scrollBehavior).toBe('smooth');
    });
});

describe('usePwaEntry (opening from the app icon)', () => {
    const media = (matches) => vi.fn(() => ({ matches }));
    afterEach(() => { vi.restoreAllMocks(); document.cookie = 'pwa_open=; path=/; max-age=0'; });

    it('knows whether it runs as an installed app', () => {
        window.matchMedia = media(false);
        expect(isPwaStandalone()).toBe(false);
        window.matchMedia = media(true);
        expect(isPwaStandalone()).toBe(true);
    });

    it('sends a signed-out person to login and a signed-in one home', () => {
        expect(resolvePwaEntryUrl({})).toBe('/login');
        expect(resolvePwaEntryUrl({ auth: { user: null } })).toBe('/login');
        expect(resolvePwaEntryUrl({ auth: { user: { id: 1 } } })).toBe('/home');
    });

    it('leaves a marker only when it really runs as an installed app', () => {
        window.matchMedia = media(false);
        markPwaColdStart();
        expect(document.cookie).not.toContain('pwa_open=1');
    });
});

// ── arithmetic edge cases ────────────────────────────────────────

describe('land use arithmetic edge cases', () => {
    it('building area is always footprint x floors (an old typed maximum is ignored)', () => {
        const r = { land_share_percent: 50, construction_percent: 60, max_floors: 4, max_bua: 90000 };
        expect(permitFor(100000, r)).toMatchObject({ landSqm: 50000, footprint: 30000, permitBua: 120000 });
        expect(permitFor(100000, { ...r, max_bua: null }).permitBua).toBe(120000);
    });
    it('missing numbers stay "not filled in" instead of becoming zero', () => {
        expect(permitFor(null, { land_share_percent: 50 })).toMatchObject({ landSqm: null, footprint: null, permitBua: null });
        expect(permitFor(1000, { land_share_percent: '', construction_percent: 50 }).landSqm).toBeNull();
        expect(permitFor(1000, { land_share_percent: 50, construction_percent: 50, max_floors: 0 }).permitBua).toBeNull();
    });
    it('shares: exactly 100 is ok, less is short, more is over', () => {
        expect(shareStatus([{ land_share_percent: 60 }, { land_share_percent: 40 }])).toMatchObject({ state: 'ok', diff: 0 });
        expect(shareStatus([{ land_share_percent: 60 }, { land_share_percent: 30 }])).toMatchObject({ state: 'short', diff: 10 });
        expect(shareStatus([{ land_share_percent: 70 }, { land_share_percent: 40 }])).toMatchObject({ state: 'over', diff: 10 });
        expect(totalShare([{ land_share_percent: 33.33 }, { land_share_percent: '' }, {}])).toBe(33.33);
        expect(shareStatus([]).state).toBe('short');
    });
    it('starting rows share the land equally and always add to exactly 100', () => {
        expect(defaultRows(['residential', 'commercial', 'medical']).map((r) => r.land_share_percent)).toEqual([33.34, 33.33, 33.33]);
        expect(totalShare(defaultRows(['residential', 'commercial', 'medical']))).toBe(100);
        expect(defaultRows(['residential']).map((r) => r.land_share_percent)).toEqual([100]);
        expect(defaultRows(['spaceport', 'residential']).map((r) => r.category)).toEqual(['residential']);
        expect(defaultRows([])).toEqual([]);
        expect(defaultRows(undefined)).toEqual([]);
    });
    it('areas are shown with thousands commas and no decimals', () => {
        expect(fmtArea(120000)).toBe('120,000');
        expect(fmtArea(1234.56)).toBe('1,235');
    });
});

describe('land split edge cases', () => {
    it('a phase gets its share of the area and the cost, and nothing until both are known', () => {
        expect(splitFor({ land_area_sqm: 100000, total_land_cost: 500000000 }, 60)).toEqual({ area: 60000, cost: 300000000 });
        expect(splitFor({ land_area_sqm: 100000, total_land_cost: 500000000 }, '')).toEqual({ area: null, cost: null });
        expect(splitFor({ land_area_sqm: 100000 }, 60)).toEqual({ area: 60000, cost: null });
        expect(splitFor(null, 60)).toEqual({ area: null, cost: null });
    });
    it('cost per m² is 5,000 for 500,000,000 over 100,000 m² and unknown without an area', () => {
        expect(costPerSqm({ land_area_sqm: 100000, total_land_cost: 500000000 })).toBe(5000);
        expect(costPerSqm({ land_area_sqm: 0, total_land_cost: 500 })).toBeNull();
        expect(costPerSqm({ land_area_sqm: 100 })).toBeNull();
        expect(costPerSqm({ land_area_sqm: 100000, total_land_cost: 0 })).toBe(0);
    });
    it('phase shares are judged like land use shares', () => {
        expect(phaseShareStatus([{ share: 60 }, { share: 40 }]).state).toBe('ok');
        expect(phaseShareStatus([{ share: 60 }]).state).toBe('short');
        expect(phaseShareStatus([{ share: 80 }, { share: 40 }]).state).toBe('over');
        expect(phaseShareStatus(undefined).state).toBe('short');
    });
});
