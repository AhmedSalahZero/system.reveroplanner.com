# REVERO: Agreed Build Flow

Prepared for: the business and financial owner (not a coder)
Working agreement: business decisions are yours, technical work is mine. Every task ends with a zip (each file in its correct folder), the exact commands to run, a full set of tests, and a check inside the live app.

---

## 1. How we work on every task

1. I confirm understanding and flag any gap before I build.
2. I build the feature, plus full tests in the style of the `tests` folder (PHP and JS).
3. I log in to http://magic-reveroplanner.test/login and check the feature on screen.
4. I send one zip with every file in its folder, and the commands to run, in order (migrate, build, test, optimize).
5. You run `php artisan test` and `npm test` and send me the results. I fix anything that fails.
6. Everything follows the REVERO design and CSS, and works in English and Arabic.

---

## 1b. Design principles (our main selling point)

Design, structure and ease of use come first, on every screen. The rules:
1. **REVERO "Blueprint" design only:** the existing tokens in `app.css` (navy, blue, gold, Inter and Cairo fonts), light and dark themes, English and Arabic with correct right-to-left layout. No new colours or styles invented per page.
2. **One question per card:** each page is a few clear cards, in the order the user thinks. Long forms are split into steps, never one wall of fields.
3. **Progressive disclosure:** the simple choice first, details only when opened. Optional parts (for example a % of sales in Land Cost) are switched on with a clear toggle and stay hidden until needed.
4. **Plain words:** business language, no technical terms. Every field has a short helper line where a mistake is costly.
5. **Live feedback:** a result panel updates as the user types (totals, per m², warnings). The user always sees what a change does.
6. **Guided, not blocking:** warnings in plain language say what is missing and where to fix it, with a button that takes the user there. A step shows a green dot when complete.
7. **Same pattern everywhere:** the same card, table, toggle, chip and empty-state components on every page, so the app feels like one product.
8. **Works on a phone** as well as a desktop, and is checked in both languages before delivery.
9. **Every new screen is checked in the live app** (screenshots in both themes and both languages) before I send it.

---

## 2. Target order of a study (sidebar)

| # | Step | Status |
|---|---|---|
| 1 | Study Info | Built |
| 2 | Land & Setup (land area, phases, how the land is divided between phases). **No cost, no payment terms.** | **Done (area only)** |
| 3 | Land Use & Permits | Built |
| 4 | Service Areas (m² only). The money parts move later, see section 3.6 | To split |
| 5 | Properties (per phase) | Built |
| 6 | **Land Cost** | **Done** (543 PHP and 858 JS tests pass) |
| 7 | Governmental & Setup Expenses | Built. **Names list added per company (Done)**; % of land amount to adjust, see section 3.7 |
| 8 | Price Cards | Built (shows frozen and available units) |
| 9 | Sales Plan (by selling phase; several sales plans per phase; 3 pricing modes) | **Built** (each phase can hold up to 12 sales plans, each with its own categories and properties, start (by date or by construction %, with optional wait), pricing mode, prices, pace, payment plan and agent; one unit type can be split between plans; units no plan sells are kept for rent; construction link comes with the Construction step) |
| 10 | Construction (includes the Common & Service Areas items and their cost) | To build |
| 11 | Soft Expenses | To build |
| 12 | Other Expenses | To build |
| 13 | Funding (equity and loans) | To build |
| 14 | Results (summary, by phase, unit economics, cash flow) | To build |
| 15 | Sensitivity | To build |
| 16 | Scenarios | To build |
| 17 | Dashboard | To build |
| 18 | Quick Study (a fast front door to the full engine) | To build |

---

## 3. Task 1: Land Cost (first, before anything else)

### 3.1 The gap
Today the app treats land as money only: a land price and payment terms on the Land & Setup page. In reality land can be bought:
- **for money** (a price and payment terms),
- **against units** (the owner receives specific units, which become frozen and leave the sales inventory),
- **as a % of sales** (the owner receives a share of the sales), or
- **a mix** of the three.

### 3.2 What changes
- **Land & Setup** keeps only: land area, the phases, and how the land is divided between phases (by %). It has no cost and no payment terms.
- A new step **Land Cost** comes after Properties and right before Governmental & Setup Expenses.

### 3.3 The Land Cost page
It is organised by phase (or the whole land, depending on the land mode already chosen). Each part is optional and they can be combined:

1. **Cash part:** an amount, plus payment terms (cash, installments, customised, loan, using the existing payment-terms picker).
2. **Frozen units part:** the user picks the phase, the property and the unit type, and enters a count. A row can be added for each choice. These units leave the sales inventory.
3. **% of sales part:** the user picks which phase or phases the % is taken from, and the %.

For the whole-land mode, the cash part is split between phases by the land share already set. The user can change the basis: land area, built-up area, saleable area, equal, or manual %.

### 3.3b How the frozen units are priced (agreed)
The land cost of the frozen units is their **construction cost**, because that is what the company really pays for the land. It is **not** their sale price.
- The cost is the direct construction cost of those units, including contingency and price adjustment. It follows the construction timing, so there is no separate cash payment.
- It is a **relabelling** of construction cost that is already in the study, so it is never counted twice. The units bring no sales revenue.
- The Results show: land cost = cash + construction cost of the frozen units + % of sales.
- **Common and service items (agreed):** the frozen units also carry their share of the clubhouse, gates and other service items, like any sold unit.
- Optional information line: what those units would sell for, for negotiation and lenders. Not part of the cost (not built yet).

### 3.4 When the land cost is calculated
The land cost of a phase is **not** a typed number when frozen units or % of sales are used. It is calculated after:
1. sales (what the units sell for, so the frozen units can be valued, and the sales the % applies to), and
2. construction (the frozen units are still built by the developer, so their construction cost must be counted first).

The Land Cost page shows what is known now (the cash part, unit counts and areas). The value of the frozen and % parts appears once Sales and Construction exist. It is shown as "calculated in Results".

### 3.5 Existing data
The land price and payment terms already saved in studies move automatically into the **cash part** of the new page. Nothing is lost, including your test project (500,000,000).

### 3.6 Service & Common Areas (agreed: split into m² and money)
Today the page mixes three things. It is split like this:
- **Stays early (step 4, Service Areas):** the service land in m² (roads, green areas, clubhouse land) and which activity it is taken from. It needs no money and it decides how much land is left for the sold activities.
- **Moves later, to Results:** the **service land cost**, shared between the sold activities by land area, BUA, saleable area, equally, or (after the Sales Plan) by sales value. It can only be known after Land Cost is calculated.
- **Moves later, to Construction (step 10):** the **service item costs** (clubhouse, gates, landscape and so on). They get a start month, duration and spending curve, and they follow the price adjustment factors like any other construction cost.
- **Result for the user:** the cost per m² of each property includes its share of service land and service items.
- **Existing data:** the test project's items (Central Clubhouse 8,000,000, Main Gate 10,000,000) move into Construction with no data lost.

### 3.7 Governmental & Setup Expenses
Some lines are a **% of the land amount**. Proposal: the % applies to the **total land value** (cash plus the value of frozen units plus the % of sales part). Until that is calculated, the user can type a manual amount.

### 3.8 Tests and changes to existing tests
Existing land tests (`ProjectLandModeTest`, `ProjectSaveEditTest`, `landPages`, `landModePages`, `serviceAreasPages`, `setupExpensePages`) are updated. New tests cover each of the three parts, the mix, the whole-land split, and the move of existing data.

---

## 4. Task 2: Governmental & Setup Expenses list and Construction Activities (seeded per company) — DONE

**Status: Done.** Every company (new and existing) now has these lists. A name the company deleted is never put back. New page: Settings › Construction Activities. The exact 11 governmental names added:
1. Land registration & notarisation
2. Real estate transaction tax
3. Building permit & licences
4. Municipality permit
5. Drawings & plans approval
6. Utility connections
7. Water meter
8. Electricity meter
9. Unit separation & occupancy certificate
10. Off-plan sale registration setup
11. Off-plan sale registration

**Governmental & Setup Expenses (names only).** Added to every new company, and to the existing one if missing. Editable by the user. Only governmental items go here:
- Egypt: Land registration & notarisation, Building permit & licences, Utility connections.
- Saudi Arabia: Real estate transaction tax, Drawings & plans, Municipality permit, Water meter, Electricity meter, Unit separation & occupancy, Off-plan registration setup, Off-plan registration.

Marketing, legal and consultant lines go to Soft Expenses and Other Expenses, not here.

**Construction Activities.** Added to every new company, and to the existing one. Editable (rename, add, remove, reorder). The starting list is the HTML's seven: Site works & infrastructure, Structure, Masonry, Finishing, MEP, Landscape, Other.

---

## 5. Task 3: Statistica (price indices) — DONE

**Status: Done** (Settings › Statistica): price series with dated values, type or import (CSV / Excel, with a downloadable template), chart with date ranges, growth (period to period and year on year), trend forecast with likely range, compare several series (optionally as an index of 100), and a forecast with influencing series. Only the company admin changes data; everyone in the company can look.

- Full port of the feature built in the previous app: series, dated entries, CSV import, charts, compare, multivariate forecast.
- REVERO design and CSS, English and Arabic, data owned by the company.
- Placed in the Settings group of the sidebar.
- **Prices that drive the study are the manual entries only.** The auto-generated forecast is never connected to construction cost.
- **Agreed:** only the prices the user enters by hand are used. A month with no entry keeps the last entered price (no straight-line guessing), and after the last entry it stays flat.

---

## 6. Task 4: Price Adjustment Factors (company level)

- **Factors are materials, fuel and foreign currency only. No labour.**
- Each factor has: name, unit, **base price**, **base date**, **tolerance (±%)**, and a link to its Statistica series.
- A friendly form, with a small chart per factor showing the price line, the base price and the tolerance band.
- **The rule:** for each activity with the adjustment toggle on, the adjustment is
  `activity cost × weight × (price now − base price) ÷ base price`.
  - The **weight** is the share of that activity's cost that follows the factor (for example cement 15%, steel 45% on reinforced concrete). The total of the weights stays below 100%.
  - The adjustment starts from the date the price leaves base ± tolerance.
  - **Tolerance mode (agreed):** the official formula is used: `adjustment = value of the work at contract prices × weight × (index now − index at base date) ÷ index at base date`. Once the price is outside the band, the **full change from the base price counts**. No "only the part above" mode.
  - **No labour in any factor.** Factors are materials and foreign currencies (and fuel, as agreed earlier; tell me if fuel should go).
- Where an activity follows a factor and also has a general yearly inflation %, the linked share follows the factor and only the rest follows general inflation, to avoid counting the same rise twice.
- The worked examples in the Egyptian price-change guide (Law 191/2008, Decree 347/2010) become automatic tests. For example, 100 m3 at 200 EGP, 40% cement, index 162.1 to 179.4 = 853.79 EGP.
- Optional later: an "Egyptian public-works rules" preset (settlement every 3 months, start after 6 months, advance-payment exclusion).

---

## 7. Task 5: Construction step

**Link from the Sales Plan:** a phase can start selling when construction reaches a % of that phase's total construction cost (7 activities), plus an optional waiting period in months. Until this step exists the Sales Plan uses a typed stand-in and flags `launch_pending`; `SalesPlanService::compute(..., ?int $constructionMonth)` receives the real month later.

**Flow for the user**
1. Choose a **phase**, or all phases.
2. If a single phase: choose a **property**, or all properties.
3. Choose the **construction activity** and enter its cost (rate, months, curve, contingency, retention, payment terms).
4. Optionally switch on **price adjustment** for the activity and set the weights per factor.

**Allocation rules**
- **All phases:** the cost is allocated to phases by a base chosen by the user (built-up area, saleable area, land area, units, sales value or manual %).
- **All properties:** the cost is allocated by **BUA per property**, so the app shows the cost per m² and the profitability per m² for each property.

The screen shows, per activity, a monthly cost schedule and a clear message of what the price adjustment adds.

---

## 8. Task 6 onward

| Task | Scope in short |
|---|---|
| Sales Plan | Several sales plans per phase (each with its own scope, start, mode, prices, pace, payment plan, agent). Prices from Price Cards (green) or typed (blue). Yearly or S-curve selling, price increase, payment plans, frozen and rented units, collections. |
| Study Engine | One monthly calculation that reads every step. Proved against the HTML on the same inputs. |
| Soft Expenses | Design, supervision, permits, fee lines (VAT, payment terms). |
| Other Expenses | Marketing, sales, G&A, manpower, fixed assets, reusing the existing settings and the expense schedule engine. |
| Funding | Equity and loans, using the existing loan engine. Interest during construction. |
| Results | Summary, by phase, unit economics, cash flow, income statement, DCF (NPV, IRR, payback). |
| Quick Study | Fast front door that builds a full study behind the scenes. |
| Sensitivity | Price, cost and delay changes, and the price needed for a target. |
| Scenarios | Saved, named scenarios with a side-by-side comparison. |
| Dashboard | Key numbers and charts for a study. |

Improvements to carry over from the HTML while porting: capitalise interest during construction, show unit economics as an open allocation (not a plug), add lender checks (debt service coverage, loan-to-cost), and add a warning when the sales pace looks unrealistic.

---

## 9. Decisions

**Agreed**
- Construction cost is by **activity** and by **phase**, with an allocation base, and then by property by BUA.
- Activities and the governmental list are **editable and seeded per company**.
- Price Adjustment Factors: **materials, fuel, foreign currency only**.
- Future prices come from **manual entries only**.
- Land cost is redesigned **first**.
- Service & Common Areas is **split**: m² stays early, the money parts move to Results (land cost share) and Construction (item costs).
- Design, structure and ease of use come first (section 1b).

- Frozen units carry their share of common and service items.
- Tolerance: official formula, full change once breached. No labour. Prices between manual entries: the user's manual input only (last entered price holds).
- Done: Land & Setup (area only) and Land Cost (cash, units, share of sales), with all tests passing.

**Still to confirm**
1. Governmental names list (section 4): the 11 names are in; tell me if any should be added or removed.
2. Land Cost: the **% of sales** is taken on the **cash collected** (HTML default) or on the **sales value**.
3. Service & Common Areas (section 3.6) and the % of land amount (section 3.7) proposals.
