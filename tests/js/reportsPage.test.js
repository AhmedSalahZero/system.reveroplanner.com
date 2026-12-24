// ══════════════════════════════════════════════════════════════════
//  reportsPage.test.js — the Reports screen: choose the periods, the language and the interest treatment,
//  then download the Excel file (a plain link, so the browser saves the file).
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage } from './_pageHelpers.js';
import ReportsIndex from '@/Pages/Projects/Reports/Index.vue';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); });

const stubs = { ProjectNav: true };
const project = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', duration_months: 60, setup_type: 'single_building' };
const props = (o = {}) => ({ project, locale: 'en', fundingSaved: true, sectionStatus: {}, ...o });
const open = (p = props()) => { const w = openPage(ReportsIndex, p, { stubs }); mounted.push(w); return w; };
const query = (w) => new URL(w.find('[data-test="download"]').attributes('href'), 'http://x.test').searchParams;

describe('the Reports page', () => {
    it('shows the title and the six sheets of the file', () => {
        const w = open();
        expect(w.find('h1').text()).toBe('Reports');
        expect(w.findAll('[data-test="sheet"]').map((s) => s.find('strong').text())).toEqual([
            '1. Funding', '2. Project Cash Flow', '3. Project Results', '4. Income Statement', '5. Balance Sheet', '6. Valuation',
        ]);
    });

    it('starts with annual, the language of the app and the interest added to the cost', () => {
        const w = open();
        expect(w.find('[data-test="view-annual"]').classes()).toContain('mrp-btn--primary');
        expect(w.find('[data-test="lang-en"]').classes()).toContain('mrp-btn--primary');
        expect(w.find('[data-test="interest-capitalise"]').classes()).toContain('mrp-btn--primary');
        const q = query(w);
        expect([q.get('view'), q.get('lang'), q.get('interest')]).toEqual(['annual', 'en', 'capitalise']);
    });

    it('opens in Arabic when the app is in Arabic', () => {
        const w = open(props({ locale: 'ar' }));
        expect(w.find('[data-test="lang-ar"]').classes()).toContain('mrp-btn--primary');
        expect(query(w).get('lang')).toBe('ar');
    });

    it('changes the link when a choice is made', async () => {
        const w = open();
        await w.find('[data-test="view-monthly"]').trigger('click');
        await w.find('[data-test="lang-ar"]').trigger('click');
        await w.find('[data-test="interest-expense"]').trigger('click');
        const q = query(w);
        expect([q.get('view'), q.get('lang'), q.get('interest')]).toEqual(['monthly', 'ar', 'expense']);
        expect(w.find('[data-test="view-monthly"]').attributes('aria-pressed')).toBe('true');
        expect(w.find('[data-test="view-annual"]').attributes('aria-pressed')).toBe('false');
        await w.find('[data-test="view-quarterly"]').trigger('click');
        expect(query(w).get('view')).toBe('quarterly');
    });

    it('the download is a link to the Excel route of this study', () => {
        const w = open();
        const a = w.find('[data-test="download"]');
        expect(a.element.tagName).toBe('A');
        expect(a.attributes('href')).toContain('projects.reports.excel');
        expect(a.attributes('href')).toContain('/5?');
        expect(a.attributes('download')).toBeDefined();
    });

    it('says the PDF comes next and warns that a big study takes a moment', () => {
        const w = open();
        expect(w.find('[data-test="card-pdf"]').text()).toContain('Coming next');
        expect(w.find('[data-test="wait-note"]').exists()).toBe(true);
    });

    it('tells when the funding is not saved yet', () => {
        expect(open(props({ fundingSaved: false })).find('[data-test="funding-note"]').exists()).toBe(true);
        expect(open().find('[data-test="funding-note"]').exists()).toBe(false);
    });
});
