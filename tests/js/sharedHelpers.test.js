// ══════════════════════════════════════════════════════════════════
//  sharedHelpers.test.js
//
//  The small building blocks every page uses:
//   - Utils: date offsets (month +N), study steps list, CSRF headers
//   - useTranslate (English ⇄ Arabic), useAuthStore (language/theme)
//   - useJsonMutation (error messages for expired session / server / network)
//   - FormattedNumberInput (1,000,000 display), PasswordInput (eye button)
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);

import { router, resetRecorders } from './_pageHelpers.js';
import { addMonthsToYYYYMM, monthLabel } from '@/Utils/dateOffset';
import { getStudySteps, activeStepKey, STUDY_GROUP_LABELS } from '@/Utils/studySteps';
import { csrfJsonHeaders, csrfToken, syncCsrfMeta } from '@/Utils/csrf';
import { useTranslate } from '@/composables/useTranslate';
import { useAuthStore } from '@/stores/useAuthStore';
import { useJsonMutation } from '@/composables/useJsonMutation';
import FormattedNumberInput from '@/Components/FormattedNumberInput.vue';
import PasswordInput from '@/Components/PasswordInput.vue';

beforeEach(() => resetRecorders());

describe('dateOffset', () => {
    it.each([
        ['2026-01', 6, '2026-07'], ['2026-01', 0, '2026-01'], ['2026-11', 3, '2027-02'],
        ['2026-12', 1, '2027-01'], ['2026-01', 24, '2028-01'], ['2026-03', -3, '2025-12'],
    ])('%s + %s months = %s', (a, n, r) => expect(addMonthsToYYYYMM(a, n)).toBe(r));

    it('gives nothing when the start month or the offset is missing', () => {
        expect(addMonthsToYYYYMM(null, 3)).toBeNull();
        expect(addMonthsToYYYYMM('2026-01', null)).toBeNull();
        expect(addMonthsToYYYYMM('2026-01', '')).toBeNull();
        expect(addMonthsToYYYYMM('2026-01', undefined)).toBeNull();
    });

    it('accepts the offset as text (as typed in a box)', () => expect(addMonthsToYYYYMM('2026-01', '6')).toBe('2026-07'));
    it('monthLabel writes MM/YYYY, or a dash when unknown', () => {
        expect(monthLabel('2026-01', 6)).toBe('07/2026');
        expect(monthLabel('2026-11', 14)).toBe('01/2028');
        expect(monthLabel(null, 6)).toBe('—');
    });
});

describe('studySteps', () => {
    it('lists 20 steps in 3 groups, keys are unique', () => {
        const steps = getStudySteps({});
        expect(steps).toHaveLength(20);
        expect(new Set(steps.map((s) => s.key)).size).toBe(20);
        expect(Object.keys(STUDY_GROUP_LABELS)).toEqual(['setup', 'revenue', 'results']);
        steps.forEach((s) => expect(Object.keys(STUDY_GROUP_LABELS)).toContain(s.group));
    });

    it('Rent Plan comes right after Sales Plan and Other Revenues is gone', () => {
        const keys = getStudySteps({}).map((s) => s.key);
        expect(keys).not.toContain('other_revenues');
        expect(keys.indexOf('rent_plan')).toBe(keys.indexOf('sales_plan') + 1);
        expect(getStudySteps({}).find((s) => s.key === 'rent_plan')).toMatchObject({ group: 'revenue', built: true, routeName: 'projects.rent-plan.index', label: 'Rent Plan' });
    });

    it('every finished step has a route name, every unfinished one does not need it', () => {
        getStudySteps({}).forEach((s) => { if (s.built) expect(s.routeName).toBeTruthy(); });
    });

    it('a Compound study points Land to the compound lands and gives Properties its own link', () => {
        const c = getStudySteps({ setup_type: 'compound' });
        expect(c.find((s) => s.key === 'land').routeName).toBe('projects.compound-lands.index');
        expect(c.find((s) => s.key === 'buildings')).toMatchObject({ built: true, routeName: 'projects.properties' });
        const s = getStudySteps({ setup_type: 'single_building' });
        expect(s.find((x) => x.key === 'land').routeName).toBe('projects.land.edit');
        expect(s.find((x) => x.key === 'buildings').built).toBe(true);
    });

    it.each([
        ['projects.edit', 'study_info'], ['projects.land.edit', 'land'], ['projects.compound-lands.index', 'land'],
        ['projects.buildings.index', 'buildings'], ['projects.properties', 'buildings'], ['projects.compound-lands.buildings.index', 'buildings'], ['projects.compound-lands.buildings.edit', 'buildings'], ['projects.price-cards.create', 'price_cards'], ['projects.land-cost.edit', 'land_cost'], ['projects.setup-expenses.edit', 'setup_expenses'], ['projects.construction.edit', 'construction'], ['projects.price-factors.index', 'price_factors'], ['projects.construction.update', 'construction'], ['projects.soft-costs.edit', 'soft_costs'], ['projects.soft-costs.update', 'soft_costs'], ['projects.rent-plan.edit', 'rent_plan'], ['projects.rent-plan.update', 'rent_plan'], ['projects.funding.edit', 'funding'], ['projects.funding.update', 'funding'], ['projects.cash-flow.edit', 'cash_flow'], ['projects.results-statement.edit', 'results_statement'], ['projects.income-statement.edit', 'income_statement'], ['projects.balance-sheet.edit', 'balance_sheet'], ['projects.valuation.edit', 'valuation'], ['projects.reports.index', 'reports'],
    ])('on page %s the active step is %s', (name, key) => {
        const match = (p) => new RegExp('^' + p.replace(/\./g, '\\.').replace('*', '.*') + '$').test(name);
        expect(activeStepKey(match)).toBe(key);
    });

    it('no active step on pages outside a study', () => expect(activeStepKey(() => false)).toBeNull());
});

describe('csrf', () => {
    beforeEach(() => {
        document.head.innerHTML = '';
        document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
    });

    it('sends JSON headers and marks the call as AJAX', () => {
        const h = csrfJsonHeaders();
        expect(h['Content-Type']).toBe('application/json');
        expect(h.Accept).toBe('application/json');
        expect(h['X-Requested-With']).toBe('XMLHttpRequest');
    });

    it('prefers the XSRF cookie (decoded)', () => {
        document.cookie = 'XSRF-TOKEN=abc%3D%3D';
        expect(csrfJsonHeaders()['X-XSRF-TOKEN']).toBe('abc==');
    });

    it('falls back to the page meta tag', () => {
        document.head.innerHTML = '<meta name="csrf-token" content="meta123">';
        expect(csrfToken()).toBe('meta123');
        expect(csrfJsonHeaders()['X-CSRF-TOKEN']).toBe('meta123');
    });

    it('syncCsrfMeta updates the tag, and ignores an empty token', () => {
        document.head.innerHTML = '<meta name="csrf-token" content="old">';
        syncCsrfMeta('new');
        expect(csrfToken()).toBe('new');
        syncCsrfMeta('');
        expect(csrfToken()).toBe('new');
    });

    it('extra headers are kept', () => expect(csrfJsonHeaders({ 'X-Foo': '1' })['X-Foo']).toBe('1'));
});

describe('useTranslate', () => {
    it('English returns the text as is', () => expect(useTranslate().t('Study Info')).toBe('Study Info'));

    it('Arabic looks the text up, unknown text stays English (never breaks)', () => {
        useAuthStore().locale = 'ar';
        const { t } = useTranslate();
        expect(t('Study Info')).not.toBe('Study Info');
        expect(t('A sentence nobody translated yet')).toBe('A sentence nobody translated yet');
    });

    it('fills :placeholders', () => expect(useTranslate().t('Hello :name, you have :n items', { name: 'Mona', n: 3 })).toBe('Hello Mona, you have 3 items'));
});

describe('useAuthStore', () => {
    const u = { id: 1, role: 'company_admin', locale: 'en', theme: 'dark' };

    it('init() takes the user, and the theme is ALWAYS the light "navy" even if the server says dark', () => {
        const s = useAuthStore();
        s.init(u);
        expect(s.user.id).toBe(1);
        expect(s.theme).toBe('navy');
        expect(document.documentElement.getAttribute('data-theme')).toBe('navy');
        expect(s.isCompanyAdmin).toBe(true);
        expect(s.isSuperAdmin).toBe(false);
        expect(s.canManageCompanyUsers).toBe(true);
    });

    it('init() without a user does nothing', () => {
        const s = useAuthStore(); s.init(null);
        expect(s.user).toBeNull();
    });

    it('the language saved on this computer wins over the server value', () => {
        localStorage.setItem('rvp_locale', 'ar');
        const s = useAuthStore(); s.init({ ...u, locale: 'en' });
        expect(s.locale).toBe('ar');
    });

    it('with no choice on this computer, each person gets the language of their own account', () => {
        const s = useAuthStore();
        s.showGuestLocale();                             // the sign-in page
        expect(s.locale).toBe('en');
        s.init({ ...u, locale: 'ar' });
        expect(s.locale).toBe('ar');
        expect(document.documentElement.getAttribute('dir')).toBe('rtl');
        s.init({ ...u, id: 2, locale: 'en' });           // a colleague on the same computer
        expect(s.locale).toBe('en');
        expect(localStorage.getItem('rvp_locale')).toBeNull();
    });

    it('setLocale changes language, direction, storage and tells the server (only when logged in)', () => {
        const s = useAuthStore();
        s.setLocale('ar');
        expect(router.patch).not.toHaveBeenCalled();
        s.init(u);
        s.setLocale('ar');
        expect(s.isRtl).toBe(true);
        expect(document.documentElement.getAttribute('dir')).toBe('rtl');
        expect(localStorage.getItem('rvp_locale')).toBe('ar');
        expect(router.patch).toHaveBeenCalledWith('/preferences.locale', { locale: 'ar' }, expect.objectContaining({ preserveScroll: true }));
        s.setLocale('en');
        expect(document.documentElement.getAttribute('dir')).toBe('ltr');
    });

    it('setTheme("dark") still gives the light theme', () => {
        const s = useAuthStore(); s.init(u); s.setTheme('dark');
        expect(s.theme).toBe('navy');
    });

    it('role flags for the three roles', () => {
        const s = useAuthStore();
        s.init({ role: 'super_admin' }); expect(s.isSuperAdmin).toBe(true); expect(s.canManageCompanyUsers).toBe(true);
        s.init({ role: 'user' }); expect(s.isUser).toBe(true); expect(s.canManageCompanyUsers).toBe(false);
    });

    it('pre-login local setters do not call the server', () => {
        const s = useAuthStore(); s.setLocaleLocal('ar'); s.setThemeLocal('dark');
        expect(router.patch).not.toHaveBeenCalled();
        expect(s.locale).toBe('ar');
    });

    it('clear() forgets the user and the saved preferences', () => {
        const s = useAuthStore(); s.init(u); s.clear();
        expect(s.user).toBeNull();
        expect(localStorage.getItem('rvp_locale')).toBeNull();
    });
});

describe('useJsonMutation', () => {
    const reply = (status, body) => vi.fn(async () => ({ ok: status >= 200 && status < 300, status, json: async () => body }));

    it('a good reply returns the data and no error', async () => {
        globalThis.fetch = reply(200, { a: 1 });
        const m = useJsonMutation();
        const r = await m.postJson('/x', { body: { q: 1 } });
        expect(r).toEqual({ ok: true, data: { a: 1 }, status: 200 });
        expect(m.errorMessage.value).toBe('');
        const [, opts] = globalThis.fetch.mock.calls[0];
        expect(opts.method).toBe('POST');
        expect(opts.body).toBe('{"q":1}');
    });

    it('PATCH and no body are supported', async () => {
        globalThis.fetch = reply(200, {});
        await useJsonMutation().postJson('/x', { method: 'PATCH' });
        const [, opts] = globalThis.fetch.mock.calls[0];
        expect(opts.method).toBe('PATCH');
        expect(opts.body).toBeUndefined();
    });

    it('419 says the session expired', async () => {
        globalThis.fetch = reply(419, {});
        const m = useJsonMutation(); const r = await m.postJson('/x');
        expect(r.ok).toBe(false);
        expect(m.errorMessage.value).toContain('Session expired');
    });

    it('a server error says the request could not be completed', async () => {
        globalThis.fetch = reply(500, {});
        const m = useJsonMutation(); await m.postJson('/x');
        expect(m.errorMessage.value).toContain('Could not complete');
    });

    it('no connection says the server cannot be reached; clearError wipes it', async () => {
        globalThis.fetch = vi.fn(async () => { throw new Error('offline'); });
        const m = useJsonMutation(); const r = await m.postJson('/x');
        expect(r.status).toBe(0);
        expect(m.errorMessage.value).toContain('Could not reach the server');
        m.clearError();
        expect(m.errorMessage.value).toBe('');
    });

    it('a reply that is not JSON still counts as success with empty data', async () => {
        globalThis.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => { throw new Error('x'); } }));
        expect((await useJsonMutation().postJson('/x')).data).toBeNull();
    });
});

describe('FormattedNumberInput', () => {
    const open = (v = null) => mount(FormattedNumberInput, { props: { modelValue: v, placeholder: '0' } });

    it('shows 1,000,000 when not being edited', () => expect(open(1000000).find('input').element.value).toBe('1,000,000'));
    it('keeps two decimals at most', () => expect(open(1234.5678).find('input').element.value).toBe('1,234.57'));
    it('is empty for nothing', () => expect(open(null).find('input').element.value).toBe(''));
    it('shows the plain number while editing, then formats again on leaving', async () => {
        const w = open(2500000);
        await w.find('input').trigger('focus');
        expect(w.find('input').element.value).toBe('2500000');
        await w.find('input').trigger('blur');
        expect(w.find('input').element.value).toBe('2,500,000');
    });
    it('typing sends a real number (letters and commas removed)', async () => {
        const w = open();
        await w.find('input').setValue('1,25a0');
        expect(w.emitted('update:modelValue').at(-1)).toEqual([1250]);
    });
    it('clearing the box sends nothing (null)', async () => {
        const w = open(5);
        await w.find('input').setValue('');
        expect(w.emitted('update:modelValue').at(-1)).toEqual([null]);
    });
    it('a negative and a decimal number are allowed', async () => {
        const w = open();
        await w.find('input').setValue('-12.5');
        expect(w.emitted('update:modelValue').at(-1)).toEqual([-12.5]);
    });
    it('leaving the box with formatted text sends the number', async () => {
        const w = open();
        w.find('input').element.value = '3,000';
        await w.find('input').trigger('blur');
        expect(w.emitted('update:modelValue').at(-1)).toEqual([3000]);
    });
});

describe('PasswordInput', () => {
    it('hides the text at first and the eye button shows / hides it', async () => {
        const w = mount(PasswordInput, { props: { modelValue: 'secret', id: 'pw' } });
        const input = w.find('input');
        expect(input.attributes('type')).toBe('password');
        await w.find('button').trigger('click');
        expect(input.attributes('type')).toBe('text');
        await w.find('button').trigger('click');
        expect(input.attributes('type')).toBe('password');
    });

    it('typing updates the bound value', async () => {
        const w = mount(PasswordInput, { props: { modelValue: '', id: 'pw' } });
        await w.find('input').setValue('abc123');
        expect(w.emitted('update:modelValue').at(-1)).toEqual(['abc123']);
    });

    it('the eye button never submits the form', () => {
        expect(mount(PasswordInput, { props: { modelValue: '', id: 'pw' } }).find('button').attributes('type')).toBe('button');
    });
});
