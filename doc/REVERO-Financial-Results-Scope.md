# REVERO: Financial Results Scope (Funding, Statements, Valuation, Report)

Prepared for: the business and financial owner (not a coder)
Status: **agreed with the owner on 19/12/2026. Nothing in this file is built yet.**
Rule used: **[Agreed]** decided with the owner. **[Default]** my default, changes in a word. **[Open]** waiting for the owner.

---

## 1. Purpose

Turn the finished steps (Land, Construction, Soft Costs, Sales Plan, Rent Plan) into Funding and the financial statements. REVERO is for **real estate developers, not contractors**.

## 2. Time views **[Agreed]**
- Every report has a switch: **Monthly / Quarterly / Annually**. Annual means **calendar years** (Jan to Dec).
- The engine calculates month by month. Reports group the months: flows are added up, balances show the closing figure of the period.
- The same switch applies to the PDF and Excel exports.

## 3. Accounting rules

### 3.1 Revenue recognition **[Agreed]**
- **Units for sale:** revenue is recognised **when the unit is delivered**, at the full contract value.
  - Until delivery, land, construction, soft cost and capitalised interest accumulate in **Inventory (التكوين السلعي)**.
  - Money collected before delivery is a liability: **customer advances**, not revenue.
  - At delivery: revenue = contract value, cost of sales = the unit's accumulated cost, uncollected instalments become **receivables**, advances are cleared.
  - Instalments collected after delivery reduce receivables.
- **Delivery month of a sold unit [Agreed]:** sale month + **delivery start month** of the unit's payment plan (Settings > Installment Plans). Each sale month therefore has its own delivery month.
- **[Default]** A plan with no delivery tranche delivers at the phase's construction end.
- **[Default]** A unit cannot be delivered before it is built: revenue is recognised at the later of the plan's delivery month and the phase's construction end, with a plain warning.
- **[Default]** The plan's **maintenance** tranche is a deposit held for the buyer: a liability, not revenue. The maintenance % is part of the plan's 100%, so revenue = contract value minus the maintenance part.
- **Rented units [Agreed]:** they are delivered when the rent starts (construction end plus waiting months). At that month their accumulated cost moves from inventory to **Investment Property (rented assets)**. Rent is income as earned. Security deposits are a liability.
- An optional switch "recognise by construction progress" stays available, default off.

### 3.2 Interest during construction **[Agreed, subject to the owner's auditor]**
- Interest on loans used for units under construction is **capitalised into inventory** (or into investment property for rented units) while construction runs (IAS 23, IAS 2, IAS 40).
- Capitalised interest leaves inventory with the unit as part of **cost of sales** at delivery.
- Interest after construction ends, on unsold or rented units, is an **expense**.
- A switch lets the user expense all interest instead.

### 3.3 Frozen (land-owner) units **[Agreed]**
- They bring no revenue.
- Their construction cost is **spread over the m² of the other units in the same phase** (sold and rented together, by saleable m²). Each unit's cost per m² carries its share. **Option A confirmed by the owner 19/12/2026.** The sold part goes to cost of sales at delivery; the rented part stays in the value of the rented property.

### 3.4 Sales commissions **[Agreed]**
- Expensed **when paid**, in the month the Sales Plan pays the agent. Marketing is always expensed.

### 3.5 Tax **[Agreed]**
- Both **corporate tax** (with losses carried forward) and **Zakat**, chosen by country. Standard rates are pre-filled per country; the owner confirms each one.

## 4. The three statements

| Statement | For | Content |
|---|---|---|
| **Project Results Statement** | Owners, investors | Full project life: total contract sales and rent, land, construction, soft costs and expenses, full finance cost, profit and margins, funding structure (sources and uses, equity versus loans), return on equity, equity IRR. |
| **Income Statement** | Accounting | Revenue at delivery, cost of sales, expenses, interest after construction, tax, net profit. |
| **Balance Sheet** | Accounting, lenders | Closing position each period. Must balance every month. |

A **bridge page** explains the profit difference between the Results Statement and the Income Statement (delivery timing and capitalised interest).

### Balance Sheet items **[Agreed]**
- **Assets:** cash, receivables (instalments after delivery), inventory (التكوين السلعي), investment property (rented assets).
- **Liabilities:** loans, payables, customer advances, retention payable, land payable, tax payable, tenants' deposits, maintenance deposits.
- **Equity:** share capital, retained earnings.

## 5. Funding **[Agreed]**
- Equity injections by month, and loans (fixed or variable rate, grace, term) using the existing Loan Engine.
- Equity covers any shortfall first, then loans fill the rest as the user sets them. Interest is solved step by step so the answer is stable.
- Shows: does the funding cover the peak need; loan-to-cost; debt service coverage.
- The land loan from Land Cost joins here.

## 6. Valuation
As in the Valuation Scope document: NPV, IRR, payback on the full cash flow; no terminal value for sold property; rented part valued at exit by cap rate (with plus and minus 1% sensitivity); the study period must reach the last collection.

## 7. Report **[Agreed]**
PDF and Excel, in Arabic and English, monthly, quarterly or annual.

## 8. Build order
0. **Done (19/12/2026):** `DeliveryRecognitionEngine` (revenue at delivery, advances, receivables, maintenance deposit) and `FrozenCostAllocator` (Option A), with tests. Not yet connected to any page.
0b. **Done (19/12/2026):** the Sales Plan now hands over every sale with its payment types and delivery month (`SalesPlanEngine` cohorts); `StudyService::phaseRevenue()` gives revenue, advances and receivables per phase; `FrozenCostCalculator` and `StudyService::frozenCost()` give the land owner's units cost. Service items are not in the frozen cost yet.
0c. **Done (20/12/2026):** `InventoryLedger` (inventory, cost of sales at delivery, investment property from the rent start, capitalised interest as an input) and the delivered share per month in `PhaseRevenueBuilder`. The cost of the units delivered follows their value at today's prices. Fed since (20/12/2026): monthly land schedule (cash, installments, loan, customized; a land loan gives accrued interest), setup expense schedule, soft cost per phase, construction work, in `StudyService::phaseInventory()`. Land-loan interest is capitalised until construction ends, then expensed. Still to feed: interest from the development loans (Funding).
1. **Study Engine:** one monthly calculation joining all steps, with delivery, inventory, advances, receivables and capitalised interest. Proved against the demo HTML on the same inputs.
2. Funding.
3. Project Cash Flow.
4. Project Results Statement.
5. Income Statement.
6. Balance Sheet.
7. Valuation.
8. Reports (PDF, Excel, Arabic, English).

Each step ends with a zip, the exact commands, tests and a live check.

## 9. Known gaps to close on the way
- The land loan is not yet used in any cash flow.
- Rent needs operating costs, vacancy and the cap rate.
- A "Collection follow-up" cost line is needed.
- The study period must reach the last collection month.
- The project needs a country tax setting, discount rate and recognition switch.
- Doc cleanup: Build Flow still lists Construction and Soft Costs as "to build". TEST_INDEX lists tests that no longer exist (Service Area, Manpower).


## Funding (built 20/12/2026)

How the money the project needs is covered. Screen: **Funding** (Results group of the sidebar), route `projects/{project}/funding`.

- **Peak need:** the deepest the project's cumulative cash goes below zero (collections, rent and deposits less land, setup, construction cash, soft cost and expenses), `StudyService::operatingCash()`. The land loan (draw, repayments, interest) is already inside it.
- **Split:** the user chooses **equity %** and **loan %** of the need; amounts show beside them. A warning shows if they are not 100% (gap, or more than needed).
- **Cushion %:** added to the equity, paid in with it and kept in the bank (not spent). Shown on its own line.
- **Loan:** ONE development loan per study, paid out in one amount in the chosen month, with the same terms as the land loan (type, rate, term, interval, grace, step, timing, bank rate changes) through `LoanEngine`.
- **Interest solved step by step:** the loan's interest and repayments before the sales come in raise the need, which raises the loan. `FundingEngine` repeats until the need settles (max 60 rounds; a banner shows if it does not).
- **Cash check:** cash month by month with this funding; any month below zero is listed (`short_months`).
- **Total debt:** development loan balance + land loan balance.
- **Monthly / Quarterly / Annually** switch on the cash table (calendar years): `Utils/funding.js` `groupSeries()`, to be reused by every report.
- **Assumptions (user to confirm):** equity is paid in one injection in the chosen month (default month 0); interest during construction is capitalised only when the loan type adds it to the loan (grace with interest added); repayment follows the loan type's schedule, not a sweep from sales.
- **Not counted yet:** sales commissions, tax, rent running costs, contractor payables, land payable. Interest of the development loan is not yet moved into inventory (next step: Project Cash Flow / Results Statement).


## Project Cash Flow (built 20/12/2026)

Screen: **Project Cash Flow** (Results group), route `projects/{project}/cash-flow`, read-only. Built by `StudyService::cashFlow()` from the same series as Funding.

- **Sections:** cash in (customer instalments, rent, deposits net) / cash out (land at full price, setup, construction, soft cost, expenses) / **project cash flow before financing** / financing (land loan, equity, development loan: received, repaid, interest) / net cash flow / cash at start and end / loans owed.
- **Signs:** money in is +, money out is −. Zero lines are hidden.
- **Monthly / Quarterly / Annually** (calendar years) on the statement: opening cash shows the value at the start of the period, balances at the end, flows add up.
- **Project return:** IRR a year and payback month on the project cash flow before financing (the land loan is taken out, so it is the project's own return).
- **Owners' return:** the owners put in the equity (and cushion) and take out the cash left at the end after all loans are repaid. Unsold units and rented buildings are not valued, so it is understated for a project that keeps rented assets until the **Valuation** (rent terminal value) is built.
- **Check:** net cash flow adds up to the cash in the bank of the Funding (`check_gap` = 0, tested).
- **Not counted yet:** sales commissions, tax, rent running costs, contractor payables, land payable.


### Funding timing — changed 20/12/2026 (equity first, then the loan, month by month)

Earlier build paid all the equity and the whole loan in one month, leaving billions idle in the bank. Now the money is paid in **as it is needed**:

1. Each month, if the cash would fall below the cushion, the **equity** covers the shortfall — until the whole equity (plus cushion) is paid in. It cannot start before "Equity can be paid in from month".
2. Only then does the **loan** start, **month by month** for each shortfall, until the whole loan is drawn. It cannot start before "The loan can be drawn from month".
3. Every monthly draw is a small loan of its own with the chosen type, rate and term, starting in the month it is drawn, so interest and repayments follow the real draws (later draws pay less interest). The loan calculator engine is used for each start month (worked once and scaled).
4. The need is solved round by round because interest and repayments raise it.
5. The cushion is the lowest cash allowed; it is paid in with the first equity.
6. The page shows the months in which equity and the loan are paid in.


## NON-NEGOTIABLE RULE: design quality (agreed 20/12/2026)

Design and CSS are a main reason customers choose REVERO. Every screen, table, chart and report must look premium, not "functional". A step is not finished until its look is finished.

**One table for every statement** — `Components/FinancialTable.vue` (used by Funding and Project Cash Flow, and by every statement still to come: Project Results, Income Statement, Balance Sheet, Valuation):
- accounting numbers: negatives in (brackets), zero as a quiet dash, never "-0", tabular digits;
- **Full / Thousands / Millions** switch, "Auto" by default (millions from 1 billion, thousands from 10 million), remembered per statement;
- section bands that fold, subtotal and total rows that stand out, a **Total** column;
- label column, header and Total column stay in view while the periods scroll; a soft edge shows there is more;
- only the lines that say how the project is doing are coloured (green / red); outflow lines stay neutral so the page is calm;
- English and Arabic (right to left), light and dark theme, print;
- built only from the app's design tokens (`--mrp-*`), so it follows the theme.

**One chart** — `Components/PeriodChart.vue`: bars (signed green/red, or stacked) and lines over the same periods as the table, hover for the numbers.

Rule for new screens: reuse these two components and the `mrp-*` styles; do not hand-draw tables.

**Table height rule (agreed 20/12/2026):** every table shows up to **50 rows** before it scrolls up and down, so the user reads the numbers in comfort and the page scrolls, not the table. One setting, `--mrp-table-rows: 50` in `resources/css/app.css`, drives the shared table (`.mrp-table-scroll`), the financial table and the Statistica forecast table. Table headers are 3.5rem tall with a 4px rule under them. A table scrolls sideways only when there are more periods than fit the screen; the label and Total columns stay in view.

## Step 7 – Project Results Statement (built)

Contract basis, whole project life. Revenue is booked when sold (net of the maintenance deposit), costs when incurred, sales commissions when paid, and the full finance cost (land loan and development loan interest) is charged. Shows gross, operating and net profit with margins, profit on cost, return on equity, equity multiple, equity IRR, project IRR, and a sources-and-uses table that must balance (a warning shows if not). Monthly / Quarterly / Annually switch. Not included yet: tax, rent running costs, and the value of unsold units or rented assets (Valuation step).

## Funding rule (changed, Dec 2026)

The user types only the **loan %** (0 to 100) of the need before the loan, plus the loan terms. The loan is fixed first. The **equity is calculated**: the smallest amount that keeps the cash at or above the cushion every month, so it equals what is left plus the loan's interest (and any repayment due before the sales come in). A funding gap therefore cannot happen. Equity is always paid in first, month by month; the loan is drawn only after the equity is used up. The cushion is a % of the need before the loan, paid in by the owners on top of the equity and kept in the bank.

## What-if on the Project Results Statement (built)

The user types a % change for the **selling prices** and for the **construction cost** (minus allowed, -90 to +500). The server works the whole study out again (collections, commissions, maintenance deposit, soft costs that are a % of construction or of sales, funding need, loan, equity, interest, profit) and the page shows the new results with a Current / What-if / Change table. Nothing is saved; Reset returns to the saved study. It works at the source (`App\Support\WhatIf`, applied to the unit price in `SalesPlanBuilder` and to the construction rate in `ConstructionService::compute`). Rent, land, set-up costs and marketing/general expenses are not changed.

## Step 9 – Income Statement (built)

Accrual basis, month by month, Monthly / Quarterly / Annually.
- **Revenue** when the units are delivered (net of the maintenance deposit) plus rent received.
- **Cost of sales**: the cost of the delivered units released from inventory (land, setup, construction, soft cost and the interest added to them), from the inventory ledger.
- **Expenses**: marketing and general expenses as incurred; sales commissions when paid.
- **Finance cost**: land loan and development loan interest. By default the interest during construction is **added to the cost of the units** (capitalised) and reaches the statement through cost of sales; a switch on the page (`?interest=expense`) charges it as finance cost at once. The development loan interest is shared between the phases by their cost.
- **Tax**: the study's corporate tax rate (Study Info) on the profit so far, an early loss carried forward, no refund. Zakat is not built yet.
- **Bridge** from the Project Results Statement: profit there, less sales not yet delivered, plus the cost of units still held as inventory or rented out, equals the profit before tax here; a warning shows if it does not tie.
- Not counted yet: Zakat, running cost of rented units. Where there is no construction plan, interest is added to the cost for the whole study.

## Step 10 – Balance Sheet (built)

What the project owns, owes and is worth at the end of every month. Built from the Income Statement and the Project Cash Flow, so assets always equal liabilities plus equity (the page checks and warns).

- **Assets:** cash, receivables from customers, inventory (units for sale, at cost, with capitalised interest), investment property (units for rent, at cost), costs paid in advance.
- **Liabilities:** customer advances, deposits held (maintenance), unpaid costs (contractors, land, suppliers), tax payable, development loan, land loan.
- **Equity:** equity paid in, profit kept (after tax).
- Each yearly or quarterly column shows the LAST month's balance; no Total column.
- Same interest switch as the Income Statement.
- Not counted yet: Zakat, running cost of rented units, fair value of investment property (comes with Valuation). Tax is shown as payable because the study does not pay it.

## Step 11 – Valuation (built)

Valuation is for the OWNERS: the free cash flow to equity (FCFE) discounted at the cost of equity. No WACC is used anywhere (decision of the user): the loan, its interest and its repayments are already inside the FCFE, so discounting at the cost of equity alone is correct.

- **FCFE of a month** = the project's cash flow (customers and tenants less land, setup, construction, soft cost, expenses, commission) + land loan and development loan drawn − their interest and repayments − tax (taken out in the month it is charged).
- **Cushion:** paid in by the owners at the start, returned at the end; it costs value because idle money earns nothing.
- **Cash left in the bank is NOT added** at the end: each month's surplus is already counted in its own month.
- **Every collection of sold units is counted**, also those that fall after the study ends (counted in the months they fall; a note says so). 
- **Terminal value:** units for sale only: none. Units kept for rent: net rent of the last 12 months ÷ one cap rate (typed), less the loans still owed at the end. Loans still owed at the end are deducted in the last month even with no rent.
- **Rent running costs:** every soft cost / expense line has "This cost belongs to": units for sale / units for rent / both. Costs for rent, and the rented-area share of those for both (by saleable m² of each phase), reduce the rent. Existing lines default to "both". (The Income Statement is not changed by this choice.)
- **Inputs (saved per study):** cost of equity (default 20%), cap rate (default 9%).
- **Results:** NPV, equity IRR, discounted payback, cash taken out for each 1 put in, the yearly (or quarterly / monthly) table and a chart.
- Discounting is monthly at the yearly rate converted to monthly; month 0 is today.
- Not counted yet: Zakat; the market value of units not sold by the end; deposits held at the end.

### Balance check row (Balance Sheet)
The table ends with a row "Assets = liabilities + equity": a green tick under every period that balances, a red cross under any period where one of its months is out by 1 or more (hover shows the amount). Monthly view pinpoints the exact month.

## Step 12 – Reports: Excel (built)

One Excel file with the whole study, one sheet each: Funding, Project Cash Flow, Project Results, Income Statement, Balance Sheet, Valuation.

- **Choices on the Reports page:** Monthly / Quarterly / Annually (calendar years), English or Arabic (the Arabic file is a right-to-left workbook), and the interest treatment (added to the cost of the units, or charged as finance cost), the same choice as in the Income Statement and the Balance Sheet.
- **Same numbers as the screens:** the file is built from the same figures the screens show. Flows add up inside a period; balances show the end of the period. A Total column is shown on every sheet except the Balance Sheet.
- **Balance Sheet:** under every period a tick (balanced) or a cross (out of balance), so an error is found in its month. A difference under 1 is not an error.
- **Valuation sheet:** the key results (value today, return to the owners, payback, cash taken out for each 1 put in, and the value of units for rent when there is rent) above the yearly rows.
- **Values, not formulas:** the file holds the numbers as calculated by the app. It has no cover sheet.
- **Not in this step:** the PDF report (next) and Zakat (postponed).

## Step 13 – Quick Study (built)

A plot of land studied in minutes, on one page. Egypt template only (EGP).

- **Where:** its own item in the left menu, above **Full Study** (the old "Projects" item). A saved list: a company can keep several quick studies. A quick study never shows in the Full Study list.
- **Inputs (6 steps):** the plot and how the land is paid; up to four uses (residential, commercial, administrative, medical), each with its area, average unit size, price per m², yearly price increase, the share sold in each year of selling and how buyers pay; construction (built-up area or efficiency, cost per m², contingency, yearly increase, timing, how the contractor is paid); fees, soft costs and expenses as one list (government and setup, soft cost, marketing, sales, general; charged as an amount, % of land, per built m², per unit, % of construction, % of sales or monthly; VAT added); funding (loan % of the need, rate, term, cushion %); tax and the cost of equity.
- **Calculate:** builds a small hidden full study from the inputs and opens the results. So the Funding, Project Cash Flow, Project Results and the Valuation are the **same calculations as the Full Study**: the same accounting decisions, the equity-first funding rule with no gap, and FCFE at the cost of equity only (no WACC).
- **Results:** Summary (sales, cost, profit, peak need, value to the owners, IRR, payback, multiple, the funding), Project Cash Flow, Project Results and Valuation, each Monthly / Quarterly / Annually, and the Excel report (four sheets: no Income Statement or Balance Sheet).
- **Not in version 1:** interest on the unpaid land balance; converting a quick study to a full study (skipped on purpose); results that refresh on every keystroke (they refresh when you press Calculate).
- **Sales years** count from the start of selling (year 1 is the first 12 months of selling).

- **What a cost line charges.** A marketing, sales or general line that is a % of sales or of construction follows all the sales or all the construction, whatever its months. A fixed amount is spread evenly over its months (120,000 over 12 months is 10,000 a month). VAT is added to the % lines too: 3% with 14% VAT costs 3.42%.
- **Studies calculated before these rules** keep their old numbers until the next Calculate. The results page and the Excel file say so, and the target price waits for the new Calculate.

### Step 13b – Quick Study: land loan and the target price

- **Land by loan.** The land can be paid in full, by instalments, or by a bank loan. The loan is the same one as the Land Cost page: the seller is paid in full when the loan is drawn (down payment by the owners, the rest by the bank), and the bank is repaid by the app's loan engine. All 10 loan types (annuity, variable, step-up, step-down, with grace) and the payment timing are offered.
- **Price needed for your target.** On the results page the user types a profit target, either a margin on the selling price or a mark-up on the full cost (a mark-up of 25% equals a margin of 20%). The study is calculated again with all prices moved by a % and the % that reaches the target is found (-70% to +300%). The commissions, the marketing % of sales and the loan follow the prices. Nothing is saved while searching. "Apply to all prices" changes the four prices and calculates again. If the target is already met, or cannot be reached by prices alone, the page says so.

### Step 13c – Quick Study: a construction card for each use

- Each use that has an area (residential, commercial, administrative, medical) has its own construction card: built-up area (typed, or saleable area ÷ efficiency), cost per built-up m², contingency, yearly cost increase, start month, months, spending pattern.
- The contractor is paid with the **Full Study's methodology**: a down payment %, balance payments each with a % and the **days** after the work, and a retention % held back and released after a number of months. The payments of each card must add up to 100%.
- Each card becomes one construction plan in the hidden full study, on that use's building (scope "property"), so the Full Study screens, the Project Cash Flow, the Results and the Valuation read it exactly like a Full Study plan.
- A quick study saved before this change is converted: its one plan is shared between the uses by saleable area, and its months of delay become days (1 month = 30 days). The price adjustment by factors (indices) of the Full Study is not offered in Quick Study.

### Step 13d – Quick Study: buyers pay by one of the app's installment plans

- "How buyers pay" is no longer typed. For each use the user **chooses one of the company's installment plans** (Settings > Installment plans), exactly as a Full Study sales plan does. The chosen plan's parts (down payment, reservation, instalments, yearly payments, on delivery, maintenance deposit) are shown under the choice.
- A quick study no longer makes plans of its own. The chosen plan goes straight into the use's sales plan, so the Cash Flow, Results and Valuation collect sold units by the plan's own rules (including collections after the study ends).
- A new quick study starts with the company's first plan on every use. Calculate asks for a plan on every used use, and refuses a plan that belongs to another company. If the company has no plan yet, the page says so and links to the plan creation page.
- Quick studies saved earlier, with typed payment terms, need a plan chosen once before they can be calculated again.


### Step 18 – Full Study Dashboard

- A new **Dashboard** step in the Results group, right after Valuation (Full Study only; a Quick Study has its own results page).
- One page with: a hero band (net profit, value to the owners today, owners' return, cash taken out for each 1 put in, and an overall verdict), eight headline cards with small trend lines, the owners' money, how the project is funded, **health checks** (traffic lights) and six charts over time (sales and collections, cost, cash and loans, profit, funding, cash to the owners).
- Same **Monthly / Quarterly / Annually** switch as the reports (calendar years). Every number comes from the same engines as the reports, so the dashboard never disagrees with them.
- Health checks: cash short in any month, loss or thin margin (< 10%), negative value to the owners, loans left at the end, collections after the study ends, Balance Sheet gaps, and funding not yet saved.
- English and Arabic, light and dark, responsive; shown empty with a link to the Sales Plan until the study has a sales or rent plan.
