// ══════════════════════════════════════════════════════════════════
//  _known.js — what the guards found and is not fixed yet. A line here is a problem, not a permission: the guards fail for
//  anything new, and also when one of these is fixed, until its line is taken out. The numbers (N…) are the ones in
//  tests/Support/known-issues.php. Not a test itself.
// ══════════════════════════════════════════════════════════════════
import { expect } from 'vitest';

/** The answer today is the known wrong one: passes. Anything else fails: the correct one asks for the mark to be taken out. */
export function knownIssue(id, actual, correct, wrongToday) {
    expect(actual, `${id} is fixed: use a plain check here, and take ${id} out of known-issues.php`).not.toEqual(correct);
    expect(actual, `${id}: neither the correct answer nor the known wrong one`).toEqual(wrongToday);
}

/** Texts still in English on the Arabic page, by page. */
export const IN_THE_LAYOUT = [];
export const KNOWN_ENGLISH = {};

/** Buttons that send again on a second press: nothing to fix, the second one changes nothing. */
export const SENT_TWICE = ['POST /locale', 'POST /companies/#/open', 'PUT /projects/#/compound-lands-mode'];

/**
 * Boxes whose refusal is said by the notice at the bottom of the screen and not under the box: a value picked from a list,
 * a hidden id, or a box that this study does not show (it has its message where it is shown).
 */
export const NOT_UNDER_THE_BOX = {
    'POST /projects': ['project_types.0'],
    'POST /projects/#/buildings': ['categories.0'],
    'POST /projects/#/compound-lands/#/buildings': ['categories.0'],
    'POST /projects/#/price-cards': ['floor_type_id', 'manual_price_per_sqm', 'pricing_method', 'project_type', 'saleable_area_sqm', 'selling_structure', 'unit_name'],
    'POST /settings/expense-items': ['cost_center'],
    'POST /settings/property-types': ['category'],
    'PUT /projects/#/funding': ['loan_grace_months', 'loan_installment_interval', 'loan_payment_timing', 'loan_schedule_type', 'loan_step_interval', 'loan_step_pct'],
    'PUT /projects/#/land-cost on projects.land-cost.edit-buildings': ['lands.0.cash_month_offset', 'lands.0.payment_mode', 'shares.0.percent', 'shares.0.phase_id', 'swaps.0.building_id', 'swaps.0.project_type', 'swaps.0.saleable_area_sqm', 'swaps.0.unit_name', 'swaps.0.units'],
    'PUT /projects/#/land-cost on projects.land-cost.edit-compound': ['lands.0.installment_plan_id', 'lands.0.installment_start_month_offset', 'lands.0.payment_mode', 'swaps.0.building_id', 'swaps.0.project_type', 'swaps.0.saleable_area_sqm'],
    'PUT /projects/#/land-use': ['rows.0.category', 'rows.0.planned_bua', 'rows.0.planned_sellable'],
    'PUT /projects/#/rent-plan on projects.rent-plan.edit-buildings': ['phases.0.phase_id', 'phases.0.plan.collection', 'phases.0.plan.spread', 'phases.0.plan.unit_rows.0.key'],
    'PUT /projects/#/rent-plan on projects.rent-plan.edit-compound': ['phases.0.phase_id', 'phases.0.plan.collection', 'phases.0.plan.spread', 'phases.0.plan.unit_rows.0.key', 'phases.0.plan.unit_rows.0.rent_per_unit', 'phases.0.plan.unit_rows.0.units_for_rent'],
    'PUT /projects/#/sales-plan': ['phases.0.plans.0.agent_base', 'phases.0.plans.0.agent_pay', 'phases.0.plans.0.building_ids.0', 'phases.0.plans.0.launch_mode', 'phases.0.plans.0.launch_progress_percent', 'phases.0.plans.0.launch_wait_months', 'phases.0.plans.0.price_rise_every_months', 'phases.0.plans.0.pricing_mode', 'phases.0.plans.0.property_rows.0.building_id', 'phases.0.plans.0.property_rows.0.price_per_sqm', 'phases.0.plans.0.property_rows.0.sale_percent', 'phases.0.plans.0.spread', 'phases.0.plans.0.unit_rows.0.key'],
    'PUT /projects/#/setup-expenses': ['expenses.0.cash_month_offset', 'expenses.0.governmental_expense_type_id', 'expenses.0.payment_mode', 'expenses.0.phase_shares.0.id', 'expenses.0.phase_shares.0.share'],
};
