// ══════════════════════════════════════════════════════════════════
//  REVERO installed on a phone or a shared computer, over https: what the device keeps, and what the next
//  person can still see after a sign-out.
// ══════════════════════════════════════════════════════════════════
import { existsSync, readFileSync } from 'node:fs';
import { test as base, expect } from '@playwright/test';
import { ACCOUNTS, ROOT, ids, password } from './kit/env.js';
import { HTTPS_BASE, startHttps } from './kit/https.js';

const test = base;
test.describe.configure({ mode: 'serial' });
test.use({ launchOptions: { args: ['--ignore-certificate-errors'] }, baseURL: HTTPS_BASE, serviceWorkers: 'allow', ignoreHTTPSErrors: true });

let stop;
test.beforeAll(async () => { stop = await startHttps(); });
test.afterAll(() => stop?.());

const STUDY = 'Saved by two people';

async function signIn(page) {
    await page.goto('/login');
    await page.fill('input[type=email]', ACCOUNTS.admin);
    await page.fill('input[type=password]', password());
    await page.click('button[type=submit]');
    await page.waitForURL((u) => !u.pathname.includes('login'));
    await page.waitForLoadState('networkidle');
}

/** Everything the device keeps for REVERO, except the files of the application itself. */
const kept = (page) => page.evaluate(async () => {
    const files = [];
    for (const name of await caches.keys()) for (const r of await (await caches.open(name)).keys()) files.push(new URL(r.url).pathname);
    return { files, storage: JSON.stringify({ ...localStorage }) + JSON.stringify({ ...sessionStorage }), history: JSON.stringify(history.state) ?? '' };
});

/** Out through the menu of the person. */
async function signOut(page) {
    await page.locator('.l-avatar-btn').first().click();
    await page.locator('.l-avatar-menu__item--danger').click();
    await page.waitForURL(/\/login/);
    await page.waitForLoadState('networkidle');
}

test('after a sign-out the back button shows no study', async ({ page }) => {
    const { project } = ids().race;
    await signIn(page);
    await page.goto(`/projects/${project}/results-statement`);
    await page.waitForLoadState('networkidle');
    await expect(page.locator('main')).toContainText(STUDY);
    await page.locator(`a[href$="/projects/${project}/land-cost"]:visible`).first().click();
    await page.waitForURL(/land-cost/); await page.waitForLoadState('networkidle');
    await page.goBack();                                                     // signed in: back works
    await expect(page.locator('main')).toContainText(STUDY);
    // the page is asked for again after Back and Forward, and the menu of the person is drawn again with it
    const fresh = page.waitForResponse((r) => r.url().endsWith('/land-cost') && r.request().headers()['x-inertia'] === 'true');
    await page.goForward(); await fresh; await page.waitForLoadState('networkidle'); await page.waitForTimeout(500);

    await signOut(page);
    for (let i = 1; i <= 4; i++) {
        await page.goBack().catch(() => null);
        await page.waitForTimeout(1200);
        expect(await page.evaluate(() => document.body.innerText), `back ${i}: ${page.url()}`).not.toContain(STUDY);
        expect((await kept(page)).history).not.toContain(STUDY);
    }
});

test('the device keeps the application, never a study', async ({ page, context }) => {
    const { project } = ids().race;
    await signIn(page);
    await page.evaluate(() => navigator.serviceWorker.ready.then(() => true));
    await page.reload(); await page.waitForLoadState('networkidle');           // from now on the worker answers
    expect(await page.evaluate(() => !!navigator.serviceWorker.controller)).toBe(true);
    for (const p of ['results-statement', 'cash-flow', 'valuation', 'reports']) { await page.goto(`/projects/${project}/${p}`); await page.waitForLoadState('networkidle'); }

    const now = await kept(page);
    expect(now.files.length).toBeGreaterThan(50);                             // the control: the worker does keep files
    expect(now.files.filter((f) => !/^\/(build\/|images\/|fonts\/|manifest\.webmanifest$)/.test(f))).toEqual([]);
    expect(now.storage).not.toContain(STUDY);
    expect(now.history).not.toContain(STUDY);                                 // written so that only this sign-in can read it

    // no internet: the study cannot be opened from the device
    await context.setOffline(true);
    await page.goto(`/projects/${project}/cash-flow`).catch(() => null);
    await page.waitForTimeout(1500);                                          // Chrome puts its own "no internet" page
    expect(await page.evaluate(() => document.body.innerText)).not.toContain(STUDY);
    await context.setOffline(false);
});

test('the installed application has all its files and opens', async ({ page, request }) => {
    const m = await (await request.get('/manifest.webmanifest')).json();
    for (const i of [...m.icons, ...m.screenshots]) expect(existsSync(`${ROOT}/public${i.src}`), i.src).toBe(true);
    expect(m.icons.map((i) => i.sizes)).toEqual(expect.arrayContaining(['192x192', '512x512']));
    const files = [...readFileSync(`${ROOT}/public/sw.js`, 'utf8').matchAll(/url:"([^"]+)"/g)].map((x) => new URL(x[1], `${HTTPS_BASE}/`).pathname);
    expect(files.length).toBeGreaterThan(50);
    expect(files.filter((f) => !existsSync(`${ROOT}/public${f}`))).toEqual([]);  // one missing file and nothing is installed
    await page.goto(m.start_url);
    await expect(page.locator('input[type=password]')).toBeVisible();
});
