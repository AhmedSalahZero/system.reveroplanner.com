// One action on one screen, the way a person does it: the button is in the middle of the page, not at its top.
import { appendFileSync } from 'node:fs';
import { expect } from '@playwright/test';
import { RUN } from './env.js';
import { ready } from './index.js';
import { fresh } from './known.js';
import { layoutProblems } from './layout.js';

/** Puts the target in the middle of the window, does the action, and says how far the page jumped under the person's eyes. */
export async function jumpAfter(page, target, action) {
    await target.evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.waitForTimeout(100);
    const place = () => target.evaluate((el) => el.getBoundingClientRect().top).catch(() => null);
    const before = { top: await place(), y: await page.evaluate(() => scrollY) };
    await action();
    await ready(page);
    await page.waitForTimeout(100);
    const after = { top: await place(), y: await page.evaluate(() => scrollY), max: await page.evaluate(() => document.documentElement.scrollHeight - innerHeight) };
    if (after.top !== null && Math.abs(after.top - before.top) <= 12) return 0;           // the button is where it was
    if (Math.abs(after.y - before.y) <= 2 || Math.abs(after.y - after.max) <= 2) return 0; // or the page became shorter
    return Math.round(after.y - before.y);
}

/** The window that is open over the page: where it is, what it holds, where the focus is. */
export const openWindow = (page) => page.evaluate(() => {
    const over = [...document.querySelectorAll('body *')].filter((e) => {
        const s = getComputedStyle(e), r = e.getBoundingClientRect();
        return s.position === 'fixed' && s.visibility !== 'hidden' && s.display !== 'none' && r.width >= innerWidth * 0.95 && r.height >= innerHeight * 0.9;
    }).pop();
    if (!over) return null;
    const card = over.firstElementChild ?? over, r = card.getBoundingClientRect();
    const last = [...over.querySelectorAll('button')].pop()?.getBoundingClientRect();
    const scrolls = [over, card, ...card.querySelectorAll('*')].some((e) => e.scrollHeight > e.clientHeight + 4 && ['auto', 'scroll'].includes(getComputedStyle(e).overflowY));
    return {
        left: Math.round(r.left), right: Math.round(innerWidth - r.right), top: Math.round(r.top), bottom: Math.round(innerHeight - r.bottom), scrolls,
        reachable: !last || last.bottom <= innerHeight || scrolls, focusInside: over.contains(document.activeElement), role: !!over.closest('[role=dialog]') || !!over.querySelector('[role=dialog]'),
    };
});

/** Writes one cell of the table screen × action (.run/actions.jsonl) and fails the test when it is not good. */
export function cell(info, screen, action, bad, shot = '') {
    const problems = bad.filter(Boolean);
    appendFileSync(`${RUN}/actions.jsonl`, JSON.stringify({ screen, action, way: info.way, problems, shot }) + '\n');
    expect.soft(fresh(screen, problems), `${screen}: ${action}`).toEqual([]);
}

export const seenLayout = async (page) => (await page.evaluate(layoutProblems)).filter((p) => !p.includes('l-nav-lbl'));

/** Is this on the part of the page the person sees now, above the phone's bottom bar? */
export const inSight = (locator) => locator.first().evaluate((el) => { const r = el.getBoundingClientRect(); return r.top >= 0 && r.bottom <= innerHeight && r.width > 0; }).catch(() => false);
