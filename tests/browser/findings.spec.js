// ══════════════════════════════════════════════════════════════════
//  Problems that were found by looking at the screens and are fixed. Each one: a control that was always right, then
//  the value that was wrong.
// ══════════════════════════════════════════════════════════════════
import { existsSync } from 'node:fs';
import { test, expect, goTo, ready } from './kit/index.js';
import { ids, RUN } from './kit/env.js';

const { buildings: b, compound: c, big, copy } = existsSync(`${RUN}/ids.json`) ? ids() : { buildings: {}, compound: {}, big: {}, copy: {} };
const T = (page, name) => page.locator(`[data-test="${name}"]`);

test.describe.configure({ mode: 'default' });

for (const lang of ['en', 'ar']) test(`the phone's menu reaches every page ${lang}`, async ({ open }) => {
    const { page } = await open({ size: 'phone', lang });
    await goTo(page, '/projects');
    const first = await page.locator('.l-nav-item').first().boundingBox();
    expect(first.x >= 0 && first.x + first.width <= 390).toBe(true);
    await page.locator('.l-hdr-btn--menu').click();
    await page.waitForTimeout(400);
    const lost = await page.evaluate(() => {
        const inside = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.left >= -4 && r.right <= innerWidth + 4; };
        const open = new Set([...document.querySelectorAll('a[href]')].filter(inside).map((e) => e.pathname));
        const nav = document.querySelector('.l-nav');
        return getComputedStyle(nav).overflowX === 'visible' ? [...nav.querySelectorAll('a')].filter((a) => !open.has(a.pathname)).length : 0;
    });
    expect(lost).toEqual(0);
});

for (const lang of ['en', 'ar']) test(`the bar at the bottom of the phone opens on the current page ${lang}`, async ({ open }) => {
    const { page } = await open({ size: 'phone', lang });
    for (const url of ['/projects', '/price-test', '/settings/floor-types']) {
        await goTo(page, url);
        const box = await page.locator('.l-nav-item--active').first().boundingBox();
        expect([url, box.x >= 0 && box.x + box.width <= 390]).toEqual([url, true]);
    }
});

for (const [name, url, box, good] of [['construction', 'construction', 'duration', '10'], ['soft cost', 'soft-costs/edit', 'duration', '6'], ['loan', 'funding', 'loan-term', '36']]) {
    test(`an empty number of months is not saved as one month: ${name}`, async ({ open }) => {
        test.setTimeout(90000);
        const { page } = await open({});
        const at = `/projects/${b.project}/${url}`;
        const save = async (value) => {
            await goTo(page, at);
            await T(page, box).first().fill(value);
            await ready(page);
            await T(page, 'save').click(); await ready(page);
            await goTo(page, at);
            return T(page, box).first().inputValue();
        };
        await goTo(page, at);
        const was = await T(page, box).first().inputValue();
        expect(await save(good)).toBe(good);
        const after = await save('');
        await save(was);
        expect(after).toEqual(good);
    });
}

for (const [name, url] of [['installment plan', '/settings/installment-plans/create'], ['price test', '/price-test']]) test(`the form fits the phone: ${name}`, async ({ open }) => {
    const { page } = await open({ size: 'phone' });
    const off = () => page.evaluate(() => [...document.querySelectorAll('main .mrp-card')].filter((e) => e.getBoundingClientRect().right > innerWidth + 1).length > 0);
    await goTo(page, '/installment-calculator');
    expect(await off()).toBe(false);
    await goTo(page, url);
    expect(await off()).toEqual(false);
});

test('the whole gain of the owners is written on the dashboard', async ({ open }) => {
    const { page } = await open({ lang: 'ar' });
    const whole = () => page.locator('strong.mrp-num.is-up').first().evaluate((e) => e.scrollWidth <= e.clientWidth);
    await goTo(page, `/projects/${c.project}/dashboard`);
    expect(await whole()).toBe(true);
    await goTo(page, `/projects/${big.project}/dashboard`);
    expect(await whole()).toEqual(true);
});

test('zero is written without a minus on the funding page', async ({ open }) => {
    const { page } = await open({});
    const minus = async () => (await page.locator('main').innerText()).match(/-0(?![\d.])/g)?.length ?? 0;
    await goTo(page, `/projects/${big.project}/funding`);
    expect(await minus()).toBe(0);
    await goTo(page, `/projects/${c.project}/funding`);
    expect((await minus()) > 0).toEqual(false);
});

test('a person signs out with the keyboard', async ({ open }) => {
    const { page } = await open({});
    await goTo(page, '/projects');
    const reach = async (text) => { for (let i = 0; i < 60; i++) { await page.keyboard.press('Tab'); if (await page.evaluate((t) => document.activeElement !== document.body && !!document.activeElement?.innerText?.includes(t), text)) return true; } return false; };
    expect(await reach('Quick Study')).toBe(true);
    await goTo(page, '/projects');
    expect(await reach('Admin Browser')).toEqual(true);
});

test('owners who put in nothing are not told that their money does not come back', async ({ open }) => {
    const { page } = await open({});
    await goTo(page, `/projects/${b.project}/valuation`);
    await expect(T(page, 'kpi-put-in')).not.toHaveText(/put in 0$/);
    await goTo(page, `/projects/${c.project}/valuation`);
    await expect(T(page, 'kpi-put-in')).toHaveText(/put in 0$/);
    expect(await T(page, 'kpi-payback').innerText()).toEqual('Nothing to get back');
});

test('a label and its note are two texts on the income statement', async ({ open }) => {
    const { page } = await open({});
    await goTo(page, `/projects/${big.project}/income-statement`);
    const gap = await page.locator('[data-test="bridge-row"] em').first().evaluate((em) => { const r = document.createRange(); r.selectNode(em.previousSibling); const a = [...r.getClientRects()].pop(), n = em.getClientRects()[0]; return n.top >= a.bottom - 2 || n.left - a.right >= 3; });
    expect(gap).toEqual(true);
});

test('the live numbers do not take the message of a refused save', async ({ open }) => {
    const { page, context } = await open({});
    const at = `/projects/${copy.project}/soft-costs/edit`;
    let put, preview;
    page.on('request', (r) => { if (r.method() === 'PUT') put = r; if (/preview/.test(r.url())) preview = r; });
    await goTo(page, at);
    await T(page, 'amount').first().fill('-10'); await ready(page);
    await T(page, 'save').click(); await ready(page);
    // the same three requests of the page, once without the live numbers between them and once with
    const send = async (r, method = r.method(), url = r.url()) => {
        const token = (await context.cookies()).find((c) => c.name === 'XSRF-TOKEN').value;
        const { 'x-inertia': inertia, 'x-inertia-version': version } = r.headers();
        return context.request.fetch(url, { method, maxRedirects: 0, data: method === 'GET' ? undefined : r.postData(), headers: {
            accept: r.headers().accept ?? 'application/json', 'content-type': 'application/json', 'x-requested-with': 'XMLHttpRequest', 'x-xsrf-token': decodeURIComponent(token), referer: page.url(),
            ...(inertia ? { 'x-inertia': 'true', 'x-inertia-version': version ?? '' } : {}) } });
    };
    const messages = async (crossed) => {
        expect((await send(put)).status()).toBe(303);
        if (crossed) await send(preview);
        return Object.keys((await (await send(put, 'GET', page.url())).json()).props.errors).length;
    };
    expect(await messages(false)).toBe(1);
    expect(await messages(true)).toEqual(1);
});
