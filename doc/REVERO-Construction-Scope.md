# REVERO: Construction Step, Scope Document

Prepared for: the business and financial owner (not a coder)
Status: **all questions answered. Nothing in this file is built yet. Waiting for your "go".**
Rule used in this file: **[Agreed]** was decided with you in an earlier chat or in the Build Flow. **[Proposed]** is my suggestion and needs your yes or no. **[Open]** is a question only you can answer.

---

## 1. Purpose

The Construction step turns the buildings we described in Properties into a monthly construction cost for each phase, then each property, then each m². It must also feed five other parts of the study:

| Feeds | What it takes from Construction |
|---|---|
| **Sales Plan** | The month a phase reaches X% of its construction cost, for sales that launch "by construction progress". |
| **Land Cost** | The construction cost of frozen units (units given to the land owner), because that is the real cost of that part of the land. |
| **Price Cards** | The cost per m² shown beside each unit type, to compare with the selling price. |
| **Funding** | The monthly cash that must be paid, so the loan and the interest during construction can be sized. |
| **Results** | Cost per phase and per property, profit per m², and the price-adjustment effect. |

---

## 2. Where Construction sits

Study order: Study Info, Land & Setup, Land Use & Permits, Service Areas, Properties, Land Cost, Governmental & Setup Expenses, Price Cards, Sales Plan, **Construction (this step)**, Soft Expenses, Other Expenses, Funding, Results.

Construction is built after the Sales Plan, because the Sales Plan already exists and only needs a month from Construction. **[Proposed]** Construction must also work with no Sales Plan, and the Sales Plan must work with no Construction. The typed stand-in stays until a Construction cost exists.

---

## 3. What a user does (flow) **[Agreed]**

1. Choose a **phase**, or **all phases**.
2. If one phase: choose a **property**, or **all properties**.
3. Choose the **construction activity** and enter its cost.
4. Optionally switch on **price adjustment** for that activity and set the weight of each factor.

The screen shows, for each activity, a **monthly cost schedule** and a plain message of what the price adjustment adds.

**[Proposed] Layout (design is our main selling point):**
- One card per phase, in the same chip style as the Sales Plan. A summary strip at the top: total construction cost, cost per m² of built area, and the price-adjustment effect.
- Inside a phase, one row per activity, collapsed by default. The row shows name, total, start, duration. Opening a row shows the details.
- A "Whole project" total card and a small chart of the monthly cost (all phases), placed at the end, with an expand button. Same rule as the Sales Plan: no tiny charts.
- No grey text for anything to be read. Dropdowns use the `mrp-input mrp-select` classes. It must work on a phone and in Arabic (right to left).

---

## 4. Construction activities

### 4.1 The list **[Agreed]**
The company list is in Settings › Construction Activities. It is seeded and editable: Site works & infrastructure, Structure, Masonry, Finishing, MEP, Landscape, Other. The user can rename, add, remove and reorder. **These 7 activities are also what the "construction %" for the Sales Plan launch is measured on.**

### 4.2 What one activity line holds
Taken from your HTML study app, adapted to phases:

| Field | Meaning |
|---|---|
| Activity | From the company list in Settings. |
| **Sub-activity (optional label)** | A name the user types, for example *Mas-Sub-1*. See below. |
| Scope | The phase and property it applies to (see section 5). |
| **How the cost is entered** | **[Agreed]** Three ways: **cost per built m²** (HTML default), a **lump sum**, or **cost per unit**. The default is cost per built m² × the built-up area (BUA) of the scope. |
| Contingency % | An allowance added on top of the cost. |
| Cost inflation % per year | General yearly rise of the cost, from the start month of the activity. |
| Start | Months after the study start. |
| Duration | In months. |
| Spending curve | S-curve, even, front-loaded or back-loaded (the engine already supports these). |
| Retention (optional row in the payment terms pop-up) | A % held back, with a **release month counted in months from the END of this plan's construction** (for example 12 = twelve months after the last construction month). |
| Contractor payment terms | Advance, progress billing, and so on. See section 4.4. |
| Price adjustment | On or off, with weights per factor (section 6). |

**[Agreed] Many construction plans, each with an optional sub-activity label.**
- A study can have **as many construction plans as the user needs**.
- To create a plan, the user chooses an **activity** from the Settings list (for example Masonry). Then there is a field **Sub-activity**, where the user can type a name (for example *Mas-Sub-1*). The field is optional.
- A sub-activity is **not** a breakdown inside one plan. It is only a **name that tells two plans of the same activity apart**. To cost a second part of Masonry, the user creates **another Masonry plan** with another sub-activity name (for example *Mas-Sub-2*).
- **Every plan is complete on its own:** its own scope (phase and property), cost, start, duration, spending pattern, contingency, inflation, payment terms, retention and price adjustment. Nothing is shared between plans.
- Reports show cost by **activity** (all plans of that activity added together), with the sub-activity names visible when the user opens the activity.
- The sales launch % (section 9) measures all plans together.
- **Overlap warning [Agreed]:** if two plans have the **same activity, the same sub-activity name (or both blank) and the same scope**, the app shows a warning ("These two plans look the same"). The user can still save.


### 4.3 How a monthly cost is worked out **[Proposed]**
For one activity line:

1. Base cost = rate × built area (or the lump sum, or rate × units).
2. Add contingency: base × (1 + contingency %).
3. Spread over the duration by the chosen curve (the existing S-curve engine).
4. Apply cost inflation per month from the study start, on the spread amount.
5. Apply price adjustment (section 6) on the same spread amount.
6. Split into "work done" per month, then into cash paid per month using the payment terms and retention.

Two numbers are shown separately, because the lenders and the sales plan need both: **cost incurred** (work done) and **cash paid** (after advance and retention).

### 4.4 Payment to the contractor
**[Agreed, your design]** Payment terms open in a **pop-up** with three kinds of row:

| Row | Behaviour | Example on a 10,000,000 construction cost |
|---|---|---|
| **Down payment from total** (fixed row, always there) | A % of the whole cost, paid at month 0 of the construction. | 20% = 2,000,000 at month 0 |
| **Balance rate 1** (repeater row) | A % of the whole cost, paid a number of days after delivery. | 40% = 4,000,000, 30 days after delivery |
| **Balance rate 2** (repeater row) | Same, the user can add as many balance rates as needed. | 40% = 4,000,000, 60 days after delivery |

- The down payment plus all balance rates must add up to **100%**. The pop-up shows the running total and the amount in money for each row, and does not allow saving at anything other than 100%.
- **[Agreed] Retention** is one more optional row in the same pop-up: a % held back, and a **release month counted as months from the end of construction** of that plan. It uses the same pop-up and needs no extra screen.
- **[Agreed] Default rows:** the company sets default payment rows in Settings (starting: 20% down payment, 40% at 30 days, 40% at 60 days). Each plan starts with them, and the user can change them in the plan's pop-up.
- **[Agreed] VAT is skipped for now.** If VAT were added on construction cost, selling prices would need VAT too, so both are left out together. It can be added later as one separate piece.
- **[Agreed] What "delivery" means:** the **monthly work delivered**. Each month's work value comes from the activity's **spending pattern** (even, S-curve, front-loaded or back-loaded). So the cash of the balance rates **follows the pattern**: with an S-curve, little is paid early, the most in the middle months, and little at the end. Balance Rate 1 pays its % of each month's work 30 days later, Balance Rate 2 pays its % of each month's work 60 days later. The down payment is paid once at month 0 on the whole cost.

---

## 5. Allocation rules **[Agreed]**

A cost can be typed for a phase, for a property, or for the whole project. The app must always end with a cost per phase and a cost per property.

| Typed for | Then allocated to | By |
|---|---|---|
| **All phases** | Each phase | A base the user chooses: built-up area, saleable area, land area, units, sales value, or manual %. |
| **One phase, all properties** | Each property in the phase | **Built-up area (BUA) of the property.** |
| **One phase, one property** | That property only | Direct. |

Result for the user: **cost per m² and profit per m² for each property**.

**[Proposed] details**
- Property cost is then spread to each unit type by BUA of the unit type's floors, so Price Cards can show a cost per m².
- Basements, roofs and service floors count in BUA. The "BUA" used is the same BUA the Properties page already calculates (floor cards × count × buildings). This must multiply floors correctly. The bug we found today (units counted only once per floor card) must not repeat here, so a test is written on a repeating floor.
- Sales value is the units × their area × their price per m². The price is the one typed in the Sales Plan, or the Price Card when nothing is typed. It does not need a Sales Plan.
- The landowner's units count here like any other unit, because they are built too. The same in Soft Costs, except for a cost that is a % of sales or of collections: nothing is sold from those units.
- Units without any price take no part of the cost, and the page names their phases.
- A plan that sells units without a price is named too. Those units count at the average price of the other plans that sell the same type.
- A phase that takes no part of the cost for this reason is still built by that plan: its sales and rent wait for the plan's months.
- If a base is zero (for example, sales value before any price is saved), the app shows a warning and falls back to built-up area. It never divides by zero.

---

## 6. Price Adjustment Factors (company level) **[Agreed]**

### 6.1 What a factor is
- **[Agreed] Fuel stays.** Also, **any price series the user adds in Statistica can be used as a factor**, not only a fixed list of materials. The factor keeps its own base price, base date and tolerance. **[Agreed]** No wage index is used in Egypt, so there is no special rule for labour, and no note.
- Each factor has: name, unit, **base price**, **base date**, **tolerance (±%)**, and a link to its **Statistica** series.
- A friendly form, with a small chart per factor showing the price line, the base price and the tolerance band.

### 6.2 The rule
For an activity with the adjustment switched on:

`adjustment = work value at contract prices × weight × (price now − base price) ÷ base price`

- **Weight** = the share of that activity's cost that follows the factor (for example cement 15%, steel 45% on reinforced concrete). The weights of one activity add up to **less than 100%**.
- The adjustment **starts when the price leaves base ± tolerance**. Once outside the band, the **full change from the base price counts**. There is no "only the part above the band" mode.
- If an activity also has a general yearly inflation %, the share linked to a factor follows the factor and **only the remaining share follows general inflation**, so the same rise is never counted twice.

### 6.3 Where prices come from **[Agreed]**
- Only prices the user **types by hand** in Statistica are used. The auto-forecast is never connected to construction cost.
- A month with no entry keeps the **last entered price**. After the last entry the price stays **flat**. No straight-line guessing.

### 6.4 Test case from the official rules
From the Egyptian price-change guide (Law 191/2008, Decree 347/2010): 100 m³ at 200 EGP, 40% cement, index 162.1 to 179.4 gives **853.79 EGP**. I checked the arithmetic: 20,000 × 0.40 × (179.4 − 162.1) ÷ 162.1 = 853.79. This becomes an automatic test, together with a tolerance test just inside and just outside the band.

### 6.5 Later, optional
An "Egyptian public-works rules" preset: settlement every 3 months, start after 6 months, advance-payment exclusion.

### 6.6 Project status **[Agreed]**
Each study gets a status label: **Draft, Running or Closed**. Price updates (cement, steel, fuel and any Statistica factor) reprice **only Running studies**. A Closed study never changes its numbers. **Anyone with access to the study can change the status, in any direction, for now** (permissions can be added later). It is built as its own small task **before** price adjustment goes live.

---

## 7. Service & Common Areas items **[Agreed]**

- The m² of service land stays early, in Service Areas.
- The **item costs** (clubhouse, gates, landscape and so on) move into Construction. Each item gets a start month, duration and spending curve, and follows the price adjustment factors like any other cost.
- Existing test data moves across with no data lost (in the earlier test project: Central Clubhouse 8,000,000 and Main Gate 10,000,000).
- The service land cost is shared between sold activities in Results (not here).
- **Result for the user:** the cost per m² of each property includes its share of service land and service items.

**[Agreed] sharing basis for service items:** built-up area by default, with the same choices as section 5. Items can be charged to one phase or to all phases.

---

## 8. Frozen units (land paid in units) **[Agreed]**

- The land cost of frozen units is their **construction cost**, because that is what the company really pays for the land. It is not their sale price.
- The cost is the direct construction cost of those units, including contingency and price adjustment. It follows the construction timing, so there is **no separate cash payment**.
- It is a **relabelling** of cost already in the study, so it is **never counted twice**. The units bring no sales revenue.
- Land cost in Results = cash + construction cost of frozen units + % of sales.
- Frozen units also carry their share of common and service items, like any sold unit. **This part is not implemented yet and must be part of this step.**
- Optional information line: what those units would sell for, for negotiation and lenders. Not part of the cost.

---

## 9. The link to the Sales Plan **[Agreed]**

- A phase can start selling when construction reaches a **% of that phase's total construction cost** (the 7 activities), plus an optional waiting period in months.
- Today the Sales Plan uses a typed stand-in and flags `launch_pending`. When Construction exists, `SalesPlanService::compute(..., ?int $constructionMonth)` receives the real month.
- **[Agreed]** The % is read from the **cumulative cost incurred** (work done, not cash paid and not including retention release). A phase with no Construction yet keeps the stand-in and shows the "launch pending" notice, with a button to Construction.
- If the user changes the construction duration, the sales launch month moves with it. The Sales Plan screen should say so in plain words ("Launch moved to month 14 because construction changed").
- **[Open]** For a phase with several sales plans, each plan can have its own launch %. Construction gives one cost curve per phase, and each plan reads it separately.

---

## 10. What Construction hands to other steps

| Output | Used by |
|---|---|
| Monthly cost incurred and cash paid, per activity, property, phase | Study Engine, Funding, Results |
| Cumulative % complete per phase | Sales Plan |
| Cost per m² per property and per unit type | Price Cards, Results (unit economics) |
| Construction cost of frozen units | Land Cost |
| Price adjustment effect, per activity and per factor | Results |
| Retention held and released | Study Engine (cash) |

All values are **derived, not stored** (same principle as the rest of the app), except the user's own inputs.

---

## 11. Validations and warnings (plain words, with a fix button)

- A phase has buildings but **no construction cost at all**: "Phase 1 has no construction cost yet", with a button to add it.
- An activity's weights add up to 100% or more.
- A factor has no base price, no base date, or no Statistica prices.
- Start plus duration goes beyond the study length.
- Cost per m² looks unrealistic against the Price Card cost assumption (for example, more than 30% apart). Information only.
- A property or unit type has **no allocation base** (BUA is zero).
- Sales launch by construction % is chosen but no Construction exists.
- Two construction plans look the same (same activity, sub-activity name and scope). Warning only, saving is allowed.
- Payment rows do not add up to 100%. This one blocks saving in the pop-up.

---

## 12. Tests (written after building, same style as the `tests` folder)

**PHP**
- Spending curve totals equal the base cost, for each curve.
- Contingency, inflation and retention, one case each, with a hand-calculated result.
- The official price-adjustment example (853.79) and the tolerance inside/outside cases.
- Factor share versus general inflation: no double count.
- Allocation by each base, and the zero-base fallback.
- BUA allocation with repeating floors and several buildings (the bug we fixed today).
- Frozen units: cost is moved, never added twice.
- The month handed to the Sales Plan, for several % and wait values.
- Tenant safety: one company can never read or change another company's lines or factors.

**JS (Vitest)**
- Every screen state: empty, one activity, several, all phases, one property.
- Every `t('...')` text exists in Arabic. Page checked at phone width.

**Live check:** I build the Nile Gardens study through Construction, change a Statistica price, and show the adjustment moving the cost and the sales launch.

---

## 13. Build order **[Proposed]**

1. Database and engines: activity lines, factors, schedule, allocation. Tests first on the pure calculation.
2. Settings: Price Adjustment Factors page (company level) with the factor chart.
3. Construction page: phases, properties, activities, monthly schedule.
4. Service items move into Construction.
5. Link into Sales Plan, Land Cost (frozen units) and Price Cards.
6. Project status (Draft/Running/Closed) and the "running projects only" rule.

Each step ends with a zip, the exact commands, tests, and a live check, as agreed.

---

## 14. Decisions log (all answered)

1. Sub-activity: an optional **name on a plan**. Each plan is complete on its own. **Agreed.**
2. Payment terms pop-up with a fixed down payment row and repeating balance rates. "Delivery" = monthly work delivered, following the spending pattern. Company default rows (20% / 40% at 30 days / 40% at 60 days), changeable per plan. **Agreed.**
3. Cost entry: cost per built m², lump sum, cost per unit. **Agreed.**
4. Project status: anyone can change it for now. **Agreed.**
5. Fuel kept. Any Statistica series can be a factor. No wage rule. **Agreed.**
6. Launch % reads cost incurred. **Agreed.**
7. Service items shared by built-up area by default. **Agreed.**
8. % of sales taken on sales value. **Agreed.**
9. Retention: optional row, released N months after the end of construction. **Agreed.**
10. VAT skipped for now. **Agreed.**
11. Overlapping plans: warning, saving allowed. **Agreed.**

**Still to do when we build:** check what the Land Cost page does today with the "% of sales" basis and make it use sales value.

---

## 15. Not in this step

Soft expenses, other expenses (marketing, manpower, fixed assets), funding, results, scenarios and sensitivity. Rental units are not built here, they only need their construction cost.
