// ══════════════════════════════════════════════════════════════════
//  gapFixes.test.js
//
//  Guards the "gap-closing" pass:
//    1. every English text in a page has an Arabic translation
//       (a new untranslated text now fails this test),
//    2. the Loan Calculator speaks Arabic in Arabic mode,
//    3. no <button> inside a <button> and no link inside a link on the
//       floor rows (3 pages) and the Companies list.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { ROOT } from './_helpers.js';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { openPage, flushPromises } from './_pageHelpers.js';
import { useAuthStore } from '@/stores/useAuthStore';
import ar from '@/lang/ar';
import LoanPage from '@/Pages/LoanEngine/Index.vue';
import CompaniesIndex from '@/Pages/Companies/Index.vue';

const sample = JSON.parse(fs.readFileSync(path.join(ROOT, 'tests/Fixtures/loan_result_sample.json'), 'utf8'));

// ── 1. Arabic coverage ────────────────────────────────────────────
function walk(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const p = path.join(dir, e.name);
        return e.isDirectory() ? walk(p) : [p];
    });
}

describe('Arabic translations', () => {
    it('every t(\'…\') text used by a page or component has an Arabic translation', () => {
        const files = walk(path.join(ROOT, 'resources/js'))
            .filter((f) => /\.(vue|js)$/.test(f))
            // the sign-in screens use their own dictionary (useAuthTranslations)
            .filter((f) => !f.includes(`${path.sep}Auth${path.sep}`) && !f.endsWith('useTranslate.js') && !f.endsWith(`${path.sep}lang${path.sep}ar.js`));
        const missing = [];
        for (const f of files) {
            const src = fs.readFileSync(f, 'utf8');
            for (const m of src.matchAll(/\bt\(\s*'((?:[^'\\]|\\.)*)'/g)) {
                const key = m[1].replace(/\\'/g, "'");
                if (!(key in ar)) missing.push(`${path.relative(ROOT, f)}: ${key}`);
            }
            for (const m of src.matchAll(/\bt\(\s*"((?:[^"\\]|\\.)*)"/g)) {
                if (!(m[1] in ar)) missing.push(`${path.relative(ROOT, f)}: ${m[1]}`);
            }
        }
        expect(missing).toEqual([]);
    });

    it('no Arabic text is left empty', () => {
        expect(Object.entries(ar).filter(([, v]) => !String(v).trim())).toEqual([]);
    });
});

// ── 2. Loan Calculator in Arabic ──────────────────────────────────
describe('Loan Calculator in Arabic mode', () => {
    beforeEach(() => {
        axios.post.mockReset();
        axios.post.mockResolvedValue({ data: { success: true, data: sample } });
    });

    function openArabic() {
        const w = openPage(LoanPage);
        useAuthStore().locale = 'ar';
        return w;
    }

    it('shows the title, labels, tabs and the calculate button in Arabic', async () => {
        const w = openArabic();
        await flushPromises();
        const text = w.text();
        ['حاسبة القروض', 'بيانات القرض', 'تاريخ الصرف', 'قسط ثابت', 'احسب'].forEach((s) => expect(text).toContain(s.replace('احسب', ar['Calculate Schedule'] ?? 'احسب')));
        expect(text).not.toContain('Loan Parameters');
        expect(text).not.toContain('Disbursement Date');
    });

    it('shows the results table headers and totals in Arabic after calculating', async () => {
        const w = openArabic();
        await flushPromises();
        const calc = w.findAll('button').find((b) => b.text().includes(ar['Calculate Schedule']));
        await calc.trigger('click');
        await flushPromises();
        const text = w.text();
        [ar['Opening Balance'], ar['Closing Balance'], ar['TOTALS'], ar['Total Interest']].forEach((s) => expect(text).toContain(s));
        expect(text).not.toContain('Opening Balance');
        expect(text).not.toContain('TOTALS');
    });

    it('stays English in English mode', () => {
        const w = openPage(LoanPage);
        expect(w.text()).toContain('Loan Parameters');
        expect(w.text()).toContain('Disbursement Date');
    });
});

// ── 3. No nested interactive elements ─────────────────────────────
describe('No button inside a button, no link inside a link', () => {
    it('the floor rows (one shared form for all three editors) use a role="button" row, not a nested <button>', () => {
        const src = fs.readFileSync(path.join(ROOT, 'resources/js/Components/PropertyForm.vue'), 'utf8');
        const header = src.slice(src.indexOf('v-for="(row, i) in form.floors"'));
        const firstTag = header.slice(0, header.indexOf('@click="toggleExpanded(i)"'));
        expect(firstTag).toContain('role="button"');
        expect(firstTag).not.toMatch(/<button\s/);
        for (const f of ['Projects/Buildings/Edit.vue', 'Projects/CompoundBuildings/Edit.vue', 'Settings/PropertyBank/Edit.vue']) {
            expect(fs.readFileSync(path.join(ROOT, 'resources/js/Pages', f), 'utf8')).toContain('<PropertyForm');
        }
    });

    it('the Companies list has no link inside a link, and the name still goes to the company', () => {
        const w = openPage(CompaniesIndex, {
            companies: [{ id: 1, name: 'Nile Homes', status: 'active', user_count: 3, open_url: '/open/1', subscription: null }],
        });
        expect(w.findAll('a a')).toHaveLength(0);
        const links = w.findAll('a');
        expect(links.some((a) => a.attributes('href') === '/companies.edit/1' && a.text() === 'Nile Homes')).toBe(true);
        expect(links.some((a) => a.attributes('href') === '/open/1' && a.attributes('data-method') === 'post')).toBe(true);
    });
});
