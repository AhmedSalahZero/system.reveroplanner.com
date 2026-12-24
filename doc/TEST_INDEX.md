# REVERO: what is tested, and where

One line for each part of the system. The names are files inside `tests`: `Feature/FundingTest` is `tests/Feature/FundingTest.php`, `js/fundingPage` is `tests/js/fundingPage.test.js` and `browser/pwa` is `tests/browser/pwa.spec.js`. How to run them is in `tests/README.md`.
Every test file is in this list. `Unit/TestIndexTest` fails when a file is missing here or a name here has no file.

## Studies
| What | Server | Screen |
|---|---|---|
| Create, edit, delete and copy a study | `Feature/ProjectSaveEditTest`, `Feature/StudyDeletionTest`, `Feature/StudyFixesTest` | `js/projectsIndexAndFormPages` |
| The order of the steps, Save and Next | `Feature/StudyFlowTest` | `js/appLayout`, `js/sharedHelpers` |
| Country, state and city lists, the preview of a payment | `Feature/PreviewsAndLookupsTest` | `js/sharedComponents`, `js/paymentTermsCustomTotal` |
| Land, phases, one land shared between phases | `Feature/ProjectLandModeTest` | `js/landPages`, `js/landModePages` |
| Land Use & Permits | `Feature/ProjectLandUseTest`, `Unit/PermitCheckTest` | `js/landUsePages` |
| Properties, floors, units, uses and areas | `Feature/PropertyFormTest`, `Feature/PropertyUnitCountTest`, `Unit/PropertyMeasuresTest` | `js/buildingsIndexPages`, `js/buildingEditPages`, `js/propertyUtils` |
| Add from the Property Bank and save to it | `Feature/PropertyBankCopyTest`, `Feature/PropertyBankCategoriesTest` | `js/propertiesFromBank`, `js/propertyBankPages` |
| Price Cards | `Feature/PriceCardTest` | `js/priceCardPages` |
| Land Cost: cash, units and a share of the sales | `Feature/LandCostTest`, `Unit/LandCostRulesTest` | `js/landCostPage`, `js/landCostActivities`, `js/landCostUtils` |
| The loan of the land | `Unit/LandLoanTermsTest`, `Unit/LandLoanEngineParamsTest` | `js/landLoanType` |
| Governmental & Setup Expenses | `Feature/SetupExpensesTest` | `js/setupExpensePages` |
| Sales Plan | `Feature/SalesPlanTest`, `Unit/SalesPlanBuilderTest`, `Unit/SalesPlanEngineTest`, `Unit/SalesPlanAllocatorTest`, `Unit/SalesPlanLaunchTest`, `Unit/SalesPlanCohortsTest` | `js/salesPlanPage`, `js/salesPlanUtils` |
| Rent Plan | `Feature/RentPlanTest`, `Unit/RentPlanEngineTest`, `Unit/RentPlanServiceTest` | `js/rentPlanPage`, `js/rentPlanUtils` |
| The lists and tables of the sales and rent plans | `Feature/PlanPagesTest` | `js/planListPages` |
| Construction | `Feature/ProjectConstructionTest`, `Unit/ConstructionPlanEngineTest`, `Unit/ConstructionServiceTest`, `Unit/ConstructionAllocatorTest` | `js/constructionPage`, `js/constructionUtils` |
| Price Adjustment Factors | `Feature/PriceAdjustmentFactorTest`, `Unit/PriceAdjustmentEngineTest` | `js/priceFactorsPage`, `js/priceFactorsLayout` |
| Soft Costs, and whether a cost belongs to sales or rent | `Feature/ProjectSoftCostTest`, `Feature/SoftCostAppliesToTest`, `Unit/SoftCostEngineTest`, `Unit/SoftCostServiceTest`, `Unit/SoftCostPhaseSeriesTest` | `js/softCostPage`, `js/softCostIndexPage`, `js/softCostUtils` |
| Funding | `Feature/FundingTest`, `Unit/FundingEngineTest` | `js/fundingPage`, `js/fundingUtils` |
| Quick Study | `Feature/QuickStudyTest`, `Unit/QuickStudyBuilderTest`, `Feature/SmallFixesTest` | `js/quickStudyPages`, `js/quickStudyUtils` |

## Results
| What | Server | Screen |
|---|---|---|
| Project Results and What if | `Feature/ResultsStatementTest`, `Unit/WhatIfTest` | `js/resultsStatementPage` |
| Income Statement | `Feature/IncomeStatementTest` | `js/incomeStatementPage` |
| Balance Sheet | `Feature/BalanceSheetTest` | `js/balanceSheetPage` |
| Cash Flow, IRR and payback | `Feature/CashFlowTest`, `Unit/FinanceMathTest` | `js/cashFlowPage` |
| Valuation | `Feature/ValuationTest` | `js/valuationPage` |
| Dashboard | `Feature/DashboardTest`, `Unit/DashboardPayloadTest` | `js/dashboardPage` |
| Reports (Excel) | `Feature/ReportTest`, `Unit/ReportBuilderTest` | `js/reportsPage` |
| Tables and amounts: units, brackets, totals | | `js/financialTable`, `js/financeFormat` |

### The calculations behind them
| What | Server |
|---|---|
| Revenue at delivery and the advances of the customers | `Unit/DeliveryRecognitionEngineTest`, `Unit/PhaseRevenueBuilderTest` |
| Inventory and cost of sales | `Unit/InventoryLedgerTest`, `Feature/StudyServiceTest` |
| The cost of the units given to the landowner | `Unit/FrozenCostAllocatorTest`, `Unit/FrozenCostCalculatorTest` |
| When a cost is paid: cash, plan, loan or typed rows | `Unit/PaymentModeScheduleTest`, `Unit/PaymentModeScheduleLoanTest` |

## Calculators and Statistica
| What | Server | Screen |
|---|---|---|
| Loan Calculator | `Feature/LoanCalculatorEndpointTest`, `Unit/LoanEngineTest`, `Unit/LoanExcelTotalsTest` | `js/loanCalculatorPage` |
| Cost-plus, margin and spreading | `Unit/CalculationEnginesTest` | |
| Installment Calculator, Price Test, Expense Planner | `Feature/SameNumber/CalculatorsTest` | `js/otherCalculatorPages` |
| Statistica: series, forecast | `Feature/StatisticaTest`, `Unit/StatisticaForecastTest` | `js/statisticaPages`, `js/statisticaUtils` |
| Dates and amounts of a file brought into Statistica | `Feature/StatisticaImportDatesTest` | |

## Settings, companies and people
| What | Server | Screen |
|---|---|---|
| Floor, property and governmental expense types, costs and expenses | `Feature/SettingsListsTest` | `js/settingsNameOnlyPages`, `js/settingsListPages` |
| Construction activities and service types | `Feature/ConstructionActivityTest`, `Feature/ServiceTypeTest` | |
| The lists a new company starts with | `Feature/CompanyDefaultsTest` | |
| Installment Plans | `Feature/InstallmentPlanTest` | `js/installmentPlanPages` |
| Companies, subscriptions, users | `Feature/CompanySubscriptionTest`, `Unit/CompanySubscriptionServiceTest`, `Feature/UserRulesTest`, `Feature/CurrentCompanyTest` | `js/companiesAndUsersPages` |
| Deactivate and delete a company | `Feature/CompanyRemovalTest` | |
| Sign in, sign out, codes, forgotten password | `Feature/LoginAndAccessTest`, `Feature/Auth/AuthenticationTest`, `Feature/Auth/EmailVerificationTest`, `Feature/Auth/PasswordConfirmationTest`, `Feature/Auth/PasswordResetTest`, `Feature/Auth/PasswordUpdateTest` | `js/authPages` |
| The language picked before signing in | `Feature/Auth/SignInLanguageTest` | |
| The two emails, in both languages | `Feature/EmailTextTest` | |
| The old profile page is gone | `Feature/ProfileTest` | |

## The numbers of whole studies, worked out outside the system
Each file opens with the study and its sums. The study is saved through the real pages and the statements are compared month by month.

| Study | File |
|---|---|
| Units for sale only, paid by the owners, with and without tax | `Feature/Golden/SaleStudyTest` |
| Units for sale and units for rent | `Feature/Golden/SaleAndRentStudyTest` |
| Land bought by a loan, every loan type | `Feature/Golden/LandLoanTest` |
| Development loan | `Feature/Golden/DevelopmentLoanTest` |
| Two phases, with a landowner who takes money, units and a % of sales | `Feature/Golden/CompoundStudyTest` |
| The contract of the contractor, and every way to share a cost between phases | `Feature/Golden/ConstructionStudyTest` |
| Rent and the value of rented units | `Feature/Golden/RentStudyTest` |
| Terms of the sales plan, and what the units are worth | `Feature/Golden/SalesTermsStudyTest`, `Feature/Golden/UnitValueTest` |
| Quick Study lines and target price | `Feature/Golden/QuickStudyNumbersTest` |
| How the land and the setup expenses are paid | `Feature/Golden/PaymentTermsStudyTest` |
| Expense Planner, forecasts, payments after month 600 | `Feature/Golden/CalculatorNumbersTest` |

## The same number everywhere
| What | Server | Screen |
|---|---|---|
| All 6 Excel sheets, the screens and the server, in every view and both languages | `Feature/SameNumber/ScreenExcelServerTest` | `js/sameNumber` |
| A calculation that exists both on the server and in the page | `Unit/TwinsTest` | `js/twins` |
| Loans against the schedules of another system | `Unit/VeroLoansParityTest` | |
| 300 random loans of every type against a separate calculator | `Unit/LoanIdentityTest` | |
| The sums used in these tests take nothing from the system | `Unit/OracleIsIndependentTest` | |

## Rules that hold in every study
| Rule | File |
|---|---|
| 24 random studies: the balance sheet balances every month, sources = uses, the customers pay the whole contract, every cost typed is paid, loans are repaid | `Feature/Invariants/RandomStudiesTest` |
| Twice the amounts = twice the results, What if = typing the new prices, a copy gives the same statements | `Feature/Invariants/KnownEffectTest` |
| Nothing sold, all rented, one month, 50 years, start in November, leap year, no loan and only a loan, shares of 33.33% | `Feature/Invariants/EdgeStudiesTest` |

## Security
The problems, the limits and the server checklist are in `tests/Feature/Security/README.md`.

| What | File |
|---|---|
| One company never reaches the data of another | `Feature/Security/TenantIsolationTest`, `Feature/Security/AllRoutesCrossCompanyTest`, `Feature/Security/ForeignIdsInBodiesTest` |
| Who may open what | `Feature/Security/RoleRouteMatrixTest`, `Feature/Security/PrivilegeEscalationTest`, `Feature/Security/RouteRulesTest` |
| Sign in and devices | `Feature/Security/AuthHardeningTest`, `Feature/Security/SessionsTest` |
| Hostile text, huge numbers, files | `Feature/Security/InputHandlingTest`, `Feature/Security/InputLimitsTest`, `Feature/Security/HostileTextTest`, `Feature/Security/UploadsTest` |
| Forged requests, headers, settings, the source itself | `Feature/Security/CsrfTest`, `Feature/Security/HeadersAndConfigTest`, `Feature/Security/SourceCodeSecurityTest` |
| Problems that were found and fixed | `Feature/Security/SecurityFindingsTest` |

## Every page of the screens
| What | Server | Screen |
|---|---|---|
| Every page and component compiles, imports have the exact file name, every page has a test | | `js/vueFilesCheck` |
| Every page opens in both languages with what the server really sends | `Feature/PagesForTheScreensTest` | `js/guards/everyPageOpens` |
| A refused save says why, keeps what was typed and is not sent twice | `Feature/RefusalsForTheScreensTest` | `js/guards/saves1`, `js/guards/saves2`, `js/guards/saves3`, `js/guards/saves4` |
| A page that a colleague changed after it was opened | `Feature/OpenedVersionTest` | `js/guards/openedVersion` |
| Something else in the study changed while a page was open, or while a save waited for its turn | `Feature/SavedMeanwhileTest` | `browser/together` |
| Session ended, server error, no connection | `Unit/LiveNumbersSessionTest` | `js/guards/serverProblems` |
| A refused box is called by its name | `Feature/MessagesNameTheBoxTest` | |
| Every box takes typing, every button can be pressed | | `js/everyFieldAndButton` |
| Arabic digits and pasted amounts | | `js/guards/amountBox` |
| Dates in other time zones, a phone set to Arabic | | `js/guards/timeZones`, `js/guards/phoneLanguage` |
| No English on Arabic pages, the same texts in both languages, right to left | `Unit/LanguageFilesTest` | `js/gapFixes`, `js/guards/noEnglishInArabic`, `js/guards/arabicSides`, `js/guards/sourceRules` |
| Windows, names of the boxes, paper, zero without a minus | | `js/screenFixes`, `js/remainingGaps` |
| Card colours and the total card that stays in view | | `js/colourCards`, `js/stickyTotalCard` |

## The real pages in Chrome
| What | File |
|---|---|
| Every page on a computer and a phone, in both languages: no error, nothing cut or covered | `browser/screens` |
| Periods, search, windows, refused and good saves, back, downloads | `browser/actions` |
| Typing a study and reading its profit, a second user, Quick Study to a target price, forgotten password, first sign-in | `browser/journeys` |
| Printing, dark computer, a device in Arabic (Egypt), a wide table on a phone | `browser/conditions` |
| axe, the keyboard only, the mark of the focus | `browser/a11y` |
| Problems that were found on the screens and fixed | `browser/findings` |
| Two people who save, or save and delete, at the same moment | `browser/together` |
| Over https: the back button after signing out, what the device keeps, the installed application | `browser/pwa` |

## Speed, updates and the tests themselves
| What | File |
|---|---|
| Limits of queries, time and memory for a compound of 10 phases over 10 years | `Feature/Performance/BigStudyTest` |
| A result page reads each thing from the database once | `Feature/ResultPagesReadOnceTest` |
| An old database is updated and loses nothing | `Feature/Upkeep/OldDataMigrationTest` |
| A copy has every line, a deletion leaves none, counted over the whole database | `Feature/Upkeep/NothingLeftBehindTest` |
| The tests never touch the real database and never call outside | `Feature/SafetyNetTest` |
| The list of known problems and this index are right | `Unit/KnownIssuesListTest`, `Unit/TestIndexTest` |
| The tools work | `Feature/ExampleTest`, `Unit/ExampleTest` |

A problem that is found and not fixed yet is in `tests/Support/known-issues.php`. Its test shows as incomplete.

## Not tested automatically
- The live server: its https, queue worker, mail and settings (the checklist is in `tests/Feature/Security/README.md`).
- Safari, Firefox and real phones. The browser tests use Chrome on this computer.
- Many visitors at the same time. `browser/together` covers two people.
