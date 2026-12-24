/**
 * Utils/studySteps.js
 *
 * ONE list of every step of a feasibility study (Study Info, Land &
 * Setup, Buildings, ...), used by the left sidebar (desktop) and by
 * the ProjectNav strip (phones). Add or finish a step here once and
 * both places update.
 *
 * built:false  → shown greyed out as "coming soon"
 * group        → which collapsible section of the sidebar it lives in
 */

export const STUDY_GROUP_LABELS = {
    setup:   'Study Setup',
    revenue: 'Revenue & Costs',
    results: 'Results',
};

export function getStudySteps(project) {
    const isCompound = project?.setup_type === 'compound';   // the land step is a different page for phased studies

    return [
        { key: 'study_info',        group: 'setup',   icon: 'ti-info-circle',   label: 'Study Info',        built: true,  routeName: 'projects.edit' },
        { key: 'land',              group: 'setup',   icon: 'ti-map-pin',       label: 'Land & Setup',      built: true,  routeName: isCompound ? 'projects.compound-lands.index' : 'projects.land.edit' },
        { key: 'land_use',          group: 'setup',   icon: 'ti-layout-board',  label: 'Land Use & Permits', built: true, routeName: 'projects.land-use.edit' },
        { key: 'buildings',         group: 'setup',   icon: 'ti-building',      label: 'Properties',         built: true,  routeName: 'projects.properties' },
        { key: 'land_cost',         group: 'setup',   icon: 'ti-coins',         label: 'Land Cost',         built: true,  routeName: 'projects.land-cost.edit' },
        { key: 'setup_expenses',    group: 'setup',   icon: 'ti-file-invoice',  label: 'Governmental & Setup Expenses', built: true, routeName: 'projects.setup-expenses.edit' },
        { key: 'price_cards',       group: 'setup',   icon: 'ti-tag',           label: 'Price Cards',       built: true,  routeName: 'projects.price-cards.index' },
        { key: 'sales_plan',        group: 'revenue', icon: 'ti-chart-line',    label: 'Sales Plan',        built: true,  routeName: 'projects.sales-plan.index' },
        { key: 'rent_plan',         group: 'revenue', icon: 'ti-key',           label: 'Rent Plan',         built: true,  routeName: 'projects.rent-plan.index' },
        { key: 'price_factors',     group: 'revenue', icon: 'ti-trending-up',   label: 'Price Factors',     built: true,  routeName: 'projects.price-factors.index' },
        { key: 'construction',      group: 'revenue', icon: 'ti-hammer',        label: 'Construction',      built: true,  routeName: 'projects.construction.edit' },
        { key: 'soft_costs',        group: 'revenue', icon: 'ti-receipt-2',     label: 'Soft Cost & Expenses', built: true, routeName: 'projects.soft-costs.index' },
        { key: 'funding',           group: 'results', icon: 'ti-building-bank', label: 'Funding',           built: true,  routeName: 'projects.funding.edit' },
        { key: 'cash_flow',         group: 'results', icon: 'ti-cash',          label: 'Project Cash Flow', built: true,  routeName: 'projects.cash-flow.edit' },
        { key: 'results_statement', group: 'results', icon: 'ti-report-money',  label: 'Project Results',   built: true,  routeName: 'projects.results-statement.edit' },
        { key: 'income_statement',  group: 'results', icon: 'ti-file-invoice',  label: 'Income Statement',  built: true,  routeName: 'projects.income-statement.edit' },
        { key: 'balance_sheet',     group: 'results', icon: 'ti-scale',         label: 'Balance Sheet',     built: true,  routeName: 'projects.balance-sheet.edit' },
        { key: 'valuation',         group: 'results', icon: 'ti-chart-infographic', label: 'Valuation',     built: true,  routeName: 'projects.valuation.edit' },
        { key: 'dashboard',         group: 'results', icon: 'ti-layout-dashboard', label: 'Dashboard',      built: true,  routeName: 'projects.dashboard.show' },
        { key: 'reports',           group: 'results', icon: 'ti-file-spreadsheet', label: 'Reports',        built: true,  routeName: 'projects.reports.index' },
    ];
}

/** Which step is open, judged from the current route name. */
export function activeStepKey(currentRoute) {
    if (currentRoute('projects.edit'))                 return 'study_info';
    if (currentRoute('projects.land.*'))               return 'land';
    if (currentRoute('projects.compound-lands.buildings.*')) return 'buildings';
    if (currentRoute('projects.compound-lands.*'))     return 'land';
    if (currentRoute('projects.land-cost.*'))          return 'land_cost';
    if (currentRoute('projects.setup-expenses.*'))     return 'setup_expenses';
    if (currentRoute('projects.land-use.*'))           return 'land_use';
    if (currentRoute('projects.buildings.*'))          return 'buildings';
    if (currentRoute('projects.properties'))           return 'buildings';
    if (currentRoute('projects.price-cards.*'))        return 'price_cards';
    if (currentRoute('projects.sales-plan.*'))         return 'sales_plan';
    if (currentRoute('projects.rent-plan.*'))          return 'rent_plan';
    if (currentRoute('projects.price-factors.*'))      return 'price_factors';
    if (currentRoute('projects.construction.*'))       return 'construction';
    if (currentRoute('projects.soft-costs.*'))         return 'soft_costs';
    if (currentRoute('projects.funding.*'))            return 'funding';
    if (currentRoute('projects.cash-flow.*'))          return 'cash_flow';
    if (currentRoute('projects.results-statement.*'))  return 'results_statement';
    if (currentRoute('projects.income-statement.*'))   return 'income_statement';
    if (currentRoute('projects.balance-sheet.*'))      return 'balance_sheet';
    if (currentRoute('projects.valuation.*'))          return 'valuation';
    if (currentRoute('projects.dashboard.*'))          return 'dashboard';
    if (currentRoute('projects.reports.*'))            return 'reports';
    return null;
}
