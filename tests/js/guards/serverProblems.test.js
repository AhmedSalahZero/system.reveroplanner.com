// ══════════════════════════════════════════════════════════════════
//  The server does not answer as hoped: it broke (500), the person was signed out (419), there is no connection.
//  The screen has to say so in words a person understands, and may not leave old numbers looking like the new ones.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach, vi } from 'vitest';
import { openRealPage, closePage, serverSays, samePage, requests, settle, router } from './_app.js';
import { buttons } from './_press.js';

afterEach(() => { closePage(); serverSays(() => new Promise(() => {})); vi.restoreAllMocks(); });

const PROBLEMS = {
    'the server broke': () => ({ status: 500, data: { message: 'Server Error' } }),
    'signed out': () => ({ status: 419, data: { message: 'CSRF token mismatch.' } }),
    'no connection': () => { throw new Error('network'); },
};
const WORDS = { 'the server broke': /حدث خطأ من جانبنا/, 'signed out': /انتهت الجلسة/, 'no connection': /لا يوجد اتصال/ };
const words = () => document.querySelector('main').textContent.replace(/\s+/g, ' ');
const change = (el, v) => { el.value = v; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); };

// ── the calculators ──────────────────────────────────────────────
describe.each(['expense-planner.index', 'installment-calculator.index', 'price-test.index', 'loan-engine.index'])('%s', (page) => {
    it.each(Object.entries(PROBLEMS))('%s', async (name, problem) => {
        serverSays(problem);
        await openRealPage(page, { locale: 'ar' });
        const before = words();
        const go = [...document.querySelectorAll('main button')].filter((b) => /mrp-btn--primary|py-3/.test(b.className) && /احسب|حساب/.test(b.textContent)).at(-1);
        expect(go, 'the button').toBeTruthy();
        go.click();
        await settle(20);
        expect(requests.some((r) => r.url.includes('calculate'))).toBe(true);
        const said = words();
        expect(said, 'nothing is said').not.toBe(before);
        expect(said, 'the technical text of the library').not.toMatch(/Request failed|status code|Network Error/);
        expect(said).toMatch(WORDS[name]);
    });
});

// ── the numbers that follow the typing ───────────────────────────
const LIVE = {
    'projects.sales-plan.edit-buildings': '[data-test="period"]', 'projects.rent-plan.edit-buildings': '[data-test="period"]',
    'projects.construction.edit-buildings': 'main input[type=number]', 'projects.soft-costs.edit-buildings': 'main input[type=number]',
    'projects.valuation.edit-buildings': 'main input[type=number]', 'projects.funding.edit-buildings': '[data-test="cushion-pct"]',
    'projects.results-statement.edit-buildings': 'main input[type=number], main input[type=range]',
};
describe('the numbers of a plan while it is typed: the server broke', () => {
    it.each(Object.entries(LIVE))('%s', async (page, box) => {
        const after = {};
        for (const [name, answer] of [['slow', () => new Promise(() => {})], ['broken', PROBLEMS['the server broke']]]) {
            serverSays(answer);
            await openRealPage(page);
            change(document.querySelector(box), '9');
            await settle(900);
            expect(requests.some((r) => /preview|what-if/.test(r.url)), 'the server was asked').toBe(true);
            after[name] = words();
        }
        expect(after.broken, 'the old numbers stay next to the new input, and nothing says so').not.toBe(after.slow);
    });
});

// ── signed out while a long form was filled ──────────────────────
describe('signed out while a form was filled', () => {
    it('what was typed stays, and the page says what happened', async () => {
        serverSays(() => ({ status: 419, data: '<html><body>419 PAGE EXPIRED</body></html>' }));
        await openRealPage('projects.setup-expenses.edit-buildings', { locale: 'ar' });
        const box = document.querySelector('main input[inputmode=decimal]');
        box.focus();
        change(box, '777777');
        await settle();
        buttons().find((b) => b.dataset.test === 'save').click();
        await settle(30);
        expect(requests.filter((r) => r.method === 'PUT')).toHaveLength(1);
        expect(box.value.replace(/,/g, '')).toBe('777777');
        const notice = document.querySelector('[data-test="problem-notice"]');
        expect(notice.textContent).toMatch(WORDS['signed out']);
        expect(notice.querySelector('a').getAttribute('target')).toBe('_blank');
        expect(document.querySelector('iframe, dialog')).toBeNull();

        // signed in again in the other tab: the same button saves, and the notice goes away
        serverSays(() => samePage('projects.setup-expenses.edit-buildings'));
        buttons().find((b) => b.dataset.test === 'save').click();
        await settle(30);
        expect(requests.filter((r) => r.method === 'PUT').at(-1).data.expenses[0].amount).toBe(777777);
        expect(document.querySelector('[data-test="problem-notice"]')).toBeNull();
    });

    it.each([['the server broke', 'the server broke'], ['no connection', 'no connection']])('a save when %s', async (_n, problem) => {
        serverSays(PROBLEMS[problem]);
        await openRealPage('projects.setup-expenses.edit-buildings', { locale: 'ar' });
        buttons().find((b) => b.dataset.test === 'save').click();
        await settle(30);
        expect(document.querySelector('[data-test="problem-notice"]').textContent).toMatch(WORDS[problem]);
    });
});

// ── the study was deleted, the access was taken away, or there were too many requests ──
describe('the server says no', () => {
    const page = 'projects.setup-expenses.edit-buildings';
    const notice = () => document.querySelector('[data-test="problem-notice"]')?.textContent.replace(/\s+/g, ' ') ?? '';
    const NO = [[404, 'This page was removed, or you no longer have access to it.', 'تم حذف هذه الصفحة أو لم يعد لديك صلاحية لفتحها.'], [403, 'This page was removed, or you no longer have access to it.', 'تم حذف هذه الصفحة أو لم يعد لديك صلاحية لفتحها.'],
        [429, 'Too many requests in a short time. Wait a minute, then try again.', 'طلبات كثيرة في وقت قصير. انتظر دقيقة ثم حاول مرة أخرى.']];

    it.each(NO)('%s: a save', async (status, en, ar) => {
        for (const [locale, words, notSaved] of [['en', en, 'Not saved.'], ['ar', ar, 'لم يتم الحفظ.']]) {
            serverSays(() => ({ status, data: '<html><body>Not Found</body></html>' }));
            await openRealPage(page, { locale });
            buttons().find((b) => b.dataset.test === 'save').click();
            await settle(30);
            expect(notice()).toContain(notSaved);
            expect(notice()).toContain(words);
            expect(document.querySelector('iframe, dialog')).toBeNull();
        }
    });

    it('404: opening a page does not speak of saving', async () => {
        serverSays(() => ({ status: 404, data: '<html><body>Not Found</body></html>' }));
        await openRealPage(page);
        router.visit('/projects/9/edit');
        await settle(30);
        expect(notice()).toContain(NO[0][1]);
        expect(notice()).not.toContain('Not saved');
    });

    it.each(NO)('%s: numbers that follow the typing', async (status, en) => {
        serverSays(() => ({ status, data: { message: 'x' } }));
        await openRealPage('projects.construction.edit-buildings');
        change(document.querySelector('main input[type=number]'), '9');
        await settle(900);
        expect(words()).toContain(en);
        expect(words()).not.toContain('our side');
    });
});
