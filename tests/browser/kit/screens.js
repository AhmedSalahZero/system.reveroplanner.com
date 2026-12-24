// Every page of the system, by the name of its address, with the account that opens it.
// screens.spec.js fails when the system gets a page that is not here.
import { ids } from './env.js';

/** Addresses that answer with data, a file or a redirect, not with a page. */
export const NOT_PAGES = ['countries.states', 'states.cities', 'projects.reports.excel', 'projects.rent-plan.excel', 'projects.sales-plan.excel', 'statistica.template', 'verification.verify', 'storage.local', 'projects.properties'];

/** Pages opened by a journey, because they need a step before them. */
export const IN_JOURNEYS = ['password.reset', 'verification.notice'];

export function screens() {
    const { buildings: b, compound: c, quick: q, big } = ids();
    const list = [];
    const add = (route, url, role = 'admin', tag = '') => list.push({ route, url, role, name: route + (tag && `-${tag}`) });

    // each page of a study: the one with billions and a very long name, and the compound of two phases
    const study = {
        'projects.edit': 'edit', 'projects.land.edit': 'land', 'projects.land-use.edit': 'land-use', 'projects.land-cost.edit': 'land-cost', 'projects.setup-expenses.edit': 'setup-expenses',
        'projects.price-cards.index': 'price-cards', 'projects.price-factors.index': 'price-factors', 'projects.sales-plan.index': 'sales-plan', 'projects.sales-plan.edit': 'sales-plan/edit',
        'projects.sales-plan.schedule': 'sales-plan/schedule', 'projects.sales-plan.collections': 'sales-plan/collections', 'projects.rent-plan.index': 'rent-plan', 'projects.rent-plan.edit': 'rent-plan/edit',
        'projects.rent-plan.schedule': 'rent-plan/schedule', 'projects.rent-plan.collections': 'rent-plan/collections', 'projects.construction.edit': 'construction', 'projects.soft-costs.index': 'soft-costs',
        'projects.soft-costs.edit': 'soft-costs/edit', 'projects.funding.edit': 'funding', 'projects.results-statement.edit': 'results-statement', 'projects.income-statement.edit': 'income-statement',
        'projects.balance-sheet.edit': 'balance-sheet', 'projects.cash-flow.edit': 'cash-flow', 'projects.valuation.edit': 'valuation', 'projects.dashboard.show': 'dashboard', 'projects.reports.index': 'reports',
    };
    for (const [route, path] of Object.entries(study)) {
        add(route, `/projects/${big.project}/${path}`, 'admin', 'big');
        add(route, `/projects/${c.project}/${path}`, 'admin', 'compound');
    }
    add('projects.buildings.index', `/projects/${big.project}/buildings`);
    add('projects.buildings.edit', `/projects/${b.project}/buildings/${b.building}/edit`);
    add('projects.compound-lands.index', `/projects/${c.project}/compound-lands`);
    add('projects.compound-lands.edit', `/projects/${c.project}/compound-lands/${c.land}/edit`);
    add('projects.compound-lands.buildings.index', `/projects/${c.project}/compound-lands/${c.land}/buildings`);
    add('projects.compound-lands.buildings.edit', `/projects/${c.project}/compound-lands/${c.land}/buildings/${c.building}/edit`);
    add('projects.price-cards.create', `/projects/${big.project}/price-cards/create?${new URLSearchParams(big.card)}`);
    add('projects.price-cards.edit', `/projects/${b.project}/price-cards/${b.priceCard}/edit`);
    add('projects.price-factors.index', `/projects/${b.project}/price-factors`, 'admin', 'filled');
    add('home', '/');
    add('projects.index', '/projects');
    add('projects.create', '/projects/create');
    add('quick-studies.index', '/quick-studies');
    add('quick-studies.edit', `/quick-studies/${q.project}`);
    add('quick-studies.results', `/quick-studies/${q.project}/results`);

    add('loan-engine.index', '/loan-engine');
    add('installment-calculator.index', '/installment-calculator');
    add('expense-planner.index', '/expense-planner');
    add('price-test.index', '/price-test');
    add('statistica.index', '/statistica');
    add('statistica.show', `/statistica/${b.series}`);
    add('statistica.compare', '/statistica/compare');
    add('statistica.multivariate', '/statistica/multivariate-forecast');

    for (const s of ['construction-activities', 'expense-items', 'floor-types', 'governmental-expense-types', 'property-types', 'service-types', 'installment-plans', 'property-bank']) add(`${s}.index`, `/settings/${s}`);
    add('installment-plans.create', '/settings/installment-plans/create');
    add('installment-plans.edit', `/settings/installment-plans/${b.installmentPlan}/edit`);
    add('property-bank.edit', `/settings/property-bank/${b.propertyBank}/edit`);
    add('company-users.index', '/company/users');
    add('company-users.create', '/company/users/create');
    add('company-users.edit', `/company/users/${b.user}/edit`);
    add('password.confirm', '/confirm-password');

    add('companies.index', '/companies', 'super');
    add('companies.create', '/companies/create', 'super');
    add('companies.edit', `/companies/${b.company}/edit`, 'super');
    add('login', '/login', 'guest');
    add('password.request', '/forgot-password', 'guest');

    // a company that has nothing yet, and a normal user
    for (const [route, url] of [['projects.index', '/projects'], ['quick-studies.index', '/quick-studies'], ['installment-plans.index', '/settings/installment-plans'], ['property-bank.index', '/settings/property-bank'],
        ['statistica.index', '/statistica'], ['price-test.index', '/price-test'], ['company-users.index', '/company/users'], ['expense-items.index', '/settings/expense-items']]) add(route, url, 'empty', 'empty');
    add('home', '/', 'user', 'user');
    add('company-users.index', '/company/users', 'user', 'user');
    return list;
}
