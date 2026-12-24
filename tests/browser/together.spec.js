// ══════════════════════════════════════════════════════════════════
//  Two people of one company work on the same thing at the same moment, on a server that answers several requests
//  at once. Whatever the order, the study must be what ONE of them saved: no line twice, no error page.
//  The forms are the ones the pages send (SeedBrowserData.php keeps them); together() makes the two requests meet.
// ══════════════════════════════════════════════════════════════════
import { test, expect, ids, goTo, ready } from './kit/index.js';
import { RUN } from './kit/env.js';
import { rows } from './kit/sql.js';
import { together } from './kit/hold.js';
import { knownIssue } from './kit/known.js';

test.describe.configure({ mode: 'default' });

const T = (page, name) => page.locator(`[data-test="${name}"]`);
const count = (table, project) => Number(rows(`select count(*) n from ${table} where project_id = ${project}`)[0].n);
const held = (table, project) => `select * from ${table} where project_id = ${project}`;
const SAVED = 303, REFUSED = 422, ERROR = 500;

/** Sends a form the way the page does, signed in as this person. */
async function send(who, { method, url, data = {} }) {
    const token = decodeURIComponent((await who.context.cookies()).find((c) => c.name === 'XSRF-TOKEN').value);
    const answer = await who.context.request.fetch(url, { method: method.toUpperCase(), data, maxRedirects: 0,
        headers: { 'X-XSRF-TOKEN': token, 'X-Inertia': 'true', 'X-Requested-With': 'XMLHttpRequest', connection: 'close' } });
    return answer.status();
}

async function people(open, ...roles) {
    const all = [];
    for (const role of roles) { const p = await open({ role }); await p.page.goto('/projects'); all.push(p); }
    return all;
}
const both = (open) => people(open, 'admin', 'user');
const race = () => ids().race;

// ── a page that keeps a whole list: the last one to save wins, and the list is there once ──
for (const [page, table] of [['setup-expenses', 'project_setup_expenses'], ['quick', 'sales_plans']]) {
    test(`${page}: two saves together leave one list`, async ({ open }) => {
        const { project, quick, forms } = race();
        const [a, b] = await both(open);
        const [id, form] = page === 'quick' ? [quick, forms['quick-studies.update']] : [project, forms[`projects.${page}.update`]];
        const tables = page === 'quick' ? ['sales_plans', 'project_buildings', 'price_cards', 'construction_plans', 'soft_cost_plans', 'project_setup_expenses', 'project_lands', 'project_funding'] : [table];
        const lines = () => tables.map((t) => count(t, id));
        const before = lines();
        expect(Math.min(...before)).toBeGreaterThan(0);
        expect(await together(held(table, id), [() => send(a, form), () => send(b, form)])).toEqual([SAVED, SAVED]);
        expect(lines()).toEqual(before);
    });
}

// ── a page with one record: the numbers of one of the two, never a mix ──
for (const [page, table, change, columns] of [
    ['funding', 'project_funding', [{ loan_percent: 30, loan_annual_rate: 18 }, { loan_percent: 55, loan_annual_rate: 26 }], 'loan_percent, loan_annual_rate'],
    ['valuation', 'project_valuation', [{ cost_of_equity: 21, cap_rate: 8 }, { cost_of_equity: 27, cap_rate: 11 }], 'cost_of_equity, cap_rate'],
]) {
    test(`${page}: two different saves together keep one of them whole`, async ({ open }) => {
        const { project, forms } = race();
        const [a, b] = await both(open);
        const form = forms[`projects.${page}.update`];
        const sent = change.map((c) => ({ ...form, data: { ...form.data, ...c } }));
        expect(await together(held(table, project), [() => send(a, sent[0]), () => send(b, sent[1])])).toEqual([SAVED, SAVED]);
        const now = rows(`select ${columns} from ${table} where project_id = ${project}`).map((r) => Object.values(r).map(Number));
        expect(now).toHaveLength(1);
        expect(change.map((c) => Object.values(c))).toContainEqual(now[0]);
    });

    test(`${page}: the first save of a study, twice together, makes one record`, async ({ open }) => {
        const { bare, project, forms } = race();
        const [a, b] = await both(open);
        const form = forms[`projects.${page}.update`], first = { ...form, url: form.url.replace(`/${project}/`, `/${bare}/`) };
        expect(count(table, bare)).toBe(0);
        expect(await together(held(table, bare), [() => send(a, first), () => send(b, first)])).toEqual([SAVED, SAVED]);
        expect(count(table, bare)).toBe(1);
    });
}

// ── the pages that keep their lines by number: the second save waits for the first one ──
for (const [page, table] of [['sales-plan', 'sales_plans'], ['construction', 'construction_plans'], ['soft-costs', 'soft_cost_plans']]) {
    test(`${page}: two saves together leave one list and no error page`, async ({ open }) => {
        const { project, forms } = race();
        const [a, b] = await both(open);
        const answers = await together(held(table, project), [a, b].map((p) => () => send(p, forms[`projects.${page}.update`])));
        expect(count(table, project)).toBe(1);
        expect(answers).toEqual([SAVED, SAVED]);
    });
}

// ── rules that look at what is saved already ──
test('rent plan: four flats rented by two people together still count once', async ({ open }) => {
    const { project, forms } = race();
    const [a, b] = await both(open);
    const form = forms['projects.rent-plan.update'];
    const clean = async () => { for (const r of rows(`select id from rent_plans where project_id = ${project}`)) await send(a, { method: 'delete', url: `/projects/${project}/rent-plan/${r.id}` }); };

    await clean();
    expect([await send(a, form), await send(b, form)]).toEqual([SAVED, REFUSED]);        // one after the other: the second is refused
    await clean();
    await together(held('rent_plans', project), [a, b].map((p) => () => send(p, form)));
    // the second plan can be on the list, with no flat in it: 4 flats × 15,000 × 12 = 720,000 a year
    await goTo(a.page, `/projects/${project}/rent-plan`);
    const total = await a.page.locator('main tr').filter({ hasText: /^Total/ }).first().innerText();
    expect(total.split(/\s+/).filter(Boolean).slice(0, 3)).toEqual(['Total', '4', '720,000']);
    await clean();
    await send(a, form);
});

test('a study of one building cannot get two', async ({ open }) => {
    const { bare } = race();
    const [a, b] = await both(open);
    const form = { method: 'post', url: `/projects/${bare}/buildings`, data: { name: 'Tower', categories: ['residential'], plot_area_sqm: 500, count: 1, permitted_construction_percent: 60 } };
    const clean = async () => { for (const r of rows(`select id from project_buildings where project_id = ${bare}`)) await send(a, { method: 'delete', url: `/projects/${bare}/buildings/${r.id}` }); };

    await clean();
    expect([await send(a, form), await send(b, form)]).toEqual([302, REFUSED]);
    expect(count('project_buildings', bare)).toBe(1);
    await clean();
    await together(held('project_buildings', bare), [a, b].map((p) => () => send(p, form)));
    const buildings = count('project_buildings', bare);
    await clean();
    knownIssue('N61', buildings, 1, 2);
});

test('two admins who switch each other off: one of them stays', async ({ open }) => {
    const { chief, deputy, twoAdmins } = race();
    const [a, b, boss] = await people(open, 'chief', 'deputy', 'super');
    const edit = (id, name, is_active) => ({ method: 'put', url: `/company/users/${id}`, data: { name, email: `${name}@browser.test`, role: 'company_admin', is_active } });
    const active = () => Number(rows(`select count(*) n from users where id in (${chief}, ${deputy}) and is_active = 1`)[0].n);
    await together(`select * from users where id in (${chief}, ${deputy})`, [() => send(a, edit(deputy, 'deputy', false)), () => send(b, edit(chief, 'chief', false))]);
    const left = active();
    // the way back: the Super Admin opens the company and switches them on
    await send(boss, { method: 'post', url: `/companies/${twoAdmins}/open` });
    await send(boss, edit(chief, 'chief', true)); await send(boss, edit(deputy, 'deputy', true));
    expect(active()).toBe(2);
    knownIssue('N61', left, 1, 0);
});

// ── a study is deleted while another person saves in it ──
test('a study deleted during a save leaves nothing behind', async ({ open }) => {
    const { project, forms } = race();
    const [a, b] = await both(open);
    for (const [page, table] of [['setup-expenses', 'project_setup_expenses'], ['funding', 'project_funding']]) for (const first of ['save', 'delete']) {
        await send(a, { method: 'post', url: `/projects/${project}/duplicate` });
        const id = Number(rows('select max(id) n from projects')[0].n);
        expect(id).not.toBe(project);
        const form = forms[`projects.${page}.update`];
        const save = () => send(b, { ...form, url: form.url.replace(`/${project}/`, `/${id}/`), data: page === 'funding' ? { ...form.data, loan_percent: 12 } : form.data });
        const remove = () => send(a, { method: 'delete', url: `/projects/${id}` });
        const answers = await together(held(table, id), first === 'save' ? [save, remove] : [remove, save]);
        expect(answers[first === 'save' ? 1 : 0]).toBe(SAVED);
        expect(page === 'funding' ? [SAVED, 404, ERROR] : [SAVED, 404]).toContain(answers[first === 'save' ? 0 : 1]);     // the study is gone
        expect(Number(rows(`select count(*) n from projects where id = ${id}`)[0].n)).toBe(0);
        expect(count(table, id)).toBe(0);
    }
});

// ── the page was open for a while, and a colleague saved in the meantime ──
const line = (data) => data.expenses ?? data.plans ?? data.phases[0].plans;
for (const [page, path, table, name, extra] of [
    ['setup-expenses', 'setup-expenses', 'project_setup_expenses', 'name', { name: 'Civil defence approval', month_offset: 3, payment_mode: 'cash', cash_month_offset: 3, amount: 750000 }],
    ['soft-costs', 'soft-costs/edit', 'soft_cost_plans', 'amount', { amount: 90000 }],
    ['construction', 'construction', 'construction_plans', 'rate', { rate: 3500000 }],
    ['sales-plan', 'sales-plan/edit', 'sales_plans', 'name', { name: 'Second launch', unit_rows: [] }],
]) {
    test(`${page}: a line that a colleague added is not lost when an older page is saved`, async ({ open }) => {
        const { project, forms } = race();
        const [a, b] = await both(open);
        const form = forms[`projects.${page}.update`];
        const lines = () => rows(`select ${name} v from ${table} where project_id = ${project} order by id`).map((r) => r.v);
        const withIds = () => { const data = structuredClone(form.data); if (page !== 'setup-expenses') rows(`select id from ${table} where project_id = ${project} order by id`).forEach((r, i) => { if (line(data)[i]) line(data)[i].id = Number(r.id); }); return data; };
        expect(await send(a, { ...form, data: withIds() })).toBe(SAVED);
        const start = lines();

        await goTo(b.page, `/projects/${project}/${path}`);                    // B opens the page
        const more = withIds();                                               // A adds a line and saves
        const model = structuredClone(line(form.data)[0]);
        if (page === 'sales-plan') { line(more)[0].unit_rows[0].units_for_sale = 5; extra.unit_rows = [{ ...model.unit_rows[0], units_for_sale: 5 }, model.unit_rows[1]]; }
        line(more).push({ ...model, ...extra });
        expect(await send(a, { ...form, data: more })).toBe(SAVED);
        expect(lines()).toHaveLength(start.length + 1);

        const answer = b.page.waitForResponse((r) => r.request().method() === 'PUT');
        await T(b.page, 'save').click();                                       // B presses Save on the older page
        await answer; await b.page.waitForTimeout(800);
        await b.shot(`n63-${page}`);
        const now = lines().length;
        const shown = await b.page.locator('body').innerText();
        await send(a, { ...form, data: withIds() });
        expect(now).toBe(start.length + 1);
        expect(shown).toContain('This page was changed after you opened it.');
    });
}

// ── the person who is refused: reads why, wherever the button is, and can carry on after opening the page again ──
const WHY = { en: 'This page was changed after you opened it.', ar: 'تم تعديل هذه الصفحة بعد أن فتحتها.' };
for (const [page, path, field] of [['setup-expenses', 'setup-expenses', 'amount'], ['soft-costs', 'soft-costs/edit', 'amount'], ['construction', 'construction', 'rate'], ['sales-plan', 'sales-plan/edit', 'agent_percent']]) {
    for (const [lang, size] of [['en', 'desktop'], ['ar', 'desktop'], ['en', 'phone'], ['ar', 'phone']]) {
        test(`${page}: a refused older page says why, ${lang} ${size}`, async ({ open }) => {
            const { project, forms } = race();
            const form = forms[`projects.${page}.update`];
            const [a] = await people(open, 'user');
            const b = await open({ role: 'admin', lang, size });
            const save = async () => {
                const answer = b.page.waitForResponse((r) => r.request().method() === 'PUT');
                await T(b.page, 'save').click();
                await answer; await b.page.waitForTimeout(900);
            };
            await send(a, form);
            await goTo(b.page, `/projects/${project}/${path}`);
            const changed = structuredClone(form.data);
            line(changed)[0][field] = Number(line(changed)[0][field]) + 1;
            expect(await send(a, { ...form, data: changed })).toBe(SAVED);

            await save();
            const why = b.page.getByText(WHY[lang]).first();
            await expect(why).toBeInViewport();
            expect(await b.page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
            await b.shot(`older-${page}--${lang}-${size}`);
            const notice = T(b.page, 'problem-notice');
            if (await notice.count()) await notice.getByRole('button').click();    // on the phone it lies over the button
            await save();                                                          // pressing again does not get through
            await expect(b.page.getByText(WHY[lang]).first()).toBeVisible();

            await b.page.reload(); await b.page.waitForLoadState('networkidle');
            await save();
            await expect(b.page.getByText(WHY[lang])).toHaveCount(0);
            if (page === 'construction') { await save(); await expect(b.page.getByText(WHY[lang])).toHaveCount(0); }      // it stays open after a save
            await send(a, form);
        });
    }
}

for (const [lang, size] of [['en', 'desktop'], ['ar', 'desktop'], ['en', 'phone'], ['ar', 'phone']]) {
    test(`the import window tells how dates are read, ${lang} ${size}`, async ({ open }) => {
        const b = await open({ role: 'admin', lang, size });
        await goTo(b.page, `/statistica/${ids().buildings.series}`);
        await T(b.page, 'open-import').click();
        await expect(b.page.getByText('03/04/2026')).toBeInViewport();
        await b.page.waitForTimeout(400);
        await b.shot(`import--${lang}-${size}`);
    });
}

// ── the pages where one save writes several tables: the same protection, both people on the real page ──
const button = (page) => page.locator('[data-test="save"], [data-test="calculate"]').first();
async function press(page) {
    const answer = page.waitForResponse((r) => r.request().method() === 'PUT');
    await button(page).click();
    await answer; await page.waitForTimeout(900);
}
const numbers = (page) => page.locator('main input[type=number]');
async function copyOf(who, project) {
    expect(await send(who, { method: 'post', url: `/projects/${project}/duplicate` })).toBe(302);
    return Number(rows('select max(id) n from projects')[0].n);
}
const raise = async (box) => { const v = Number((await box.inputValue()).replace(/,/g, '')) || 0; await box.fill(String(v + 1000)); };
const PLACES = {
    'land-use': { url: (id) => `/projects/${id}/land-use`, change: async (p, n) => { await numbers(p).nth(0).fill(String(80 + n)); await numbers(p).nth(1).fill('100'); await numbers(p).nth(2).fill('20'); }, saved: (id) => rows(`select land_share_percent v from project_land_uses where project_id = ${id}`) },
    'land-cost': { url: (id) => `/projects/${id}/land-cost`, change: (p) => raise(p.getByPlaceholder('15,000,000').first()), saved: (id) => rows(`select total_land_cost v from project_lands where project_id = ${id}`) },
    property: { url: (id) => `/projects/${id}/buildings/${rows(`select id from project_buildings where project_id = ${id}`)[0].id}/edit`, change: (p, n) => T(p, 'name').fill(`Tower ${n}`), saved: (id) => rows(`select name v from project_buildings where project_id = ${id}`) },
    'property-bank': { bank: true, url: () => `/settings/property-bank/${ids().buildings.propertyBank}/edit`, change: async (p, n) => T(p, 'name').fill(`${(await T(p, 'name').inputValue()).replace(/ v\d$/, '')} v${n}`), saved: () => rows(`select name v from property_banks where id = ${ids().buildings.propertyBank}`) },
    quick: { quick: true, url: (id) => `/quick-studies/${id}`, change: (p) => raise(T(p, 'land-price')), saved: (id) => rows(`select json_extract(quick_inputs, '$.land_price') v from projects where id = ${id}`) },
};
for (const [name, place] of Object.entries(PLACES)) {
    for (const [lang, size] of [['en', 'desktop'], ['ar', 'desktop'], ['en', 'phone'], ['ar', 'phone']]) {
        test(`${name}: the older page of a colleague is refused and says why, ${lang} ${size}`, async ({ open }) => {
            const a = await open({ role: 'admin' }), b = await open({ role: 'admin', lang, size });
            await a.page.goto('/projects');
            const id = place.bank ? null : place.quick ? race().quick : await copyOf(a, race().project);
            await goTo(b.page, place.url(id));
            await place.change(b.page, 1);
            await goTo(a.page, place.url(id));
            await place.change(a.page, 2);
            await press(a.page);
            const saved = place.saved(id);

            await press(b.page);
            await expect(b.page.getByText(WHY[lang]).first()).toBeInViewport();
            expect(await b.page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
            await b.shot(`older-${name}--${lang}-${size}`);
            expect(place.saved(id)).toEqual(saved);                                  // the work of A is there

            await goTo(b.page, place.url(id));
            await place.change(b.page, 3);
            await press(b.page);
            await expect(b.page.getByText(WHY[lang])).toHaveCount(0);
            expect(place.saved(id)).not.toEqual(saved);
            if (!place.bank && !place.quick) await send(a, { method: 'delete', url: `/projects/${id}` });
        });
    }
}

// ── both have the same page open and press Save in the same instant: one is saved, the other one is told ──
const versionOf = async (who, url, phase) => {
    const props = await who.page.evaluate(async (u) => JSON.parse(new DOMParser().parseFromString(await (await fetch(u)).text(), 'text/html').querySelector('#app').dataset.page).props, url);
    return phase ? props.phases[0].version : props.version;
};
for (const [page, path, change, saved] of [
    ['projects.setup-expenses', 'setup-expenses', (d, v) => { d.expenses[0].amount = v; }, (id) => `select amount v from project_setup_expenses where project_id = ${id} order by id limit 1`],
    ['projects.soft-costs', 'soft-costs/edit', (d, v) => { d.plans[0].amount = v; }, (id) => `select amount v from soft_cost_plans where project_id = ${id}`],
    ['projects.construction', 'construction', (d, v) => { d.plans[0].rate = v; }, (id) => `select rate v from construction_plans where project_id = ${id}`],
    ['projects.sales-plan', 'sales-plan/edit', (d, v) => { d.phases[0].plans[0].agent_percent = v / 100000; }, (id) => `select agent_percent * 100000 v from sales_plans where project_id = ${id}`],
    ['projects.land-cost', 'land-cost', (d, v) => { d.lands[0].total_land_cost = v; }, (id) => `select total_land_cost v from project_lands where project_id = ${id}`],
    ['projects.buildings', null, (d, v) => { d.permitted_construction_percent = 100; d.plot_area_sqm = v / 100; }, (id) => `select plot_area_sqm * 100 v from project_buildings where project_id = ${id}`],
    ['quick-studies', null, (d, v) => { d.inputs.land_price = v; }, (id) => `select json_extract(quick_inputs, '$.land_price') v from projects where id = ${id}`],
]) {
    test(`${page}: two pages saved in the same instant, one is refused`, async ({ open }) => {
        const { project, quick, forms } = race();
        const [a, b] = await both(open);
        const id = page === 'quick-studies' ? quick : project;
        const form = forms[`${page}.update`];
        const place = path ? `/projects/${id}/${path}` : quick === id ? PLACES.quick.url(id) : PLACES.property.url(id);
        const version = await versionOf(a, place, page === 'projects.sales-plan');
        const of = (v) => { const data = structuredClone(form.data); change(data, v); if (data.phases) data.phases[0].version = version; else data.version = version; return { ...form, data }; };
        const values = [300000, 400000];
        const answers = await together(`select * from projects where id = ${id}`, [() => send(a, of(values[0])), () => send(b, of(values[1]))]);
        expect([...answers].sort()).toEqual([SAVED, REFUSED]);
        expect(Number(rows(saved(id))[0].v)).toBe(values[answers.indexOf(SAVED)]);
        expect(await send(a, form)).toBe(SAVED);
    });
}

test('land use of a compound: each phase is saved with its own numbers', async ({ open }) => {
    const a = await open({ role: 'admin' });
    await a.page.goto('/projects');
    const id = await copyOf(a, ids().compound.project);
    await goTo(a.page, `/projects/${id}/land-use`);
    const shares = () => rows(`select u.land_share_percent v from compound_lands l join project_land_uses u on u.compound_land_id = l.id where l.project_id = ${id} order by l.id`).map((r) => Number(r.v));
    const fill = async (share) => { for (const [i, v] of [share, 100, 30].entries()) await numbers(a.page).nth(i).fill(String(v)); };
    await fill(80); await press(a.page);
    expect(shares()).toEqual([80]);
    await expect(numbers(a.page).nth(0)).not.toHaveValue('80');
    await expect.poll(() => a.page.evaluate(() => window.scrollY)).toBe(0);         // the next phase opens at its top
    await a.shot('land-use-second-phase');
    await fill(35); await press(a.page);
    expect(shares()).toEqual([80, 35]);
    // the first phase is changed again: the second one keeps its numbers
    await goTo(a.page, `/projects/${id}/land-use`);
    await fill(75); await press(a.page);
    await expect(numbers(a.page).nth(0)).toHaveValue('35');
    await press(a.page);
    expect(shares()).toEqual([75, 35]);
    await send(a, { method: 'delete', url: `/projects/${id}` });
});

// ── Back: the page is what is saved now, not what it was when it was left ──
const money = async (box) => Number((await box.inputValue()).replace(/,/g, ''));
const landPrice = (page) => page.getByPlaceholder('15,000,000').first();
test('after Back the page shows what is saved, and the next save goes through', async ({ open }) => {
    const a = await open({ role: 'admin' });
    await a.page.goto('/projects');
    const id = await copyOf(a, ids().race.project);
    const saved = () => Number(rows(`select total_land_cost v from project_lands where project_id = ${id}`)[0].v);
    await goTo(a.page, `/projects/${id}/land-cost`);
    await landPrice(a.page).fill('6000000'); await press(a.page);
    expect(saved()).toBe(6000000);
    for (const [how, value] of [['Back in the page', 6500000], ['Back after a full load', 6600000]]) {
        if (how !== 'Back in the page') { await a.page.goto('/projects'); await ready(a.page); }
        await a.page.goBack(); await ready(a.page);
        await expect(a.page, how).toHaveURL(new RegExp(`/projects/${id}/land-cost`));
        expect(await money(landPrice(a.page)), how).toBe(saved());
        expect(await a.page.locator('[inert]').count(), how).toBe(0);
        await landPrice(a.page).fill(String(value)); await press(a.page);
        await expect(a.page.getByText(WHY.en), how).toHaveCount(0);
        expect(saved(), how).toBe(value);
        if (how === 'Back in the page') { await goTo(a.page, `/projects/${id}/land-cost`); }
    }
    expect(a.problems).toEqual([]);
    await send(a, { method: 'delete', url: `/projects/${id}` });
});

test('Back keeps the filter, the place on the page and one step per press', async ({ open }) => {
    const a = await open({ role: 'admin', size: 'phone' });
    const big = ids().buildings.project;
    await goTo(a.page, '/projects?search=a');
    await goTo(a.page, `/projects/${big}/dashboard`);
    await T(a.page, 'view-quarterly').click(); await ready(a.page);
    await a.page.evaluate(() => window.scrollTo({ top: 600, behavior: 'instant' })); await a.page.waitForTimeout(400);
    const link = await a.page.locator('a[href*="/reports"]').first().getAttribute('href');
    await a.page.evaluate((h) => document.querySelector(`a[href="${h}"]`).click(), link); await a.page.waitForURL(/reports/); await ready(a.page);
    await a.page.goBack(); await ready(a.page);
    expect(a.page.url()).toContain('quarterly');
    await expect.poll(() => a.page.evaluate(() => Math.round(window.scrollY / 100))).toBe(6);
    await a.page.goBack(); await ready(a.page);
    expect(a.page.url()).toContain('/projects?search=a');
    await a.page.goForward(); await ready(a.page);
    expect(a.page.url()).toContain('quarterly');
    await a.page.goForward(); await ready(a.page);
    expect(a.page.url()).toContain('/reports');
    expect(a.problems).toEqual([]);
});

for (const [lang, size] of [['en', 'desktop'], ['ar', 'phone']]) {
    test(`Back to a study that was deleted, or with no connection, ${lang} ${size}`, async ({ open }) => {
        const a = await open({ role: 'admin', lang, size });
        await a.page.goto('/projects');
        const id = await copyOf(a, ids().race.project);
        const leave = async () => { await goTo(a.page, `/projects/${id}/land-cost`); await landPrice(a.page).fill('6000000'); await press(a.page); };
        const notice = T(a.page, 'problem-notice');
        await leave();
        await a.context.setOffline(true);
        await a.page.goBack();
        await expect(notice).toContainText(lang === 'ar' ? 'لا يوجد اتصال' : 'No connection');
        expect(await a.page.locator('[inert]').count()).toBe(0);
        await a.context.setOffline(false);
        await leave();
        await send(a, { method: 'delete', url: `/projects/${id}` });
        await a.page.goBack();
        await expect(notice).toContainText(lang === 'ar' ? 'تم الحذف من قبل' : 'This was deleted');
        await expect(notice).not.toContainText(lang === 'ar' ? 'لم يتم الحفظ' : 'Not saved');
        expect(await a.page.locator('iframe').count()).toBe(0);
        await a.shot(`back-deleted--${lang}-${size}`);
    });
}

// ── Back after something new was added: the list, not an empty form that adds it a second time ──
for (const [name, list, table, column] of [['soft cost', 'soft-costs', 'soft_cost_plans', 'amount'], ['sales plan', 'sales-plan', 'sales_plans', 'name'], ['rent plan', 'rent-plan', 'rent_plans', 'name']]) {
    test(`a new ${name}: Back goes to the list, and it is saved once`, async ({ open }) => {
        const a = await open({ role: 'admin' });
        await a.page.goto('/projects');
        const id = await copyOf(a, ids().race.project);
        const all = () => rows(`select ${column} v from ${table} where project_id = ${id} order by id`).map((r) => r.v);
        const before = all().length;
        await goTo(a.page, `/projects/${id}/${list}`);
        await a.page.locator('main a[href*="new=1"]').first().click(); await a.page.waitForURL(/new=1/); await ready(a.page);
        if (name === 'soft cost') {
            const item = a.page.locator('main select').first();
            await item.selectOption((await item.locator('option').evaluateAll((o) => o.map((x) => x.value).filter(Boolean)))[0]);
            await T(a.page, 'amount').first().fill('4000000');
        }
        await press(a.page); await ready(a.page);
        expect(all()).toHaveLength(before + 1);
        await a.page.goBack(); await ready(a.page);
        expect(new URL(a.page.url()).pathname + new URL(a.page.url()).search).toBe(`/projects/${id}/${list}`);
        // the saved one opens with its own values, and a change is saved on it
        await a.page.locator('main a[href*="plan="]').last().click(); await a.page.waitForURL(/plan=/); await ready(a.page);
        if (name === 'soft cost') { expect(await money(T(a.page, 'amount').first())).toBe(4000000); await T(a.page, 'amount').first().fill('4500000'); }
        await press(a.page); await ready(a.page);
        expect(all()).toHaveLength(before + 1);
        if (name === 'soft cost') expect(Number(all().at(-1))).toBe(4500000);
        expect(a.problems).toEqual([]);
        await send(a, { method: 'delete', url: `/projects/${id}` });
    });
}

for (const [lang, size] of [['en', 'desktop'], ['ar', 'phone']]) {
    test(`a cost that a colleague deleted first: the message speaks of it, not of the page, ${lang} ${size}`, async ({ open }) => {
        const a = await open({ role: 'admin', lang, size });
        const list = `/projects/${race().project}/soft-costs`;
        await goTo(a.page, list);
        await a.page.evaluate((u) => document.querySelector('#app').__vue_app__.config.globalProperties.$inertia.delete(u), `${list}/99999999`);
        await expect(T(a.page, 'problem-notice')).toContainText(lang === 'ar' ? 'تم الحذف من قبل، أو لم تعد لديك صلاحية.' : 'This was deleted, or you no longer have access to it.');
        await a.shot(`deleted-first--${lang}-${size}`);
    });
}

test('a target price open in two tabs is applied once', async ({ open }) => {
    const a = await open({ role: 'admin' });
    const id = race().quick;
    await goTo(a.page, PLACES.quick.url(id));
    await press(a.page); await ready(a.page);
    const results = a.page.url();
    const second = await a.context.newPage(); await goTo(second, results);
    const prices = () => rows(`select json_extract(quick_inputs, '$.uses') v from projects where id = ${id}`)[0].v;
    for (const page of [a.page, second]) { await T(page, 'target-pct').fill('45'); await T(page, 'target-go').click(); await expect(T(page, 'target-apply')).toBeVisible({ timeout: 40000 }); }
    const apply = async (page) => { const answer = page.waitForResponse((r) => r.url().includes('apply')); await T(page, 'target-apply').click(); await answer; };
    await apply(a.page); await ready(a.page);
    const once = prices();
    await apply(second);
    await expect(T(second, 'target-error')).toContainText(WHY.en);
    await T(second, 'target-error').scrollIntoViewIfNeeded(); await second.screenshot({ path: `${RUN}/shots/target-second-tab.png` });
    expect(prices()).toBe(once);
});

// ── the reason can be read: nothing lies over it ──
const readable = (box) => box.evaluate((e) => {
    const r = e.getBoundingClientRect(); let seen = 0;
    for (let i = 0; i < 20; i++) for (let j = 0; j < 10; j++) { const top = document.elementFromPoint(r.left + (i + 0.5) * r.width / 20, r.top + (j + 0.5) * r.height / 10); if (top && (e === top || e.contains(top))) seen++; }
    return seen / 200;
});
for (const [lang, size] of [['en', 'desktop'], ['ar', 'desktop'], ['en', 'phone'], ['ar', 'phone']]) {
    test(`a building over the permit: the reason is in view, ${lang} ${size}`, async ({ open }) => {
        const a = await open({ role: 'admin', lang, size });
        const { buildings, compound } = ids();
        await a.page.goto('/projects');
        const copy = await copyOf(a, compound.project);
        const phase = rows(`select b.id, b.compound_land_id p from compound_buildings b join compound_lands l on l.id = b.compound_land_id where l.project_id = ${copy} limit 1`)[0];
        const uses = ['residential', 'commercial'].map((category) => ({ category, land_share_percent: 50, construction_percent: 50, max_floors: 5 }));
        expect(await send(a, { method: 'put', url: `/projects/${copy}/land-use?phase=${phase.p}`, data: { rows: uses } })).toBe(SAVED);
        for (const [name, url] of [['single', PLACES.property.url(buildings.project)], ['compound', `/projects/${copy}/compound-lands/${phase.p}/buildings/${phase.id}/edit`]]) {
            await goTo(a.page, url);
            await T(a.page, 'count').fill('500');
            await press(a.page);
            const card = T(a.page, 'permit-error');
            await expect(card, name).toBeVisible();
            await expect.poll(() => readable(card), name).toBeGreaterThan(0.9);
            await a.shot(`permit-${name}--${lang}-${size}`);
        }
        await send(a, { method: 'delete', url: `/projects/${copy}` });
    });

    test(`numbers that are not up to date: the warning is not covered, ${lang} ${size}`, async ({ open }) => {
        const a = await open({ role: 'admin', lang, size });
        await goTo(a.page, `/projects/${race().project}/construction`);
        await a.page.route(/preview/, (r) => r.fulfill({ status: 500, contentType: 'application/json', body: '{}' }));
        const box = T(a.page, 'duration').first();
        await box.fill(String(Number(await box.inputValue()) + 1)); await box.blur();
        const warning = T(a.page, 'stale-numbers');
        await expect(warning).toBeVisible();
        await a.page.evaluate(() => window.scrollTo({ top: document.body.scrollHeight / 2, behavior: 'instant' }));
        await a.page.waitForTimeout(400);
        expect(await readable(warning)).toBeGreaterThan(0.9);
        await a.shot(`stale-numbers--${lang}-${size}`);
    });
}
