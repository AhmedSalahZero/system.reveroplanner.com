// ══════════════════════════════════════════════════════════════════
//  _saves.js — every button that sends something, on every page, pressed under two conditions:
//    - pressed twice while the server is slow: it may go only once
//    - refused by the server: the message of every box the server can refuse (tests/Fixtures/refusals.json, written by
//      RefusalsForTheScreensTest.php) must be on the screen, what was typed must still be there, and the page does not move on
//  The pages are split over saves1..4.test.js, so that they run at the same time. Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, it, expect, afterEach, vi } from 'vitest';
import { PAGES, closePage, pageData, serverSays, samePage, settle } from './_app.js';
import { savesOf, press, writes, buttons } from './_press.js';
import { SENT_TWICE, NOT_UNDER_THE_BOX } from './_known.js';

const refusals = JSON.parse(readFileSync(resolve(__dirname, '../../Fixtures/refusals.json'), 'utf8'));
const slow = () => new Promise(() => {});
const address = (s) => `${s.method} ${s.url.replace(/\d+/g, '#')}`;

// One study of each kind is enough where the page is the same; the pages with phases are opened with both.
const done = new Set();
const pages = PAGES.filter((p) => {
    const key = pageData(p).component + (/land-cost|sales-plan\.edit|rent-plan\.edit/.test(p) ? p : '');
    return !done.has(key) && done.add(key);
});

const typed = () => [...document.querySelectorAll('input, select, textarea')].filter((f) => !['password', 'file'].includes(f.type)).map((f) => (['checkbox', 'radio'].includes(f.type) ? f.checked : f.value));

export function checkSaves(part, parts) {
    afterEach(() => { closePage(); vi.restoreAllMocks(); });

    describe('every button that saves', () => {
        it.each(pages.filter((_, i) => i % parts === part))('%s', async (page) => {
            serverSays(slow);
            for (const save of await savesOf(page)) {
                const where = address(save);

                // twice, while the server is slow. A confirm() box of the browser takes the second click.
                serverSays(slow);
                globalThis.confirm.mockClear();
                const { last } = await press(page, save.path);
                const asked = globalThis.confirm.mock.calls.length > 0;
                if (!asked && last?.isConnected && !last.disabled) last.click();
                await settle();
                expect.soft(writes().length, `${page}, "${save.name}": sent ${writes().length} times`).toBe(SENT_TWICE.includes(where) ? 2 : 1);

                // refused
                const boxes = Object.keys(refusals[where] ?? {});
                if (!boxes.length) continue;
                serverSays(() => samePage(page, { errors: Object.fromEntries(boxes.map((b) => [b, `REFUSED<${b}>`])) }));
                const { problems } = await press(page, save.path.slice(0, -1));
                const before = typed();
                buttons()[save.path.at(-1)].click();
                const unsaid = () => boxes.filter((b) => !document.body.textContent.includes(`REFUSED<${b}>`));
                await settle(20);
                for (let i = 0; i < 60 && unsaid().length; i++) await settle(20);       // the notice is drawn after the page's own messages
                const notice = document.querySelector('[data-test="problem-notice"]')?.textContent ?? '';
                expect.soft(unsaid(), `${where} ("${save.name}" on ${page}): refused, and nothing on the screen says why`).toEqual([]);
                const far = boxes.filter((b) => notice.includes(`REFUSED<${b}>`));
                expect.soft(far, `${where} ("${save.name}" on ${page}): said at the bottom of the screen, not under the box`).toEqual(NOT_UNDER_THE_BOX[`${where} on ${page}`] ?? NOT_UNDER_THE_BOX[where] ?? []);
                expect.soft(typed().filter((v, i) => v === before[i]).length, `${where}: what was typed is gone after the refusal`).toBeGreaterThanOrEqual(before.length);
                expect.soft(window.location.pathname, `${where}: moved on after a refusal`).toBe(new URL(pageData(page).url, 'http://localhost').pathname);
                expect.soft(problems, where).toEqual([]);
            }
        }, 60000);
    });
}
