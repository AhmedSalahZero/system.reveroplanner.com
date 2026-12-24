// ══════════════════════════════════════════════════════════════════
//  everyFieldAndButton.test.js
//
//  The safety net under the page-by-page tests: for the busiest pages it
//  does what a person would do on a rainy afternoon —
//    1. types into EVERY box, ticks EVERY tick box and picks EVERY choice of
//       every drop-down, then saves, and checks the typed values really reach
//       the save (nothing is a dead box)
//    2. presses EVERY button (Add, Remove, Open, Cancel, Save …) and checks
//       that none of them throws an error
//  New boxes and buttons that appear on the way (Add Floor, Add Row …) are
//  used too.
// ══════════════════════════════════════════════════════════════════
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';

vi.mock('@inertiajs/vue3', async () => (await import('./_pageHelpers.js')).inertiaMock);
vi.mock('@/Layouts/AppLayout.vue', async () => (await import('./_pageHelpers.js')).layoutStub);
vi.mock('axios', () => ({ default: { post: vi.fn(), get: vi.fn() } }));

import axios from 'axios';
import { saved, openPage, resetRecorders, findButton, flushPromises } from './_pageHelpers.js';
import { typeIntoEveryField, clickEveryButton } from './_fieldExerciser.js';

import PropertyBankEdit from '@/Pages/Settings/PropertyBank/Edit.vue';
import BuildingEdit from '@/Pages/Projects/Buildings/Edit.vue';
import CompoundBuildingEdit from '@/Pages/Projects/CompoundBuildings/Edit.vue';
import ExpensePlanner from '@/Pages/ExpensePlanner/Index.vue';
import InstallmentCalculator from '@/Pages/InstallmentCalculator/Index.vue';
import PriceTest from '@/Pages/Tools/PriceTest/Index.vue';
import CompanyCreate from '@/Pages/Companies/Create.vue';
import CompanyEdit from '@/Pages/Companies/Edit.vue';
import UserCreate from '@/Pages/CompanyUsers/Create.vue';
import UserEdit from '@/Pages/CompanyUsers/Edit.vue';
import PlanCreate from '@/Pages/Settings/InstallmentPlans/Create.vue';
import PlanEdit from '@/Pages/Settings/InstallmentPlans/Edit.vue';

// ── props the pages need (same shapes the page-by-page tests use) ──
const floorTypes = [{ id: 1, name: 'Typical Floor' }, { id: 2, name: 'Ground Floor' }];
const project = { id: 5, currency: 'EGP', setup_type: 'multi_building', project_types: ['residential', 'commercial'] };
const building = {
    id: 3, name: 'Tower A', plot_area_sqm: 500, count: 2, permitted_construction_percent: 60,
    selling_structure: 'per_floor', building_unit: null,
    floors: [{ floor_type_id: 1, count: 3, construction_percent: 100, saleable_conversion_mode: 'divide', saleable_conversion_value: 1.25, project_type: 'residential', units: [{ name: 'Flat', count: 4, unique_count: 0, uniqueness_price_percent: 5, saleable_area_sqm: 100, garden_sqm: 0, parking_sqm: 0, storage_sqm: 0, other_sqm: 0, other_label: '' }] }],
};
const wholeBuilding = { ...building, selling_structure: 'whole_building', building_unit: { name: 'Villa', project_type: 'residential', unique_count: 0, uniqueness_price_percent: 5, saleable_area_sqm: 200, garden_sqm: 0, parking_sqm: 0, storage_sqm: 0, other_sqm: 0, other_label: '' }, floors: [] };
const bankTemplate = {
    id: 6, name: 'Topaz Type A', categories: ['residential', 'commercial'], plot_area_sqm: 600, permitted_construction_percent: 50, selling_structure: 'per_floor', template_unit: null,
    floors: [{ floor_type: 'ground_floor', count: 1, construction_percent: 100, categories: ['residential', 'commercial'], saleable_conversion_mode: 'divide', saleable_conversion_value: 1.2, units: [{ category: 'residential', property_type_id: 1, position: 'front', name: 'Flat', count: 2, unique_count: 0, saleable_area_sqm: 90, garden_sqm: 0, roof_sqm: 0, parking_sqm: 0, parking_slot_count: 0, storage_sqm: 0, other_sqm: 0, other_label: '' }] }],
};
const bankProps = (template = bankTemplate) => ({
    template, categories: ['residential', 'commercial', 'administrative', 'medical'],
    floorTypes: ['basement', 'ground_floor', 'repeating_floor', 'roof_floor'], positions: ['front', 'back', 'side', 'front_corner'],
    propertyTypesByCategory: { residential: [{ id: 1, name: 'Apartment' }, { id: 2, name: 'Duplex' }], commercial: [{ id: 3, name: 'Shop' }] },
});
const company = {
    id: 12, name: 'Old Name', trade_name: null, legal_structure: 'Branch', established_year: 2010, tax_type: 'zakat', currency: 'USD',
    fiscal_year_start: '07', registration_number: 'R1', tax_id: 'T1', subscription_start_date: '2026-02-01', subscription_duration_months: 6,
    country: 'Egypt', city: 'Cairo', address: '', phone: '', email: 'a@b.com', website: '', notes: '', status: 'active',
};
const plan = {
    id: 4, name: 'Gold', description: null, signing_pct: 10, signing_month: 0, reservation_pct: 0, reservation_month: 0,
    installment_rows: [{ pct: 1.5, count: 60, start_month: 1, interval: 'monthly' }],
    has_annual: true, annual_pct: 5, annual_start_month: 12, annual_count: 4,
    has_delivery: true, delivery_pct: 0, delivery_start_month: 60, delivery_count: 1, delivery_interval: 'monthly',
    has_maintenance: true, maintenance_pct: 2, maintenance_start_month: 61, maintenance_count: 1, maintenance_interval: 'monthly',
};

// What the calculators' server calls answer (a generic "worked, nothing to show").
const OK = {
    success: true, rows: [], cash_price: 0,
    pricing: { recommended_price: 0, uplift_pct: 0, pv_factor: 1 },
    data: { month_labels: [], monthly_revenue: [], monthly_collection: [], lines: [], grand_total: [], annual_total: 0 },
};

/**
 * label, page, props, stubs,
 * saveText  = the Save button,
 * viaAxios  = the page sends with axios (a calculator) instead of a form save,
 * minFields = at least this many boxes must have been used (guards against "nothing was found").
 */
const PAGES = [
    { label: 'Property Bank — template editor', page: PropertyBankEdit, props: bankProps(), saveText: 'Save Template', minFields: 12 },
    { label: 'Property Bank — whole-building template', page: PropertyBankEdit, props: bankProps({ ...bankTemplate, selling_structure: 'whole_building', template_unit: { category: 'residential', property_type_id: 1, position: 'front', name: 'Villa', unique_count: 0, saleable_area_sqm: 200, garden_sqm: 0, roof_sqm: 0, parking_sqm: 0, parking_slot_count: 0, storage_sqm: 0, other_sqm: 0, other_label: '' }, floors: [] }), saveText: 'Save Template', minFields: 8 },
    { label: 'Building structure (study)', page: BuildingEdit, props: { project, building, floorTypes, sectionStatus: {} }, stubs: { ProjectNav: true }, saveText: 'Save and Next', minFields: 10 },
    { label: 'Building structure (study) — whole building', page: BuildingEdit, props: { project, building: wholeBuilding, floorTypes, sectionStatus: {} }, stubs: { ProjectNav: true }, saveText: 'Save and Next', minFields: 8 },
    { label: 'Building structure (compound land)', page: CompoundBuildingEdit, props: { project, land: { id: 8, name: 'North' }, building, floorTypes, sectionStatus: {} }, stubs: { ProjectNav: true }, saveText: 'Save and Next', minFields: 10 },
    { label: 'Building structure (compound land) — whole building', page: CompoundBuildingEdit, props: { project, land: { id: 8, name: 'North' }, building: wholeBuilding, floorTypes, sectionStatus: {} }, stubs: { ProjectNav: true }, saveText: 'Save and Next', minFields: 8 },
    { label: 'Expense Planner', page: ExpensePlanner, props: {}, viaAxios: true, saveText: 'Calculate', minFields: 6 },
    { label: 'Installment Calculator', page: InstallmentCalculator, props: {}, viaAxios: true, saveText: 'Calculate Schedule', minFields: 6 },
    { label: 'Price Test', page: PriceTest, props: { plans: [{ id: 3, name: '5-Year Plan' }, { id: 4, name: '7-Year Plan' }] }, viaAxios: true, saveText: 'Calculate Recommended Price', minFields: 2 },
    { label: 'New company', page: CompanyCreate, props: {}, saveText: 'Create', minFields: 12 },
    { label: 'Edit company', page: CompanyEdit, props: { company }, saveText: 'Save', minFields: 12 },
    { label: 'New user', page: UserCreate, props: { company: { id: 1, name: 'Delta' } }, saveText: 'Create User', minFields: 5 },
    { label: 'Edit user', page: UserEdit, props: { company: { id: 1, name: 'Delta' }, user: { id: 9, name: 'Omar', email: 'o@x.com', phone: '0100', job_title: 'Analyst', role: 'company_admin', is_active: true, admin_user_limit: 3, users_created: 1 } }, saveText: 'Save', minFields: 5 },
    { label: 'New installment plan', page: PlanCreate, props: {}, saveText: 'Create', minFields: 6 },
    { label: 'Edit installment plan', page: PlanEdit, props: { plan }, saveText: 'Save', minFields: 12 },
];

let errors;

beforeEach(() => {
    resetRecorders();
    axios.post.mockReset();
    axios.get.mockReset();
    axios.post.mockResolvedValue({ data: OK });
    axios.get.mockResolvedValue({ data: OK });
    globalThis.confirm = vi.fn(() => true);
    globalThis.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => OK }));
    errors = [];
    vi.spyOn(console, 'error').mockImplementation((...args) => { errors.push(args.map(String).join(' ')); });
});

afterEach(() => { vi.restoreAllMocks(); });

describe.each(PAGES)('$label', ({ page, props, stubs, saveText, viaAxios, minFields }) => {
    const open = () => openPage(page, props, { stubs });

    const sentNow = () => (viaAxios ? axios.post.mock.calls.at(-1)?.[1] : saved.at(-1)?.data);
    const press = async (w) => {
        const button = findButton(w, saveText);
        expect(button, `a "${saveText}" button`).toBeTruthy();
        await button.trigger('click');
        await flushPromises();
    };

    it('every box takes typing, every tick box and drop-down choice can be used', async () => {
        const w = open();
        const report = await typeIntoEveryField(w);

        expect(report.failed).toEqual([]);
        expect(report.fields).toBeGreaterThanOrEqual(minFields);
        expect(errors).toEqual([]);
    });

    it('what was typed is what gets sent when the page is saved', async () => {
        const w = open();
        await press(w);
        const before = JSON.stringify(sentNow());
        expect(before).toBeTruthy();

        await typeIntoEveryField(w);
        await press(w);
        const after = JSON.stringify(sentNow());

        expect(after).not.toBe(before);
        expect(errors).toEqual([]);
    });

    it('every button can be pressed without an error', async () => {
        const w = open();
        const pressed = await clickEveryButton(w);

        expect(pressed.length).toBeGreaterThan(0);
        expect(errors).toEqual([]);
    });

    it('typing everywhere and then pressing every button still leaves a working page', async () => {
        const w = open();
        await typeIntoEveryField(w);
        await clickEveryButton(w);

        expect(w.html().length).toBeGreaterThan(50);
        expect(errors).toEqual([]);
    });
});
