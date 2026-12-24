// ══════════════════════════════════════════════════════════════════
//  What a person does on a screen: search, filter, change the period, open and close a window, a refused save,
//  a good save, back, reload, download. Every one starts from the middle of the page, on desktop and phone,
//  in English and Arabic. The result is a table screen × action in .run/actions.jsonl.
// ══════════════════════════════════════════════════════════════════
import { statSync, existsSync } from 'node:fs';
import { test, goTo, ready } from './kit/index.js';
import { jumpAfter, openWindow, cell, seenLayout, inSight } from './kit/act.js';
import { RUN, ids } from './kit/env.js';

// `copy` is a copy of the big study: what is typed wrong or saved here must not change the study the other tests read
const { buildings: b, compound: c, quick: q, big, copy } = existsSync(`${RUN}/ids.json`) ? ids() : { buildings: {}, compound: {}, quick: {}, big: {}, copy: {} };
const T = (page, name) => page.locator(`[data-test="${name}"]`);
const jumped = (px) => px && `the page jumped ${px}px`;

const STATEMENTS = ['cash-flow', 'income-statement', 'balance-sheet', 'results-statement', 'valuation', 'funding', 'dashboard'];

for (const size of ['desktop', 'phone']) for (const lang of ['en', 'ar']) {
    const way = `${size}-${lang}`;
    const start = async (open, url, role = 'admin') => {
        const o = await open({ role, lang, size });
        await goTo(o.page, url);
        return { ...o, info: { way } };
    };

    // ── the period of a statement ──
    for (const s of STATEMENTS) test(`${s}: monthly, quarterly, annually ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, `/projects/${big.project}/${s}`);
        for (const view of ['monthly', 'quarterly', 'annual']) {
            const button = T(page, `view-${view}`);
            const jump = await jumpAfter(page, button, () => button.click());
            const bad = [jumped(jump), ...(await seenLayout(page))];
            const table = page.locator('.ft__scroll').first();
            if (await table.count()) {
                const side = await table.evaluate((el) => { el.scrollLeft = 0; el.scrollLeft = (getComputedStyle(el).direction === 'rtl' ? -1 : 1) * 400; const moved = Math.abs(el.scrollLeft); return { wide: el.scrollWidth > el.clientWidth + 1, moved }; });
                bad.push(side.wide && !side.moved && 'the wide table does not move');
                await page.waitForTimeout(100);
            }
            await shot(`act-${s}-${view}--${way}`);
            cell(info, s, view, bad.concat(problems.splice(0)), `act-${s}-${view}--${way}`);
        }
        const month = T(page, 'view-monthly');
        await month.click(); await ready(page);
        await page.reload(); await ready(page);
        if (s === 'dashboard') cell(info, s, 'reload keeps the period', [!(await page.url()).includes('monthly') && 'the period is lost']);
    });

    for (const [s, first, second] of [['sales-plan/schedule', 'view-year', 'view-month'], ['sales-plan/collections', 'view-year', 'view-month'], ['rent-plan/schedule', 'view-year', 'view-month'], ['rent-plan/collections', 'view-year', 'view-month']]) {
        test(`${s}: year, month, download ${way}`, async ({ open }) => {
            const { page, info, shot, problems } = await start(open, `/projects/${big.project}/${s}`);
            const views = page.locator('[data-test^="view-"]');
            for (const i of [0, 1]) {
                const jump = await jumpAfter(page, views.nth(i), () => views.nth(i).click());
                cell(info, s, `period ${i + 1}`, [jumped(jump), ...(await seenLayout(page)), ...problems.splice(0)]);
            }
            await shot(`act-${s.replace('/', '-')}--${way}`);
            const got = page.waitForEvent('download');
            await T(page, 'excel').click();
            const file = await (await got).path();
            cell(info, s, 'download Excel', [statSync(file).size < 3000 && 'the file is empty', ...problems.splice(0)]);
        });
    }

    // ── search and filters ──
    test(`search and filter ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, '/statistica');
        const box = T(page, 'search');
        let jump = await jumpAfter(page, box, () => box.fill('steel'));
        cell(info, 'statistica', 'search', [jumped(jump), (await T(page, 'series-card').count()) !== 1 && 'Palm steel is not found', !(await box.evaluate((e) => e === document.activeElement)) && 'the focus left the box']);
        jump = await jumpAfter(page, box, () => box.fill('nothing like this'));
        cell(info, 'statistica', 'search without a result', [jumped(jump), !(await T(page, 'none-found').count()) && 'nothing says there is no result', ...problems.splice(0)]);
        await shot(`act-statistica-none--${way}`);
        for (const [url, row] of [[`/projects/${c.project}/sales-plan`, 'plan-row'], [`/projects/${c.project}/soft-costs`, 'plan-row']]) {
            await goTo(page, url);
            const name = url.split('/').pop();
            const s = T(page, 'search');
            jump = await jumpAfter(page, s, () => s.fill('zzz'));
            cell(info, name, 'search', [jumped(jump), (await T(page, row).count()) !== 0 && 'rows are still shown', ...(await seenLayout(page)), ...problems.splice(0)]);
            await shot(`act-${name}-search--${way}`);
            await s.fill('');
            const filter = page.locator('[data-test^="filter-"]').first();
            if (await filter.count()) {
                jump = await jumpAfter(page, filter, () => filter.selectOption({ index: 1 }));
                cell(info, name, 'filter', [jumped(jump), ...problems.splice(0)]);
            }
        }
    });

    test(`what if on the results ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, `/projects/${big.project}/results-statement`);
        const price = T(page, 'whatif-price');
        const jump = await jumpAfter(page, price, async () => { await price.fill('10'); await T(page, 'whatif-compare').waitFor(); });
        cell(info, 'results-statement', 'what if +10%', [jumped(jump), ...(await seenLayout(page)), ...problems.splice(0)], `act-whatif--${way}`);
        await shot(`act-whatif--${way}`);
        await T(page, 'whatif-reset').click();
        cell(info, 'results-statement', 'what if: back to zero', [(await T(page, 'whatif-compare').count()) !== 0 && 'the comparison stays']);
    });

    // ── windows ──
    const WINDOWS = [
        ['floor-types: add', '/settings/floor-types', (p) => p.locator('main .mrp-btn--outline').last()],
        ['expense-items: add', '/settings/expense-items', (p) => p.locator('main button').filter({ hasText: '+' }).last()],
        ['property-types: add', '/settings/property-types', (p) => p.locator('main button').filter({ hasText: '+' }).last()],
        ['statistica: add', '/statistica', (p) => T(p, 'add-series')],
        ['statistica: add a value', `/statistica/${b.series}`, (p) => T(p, 'add-entry')],
        ['statistica: import', `/statistica/${b.series}`, (p) => T(p, 'open-import')],
        ['projects: delete', '/projects', (p) => T(p, 'delete-study').first()],
        ['quick study: delete', '/quick-studies', (p) => T(p, 'delete').first()],
        ['price factors: add', `/projects/${b.project}/price-factors`, (p) => T(p, 'add-factor').first()],
        ['sales plan: chart', `/projects/${big.project}/sales-plan/edit`, (p) => T(p, 'chart-expand')],
        ['construction: chart', `/projects/${big.project}/construction`, (p) => T(p, 'expand')],
        ['construction: payment terms', `/projects/${big.project}/construction`, (p) => T(p, 'edit-payment').first()],
        ['construction: remove', `/projects/${big.project}/construction`, (p) => T(p, 'remove-plan').first()],
        ['soft costs: chart', `/projects/${big.project}/soft-costs`, (p) => T(p, 'expand').first()],
        ['land cost: schedule', `/projects/${b.project}/land-cost`, (p) => T(p, 'pt-schedule').first()],
        ['buildings: from the bank', `/projects/${b.project}/buildings`, (p) => T(p, 'open-bank-list')],
        ['buildings: add', `/projects/${b.project}/buildings`, (p) => p.locator('main button').filter({ hasText: '+' }).first()],
        ['compound: add a phase', `/projects/${c.project}/compound-lands`, (p) => p.locator('main button').filter({ hasText: '+' }).first()],
    ];
    for (const [name, url, find] of WINDOWS) test(`window ${name} ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, url);
        page.on('dialog', (d) => d.dismiss());
        const button = find(page);
        const jump = await jumpAfter(page, button, () => button.click());
        const w = await openWindow(page);
        const file = `win-${name.replace(/\W+/g, '-')}--${way}`;
        await shot(file);
        if (name === 'construction: remove') return cell(info, name, 'asks before it removes', [!(await T(page, 'confirm-remove').count()) && 'nothing asks', jumped(jump), ...problems], file);
        if (!w) return cell(info, name, 'open', [(await page.locator('.mrp-modal, [class*=modal]').count()) ? 'the window does not cover the page' : 'no window opened', jumped(jump), ...problems], file);
        cell(info, name, 'open', [jumped(jump), (w.left < 0 || w.right < 0) && 'wider than the screen', !w.reachable && 'its last button is below the screen and it does not scroll', ...(await seenLayout(page)).filter((p) => !p.startsWith('over each other')), ...problems.splice(0)], file);
        cell(info, name, 'the focus moves into the window', [!w.focusInside && 'the focus stays on the page behind']);
        await page.keyboard.press('Escape');
        await page.waitForTimeout(350);
        const left = await openWindow(page);
        cell(info, name, 'Escape closes it', [left && 'it stays open']);
        if (!left) cell(info, name, 'the focus comes back to the button', [!(await button.evaluate((e) => e === document.activeElement).catch(() => false)) && 'the focus is lost']);
    });

    // ── a refused save: the person sees why, and what was typed stays ──
    const REFUSED = [
        ['project', '/projects/create', async (p) => { await p.locator('main input[type=text]').first().fill('A study without a date'); }, (p) => p.locator('main button.mrp-btn--primary').last(), (p) => p.locator('main input[type=text]').first(), 'A study without a date'],
        ['land', `/projects/${b.project}/land`, (p) => p.locator('main input[type=number]').first().fill('-5'), (p) => T(p, 'save-next'), (p) => p.locator('main input[type=number]').first(), '-5'],
        ['land cost', `/projects/${c.project}/land-cost`, (p) => p.locator('main input[type=number]').first().fill('-3'), (p) => T(p, 'save'), (p) => p.locator('main input[type=number]').first(), '-3'],
        ['setup expenses', `/projects/${copy.project}/setup-expenses`, (p) => p.locator('main input[type=number]').first().fill('-1'), (p) => T(p, 'save'), (p) => p.locator('main input[type=number]').first(), '-1'],
        ['funding', `/projects/${copy.project}/funding`, (p) => T(p, 'loan-pct').fill('150'), (p) => T(p, 'save'), (p) => T(p, 'loan-pct'), '150'],
        ['sales plan', `/projects/${copy.project}/sales-plan/edit`, (p) => T(p, 'period').fill('0'), (p) => T(p, 'save'), (p) => T(p, 'period'), '0'],
        ['construction', `/projects/${copy.project}/construction`, (p) => T(p, 'duration').fill('0'), (p) => T(p, 'save'), (p) => T(p, 'duration'), '0'],
        ['soft costs', `/projects/${copy.project}/soft-costs/edit`, (p) => T(p, 'amount').fill('-10'), (p) => T(p, 'save'), (p) => T(p, 'amount'), '-10'],
        ['valuation', `/projects/${copy.project}/valuation`, (p) => p.locator('main input[type=number]').first().fill('-4'), (p) => p.locator('main button.mrp-btn--primary').filter({ has: p.locator('.ti-device-floppy') }).first(), (p) => p.locator('main input[type=number]').first(), '-4'],
        ['user', '/company/users/create', (p) => p.locator('main input').first().fill('Omar'), (p) => p.locator('main button.mrp-btn--primary').last(), (p) => p.locator('main input').first(), 'Omar'],
        ['installment plan', '/settings/installment-plans/create', (p) => p.locator('main input').first().fill('Half a plan'), (p) => p.locator('main button.mrp-btn--primary').last(), (p) => p.locator('main input').first(), 'Half a plan'],
        ['price card', `/projects/${b.project}/price-cards/${b.priceCard}/edit`, (p) => p.locator('main input[type=text]').first().fill(''), (p) => p.locator('main button.mrp-btn--primary').last(), (p) => p.locator('main input[type=text]').first(), ''],
        ['building', `/projects/${b.project}/buildings/${b.building}/edit`, (p) => T(p, 'name').fill(''), (p) => T(p, 'save'), (p) => T(p, 'name'), ''],
        ['company', '/companies/create', async () => {}, (p) => p.locator('main button.mrp-btn--primary').last(), (p) => p.locator('main input').first(), '', 'super'],
    ];
    for (const [name, url, type, save, box, value, role] of REFUSED) test(`refused save ${name} ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, url, role);
        await type(page);
        const button = save(page);
        await button.scrollIntoViewIfNeeded();
        const file = `refused-${name.replace(/ /g, '-')}--${way}`;
        const can = await button.isEnabled();
        if (can) { const answer = page.waitForResponse((r) => ['PUT', 'POST'].includes(r.request().method()) && !/preview/.test(r.url()), { timeout: 6000 }).catch(() => null); await button.click(); await answer; await ready(page); await page.waitForTimeout(700); }
        await shot(file);
        const native = await page.evaluate(() => !!document.activeElement?.matches?.('input:invalid, select:invalid'));
        const messages = page.locator('.mrp-form-error, .problem-notice, .mrp-alert, .l-toast--error, [data-test$="-bad"], [data-test=errors], [data-test=save-hint]');
        let seen = false;
        for (let i = 0; i < await messages.count(); i++) seen ||= await inSight(messages.nth(i));
        cell(info, name, 'refused save says why', [
            new URL(page.url()).pathname !== url && `it went on to ${new URL(page.url()).pathname}`,
            !seen && !native && (can ? 'nothing in sight says why' : 'the button is off and nothing in sight says why'),
            ...problems.splice(0).filter((p) => !p.startsWith('422')),
        ], file);
        if (new URL(page.url()).pathname === url) cell(info, name, 'what was typed stays', [(await box(page).inputValue()).replace(/,/g, '') !== value && 'the box changed']);
    });

    // ── back and forward ──
    test(`back ${way}`, async ({ open }) => {
        const { page, info, problems } = await start(open, '/projects');
        await page.locator('tr.mrp-table-row--link').first().click();
        await page.waitForURL(/projects\/\d+/); await ready(page);
        await page.goBack(); await ready(page);
        cell(info, 'projects', 'back from a study', [new URL(page.url()).pathname !== '/projects' && 'another page', !(await page.locator('tr.mrp-table-row--link').count()) && 'the list is empty', ...problems.splice(0)]);
        await goTo(page, `/projects/${big.project}/dashboard`);
        await T(page, 'view-quarterly').click(); await ready(page);
        await T(page, 'to-reports').first().click(); await page.waitForURL(/reports/); await ready(page);
        await page.goBack(); await ready(page);
        cell(info, 'dashboard', 'back keeps the period', [!page.url().includes('quarterly') && 'the period is lost', ...problems.splice(0)]);
    });

    // ── files ──
    test(`download the reports ${way}`, async ({ open }) => {
        const { page, info, problems } = await start(open, `/projects/${big.project}/reports`);
        for (const file of ['en', 'ar']) {
            await T(page, `lang-${file}`).click();
            const got = page.waitForEvent('download', { timeout: 45000 });
            await T(page, 'download').click();
            const d = await got;
            cell(info, 'reports', `download ${file}`, [statSync(await d.path()).size < 8000 && `the file is nearly empty: ${statSync(await d.path()).size}`, !/\.xlsx$/.test(d.suggestedFilename()) && d.suggestedFilename(), ...problems.splice(0)]);
        }
        await goTo(page, `/quick-studies/${q.project}/results`);
        const got = page.waitForEvent('download', { timeout: 45000 });
        await T(page, 'excel').click();
        cell(info, 'quick study', 'download', [statSync(await (await got).path()).size < 10000 && 'the file is nearly empty', ...problems.splice(0)]);
    });

    test(`loan calculator ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, '/loan-engine');
        const go = page.locator('main button').filter({ hasText: lang === 'ar' ? 'احسب' : 'Calculate' }).first();
        await go.click();
        const excel = page.locator('main button').filter({ hasText: /xcel|إكسل/ }).first();
        await excel.waitFor();
        await ready(page);
        await shot(`act-loan--${way}`, { fullPage: true });
        cell(info, 'loan calculator', 'calculate', [...(await seenLayout(page)), ...problems.splice(0)], `act-loan--${way}`);
        const got = page.waitForEvent('download');
        await excel.click();
        cell(info, 'loan calculator', 'download', [statSync(await (await got).path()).size < 3000 && 'the file is empty', ...problems.splice(0)]);
    });

    test(`quick study tabs ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, `/quick-studies/${q.project}/results`);
        const tabs = page.locator('[data-test^="tab-"]');
        for (let i = 0; i < await tabs.count(); i++) {
            const jump = await jumpAfter(page, tabs.nth(i), () => tabs.nth(i).click());
            await shot(`act-quick-tab${i}--${way}`, { fullPage: true });
            cell(info, 'quick study results', `tab ${i + 1}`, [jumped(jump), ...(await seenLayout(page)), ...problems.splice(0)], `act-quick-tab${i}--${way}`);
        }
        const m = T(page, 'view-monthly');
        const jump = await jumpAfter(page, m, () => m.click());
        cell(info, 'quick study results', 'monthly', [jumped(jump), ...problems.splice(0)]);
    });

    // ── good save, pressed twice ──
    const SAVES = [['land', `/projects/${b.project}/land`, 'save-next'], ['funding', `/projects/${copy.project}/funding`, 'save'], ['construction', `/projects/${copy.project}/construction`, 'save'], ['sales plan', `/projects/${copy.project}/sales-plan/edit`, 'save'], ['soft costs', `/projects/${copy.project}/soft-costs/edit`, 'save'], ['setup expenses', `/projects/${copy.project}/setup-expenses`, 'save'], ['land cost', `/projects/${copy.project}/land-cost`, 'save']];
    for (const [name, url, button] of SAVES) test(`good save ${name} ${way}`, async ({ open }) => {
        const { page, info, shot, problems } = await start(open, url);
        let sent = 0;
        page.on('request', (r) => { if (['PUT', 'POST', 'PATCH'].includes(r.method()) && !/preview|calculate/.test(r.url())) sent++; });
        const save = T(page, button);
        await save.scrollIntoViewIfNeeded();
        const before = sent;
        await save.dblclick();
        await page.locator('.l-toast--success').waitFor({ timeout: 15000 }).catch(() => {});
        const said = await inSight(page.locator('.l-toast--success'));
        const file = `saved-${name.replace(/ /g, '-')}--${way}`;
        await shot(file);
        cell(info, name, 'good save', [!said && 'nothing says it was saved', sent - before !== 1 && `sent ${sent - before} times`, ...problems.splice(0)], file);
    });
}
