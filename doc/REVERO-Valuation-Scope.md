# REVERO — Valuation Scope (study period, DCF, rent terminal value)

Status: **discussion record, nothing built yet.** Written 18/12/2026 from the discussion with the product owner. Decisions marked **OPEN** are waiting for the owner's answer.

---

## 1. Why this document exists

The owner asked what the project "Duration" really means and how the DCF valuation should treat a project that:

- is **sales only** (built over years, sold over a shorter time, cash collected over a much longer time), or
- is a **mix of sales and rent**.

This file keeps the agreed thinking in one place before Results is built.

---

## 2. What "Duration" means today

On the project form the user sets **Plan Start Month** and **Duration (years)**. **Plan End Month** is calculated.

- It is **neither** the construction duration **nor** the sales duration. It is the **length of the whole study**: the horizon of the monthly timeline.
- The form hint ("1.5 for an 18-month single building") reads as if it were the construction time. That is misleading.
- Every step (construction, soft costs, sales, rent) stores its months as **numbers counted from the study start** (month 0 = first month), so changing the start date moves everything.
- **Sales Plan:** cash arriving after the study end is reported as "collected after the study" (a warning), not lost from the plan itself.
- **Rent Plan:** rent is counted **only up to the last month of the study**; rent that starts after it is ignored and the page warns.
- Nothing stops the user typing a duration shorter than his own construction, sales or collection periods.

---

## 3. Principle agreed: the study runs until the last pound is collected

For a project that is built, sold and collected, the cash flow has a **natural end**: the month the last instalment arrives.

- A DCF discounts **every** cash flow the project produces. If the study stops earlier, the cash still to come is left out; NPV and IRR come out **too low** and the study looks worse than the real project.
- A finished, sold project has **no terminal value**: nothing continues after the last collection.

**Example (owner's case):** construction 4 years, sales 2 years, collection plan 10 years → the study period is about **10 years plus a month or two**, not 4 and not 6.

### 3.1 Costs after the work ends
After construction and sales, almost no cost remains (company resources move to another project) — except for example an accountant following up instalments. This is real and **should be in the study**:

- A small cost line **"Collection follow-up"** as a monthly amount **or** as a % of the cash collected.
- Possible companions in the same line family: handover warranty / maintenance, taxes on late collections.
- Small, but a study showing zero cost for years is not credible to an investor.

---

## 4. Valuation of a sales-only project

| Item | Treatment |
|---|---|
| Horizon | From study start to the **last month with cash** (last instalment). |
| Cash flows (FCFF) | Land, construction, soft costs and expenses, sales collections, agent commission, collection follow-up, taxes. |
| Terminal value | **None.** |
| Results | NPV, IRR, payback, peak funding need, all on the full cash flow. |

---

## 5. Valuation of a mixed project (sales + rent)

Agreed approach (owner's):

1. **Sold part:** its cash flows run until the last pound is collected. **No terminal value.**
2. **Rented part:** the study ends on a chosen date. At that date the rented property is valued with a **market cap rate** and the value is **added to the cash flow of the last month**.
3. **NPV and IRR are calculated on the combined cash flow** (sold part + rented part + terminal value of the rented part).

### 5.1 Terminal value of the rented part
```
Terminal value  =  Net operating income (NOI) of the final year  ÷  Cap rate
NOI             =  Gross rent − vacancy − operating costs (management, maintenance, insurance …)
```
- The cap rate is typed **per study** (e.g. 9%).
- The value is very sensitive to the cap rate → show the result also at **cap rate +1% and −1%**.
- Alternative the owner may prefer later: an **exit sale** of the rented property at a typed price.

### 5.2 Study end date
- If the study has **no rent**: end = last month with cash.
- If the study has **rent**: the user chooses a **holding period** (e.g. 10 years). Study end = **the later of** (holding period end, last collection of the sold part).

---

## 6. Where the Rent Plan stands (built 18/12/2026)

Built and delivered: Rent Plan step after Sales Plan (Other Revenues step removed). It holds, per phase:

- units for rent = what exists − landowner (frozen) units − what the saved Sales Plans sell;
- rent per unit per month, or per m² per month (per unit wins);
- rent start = N months after construction ends (default 3) and a leasing period + spread (S-curve, even, front, back);
- collection Monthly or Quarterly **in advance**; lease term in years (default 1; renews on the same terms); yearly rent increase on each lease anniversary; insurance = N months of rent (collected at the start of each lease term, paid back at its end — cash, never income).

**Not yet wired** into any cash flow or Results (Results is not built).

**Missing for the valuation above:**
- operating costs of the rented part (% of rent or typed) and a vacancy allowance;
- NOI per year;
- terminal value by cap rate (or exit price);
- the study end rule of section 5.2.

---

## 7. Proposed changes to the app (not built — the owner is deciding)

### 7.1 Study period
1. **Rename** "Duration (years)" → **"Study period (years)"** with the hint *"How long the study looks ahead. It must reach the month the last pound is collected."*
2. **Show three key dates** on the project page: construction ends in …, sales end in …, **last collection in …**.
3. **Warn instead of silently cutting:** *"EGP … is collected after the study ends and is not counted."*
4. Option: end month **calculated automatically** as the latest of construction end, sales end, last instalment and last rent month; the user can lengthen it but not shorten it below that. **OPEN**

### 7.2 New cost lines
- **Collection follow-up** (monthly amount or % of cash collected).
- For rent: **operating costs** (% of rent) and **vacancy** (%).

### 7.3 Valuation inputs (per study)
- Discount rate (WACC / required return).
- Cap rate for the rented part, with a ±1% sensitivity.
- Holding period when the study has rent.

### 7.4 Results (to build)
- Monthly and yearly cash flow (FCFF) of the whole study.
- NPV, IRR, payback, peak funding.
- Split view: **sales part** and **rent part** (including terminal value).
- Sensitivity on cap rate, sales price, construction cost, collection delay.

---

## 8. Open decisions

| # | Question | Recommendation |
|---|---|---|
| 1 | Study period: typed by the user with warnings, or calculated automatically (minimum = last cash month)? | Typed, with the three key dates and the warning (7.1 items 1–3). |
| 2 | Rented part: cap-rate terminal value or exit sale at a typed price? | Cap rate (owner's choice), exit price as an option later. |
| 3 | Operating costs of rent: % of rent or typed amounts? | % of rent first; line items later. |
| 4 | Vacancy: separate field or covered by the leasing pace? | Separate small % field. |
| 5 | Cap rate sensitivity ±1% shown beside the main result? | Yes. |
| 6 | Where the collection follow-up cost lives: Soft Cost & Expenses step or its own field? | Soft Cost & Expenses, as a ready line. |

---

## 9. Related backlog (unchanged)

- Results must calculate land cost as % of sales on the activity's sales value.
- Frozen units' construction cost → Land Cost and their share of service items.
- Project status Draft / Running / Closed, and "reprice only Running studies".
- Settings-level default payment rows for construction.
- Land loan not yet used by the cash flow / Results.
