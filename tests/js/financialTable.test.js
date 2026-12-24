// ══════════════════════════════════════════════════════════════════
//  financialTable.test.js — the one table of every financial statement, and its chart.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, afterEach } from 'vitest';
import { nextTick } from 'vue';
import { mount } from '@vue/test-utils';
import FinancialTable from '@/Components/FinancialTable.vue';
import PeriodChart from '@/Components/PeriodChart.vue';

const mounted = [];
afterEach(() => { mounted.splice(0).forEach((w) => w.unmount()); try { window.localStorage.clear(); } catch (e) { /* nothing kept */ } });

const rows = [
    { kind: 'header', key: 'h1', label: 'Cash in' },
    { key: 'a', label: 'Collections', kind: 'line', values: [1500000000, 0], total: 1500000000 },
    { key: 'b', label: 'Land', kind: 'line', values: [-200000000, -50], total: -200000050 },
    { kind: 'header', key: 'h2', label: 'Cash' },
    { key: 'c', label: 'Net', kind: 'total', signal: true, values: [1300000000, -50000000], total: 1250000000 },
];
const open = (o = {}) => { const w = mount(FinancialTable, { props: { periods: ['2026', '2027'], rows, currency: 'EGP', label: 'Cash flow', ...o } }); mounted.push(w); return w; };
const cellsOf = (w, key) => w.find(`[data-key="${key}"]`).findAll('td').map((c) => c.text());

describe('the numbers', () => {
    it('picks millions for a billion-sized table and says so', () => {
        const w = open();
        expect(w.find('[data-test="unit-note"]').text()).toContain('EGP');
        expect(w.find('[data-test="unit-note"]').text()).toContain('in millions');
        expect(cellsOf(w, 'a')).toEqual(['Collections', '1,500.0', '–', '1,500.0']);
    });

    it('shows a negative in brackets, a zero as a dash and a tiny amount as zero not -0', () => {
        const w = open();
        expect(cellsOf(w, 'b')).toEqual(['Land', '(200.0)', '0.0', '(200.0)']);
    });

    it('switches to full numbers and remembers the choice', async () => {
        const w = open();
        await w.find('[data-test="unit-1"]').trigger('click');
        expect(cellsOf(w, 'a')[1]).toBe('1,500,000,000');
        expect(cellsOf(w, 'b')[1]).toBe('(200,000,000)');
        expect(window.localStorage.getItem('mrp.financialTable.unit')).toBe('1');
        expect(w.find('[data-test="unit-note"]').text()).not.toContain('millions');
        const again = open();
        await nextTick();
        expect(again.find('[data-test="unit-1"]').attributes('aria-pressed')).toBe('true');
    });

    it('can show thousands', async () => {
        const w = open();
        await w.find('[data-test="unit-1000"]').trigger('click');
        expect(cellsOf(w, 'a')[1]).toBe('1,500,000');
    });
});

describe('the layout', () => {
    it('has a header with every period, and a Total column', () => {
        const w = open();
        expect(w.findAll('[data-test="period"]').map((p) => p.text())).toEqual(['2026', '2027']);
        expect(w.find('[data-test="total-head"]').text()).toBe('Total');
        expect(w.findAll('[data-test="total-cell"]')).toHaveLength(3);
    });

    it('can leave the Total column out', () => {
        const w = open({ showTotal: false });
        expect(w.find('[data-test="total-head"]').exists()).toBe(false);
        expect(w.findAll('[data-test="total-cell"]')).toHaveLength(0);
    });

    it('draws each kind of row in its own style', () => {
        const w = open();
        expect(w.find('[data-key="a"]').classes()).toContain('ft__row--line');
        expect(w.find('[data-key="c"]').classes()).toContain('ft__row--total');
        expect(w.findAll('[data-test="section-row"]')).toHaveLength(2);
    });

    it('colours only the lines marked as signals', () => {
        const w = open();
        const net = w.find('[data-key="c"]').findAll('td');
        expect(net[1].classes()).toContain('is-signal');
        expect(net[1].classes()).toContain('is-pos');
        expect(net[2].classes()).toContain('is-neg');
        expect(w.find('[data-key="b"]').findAll('td')[1].classes()).not.toContain('is-signal');
    });

    it('folds a section and opens it again', async () => {
        const w = open();
        expect(w.findAll('[data-test="cash-row"]')).toHaveLength(3);
        await w.findAll('.ft__fold')[0].trigger('click');
        expect(w.findAll('[data-test="cash-row"]').map((r) => r.attributes('data-key'))).toEqual(['c']);
        expect(w.findAll('.ft__fold')[0].attributes('aria-expanded')).toBe('false');
        await w.findAll('.ft__fold')[0].trigger('click');
        expect(w.findAll('[data-test="cash-row"]')).toHaveLength(3);
    });
});

describe('the chart', () => {
    const series = [
        { key: 'net', label: 'Net cash flow', type: 'bar', signed: true, values: [-500, 800, 1200] },
        { key: 'cash', label: 'Cash in the bank', type: 'line', tone: 'primary', values: [100, 900, 2100] },
    ];
    const chart = () => { const w = mount(PeriodChart, { props: { labels: ['2026', '2027', '2028'], series } }); mounted.push(w); return w; };

    it('draws a bar for each period and a line for the cash', () => {
        const w = chart();
        expect(w.findAll('rect.pc__bar')).toHaveLength(3);
        expect(w.findAll('path')).toHaveLength(1);
        expect(w.findAll('circle')).toHaveLength(3);
    });

    it('colours bars green above zero and red below it', () => {
        const fills = chart().findAll('rect.pc__bar').map((r) => r.attributes('fill'));
        expect(fills).toEqual(['var(--mrp-danger)', 'var(--mrp-success)', 'var(--mrp-success)']);
    });

    it('names the series in the legend and tells the numbers on hover', () => {
        const w = chart();
        expect(w.find('.pc__legend').text()).toContain('Net cash flow');
        expect(w.find('.pc__legend').text()).toContain('Cash in the bank');
        expect(w.findAll('title')[0].text()).toContain('2026');
        expect(w.findAll('title')[0].text()).toContain('(500)');
    });

    it('stacks bars of the same sign', () => {
        const w = mount(PeriodChart, { props: { labels: ['A'], series: [{ key: 'x', label: 'X', type: 'bar', tone: 'primary', values: [100] }, { key: 'y', label: 'Y', type: 'bar', tone: 'amber', values: [50] }] } });
        mounted.push(w);
        const [a, b] = w.findAll('rect.pc__bar').map((r) => Number(r.attributes('y')));
        expect(b).toBeLessThan(a);   // the second bar sits above the first
    });

    it('does not fail with no numbers', () => {
        const w = mount(PeriodChart, { props: { labels: [], series: [] } });
        mounted.push(w);
        expect(w.find('svg').exists()).toBe(true);
    });
});

// ── the table height rule: 50 rows before any scroll, a header with real weight ──
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

describe('the table height rule', () => {
    const css = readFileSync(resolve(__dirname, '../../resources/css/app.css'), 'utf8');
    const table = readFileSync(resolve(__dirname, '../../resources/js/Components/FinancialTable.vue'), 'utf8');

    it('sets 50 rows as the shared limit', () => {
        expect(css).toMatch(/--mrp-table-rows:\s*50;/);
        expect(css).toMatch(/--mrp-table-max-h:\s*calc\(var\(--mrp-table-rows\)/);
    });

    it('applies the limit to the shared table and the financial table, not a short fixed height', () => {
        expect(css).toMatch(/\.mrp-table-scroll\s*\{[^}]*max-height:\s*var\(--mrp-table-max-h\)/);
        expect(table).toMatch(/\.ft__scroll\s*\{[^}]*max-height:\s*var\(--mrp-table-max-h/);
        expect(table).not.toMatch(/max-height:\s*\d+vh/);
    });

    it('gives the header a height of its own so it is not thin', () => {
        expect(css).toMatch(/--mrp-table-head-h:\s*3\.5rem/);
        expect(table).toMatch(/\.ft__th\s*\{[^}]*height:\s*var\(--mrp-table-head-h/);
    });

    it('keeps no other table in the app on a short scroll area', () => {
        const stat = readFileSync(resolve(__dirname, '../../resources/js/Pages/Statistica/Show.vue'), 'utf8');
        expect(stat).not.toMatch(/\.ss-fc__scroll\s*\{[^}]*max-height:\s*\d+px/);
    });
});
