// ══════════════════════════════════════════════════════════════════
//  landCostActivities.test.js — "What the land costs each activity" on the Land Cost page.
//
//  Worked example: land 100,000 m² bought for 500,000,000 = 5,000 per m².
//  Residential 50%, Commercial 25%, Administrative 15%, Service 10%.
//  The service land (10,000 m² = 50,000,000) is shared by land area 50 : 25 : 15:
//  Residential own 250,000,000 + 27,777,778 = 277,777,778.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);

import { openPage, resetRecorders, flushPromises } from './_pageHelpers.js';
import LandCostEdit from '@/Pages/Projects/LandCost/Edit.vue';
import { useAuthStore } from '@/stores/useAuthStore';

beforeEach(() => { resetRecorders(); });

const stubs = { ProjectNav: true, PaymentTermsPicker: true };
const single = { id: 5, name: 'Palm', currency: 'EGP', start_month: '2026-01', setup_type: 'single_building', land_mode: null };
const land = (o = {}) => ({
    key: 'project', name: null, land_area_sqm: 100000, total_land_cost: 500000000, land_purchase_month_offset: 0, payment_mode: 'cash',
    cash_month_offset: 0, installment_plan_id: null, installment_start_month_offset: null, loan_down_payment_percent: null,
    loan_annual_rate: null, loan_term_months: null, loan_installment_interval: 'monthly', loan_disbursement_month_offset: null, customized_rows: [], ...o,
});
const rows = [
    { category: 'residential', land_share_percent: 50, planned_bua: 120000, planned_sellable: 90000 },
    { category: 'commercial', land_share_percent: 25, planned_bua: 40000, planned_sellable: 30000 },
    { category: 'administrative', land_share_percent: 15, planned_bua: 20000, planned_sellable: 20000 },
    { category: 'service', land_share_percent: 10, planned_bua: null, planned_sellable: null },
];
const props = (o = {}) => ({
    project: single, flags: { cash: true, units: false, sales: false }, lands: [land()], phases: [], unitOptions: [],
    swaps: [], shares: [], installmentPlans: [], sectionStatus: {}, defaultBasis: 'land_area',
    activityLand: [{ phase_id: null, name: null, land_area_sqm: 100000, rows }], ...o,
});

describe('land cost per activity', () => {
    it('shows each sold activity with its own land, its share of the service land and its total', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        const r = w.findAll('[data-test="activity-row"]');
        expect(r).toHaveLength(3);
        expect(r[0].text()).toContain('Residential');
        expect(r[0].text()).toContain('250,000,000');
        expect(r[0].text()).toContain('27,777,778');
        expect(r[0].text()).toContain('277,777,778');
        expect(r[0].text()).toContain('5,555.56');
    });
    it('the activities together carry the whole land cost', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        const total = w.findAll('[data-test="activity-row"]').reduce((s, row) => {
            const cells = row.findAll('td');
            return s + Number(cells[4].text().replace(/,/g, ''));
        }, 0);
        expect(total).toBe(500000000);
    });
    it('says how much land the service areas take and how it is shared', () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        const t = w.find('[data-test="activity-service-line"]').text();
        expect(t).toContain('10,000');
        expect(t).toContain('50,000,000');
        expect(t).toContain('Land area');
    });
    it('shares by the basis chosen in Service & Common Areas', () => {
        const w = openPage(LandCostEdit, props({ defaultBasis: 'equal' }), { stubs });
        // 50,000,000 / 3 = 16,666,667 each (leftover unit to the first)
        expect(w.findAll('[data-test="activity-row"]')[0].text()).toContain('16,666,667');
        expect(w.find('[data-test="activity-service-line"]').text()).toContain('Equal split');
    });
    it('follows the land cost typed on the page, live', async () => {
        const w = openPage(LandCostEdit, props(), { stubs });
        const input = w.findAll('input[inputmode="decimal"]')[0];
        await input.setValue('1,000,000,000'); await input.trigger('blur');
        await flushPromises();
        expect(w.findAll('[data-test="activity-row"]')[0].text()).toContain('555,555,555');
    });
    it('asks for the land cost when it is still zero', () => {
        const w = openPage(LandCostEdit, props({ lands: [land({ total_land_cost: 0 })] }), { stubs });
        expect(w.find('[data-test="activity-no-cost"]').exists()).toBe(true);
        expect(w.find('[data-test="activity-row"]').exists()).toBe(false);
    });
    it('points to Service & Common Areas when the areas needed for sharing are missing', () => {
        const noAreas = rows.map((r) => ({ ...r, planned_bua: null, planned_sellable: null }));
        const w = openPage(LandCostEdit, props({ defaultBasis: 'bua', activityLand: [{ phase_id: null, name: null, land_area_sqm: 100000, rows: noAreas }] }), { stubs });
        expect(w.find('[data-test="activity-problem"]').exists()).toBe(true);
    });
    it('is not shown when the land is not paid in cash, or when there are no activities', () => {
        expect(openPage(LandCostEdit, props({ flags: { cash: false, units: false, sales: false } }), { stubs }).find('[data-test="activity-land"]').exists()).toBe(false);
        expect(openPage(LandCostEdit, props({ activityLand: [{ phase_id: null, name: null, land_area_sqm: 100000, rows: [] }] }), { stubs }).find('[data-test="activity-land"]').exists()).toBe(false);
    });
    it('shows one table per phase, using each phase land cost', () => {
        const compound = { ...single, setup_type: 'compound', land_mode: 'per_phase' };
        const phases = [
            { id: 8, name: 'Phase 1', land_area_sqm: 60000, land_share_percent: 60, total_land_cost: 0 },
            { id: 9, name: 'Phase 2', land_area_sqm: 40000, land_share_percent: 40, total_land_cost: 0 },
        ];
        const one = [{ category: 'residential', land_share_percent: 100, planned_bua: 1, planned_sellable: 1 }];
        const w = openPage(LandCostEdit, props({
            project: compound, phases,
            lands: [land({ key: 'phase-8', name: 'Phase 1', land_area_sqm: 60000, total_land_cost: 300000000 }), land({ key: 'phase-9', name: 'Phase 2', land_area_sqm: 40000, total_land_cost: 200000000 })],
            activityLand: [
                { phase_id: 8, name: 'Phase 1', land_area_sqm: 60000, rows: one },
                { phase_id: 9, name: 'Phase 2', land_area_sqm: 40000, rows: one },
            ],
        }), { stubs });
        const blocks = w.findAll('[data-test="activity-block"]');
        expect(blocks).toHaveLength(2);
        expect(blocks[0].text()).toContain('300,000,000');
        expect(blocks[1].text()).toContain('200,000,000');
    });
    it('a whole land shared by phases gives each phase its share of the cost', () => {
        const whole = { ...single, setup_type: 'compound', land_mode: 'whole' };
        const phases = [
            { id: 8, name: 'Phase 1', land_area_sqm: 60000, land_share_percent: 60, total_land_cost: 0 },
            { id: 9, name: 'Phase 2', land_area_sqm: 40000, land_share_percent: 40, total_land_cost: 0 },
        ];
        const one = [{ category: 'residential', land_share_percent: 100, planned_bua: 1, planned_sellable: 1 }];
        const w = openPage(LandCostEdit, props({
            project: whole, phases, lands: [land({ key: 'project', land_area_sqm: 100000 })],
            activityLand: [{ phase_id: 8, name: 'Phase 1', land_area_sqm: 60000, rows: one }, { phase_id: 9, name: 'Phase 2', land_area_sqm: 40000, rows: one }],
        }), { stubs });
        const blocks = w.findAll('[data-test="activity-block"]');
        expect(blocks[0].text()).toContain('300,000,000');
        expect(blocks[1].text()).toContain('200,000,000');
    });
    it('works in Arabic', () => {
        useAuthStore().locale = 'ar';
        const w = openPage(LandCostEdit, props(), { stubs });
        expect(w.text()).toContain('كم تكلف الأرض كل نشاط');
        useAuthStore().locale = 'en';
    });
});
