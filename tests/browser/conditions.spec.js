// ══════════════════════════════════════════════════════════════════
//  The same pages in other conditions: on paper, on a computer set to dark, on a phone whose language is Arabic (Egypt),
//  and a wide table on a phone.
// ══════════════════════════════════════════════════════════════════
import { existsSync, appendFileSync, mkdirSync } from 'node:fs';
import { test, expect, goTo } from './kit/index.js';
import { fresh } from './kit/known.js';
import { ids, RUN } from './kit/env.js';

const { buildings: b, big, quick } = existsSync(`${RUN}/ids.json`) ? ids() : { buildings: {}, big: {}, quick: {} };
const STATEMENTS = ['cash-flow', 'income-statement', 'balance-sheet', 'results-statement', 'valuation', 'dashboard'];
const note = (check, page, way, problems) => appendFileSync(`${RUN}/conditions.jsonl`, JSON.stringify({ check, page, way, problems }) + '\n');

for (const lang of ['en', 'ar']) for (const name of STATEMENTS) {
    test(`print ${name} ${lang}`, async ({ open }) => {
        const { page } = await open({ lang });
        await goTo(page, `/projects/${big.project}/${name}`);
        mkdirSync(`${RUN}/pdf`, { recursive: true });
        await page.pdf({ path: `${RUN}/pdf/${name}-${lang}.pdf`, format: 'A4', printBackground: true });
        await page.emulateMedia({ media: 'print' });
        await page.setViewportSize({ width: 794, height: 1123 });   // A4 at 96 dots an inch
        const problems = await page.evaluate(() => {
            const out = [], wide = innerWidth, shown = (el) => el && el.getClientRects().length > 0;
            if (shown(document.querySelector('aside, .l-sidebar'))) out.push('the menu is printed');
            if (shown(document.querySelector('.l-nav'))) out.push('the bar of the phone is printed');
            for (const table of document.querySelectorAll('main table')) {
                const cells = [...table.querySelectorAll('thead th')].filter(shown), lost = cells.filter((c) => { const r = c.getBoundingClientRect(); return r.right > wide + 1 || r.left < -1; });
                if (lost.length) out.push(`${lost.length} of ${cells.length} columns are off the paper: ${lost.map((c) => c.innerText.trim()).join(', ')}`);
            }
            return out;
        });
        note('print', name, lang, problems);
        expect(fresh(`print ${name}`, problems)).toEqual([]);
    });
}

for (const [name, url] of [['projects', '/projects'], ['dashboard', `/projects/${big.project}/dashboard`], ['cash flow', `/projects/${big.project}/cash-flow`], ['sales plan', `/projects/${big.project}/sales-plan/edit`], ['quick results', `/quick-studies/${quick.project}/results`], ['login', '/login'], ['loan calculator', '/loan-engine']]) {
    test(`dark is switched off: ${name}`, async ({ open }) => {
        const role = name === 'login' ? 'guest' : 'admin', colours = async (more, before) => {
            const { page, shot } = await open({ role, ...more });
            if (before) await page.addInitScript(before);
            await goTo(page, url);
            await shot(`dark-${name.replace(/ /g, '-')}-${more.colorScheme ?? 'light'}${before ? '-kept' : ''}`);
            return page.evaluate(() => [...document.querySelectorAll('body, header, aside, main, .mrp-card, .mrp-input, h1, td, th, p, button')].filter((e) => e.getClientRects().length).slice(0, 400).map((e) => { const c = getComputedStyle(e); return `${e.tagName}.${e.classList[0] ?? ''} ${c.color} ${c.backgroundColor}`; }));
        };
        const light = await colours({}), system = await colours({ colorScheme: 'dark' }), kept = await colours({}, () => localStorage.setItem('rvp_theme', 'dark'));
        const differ = (a) => a.filter((x, i) => x !== light[i]).slice(0, 4), problems = [];
        if (differ(system).length) problems.push(`a dark computer changes: ${differ(system).join(' | ')}`);
        if (differ(kept).length) problems.push(`a kept dark choice changes: ${differ(kept).join(' | ')}`);
        note('dark', name, 'desktop', problems);
        expect(problems).toEqual([]);
    });
}

for (const [lang, size] of [['ar', 'phone'], ['en', 'desktop']]) for (const [name, url] of [['cash flow', `/projects/${big.project}/cash-flow`], ['results', `/projects/${big.project}/results-statement`], ['sales plan', `/projects/${big.project}/sales-plan/edit`], ['installment calculator', '/installment-calculator'], ['loan calculator', '/loan-engine'], ['projects', '/projects'], ['statistica', '/statistica'], ['dashboard', `/projects/${b.project}/dashboard`], ['quick results', `/quick-studies/${quick.project}/results`]]) {
    test(`a device in Arabic (Egypt): ${name} ${size}-${lang}`, async ({ open }) => {
        const { page, problems } = await open({ lang, size, device: 'ar-EG' });
        await goTo(page, url);
        const found = await page.evaluate(() => [...new Set(document.body.innerText.match(/[^\n]*[٠-٩][^\n]*/g) ?? [])].slice(0, 5));
        const all = [...problems, ...found.map((x) => `Arabic digits: ${x.slice(0, 80)}`)];
        note('ar-EG', name, `${size}-${lang}`, all);
        expect(all).toEqual([]);
    });
}

// the app has no style of its own for display-mode, so an installed app draws the same page as this phone
test('on the phone, the last column of a wide table can be reached', async ({ open }) => {
    const { page, shot } = await open({ size: 'phone', lang: 'ar' });
    await goTo(page, `/projects/${big.project}/cash-flow`);
    const last = page.locator('.ft__scroll thead th').last();
    await last.scrollIntoViewIfNeeded();
    const r = await last.boundingBox();
    await shot('phone-last-column');
    expect(r.x).toBeGreaterThanOrEqual(-1);
    expect(r.x + r.width).toBeLessThanOrEqual(391);
});
