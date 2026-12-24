// ═════════════════════════════════════════════════════════════════
//  dashboardPage.test.js — the Dashboard of a Full Study and its Sparkline.
// ═════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { mount } from '@vue/test-utils';
import { openPage, router } from './_pageHelpers.js';
import Show from '@/Pages/Projects/Dashboard/Show.vue';
import Sparkline from '@/Components/Sparkline.vue';
import { getStudySteps, activeStepKey } from '@/Utils/studySteps';

const mounted = [];
afterEach(() => mounted.splice(0).forEach((w) => w.unmount()));
const open = (p) => { const w = openPage(Show, p, { stubs: {} }); mounted.push(w); return w; };

const PERIODS = ['2027', '2028'];
const dashboard = (o = {}) => ({
    verdict: 'good', periods: PERIODS,
    kpis: {
        revenue: 5750000, sales: 5000000, rent: 750000, total_cost: 3000000, net_profit: 1500000, net_margin: 0.3, profit_on_cost: 0.5, gross_margin: 0.4, finance_cost: 100000,
        npv: 800000, equity_irr: 0.32, project_irr: 0.4, multiple: 1.8, discounted_payback: 14, equity_put_in: 1000000, equity_taken_out: 1800000,
        peak_need: 2000000, peak_month: 6, peak_debt: 900000, loan_to_cost: 0.3, closing_cash: 700000, debt_at_end: 0, min_cash: 0, collected: 4900000,
        has_rent: false, terminal_value: 0, funding: { need: 2000000, equity: 1000000, cushion: 100000, loan: 900000, interest_total: 120000 },
    },
    charts: {
        sales: { bars: { collections: [1, 2] }, lines: { sales: [2, 3] } },
        cost: { bars: { land: [1, 1], setup: [1, 1], construction: [2, 2], soft_cost: [1, 1], expenses: [1, 1], finance: [50000, 50000] }, lines: {} },
        cash: { bars: { net_cash_flow: [1, -1] }, lines: { closing_cash: [1, 2], debt: [5, 0] } },
        profit: { bars: { net_profit: [1, 2] }, lines: { cumulative_profit: [1, 3] } },
        funding: { bars: { equity: [3, 0], loan: [2, 0] }, lines: { debt: [2, 0] } },
        owners: { bars: { fcfe: [-3, 5] }, lines: { cumulative_pv: [-3, 2] } },
    },
    sparks: { revenue: [1, 2], sales: [1, 2], rent: [0, 1], cost: [1, 2], profit: [1, 3], cash: [1, 2], debt: [5, 0], owners: [-3, 2], collections: [1, 2] },
    checks: [{ key: 'cash_ok', level: 'good', vars: {} }, { key: 'profit_ok', level: 'good', vars: { v: 30 } }],
    ...o,
});
const props = (o = {}) => ({
    project: { id: 7, name: 'Palm Towers', currency: 'EGP', start_month: '2027-01', duration_months: 24, setup_type: 'single_building' },
    view: 'annual', ready: true, fundingSaved: true, sectionStatus: {}, dashboard: dashboard(), ...o,
});

describe('the dashboard', () => {
    it('shows the hero with the project, the verdict and the four main numbers', () => {
        const w = open(props());
        expect(w.find('[data-test="hero-name"]').text()).toBe('Palm Towers');
        expect(w.find('[data-test="verdict"]').text()).toContain('Healthy');
        expect(w.find('[data-test="hero-profit"]').text()).toContain('1.5M');
        expect(w.find('[data-test="hero-profit"]').text()).toContain('30.0%');
        expect(w.find('[data-test="hero-npv"]').text()).toContain('800K');
        expect(w.find('[data-test="hero-irr"]').text()).toContain('32.0%');
        expect(w.find('[data-test="hero-multiple"]').text()).toContain('1.80×');
        expect(w.find('[data-test="hero-profit"]').attributes('title')).toBe('1,500,000');         // the full number is one hover away
    });

    it('says when the study has a problem or needs attention', () => {
        expect(open(props({ dashboard: dashboard({ verdict: 'bad' }) })).find('[data-test="verdict"]').text()).toContain('At risk');
        expect(open(props({ dashboard: dashboard({ verdict: 'warn' }) })).find('[data-test="verdict"]').text()).toContain('Needs attention');
    });

    it('shows the nine number cards, with sales and rent apart', () => {
        const w = open(props());
        expect(w.findAll('[data-test^="kpi-"]').filter((e) => e.classes().includes('db-kpi'))).toHaveLength(9);
        expect(w.find('[data-test="kpi-rent"] [data-test="kpi-value"]').text()).toBe('750K');
        expect(w.find('[data-test="kpi-revenue"] [data-test="kpi-value"]').text()).toBe('5M');
        expect(w.find('[data-test="kpi-cost"] [data-test="kpi-value"]').text()).toBe('3M');
        expect(w.find('[data-test="kpi-pirr"] [data-test="kpi-value"]').text()).toBe('40.0%');
        expect(w.find('[data-test="kpi-peak"]').text()).toContain('07/2027');            // month 6 of a study that starts in 01/2027
    });

    it('draws a little chart on the cards that have a series', () => {
        const w = open(props());
        expect(w.find('[data-test="kpi-revenue"] [data-test="spark"]').exists()).toBe(true);
        expect(w.find('[data-test="kpi-pirr"] [data-test="spark"]').exists()).toBe(false);
    });

    it('shows what the owners put in and take out, and the gain', () => {
        const w = open(props());
        expect(w.find('[data-test="o-put"]').text()).toBe('1,000,000');
        expect(w.find('[data-test="o-out"]').text()).toBe('1,800,000');
        expect(w.find('[data-test="o-gain"]').text()).toBe('800,000');
        expect(w.find('[data-test="o-gain"]').classes()).toContain('is-up');
        expect(w.find('[data-test="o-gain"]').element.className).not.toContain('is-down');
    });

    it('shows a loss in red', () => {
        const w = open(props({ dashboard: dashboard({ kpis: { ...dashboard().kpis, equity_taken_out: 400000 } }) }));
        expect(w.find('[data-test="o-gain"]').classes()).toContain('is-down');
    });

    it('shows the funding mix with the shares', () => {
        const w = open(props());
        expect(w.find('[data-test="mix-equity"]').text()).toContain('1M');
        expect(w.find('[data-test="mix-equity"]').text()).toContain('50%');
        expect(w.find('[data-test="mix-loan"]').text()).toContain('45%');
        expect(w.find('[data-test="mix-cushion"]').text()).toContain('5%');
    });

    it('leaves out a funding part that is zero', () => {
        const w = open(props({ dashboard: dashboard({ kpis: { ...dashboard().kpis, funding: { need: 1, equity: 1, cushion: 0, loan: 0, interest_total: 0 } } }) }));
        expect(w.find('[data-test="mix-loan"]').exists()).toBe(false);
        expect(w.find('[data-test="mix-cushion"]').exists()).toBe(false);
    });

    it('words the health checks and counts them by colour', () => {
        const w = open(props({ dashboard: dashboard({ checks: [
            { key: 'cash_short', level: 'bad', vars: { n: 3 } }, { key: 'margin_thin', level: 'warn', vars: { v: 6.5 } },
            { key: 'npv_ok', level: 'good', vars: {} }, { key: 'late_collections', level: 'info', vars: { v: 5000 } },
        ] }) }));
        const items = w.findAll('[data-test="check"]');
        expect(items).toHaveLength(4);
        expect(items[0].text()).toContain('Cash runs short in 3 months');
        expect(items[0].classes()).toContain('is-bad');
        expect(items[1].text()).toContain('6.5%');
        expect(items[3].text()).toContain('5,000');
        expect(w.find('[data-test="check-counts"]').text().replace(/\s/g, '')).toBe('111');
    });

    it('draws the six charts', () => {
        const w = open(props());
        ['sales', 'cost', 'cash', 'profit', 'funding', 'owners'].forEach((c) => {
            expect(w.find(`[data-test="chart-${c}"]`).exists()).toBe(true);
            expect(w.find(`[data-test="chart-${c}"] svg`).exists()).toBe(true);
        });
        expect(w.find('[data-test="chart-cost"]').text()).toContain('Construction');
        expect(w.find('[data-test="chart-cost"]').text()).toContain('Finance cost');
    });

    it('the amount written on the sales chart is the total of its bars, not the cash of the rent and deposits', () => {
        const charts = { ...dashboard().charts, sales: { bars: { collections: [1500000, 1900000] }, lines: { sales: [2000000, 3000000] } } };
        const w = open(props({ dashboard: dashboard({ charts }) }));
        expect(w.find('[data-test="chart-sales"]').text()).toContain('3.4M');
        expect(w.find('[data-test="kpi-collected"] [data-test="kpi-value"]').text()).toBe('4.9M');
    });

    it('switches between monthly, quarterly and annual', async () => {
        const w = open(props());
        expect(w.find('[data-test="view-annual"]').attributes('aria-pressed')).toBe('true');
        await w.find('[data-test="view-monthly"]').trigger('click');
        expect(router.get).toHaveBeenCalled();
        const call = router.get.mock.calls.at(-1);
        expect(call[0]).toContain('projects.dashboard.show');
        expect(call[1]).toEqual({ view: 'monthly' });
    });

    it('links to the reports', () => {
        expect(open(props()).find('[data-test="to-reports"]').attributes('href')).toContain('projects.reports.index');
    });

    it('waits politely when the study has no sales plan yet', () => {
        const w = open(props({ ready: false, dashboard: null }));
        expect(w.find('[data-test="empty"]').exists()).toBe(true);
        expect(w.find('[data-test="hero"]').exists()).toBe(false);
        expect(w.find('[data-test="go-sales"]').attributes('href')).toContain('projects.sales-plan.index');
    });

    it('does not break with empty numbers', () => {
        const w = open(props({ dashboard: dashboard({ kpis: { ...dashboard().kpis, npv: null, equity_irr: null, multiple: null, discounted_payback: null, project_irr: null, net_margin: null, peak_month: null } }) }));
        expect(w.find('[data-test="hero-npv"]').text()).toContain('—');
        expect(w.find('[data-test="hero-irr"]').text()).toContain('—');
        expect(w.find('[data-test="o-payback"]').text()).toBe('—');
    });
});

describe('the Dashboard step', () => {
    it('comes right after Valuation', () => {
        const keys = getStudySteps({ setup_type: 'single_building' }).map((s) => s.key);
        expect(keys.indexOf('dashboard')).toBe(keys.indexOf('valuation') + 1);
        expect(keys.indexOf('reports')).toBe(keys.indexOf('dashboard') + 1);
    });
    it('is open on its own route', () => {
        expect(activeStepKey((n) => n === 'projects.dashboard.*')).toBe('dashboard');
    });
});

describe('the sparkline', () => {
    it('draws a line and an area for a series', () => {
        const w = mount(Sparkline, { props: { values: [1, 3, 2, 5], tone: 'teal' } });
        expect(w.findAll('path')).toHaveLength(2);
        expect(w.find('path[fill="none"]').attributes('d')).toMatch(/^M0\.0 /);
        expect(w.find('path[fill="none"]').attributes('stroke')).toContain('accent-2');
    });
    it('draws a quiet flat line when there is nothing to show', () => {
        const flat = mount(Sparkline, { props: { values: [0, 0, 0] } });
        expect(flat.find('path[fill="none"]').attributes('d')).toContain('22.0');
        const none = mount(Sparkline, { props: { values: [] } });
        expect(none.find('svg').exists()).toBe(true);
    });
    it('keeps the highest value at the top and the lowest at the bottom', () => {
        const w = mount(Sparkline, { props: { values: [0, 10], height: 44 } });
        const ys = [...w.find('path[fill="none"]').attributes('d').matchAll(/ ([\d.]+)/g)].map((m) => Number(m[1]));
        expect(ys[0]).toBeGreaterThan(ys[1]);
    });
});
