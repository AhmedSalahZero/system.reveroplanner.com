// What the browser tests share: opening a page as a role, watching the console, a named screenshot.
import { test as base, expect } from '@playwright/test';
import { mkdirSync, existsSync } from 'node:fs';
import { RUN, ROOT, ids } from './env.js';
import { signIn } from './login.js';

export { expect, ids };
export const SIZES = { desktop: { width: 1366, height: 768 }, phone: { width: 390, height: 844 } };

/** Noise of the browser itself. */
const NOT_OURS = [/Failed to load resource/, /favicon/, /Service Worker registration blocked by Playwright/];

async function login(browser, account) {
    const file = `${RUN}/logins/${account}-${base.info().parallelIndex}.json`;
    return existsSync(file) ? file : signIn(browser, account, file);
}

export const test = base.extend({
    /** open({ role, lang, size, device }) → { page, problems, shot } */
    open: async ({ browser }, use) => {
        const contexts = [];
        await use(async ({ role = 'admin', lang = 'en', size = 'desktop', device = 'en-US', ...more } = {}) => {
            const context = await browser.newContext({
                viewport: SIZES[size], locale: device, storageState: role === 'guest' ? undefined : await login(browser, lang === 'ar' ? `${role}-ar` : role), serviceWorkers: 'block',
                ...(size === 'phone' ? { hasTouch: true, isMobile: true, deviceScaleFactor: 1 } : {}), ...more,
            });
            contexts.push(context);
            await quickFiles(context);
            await context.addInitScript((l) => { if (!localStorage.getItem('rvp_locale')) localStorage.setItem('rvp_locale', l); }, lang);
            const page = await context.newPage();
            const problems = watch(page);
            const shot = async (name, options = {}) => { mkdirSync(`${RUN}/shots`, { recursive: true }); await page.screenshot({ path: `${RUN}/shots/${name}.png`, ...options }); };
            return { page, context, problems, shot };
        });
        for (const c of contexts) await c.close();
    },
});

/**
 * The built files come from the disk, and the pages do not load all the other pages ahead (Vite::prefetch):
 * the small PHP server would answer 200 more requests on every page. The code that runs is the same.
 */
async function quickFiles(context) {
    await context.route(/\/(build|images|fonts)\//, (route) => {
        const h = route.request().headers();
        if ((h['sec-purpose'] ?? h.purpose ?? '').includes('prefetch')) return route.abort('aborted');
        const file = `${ROOT}/public${decodeURIComponent(new URL(route.request().url()).pathname)}`;
        return existsSync(file) ? route.fulfill({ path: file }) : route.continue();
    });
}

/** The requests of each page that have no answer yet. */
const WAITING = new WeakMap();

/** Everything that went wrong in the browser: script errors, warnings, answers of 400 and more, files that did not load. */
export function watch(page) {
    const problems = [], busy = new Set();
    page.on('request', (r) => busy.add(r));
    page.on('requestfinished', (r) => busy.delete(r));
    page.on('requestfailed', (r) => busy.delete(r));
    WAITING.set(page, busy);
    page.on('pageerror', (e) => problems.push(`script error: ${e.message}`));
    page.on('console', (m) => { if (['error', 'warning'].includes(m.type()) && !NOT_OURS.some((r) => r.test(m.text()))) problems.push(`console ${m.type()}: ${m.text().slice(0, 200)}`); });
    page.on('response', (r) => { if (r.status() >= 400) problems.push(`${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`); });
    page.on('requestfailed', (r) => { if (r.failure()?.errorText !== 'net::ERR_ABORTED') problems.push(`failed ${r.url()}`); });
    return problems;
}

/** Drawn, the fonts loaded, nothing on its way. */
export async function ready(page) {
    await page.waitForLoadState('networkidle');
    // that state is not left again by a click, so count the requests: none for a third of a second
    for (let quiet = 0, i = 0; quiet < 7 && i < 400; i++) { quiet = WAITING.get(page)?.size ? 0 : quiet + 1; await page.waitForTimeout(50); }
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(150);
}

export async function goTo(page, url) { await page.goto(url); await ready(page); }
