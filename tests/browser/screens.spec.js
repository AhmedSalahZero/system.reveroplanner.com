// ══════════════════════════════════════════════════════════════════
//  Every page × desktop and phone × English and Arabic: it opens without an error, does not move sideways,
//  and nothing is cut, outside the screen or over something else. A picture of each is left in .run/shots.
// ══════════════════════════════════════════════════════════════════
import { execFileSync } from 'node:child_process';
import { existsSync, appendFileSync } from 'node:fs';
import { test, expect, goTo } from './kit/index.js';
import { screens, NOT_PAGES, IN_JOURNEYS } from './kit/screens.js';
import { layoutProblems } from './kit/layout.js';
import { fresh } from './kit/known.js';
import { RUN, ROOT } from './kit/env.js';

const list = existsSync(`${RUN}/ids.json`) ? screens() : [];

test('every page of the system is in the list', () => {
    const routes = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json', '--except-vendor'], { cwd: ROOT, encoding: 'utf8' }));
    const pages = routes.filter((r) => r.method.includes('GET') && r.name).map((r) => r.name);
    const known = new Set([...list.map((s) => s.route), ...NOT_PAGES, ...IN_JOURNEYS]);
    expect(pages.filter((p) => !known.has(p))).toEqual([]);
});

for (const size of ['desktop', 'phone']) for (const lang of ['en', 'ar']) for (const s of list) {
    test(`${s.name} ${size} ${lang}`, async ({ open }) => {
        const { page, problems, shot } = await open({ role: s.role, lang, size });
        await goTo(page, s.url);
        const at = new URL(page.url()).pathname;
        await shot(`${s.name}--${size}-${lang}`, { fullPage: true });
        const layout = await page.evaluate(layoutProblems);
        appendFileSync(`${RUN}/found.jsonl`, JSON.stringify({ page: s.name, size, lang, at, asked: s.url.split('?')[0], problems, layout, height: await page.evaluate(() => document.documentElement.scrollHeight) }) + '\n');
        expect.soft(at).toBe(s.url.split('?')[0]);
        expect.soft(fresh(s.name, problems)).toEqual([]);
        expect.soft(fresh(s.name, layout)).toEqual([]);
    });
}
