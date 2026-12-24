<?php

use App\Http\Controllers\ActiveCompanyController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CompanyUserController;
use App\Http\Controllers\CostsExpensesController;
use App\Http\Controllers\FloorTypeController;
use App\Http\Controllers\ConstructionActivityController;
use App\Http\Controllers\ProjectSoftCostController;
use App\Http\Controllers\ServiceTypeController;
use App\Http\Controllers\GovernmentalExpenseTypeController;
use App\Http\Controllers\InstallmentCalculatorController;
use App\Http\Controllers\PaymentSchedulePreviewController;
use App\Http\Controllers\InstallmentCollectionPlanController;
use App\Http\Controllers\InstallmentPriceTestController;
use App\Http\Controllers\ExpensePlannerController;
use App\Http\Controllers\LoanEngineController;
use App\Http\Controllers\PriceCardController;
use App\Http\Controllers\PropertyBankController;
use App\Http\Controllers\PropertyTypeController;
use App\Http\Controllers\StatisticaController;
use App\Http\Controllers\CompoundBuildingController;
use App\Http\Controllers\CompoundLandController;
use App\Http\Controllers\ProjectBuildingController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectLandController;
use App\Http\Controllers\ProjectLandCostController;
use App\Http\Controllers\PriceAdjustmentFactorController;
use App\Http\Controllers\ProjectConstructionController;
use App\Http\Controllers\ProjectCashFlowController;
use App\Http\Controllers\ProjectBalanceSheetController;
use App\Http\Controllers\ProjectValuationController;
use App\Http\Controllers\ProjectDashboardController;
use App\Http\Controllers\ProjectReportController;
use App\Http\Controllers\QuickStudyController;
use App\Http\Controllers\ProjectIncomeStatementController;
use App\Http\Controllers\ProjectResultsStatementController;
use App\Http\Controllers\ProjectFundingController;
use App\Http\Controllers\ProjectRentPlanController;
use App\Http\Controllers\ProjectSalesPlanController;
use App\Http\Controllers\ProjectLandUseController;
use App\Http\Controllers\ProjectSetupExpenseController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — Main Route File
//
//  Structure:
//    /                     → dashboard (redirects Super Admin to
//                            companies.index if no company is open —
//                            handled entirely by ResolveActiveCompany)
//    /companies            → Super Admin only: list + create companies
//    /companies/{c}/open   → Super Admin only: opens a company
//    /company/exit         → Super Admin only: leaves the opened company
//    /company/users        → Company Admin / User / Super-Admin-in-context:
//                            manage Users within the active company
//    auth.php              → login, password reset (no public registration —
//                            see ProvisionAccountService)
//
//  Magic ReveroPlanner's project routes (projects, saleable areas,
//  construction plans, expenses, sensitivity, dashboard, sharing)
//  will be added here in Phase 3.
// ══════════════════════════════════════════════════════════════════

// ══════════════════════════════════════════════════════════════════
//  SUPER ADMIN — platform-level, not scoped to any company
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'super_admin'])->group(function () {
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/companies/create', [CompanyController::class, 'create'])->name('companies.create');
    Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
    Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
    Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');

    Route::post('/companies/{company}/status', [CompanyController::class, 'status'])->name('companies.status');
    Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');
    Route::post('/companies/{company}/open', [ActiveCompanyController::class, 'open'])->name('companies.open');
    Route::post('/company/exit', [ActiveCompanyController::class, 'exit'])->name('company.exit');
});

// ══════════════════════════════════════════════════════════════════
//  COMPANY-SCOPED ROUTES
//  Works identically for a real Company Admin/User, and for the
//  Super Admin once they've opened a company — ResolveActiveCompany
//  resolves $request->activeCompany() the same way for both.
// ══════════════════════════════════════════════════════════════════
Route::middleware(['auth', 'verified', 'company'])->group(function () {

    // ── Dashboard → Project Feasibility Index (Phase 3) ─────────
    Route::get('/', [ProjectController::class, 'index'])->name('home');

    // ── Projects (Feasibility Studies) ──────────────────────────
    // /projects is a second, named path to the same page 'home'
    // already renders — kept so every project route follows the
    // same projects.* naming convention (Form.vue's "Back to
    // Projects" link expects projects.index to exist).
    Route::get('/projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('/projects/{project}/duplicate', [ProjectController::class, 'duplicate'])->name('projects.duplicate');
    Route::get('/countries/{country}/states', [ProjectController::class, 'statesForCountry'])->name('countries.states');
    Route::get('/states/{state}/cities', [ProjectController::class, 'citiesForState'])->name('states.cities');

    // ── Land & Setup ─────────────────────────────────────────────
    Route::get('/projects/{project}/land', [ProjectLandController::class, 'edit'])->name('projects.land.edit');
    Route::put('/projects/{project}/land', [ProjectLandController::class, 'update'])->name('projects.land.update');
    Route::get('/projects/{project}/land-cost', [ProjectLandCostController::class, 'edit'])->name('projects.land-cost.edit');
    Route::put('/projects/{project}/land-cost', [ProjectLandCostController::class, 'update'])->name('projects.land-cost.update');
    Route::get('/projects/{project}/setup-expenses', [ProjectSetupExpenseController::class, 'edit'])->name('projects.setup-expenses.edit');
    Route::put('/projects/{project}/setup-expenses', [ProjectSetupExpenseController::class, 'update'])->name('projects.setup-expenses.update');
    Route::get('/projects/{project}/land-use', [ProjectLandUseController::class, 'edit'])->name('projects.land-use.edit');
    Route::put('/projects/{project}/land-use', [ProjectLandUseController::class, 'update'])->name('projects.land-use.update');
    Route::post('/payment-terms/preview', [PaymentSchedulePreviewController::class, 'preview'])->name('payment-terms.preview');

    // ── Building Composition ────────────────────────────────────
    Route::get('/projects/{project}/properties', [ProjectController::class, 'properties'])->name('projects.properties');
    Route::get('/projects/{project}/buildings', [ProjectBuildingController::class, 'index'])->name('projects.buildings.index');
    Route::post('/projects/{project}/buildings', [ProjectBuildingController::class, 'store'])->name('projects.buildings.store');
    Route::post('/projects/{project}/buildings/from-bank', [ProjectBuildingController::class, 'fromBank'])->name('projects.buildings.from-bank');
    Route::post('/projects/{project}/buildings/{building}/to-bank', [ProjectBuildingController::class, 'toBank'])->name('projects.buildings.to-bank');
    Route::get('/projects/{project}/buildings/{building}/edit', [ProjectBuildingController::class, 'edit'])->name('projects.buildings.edit');
    Route::put('/projects/{project}/buildings/{building}', [ProjectBuildingController::class, 'update'])->name('projects.buildings.update');
    Route::delete('/projects/{project}/buildings/{building}', [ProjectBuildingController::class, 'destroy'])->name('projects.buildings.destroy');

    // ── Compound Lands (Compound setup type only — fully separate
    //    from Land & Setup above, by explicit decision) ────────────
    Route::get('/projects/{project}/compound-lands', [CompoundLandController::class, 'index'])->name('projects.compound-lands.index');
    Route::put('/projects/{project}/compound-lands-mode', [CompoundLandController::class, 'setMode'])->name('projects.compound-lands.mode');
    Route::put('/projects/{project}/compound-lands-whole', [CompoundLandController::class, 'saveWholeLand'])->name('projects.compound-lands.whole');
    Route::put('/projects/{project}/compound-lands-split', [CompoundLandController::class, 'saveSplit'])->name('projects.compound-lands.split');
    Route::post('/projects/{project}/compound-lands', [CompoundLandController::class, 'store'])->name('projects.compound-lands.store');
    Route::get('/projects/{project}/compound-lands/{land}/edit', [CompoundLandController::class, 'edit'])->name('projects.compound-lands.edit');
    Route::put('/projects/{project}/compound-lands/{land}', [CompoundLandController::class, 'update'])->name('projects.compound-lands.update');
    Route::delete('/projects/{project}/compound-lands/{land}', [CompoundLandController::class, 'destroy'])->name('projects.compound-lands.destroy');

    // ── Compound Buildings (scoped to one specific Compound land) ──
    Route::get('/projects/{project}/compound-lands/{land}/buildings', [CompoundBuildingController::class, 'index'])->name('projects.compound-lands.buildings.index');
    Route::post('/projects/{project}/compound-lands/{land}/buildings', [CompoundBuildingController::class, 'store'])->name('projects.compound-lands.buildings.store');
    Route::post('/projects/{project}/compound-lands/{land}/buildings/from-bank', [CompoundBuildingController::class, 'fromBank'])->name('projects.compound-lands.buildings.from-bank');
    Route::post('/projects/{project}/compound-lands/{land}/buildings/{building}/to-bank', [CompoundBuildingController::class, 'toBank'])->name('projects.compound-lands.buildings.to-bank');
    Route::get('/projects/{project}/compound-lands/{land}/buildings/{building}/edit', [CompoundBuildingController::class, 'edit'])->name('projects.compound-lands.buildings.edit');
    Route::put('/projects/{project}/compound-lands/{land}/buildings/{building}', [CompoundBuildingController::class, 'update'])->name('projects.compound-lands.buildings.update');
    Route::delete('/projects/{project}/compound-lands/{land}/buildings/{building}', [CompoundBuildingController::class, 'destroy'])->name('projects.compound-lands.buildings.destroy');

    // ── Price Cards — auto-discovered from Building Composition
    //    across BOTH the regular Buildings tree and the Compound
    //    tree; Create/Edit share one Vue form (Form.vue) ───────────
    Route::get('/projects/{project}/price-cards', [PriceCardController::class, 'index'])->name('projects.price-cards.index');
    Route::get('/projects/{project}/price-cards/create', [PriceCardController::class, 'create'])->name('projects.price-cards.create');
    Route::post('/projects/{project}/price-cards', [PriceCardController::class, 'store'])->name('projects.price-cards.store');
    Route::get('/projects/{project}/price-cards/{priceCard}/edit', [PriceCardController::class, 'edit'])->name('projects.price-cards.edit');
    Route::put('/projects/{project}/price-cards/{priceCard}', [PriceCardController::class, 'update'])->name('projects.price-cards.update');
    Route::delete('/projects/{project}/price-cards/{priceCard}', [PriceCardController::class, 'destroy'])->name('projects.price-cards.destroy');

    // ── Sales Plan — one plan per selling phase; preview answers the
    //    page while the user types (nothing saved) ───────────────────
    Route::get('/projects/{project}/price-factors', [PriceAdjustmentFactorController::class, 'index'])->name('projects.price-factors.index');
    Route::post('/projects/{project}/price-factors', [PriceAdjustmentFactorController::class, 'store'])->name('projects.price-factors.store');
    Route::put('/projects/{project}/price-factors/{factor}', [PriceAdjustmentFactorController::class, 'update'])->name('projects.price-factors.update');
    Route::delete('/projects/{project}/price-factors/{factor}', [PriceAdjustmentFactorController::class, 'destroy'])->name('projects.price-factors.destroy');
    Route::get('/projects/{project}/construction', [ProjectConstructionController::class, 'edit'])->name('projects.construction.edit');
    Route::put('/projects/{project}/construction', [ProjectConstructionController::class, 'update'])->name('projects.construction.update');
    Route::post('/projects/{project}/construction/preview', [ProjectConstructionController::class, 'preview'])->name('projects.construction.preview');

    // Soft Cost & Expenses
    Route::get('/projects/{project}/soft-costs', [ProjectSoftCostController::class, 'index'])->name('projects.soft-costs.index');
    Route::get('/projects/{project}/soft-costs/edit', [ProjectSoftCostController::class, 'edit'])->name('projects.soft-costs.edit');
    Route::delete('/projects/{project}/soft-costs/{softCostPlan}', [ProjectSoftCostController::class, 'destroy'])->name('projects.soft-costs.destroy');
    Route::put('/projects/{project}/soft-costs', [ProjectSoftCostController::class, 'update'])->name('projects.soft-costs.update');
    Route::post('/projects/{project}/soft-costs/preview', [ProjectSoftCostController::class, 'preview'])->name('projects.soft-costs.preview');
    Route::get('/projects/{project}/sales-plan', [ProjectSalesPlanController::class, 'index'])->name('projects.sales-plan.index');
    Route::get('/projects/{project}/sales-plan/edit', [ProjectSalesPlanController::class, 'edit'])->name('projects.sales-plan.edit');
    Route::get('/projects/{project}/sales-plan/schedule', [ProjectSalesPlanController::class, 'schedule'])->name('projects.sales-plan.schedule');
    Route::get('/projects/{project}/sales-plan/collections', [ProjectSalesPlanController::class, 'collections'])->name('projects.sales-plan.collections');
    Route::get('/projects/{project}/sales-plan/excel/{report}', [ProjectSalesPlanController::class, 'excel'])->name('projects.sales-plan.excel');
    Route::delete('/projects/{project}/sales-plan/{salesPlan}', [ProjectSalesPlanController::class, 'destroy'])->name('projects.sales-plan.destroy');
    Route::delete('/projects/{project}/rent-plan/{rentPlan}', [ProjectRentPlanController::class, 'destroy'])->name('projects.rent-plan.destroy');
    Route::put('/projects/{project}/sales-plan', [ProjectSalesPlanController::class, 'update'])->name('projects.sales-plan.update');
    Route::post('/projects/{project}/sales-plan/preview', [ProjectSalesPlanController::class, 'preview'])->name('projects.sales-plan.preview');

    // ── Rent Plan — the units that are neither sold nor handed to the landowner ──
    Route::get('/projects/{project}/rent-plan', [ProjectRentPlanController::class, 'index'])->name('projects.rent-plan.index');
    Route::get('/projects/{project}/rent-plan/edit', [ProjectRentPlanController::class, 'edit'])->name('projects.rent-plan.edit');
    Route::get('/projects/{project}/rent-plan/schedule', [ProjectRentPlanController::class, 'schedule'])->name('projects.rent-plan.schedule');
    Route::get('/projects/{project}/rent-plan/collections', [ProjectRentPlanController::class, 'collections'])->name('projects.rent-plan.collections');
    Route::get('/projects/{project}/rent-plan/excel/{report}', [ProjectRentPlanController::class, 'excel'])->name('projects.rent-plan.excel');
    Route::put('/projects/{project}/rent-plan', [ProjectRentPlanController::class, 'update'])->name('projects.rent-plan.update');
    Route::post('/projects/{project}/rent-plan/preview', [ProjectRentPlanController::class, 'preview'])->name('projects.rent-plan.preview');

    // ── Funding — the peak need, equity %, loan % and the development loan ──
    Route::get('/projects/{project}/funding', [ProjectFundingController::class, 'edit'])->name('projects.funding.edit');
    Route::put('/projects/{project}/funding', [ProjectFundingController::class, 'update'])->name('projects.funding.update');
    Route::post('/projects/{project}/funding/preview', [ProjectFundingController::class, 'preview'])->name('projects.funding.preview');

    // ── Project Cash Flow — the cash of the whole project (read-only) ──
    Route::get('/projects/{project}/cash-flow', [ProjectCashFlowController::class, 'edit'])->name('projects.cash-flow.edit');
    Route::get('/projects/{project}/results-statement', [ProjectResultsStatementController::class, 'edit'])->name('projects.results-statement.edit');
    Route::get('/projects/{project}/income-statement', [ProjectIncomeStatementController::class, 'edit'])->name('projects.income-statement.edit');
    Route::get('/projects/{project}/balance-sheet', [ProjectBalanceSheetController::class, 'edit'])->name('projects.balance-sheet.edit');
    Route::get('/projects/{project}/valuation', [ProjectValuationController::class, 'edit'])->name('projects.valuation.edit');
    Route::put('/projects/{project}/valuation', [ProjectValuationController::class, 'update'])->name('projects.valuation.update');
    Route::post('/projects/{project}/valuation/preview', [ProjectValuationController::class, 'preview'])->name('projects.valuation.preview');
    // Quick Study: a plot studied in minutes (a small hidden full study behind it)
    Route::get('/quick-studies', [QuickStudyController::class, 'index'])->name('quick-studies.index');
    Route::post('/quick-studies', [QuickStudyController::class, 'store'])->name('quick-studies.store');
    Route::get('/quick-studies/{project}', [QuickStudyController::class, 'edit'])->name('quick-studies.edit');
    Route::put('/quick-studies/{project}', [QuickStudyController::class, 'update'])->name('quick-studies.update');
    Route::get('/quick-studies/{project}/results', [QuickStudyController::class, 'results'])->name('quick-studies.results');
    Route::post('/quick-studies/{project}/target', [QuickStudyController::class, 'target'])->name('quick-studies.target');
    Route::post('/quick-studies/{project}/apply-target', [QuickStudyController::class, 'applyTarget'])->name('quick-studies.apply-target');
    Route::patch('/quick-studies/{project}/name', [QuickStudyController::class, 'rename'])->name('quick-studies.rename');
    Route::delete('/quick-studies/{project}', [QuickStudyController::class, 'destroy'])->name('quick-studies.destroy');

    Route::get('/projects/{project}/dashboard', [ProjectDashboardController::class, 'show'])->name('projects.dashboard.show');
    Route::get('/projects/{project}/reports', [ProjectReportController::class, 'index'])->name('projects.reports.index');
    Route::get('/projects/{project}/reports/excel', [ProjectReportController::class, 'excel'])->name('projects.reports.excel');
    Route::post('/projects/{project}/results-statement/what-if', [ProjectResultsStatementController::class, 'whatIf'])->name('projects.results-statement.what-if');

    // ── Company user management ─────────────────────────────────
    Route::get('/company/users', [CompanyUserController::class, 'index'])->name('company-users.index');
    Route::get('/company/users/create', [CompanyUserController::class, 'create'])->name('company-users.create');
    Route::post('/company/users', [CompanyUserController::class, 'store'])->name('company-users.store');
    Route::get('/company/users/{user}/edit', [CompanyUserController::class, 'edit'])->name('company-users.edit');
    Route::put('/company/users/{user}', [CompanyUserController::class, 'update'])->name('company-users.update');

    // ── Tools — Loan Engine ──────────────────────────────────────
    Route::get('/loan-engine', [LoanEngineController::class, 'index'])->name('loan-engine.index');
    Route::post('/loan-engine/calculate', [LoanEngineController::class, 'calculate'])->name('loan-engine.calculate');
    Route::post('/loan-engine/export', [LoanEngineController::class, 'export'])->name('loan-engine.export');

    // ── Tools — Installment Calculator ───────────────────────────
    Route::get('/installment-calculator', [InstallmentCalculatorController::class, 'index'])->name('installment-calculator.index');
    Route::post('/installment-calculator/calculate', [InstallmentCalculatorController::class, 'calculate'])->name('installment-calculator.calculate');

    // ── Tools — Expense Planner ──────────────────────────────────
    Route::get('/expense-planner', [ExpensePlannerController::class, 'index'])->name('expense-planner.index');
    Route::post('/expense-planner/calculate', [ExpensePlannerController::class, 'calculate'])->name('expense-planner.calculate');

    // ── Tools — Installment Price Test ───────────────────────────
    // Recommends an installment-plan price for a given cash price,
    // saved plan, and inflation/discount rate — see
    // InstallmentPricingEngine.
    Route::get('/price-test', [InstallmentPriceTestController::class, 'index'])->name('price-test.index');
    Route::post('/price-test/calculate', [InstallmentPriceTestController::class, 'calculate'])->name('price-test.calculate');

    // ── Settings — Installment Collection Plans ──────────────────
    // Reusable, named payment-plan templates, defined once and
    // attached to any project's saleable areas later in Phase 3.
    Route::get('/settings/installment-plans', [InstallmentCollectionPlanController::class, 'index'])->name('installment-plans.index');
    Route::get('/settings/installment-plans/create', [InstallmentCollectionPlanController::class, 'create'])->name('installment-plans.create');
    Route::post('/settings/installment-plans', [InstallmentCollectionPlanController::class, 'store'])->name('installment-plans.store');
    Route::post('/settings/installment-plans/preview', [InstallmentCollectionPlanController::class, 'preview'])->name('installment-plans.preview');
    Route::get('/settings/installment-plans/{installmentPlan}/edit', [InstallmentCollectionPlanController::class, 'edit'])->name('installment-plans.edit');
    Route::put('/settings/installment-plans/{installmentPlan}', [InstallmentCollectionPlanController::class, 'update'])->name('installment-plans.update');
    Route::delete('/settings/installment-plans/{installmentPlan}', [InstallmentCollectionPlanController::class, 'destroy'])->name('installment-plans.destroy');

    // ── Settings — Costs & Expenses (Expense Items) ───────────────
    // Cost Centers are fixed (App\Enums\CostCenter) — no category
    // CRUD, just items classified under one of the 5 fixed centers.
    Route::get('/settings/expense-items', [CostsExpensesController::class, 'index'])->name('expense-items.index');
    Route::post('/settings/expense-items', [CostsExpensesController::class, 'store'])->name('expense-items.store');
    Route::put('/settings/expense-items/{item}', [CostsExpensesController::class, 'update'])->name('expense-items.update');
    Route::delete('/settings/expense-items/{item}', [CostsExpensesController::class, 'destroy'])->name('expense-items.destroy');

    // ── Settings — Governmental & Setup Expense Types ─────────────
    Route::get('/settings/governmental-expense-types', [GovernmentalExpenseTypeController::class, 'index'])->name('governmental-expense-types.index');
    Route::post('/settings/governmental-expense-types', [GovernmentalExpenseTypeController::class, 'store'])->name('governmental-expense-types.store');
    Route::put('/settings/governmental-expense-types/{type}', [GovernmentalExpenseTypeController::class, 'update'])->name('governmental-expense-types.update');
    Route::delete('/settings/governmental-expense-types/{type}', [GovernmentalExpenseTypeController::class, 'destroy'])->name('governmental-expense-types.destroy');

    // ── Settings — Construction Activities ──────────────────────────
    Route::get('/settings/construction-activities', [ConstructionActivityController::class, 'index'])->name('construction-activities.index');
    Route::post('/settings/construction-activities', [ConstructionActivityController::class, 'store'])->name('construction-activities.store');
    Route::put('/settings/construction-activities/{activity}', [ConstructionActivityController::class, 'update'])->name('construction-activities.update');
    Route::delete('/settings/construction-activities/{activity}', [ConstructionActivityController::class, 'destroy'])->name('construction-activities.destroy');

    // ── Settings — Service & Common Area types ──────────────────────
    Route::get('/settings/service-types', [ServiceTypeController::class, 'index'])->name('service-types.index');
    Route::post('/settings/service-types', [ServiceTypeController::class, 'store'])->name('service-types.store');
    Route::put('/settings/service-types/{type}', [ServiceTypeController::class, 'update'])->name('service-types.update');
    Route::delete('/settings/service-types/{type}', [ServiceTypeController::class, 'destroy'])->name('service-types.destroy');

    // ── Statistica — price series, entries, compare, forecast ─────
    // The fixed words (compare, template …) come before {series}.
    Route::get('/statistica', [StatisticaController::class, 'index'])->name('statistica.index');
    Route::post('/statistica', [StatisticaController::class, 'store'])->name('statistica.store');
    Route::get('/statistica/compare', [StatisticaController::class, 'compare'])->name('statistica.compare');
    Route::get('/statistica/multivariate-forecast', [StatisticaController::class, 'multivariate'])->name('statistica.multivariate');
    Route::get('/statistica/template', [StatisticaController::class, 'downloadTemplate'])->name('statistica.template');
    Route::get('/statistica/{series}', [StatisticaController::class, 'show'])->name('statistica.show');
    Route::put('/statistica/{series}', [StatisticaController::class, 'update'])->name('statistica.update');
    Route::delete('/statistica/{series}', [StatisticaController::class, 'destroy'])->name('statistica.destroy');
    Route::post('/statistica/{series}/entries', [StatisticaController::class, 'storeEntry'])->name('statistica.entries.store');
    Route::post('/statistica/{series}/entries/bulk-delete', [StatisticaController::class, 'bulkDeleteEntries'])->name('statistica.entries.bulk-delete');
    Route::put('/statistica/{series}/entries/{entry}', [StatisticaController::class, 'updateEntry'])->name('statistica.entries.update');
    Route::delete('/statistica/{series}/entries/{entry}', [StatisticaController::class, 'destroyEntry'])->name('statistica.entries.destroy');
    Route::post('/statistica/{series}/import', [StatisticaController::class, 'importCsv'])->name('statistica.import');

    // ── Settings — Floor Types ──────────────────────────────────────
    Route::get('/settings/floor-types', [FloorTypeController::class, 'index'])->name('floor-types.index');
    Route::post('/settings/floor-types', [FloorTypeController::class, 'store'])->name('floor-types.store');
    Route::put('/settings/floor-types/{type}', [FloorTypeController::class, 'update'])->name('floor-types.update');
    Route::delete('/settings/floor-types/{type}', [FloorTypeController::class, 'destroy'])->name('floor-types.destroy');
    Route::post('/floor-types/quick-create', [FloorTypeController::class, 'storeJson'])->name('floor-types.quick-create');


    // ── Settings — Property Bank ─────────────────────────────────
    // Complete, reusable building templates (List -> Detail flow,
    // same shape as Buildings). Standalone for now — no "clone into
    // project" action yet; that connection is a later, explicit
    // decision once the Quick/Detailed workflow is agreed.
    Route::get('/settings/property-bank', [PropertyBankController::class, 'index'])->name('property-bank.index');
    Route::post('/settings/property-bank', [PropertyBankController::class, 'store'])->name('property-bank.store');
    Route::get('/settings/property-bank/{propertyBank}/edit', [PropertyBankController::class, 'edit'])->name('property-bank.edit');
    Route::put('/settings/property-bank/{propertyBank}', [PropertyBankController::class, 'update'])->name('property-bank.update');
    Route::delete('/settings/property-bank/{propertyBank}', [PropertyBankController::class, 'destroy'])->name('property-bank.destroy');

    // ── Settings — Property Categories & Types ────────────────────
    // Category is fixed (residential/commercial/administrative/
    // medical) — only the Types nested under each are editable here.
    Route::get('/settings/property-types', [PropertyTypeController::class, 'index'])->name('property-types.index');
    Route::post('/settings/property-types', [PropertyTypeController::class, 'store'])->name('property-types.store');
    Route::put('/settings/property-types/{type}', [PropertyTypeController::class, 'update'])->name('property-types.update');
    Route::delete('/settings/property-types/{type}', [PropertyTypeController::class, 'destroy'])->name('property-types.destroy');

    // ── User Preferences ────────────────────────────────────────
    // Called by useAuthStore when theme or locale toggle is used.
    Route::patch('/preferences/theme', function (Request $request) {
        $request->validate([
            'theme' => ['required', 'string', 'in:navy,dark'],
        ]);

        $request->user()->update(['theme' => $request->theme]);

        return back();
    })->name('preferences.theme');

    Route::patch('/preferences/locale', function (Request $request) {
        $request->validate([
            'locale' => ['required', 'string', 'in:en,ar'],
        ]);

        $request->user()->update(['language' => $request->locale]);

        return back();
    })->name('preferences.locale');

});

// ── Auth Routes (kept from scaffold — login, password reset) ────
require __DIR__.'/auth.php';
