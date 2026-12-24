<?php

// ═══════════════════════════════════════════════════════════
//  StudyService
//
//  The first pieces of the Study Engine: they read a study's saved steps and return the
//  accounting numbers the financial statements will use. Nothing is stored (derived on demand).
//
//    phaseRevenue()  when the sold units of a phase are delivered; revenue, advances, receivables by month
//    frozenCost()    the construction cost of the land owner's units and how it is spread over the phase
// ═══════════════════════════════════════════════════════════

namespace App\Services;

use App\Models\InstallmentCollectionPlan;
use App\Models\Project;
use App\Models\ProjectFunding;
use App\Models\ProjectValuation;
use App\Models\RentPlan;
use App\Models\SalesPlan;

class StudyService
{
    public static function months(Project $project): int
    {
        return max(1, (int) ($project->duration_months ?: 60));
    }

    /** The longest timeline the engines handle (50 years). */
    private const LONGEST = 600;

    /**
     * The same study calculated over a longer time. Nothing is saved: it is a copy in memory, used so that money
     * dated after the study duration is still counted.
     */
    private static function extendTo(Project $project, int $months): Project
    {
        $months = min(self::LONGEST, $months);
        if ($months <= self::months($project)) {
            return $project;
        }
        $longer = clone $project;
        $longer->duration_months = $months;

        return $longer;
    }

    /**
     * How far the calculation must run so that nothing is lost:
     *   - every collection, delivery, commission and cost payment (land, construction, setup, soft cost, land loan);
     *   - with rented units, the whole rent duration of every rent plan (the units are valued at its end).
     *
     * @return array{months: int, last_activity: int, has_rent: bool}  last_activity = last month of sales or costs (not rent)
     */
    private static function timeline(Project $project): array
    {
        $probe = self::extendTo($project, self::LONGEST);
        $last = -1;
        $see = function (?array $series) use (&$last) {
            foreach ($series ?? [] as $m => $v) {
                if ($m > $last && abs((float) $v) > 0.005) {
                    $last = $m;
                }
            }
        };

        $rentEnd = 0;
        foreach (SalesPlanInventory::phases($probe) as $ph) {
            $rev = self::phaseRevenue($probe, $ph['id'], self::LONGEST);
            foreach (['collections', 'deposit_cash', 'revenue', 'sales_net', 'commission'] as $key) {
                $see($rev[$key] ?? []);
            }

            foreach (RentPlanService::computePhase($probe, $ph['id']) as $rent) {
                if ($rent['counts']['units_rent'] > $rent['counts']['units_without_rent']) {
                    $rentEnd = max($rentEnd, (int) $rent['months']);      // first rent + rent duration
                }
            }
        }

        $plans = $probe->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans !== []) {
            $construction = ConstructionService::compute($probe, $plans);
            $see($construction['monthly']['cash'] ?? []);
            foreach ($construction['phases'] as $ph) {
                $see($ph['work'] ?? []);
            }
        }
        foreach (self::landSchedule($probe) as $land) {
            foreach ($land as $series) {
                $see($series);
            }
        }
        foreach ([self::setupSchedule($probe), self::softSeries($probe, false)] as $schedule) {       // not the % of rent: it lasts as long as the rent
            foreach ($schedule as $phase) {
                foreach ($phase as $series) {
                    $see($series);
                }
            }
        }

        return ['months' => min(self::LONGEST, max(self::months($project), $last + 1, $rentEnd)), 'last_activity' => $last, 'has_rent' => $rentEnd > 0];
    }

    /**
     * Longer still? The tax on the last profits may come later. With units for sale only, the development loan is also
     * followed until it is repaid. With rented units, what is still owed is deducted from the terminal value instead.
     */
    private static function monthsNeeded(Project $project, array $funding, bool $hasRent): int
    {
        $n = (int) $funding['months'];
        $need = $n;
        $start = SalesPlanEngine::monthIndex(self::startYm($project));
        $payMonth = min(12, max(1, (int) ($project->tax_payment_month ?: 4)));

        $years = [];
        foreach ($funding['tax_charge'] as $m => $v) {
            $y = intdiv($start + $m, 12);
            $years[$y] = ($years[$y] ?? 0.0) + $v;
        }
        foreach ($years as $y => $tax) {
            // the rent has its own end now, so every year's tax can be followed until it is paid
            if ($tax > 0.005) {
                $need = max($need, ($y + 1) * 12 + ($payMonth - 1) - $start + 1);
            }
        }

        if (!$hasRent && ($funding['monthly']['loan_balance'][$n - 1] ?? 0) > 0.5) {
            $drawn = array_keys(array_filter($funding['monthly']['loan_draw'], fn ($v) => $v > 0.005));
            $s = $funding['settings'];
            if ($drawn) {
                $need = max($need, max($drawn) + (int) $s['loan_term_months'] + (int) ($s['loan_grace_months'] ?? 0) + 1);
            }
        }

        return min(self::LONGEST, $need);
    }

    /** Collections and deposits dated after the study duration (they are counted; this only tells the user). */
    private static function afterDuration(Project $project, int $months): array
    {
        $total = 0.0;
        $last = null;
        $study = self::months($project);
        $longer = self::extendTo($project, $months);
        $fractions = self::landShareFractions($project);
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $rev = self::phaseRevenue($longer, $ph['id']);
            $keep = 1.0 - ($fractions[(string) ($ph['id'] ?? 0)] ?? 0.0);
            foreach (($rev['collections'] ?? []) as $m => $v) {
                $x = (float) $v * $keep + (float) ($rev['deposit_cash'][$m] ?? 0.0);
                if ($m >= $study && abs($x) > 0.004) {
                    $total += $x;
                    $last = max($last ?? 0, $m);
                }
            }
        }

        return ['total' => round($total, 2), 'last_month' => $last];
    }

    /** The study over every month that is calculated (for screens that total money over the whole timeline). */
    public static function calculatedProject(Project $project): Project
    {
        return self::extendTo($project, (int) self::funding($project)['months']);
    }

    /** Revenue at delivery for ONE phase (null = the single phase of a study without phases). */
    public static function phaseRevenue(Project $project, ?int $phaseId, ?int $horizon = null): array
    {
        return \App\Support\Calculated::once('StudyService.phaseRevenue', $project, [$phaseId, $horizon],
            static fn () => self::phaseRevenueFresh($project, $phaseId, $horizon));
    }

    private static function phaseRevenueFresh(Project $project, ?int $phaseId, ?int $horizon = null): array
    {
        $inventory = SalesPlanInventory::forPhase($project, $phaseId);
        $models = $project->salesPlans()->where('compound_land_id', $phaseId)->orderBy('sort')->orderBy('id')->get();
        $plans = $models->map(fn (SalesPlan $m) => $m->toPlan() + SalesPlan::defaults())->all();
        $progress = ConstructionService::phaseProgress($project, $phaseId);

        $result = SalesPlanService::computePhaseFrom($project, $inventory, $plans, null, $progress, true);

        return PhaseRevenueBuilder::build($result, $progress, $horizon ?? self::months($project));
    }

    /** The cost of the land owner's units in ONE phase, and how it falls on the sold and the rented units. */
    public static function frozenCost(Project $project, ?int $phaseId): array
    {
        $empty = ['cost' => 0.0, 'share' => 0.0, 'by_property' => [], 'monthly' => [], 'allocation' => FrozenCostAllocator::allocate(0.0, [])];

        $plans = $project->constructionPlans()->where('kind', '!=', 'service')->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans === []) {
            return $empty;
        }

        $construction = ConstructionService::compute($project, $plans);
        $phase = null;
        foreach ($construction['phases'] as $ph) {
            if ($ph['id'] === $phaseId) {
                $phase = $ph;
                break;
            }
        }
        if ($phase === null || (float) $phase['total'] <= 0) {
            return $empty;
        }

        $inventory = SalesPlanInventory::forPhase($project, $phaseId);
        $found = FrozenCostCalculator::cost($phase['properties'], $inventory['unit_types']);
        $monthly = FrozenCostCalculator::monthly($phase['work'], $found['cost'], (float) $phase['total']);
        $groups = FrozenCostCalculator::groups(RentPlanService::inventory($project, $phaseId)['unit_types']);

        return [
            'cost' => $found['cost'],
            'share' => round($found['cost'] / (float) $phase['total'], 6),
            'by_property' => $found['by_property'],
            'monthly' => $monthly,
            'allocation' => FrozenCostAllocator::allocate($monthly, $groups),
        ];
    }

    /** 'YYYY-MM' of the first month of the study. */
    public static function startYm(Project $project): string
    {
        return $project->start_month?->format('Y-m') ?? now()->format('Y-m');
    }

    /** The events of a saved payment plan, or null when none is chosen (months counted from where the plan starts). */
    private static function planEvents(Project $project, ?int $planId): ?array
    {
        if (! $planId) {
            return null;
        }
        $plan = InstallmentCollectionPlan::where('company_id', $project->company_id)->find($planId);

        return $plan ? SalesPlanEngine::normaliseEvents(InstallmentCollectionPlanScheduler::expandToWeightedPeriods($plan)) : null;
    }

    private static function zeros(int $n): array
    {
        return array_fill(0, $n, 0.0);
    }

    /**
     * The part of each phase's unit sales that goes to the landowner (Land Cost → "% of sales"):
     * the rows for all phases plus the phase's own rows. 0.3 = 30%.
     *
     * @return array<string, float> phase key ('0' = no phases) => fraction
     */
    public static function landShareFractions(Project $project): array
    {
        if (! $project->land_pay_sales) {
            return [];
        }
        $shares = $project->landSalesShares()->get();
        $all = (float) $shares->whereNull('phase_id')->sum('percent');

        $out = [];
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $own = $ph['id'] === null ? 0.0 : (float) $shares->where('phase_id', $ph['id'])->sum('percent');
            $out[(string) ($ph['id'] ?? 0)] = min(100.0, $all + $own) / 100;
        }

        return $out;
    }

    /** A tax loss can be used against the profit of this many following years, then it expires. */
    public const TAX_LOSS_YEARS = 5;

    /**
     * Corporate tax charged month by month. The tax year is the calendar year (January to December);
     * a loss is carried forward to later years,
     * for at most TAX_LOSS_YEARS years (the oldest loss is used first). Inside a year a later loss reduces the tax already charged.
     */
    private static function taxCharge(Project $project, array $pbt): array
    {
        $rate = max(0.0, (float) ($project->corporate_tax_rate ?? 0)) / 100;
        $start = SalesPlanEngine::monthIndex(self::startYm($project));

        $charge = self::zeros(count($pbt));
        $year = null;
        $profit = 0.0;      // profit of the current tax year so far
        $charged = 0.0;     // tax of the current tax year so far
        $losses = [];       // loss year => the part of it not used yet
        $lossForward = 0.0;
        foreach ($pbt as $m => $v) {
            $y = intdiv($start + $m, 12);
            if ($year !== null && $y !== $year) {
                if ($profit < 0) {
                    $losses[$year] = -$profit;
                } else {
                    $use = $profit;
                    foreach ($losses as $lossYear => $left) {
                        $take = min($left, $use);
                        $losses[$lossYear] -= $take;
                        $use -= $take;
                    }
                }
                $losses = array_filter($losses, fn ($lossYear) => $lossYear >= $y - self::TAX_LOSS_YEARS, ARRAY_FILTER_USE_KEY);
                $lossForward = array_sum($losses);
                $profit = 0.0;
                $charged = 0.0;
            }
            $year = $y;
            $profit += (float) $v;
            $due = $rate * max(0.0, $profit - $lossForward) - $charged;
            $charge[$m] = round($due, 2);
            $charged += $due;
        }

        return $charge;
    }

    /**
     * When the tax is paid: the whole tax of one year in the "tax payment month" (Study Info) of the NEXT year.
     * A payment that would fall after the end of the study is shown in its last month, so it is never lost.
     */
    private static function taxPayments(Project $project, array $charge): array
    {
        $n = count($charge);
        $start = SalesPlanEngine::monthIndex(self::startYm($project));
        $payMonth = min(12, max(1, (int) ($project->tax_payment_month ?: 4)));

        $years = [];
        foreach ($charge as $m => $v) {
            $y = intdiv($start + $m, 12);
            $years[$y] = ($years[$y] ?? 0.0) + $v;
        }

        $paid = self::zeros($n);
        foreach ($years as $y => $tax) {
            if ($tax > 0.005) {
                $at = ($y + 1) * 12 + ($payMonth - 1) - $start;
                $paid[min($n - 1, $at)] += round($tax, 2);
            }
        }

        return $paid;
    }

    /**
     * The land of each phase, month by month: the cost (incurred when the land is bought) and the money paid.
     * Only the cash part of the land cost is here (units for the owner are not money; the % of sales follows
     * the sales themselves, see landShareFractions()).
     *
     * @return array<string, array{incurred: float[], cash: float[], loan_draw: float[], loan_principal: float[], loan_interest_accrued: float[], loan_interest_paid: float[]}>
     */
    public static function landSchedule(Project $project): array
    {
        $n = self::months($project);
        if (! $project->land_pay_cash) {
            return [];
        }

        // phase key => [the record that holds the payment terms, the amount of this phase]
        $records = [];
        if ($project->setup_type === 'compound') {
            $whole = $project->land_mode === 'whole' ? $project->land()->first() : null;
            foreach ($project->compoundLands()->get() as $l) {
                $records[(string) $l->id] = [($whole ?? $l)->toArray(), (float) $l->total_land_cost];
            }
        } else {
            $land = $project->land()->first();
            if ($land) {
                $records['0'] = [$land->toArray(), (float) $land->total_land_cost];
            }
        }

        $out = [];
        foreach ($records as $key => [$terms, $total]) {
            $base = (int) ($terms['land_purchase_month_offset'] ?? 0);
            $pay = PaymentModeSchedule::compute(PaymentModeSchedule::fitCustomized($terms, $total), $total, $base, $n, self::planEvents($project, $terms['installment_plan_id'] ?? null), self::startYm($project));
            $incurred = self::zeros($n);
            if ($base < $n) {
                $incurred[$base] = round($total, 2);
            }
            $out[$key] = ['incurred' => $incurred] + array_diff_key($pay, ['after_study' => 1]);
        }

        return $out;
    }

    /**
     * The governmental & setup expenses of each phase, month by month: incurred in the expense's month, paid by its terms.
     *
     * @return array<string, array{incurred: float[], cash: float[]}>
     */
    public static function setupSchedule(Project $project): array
    {
        $n = self::months($project);
        $out = [];

        foreach ($project->setupExpenses()->orderBy('sort_order')->get() as $e) {
            $terms = $e->toArray();
            $shares = [];
            if ($project->setup_type === 'compound') {
                foreach ((array) ($e->phase_shares ?? []) as $phaseId => $pct) {
                    $shares[(string) $phaseId] = (float) $pct / 100;
                }
            } else {
                $shares['0'] = 1.0;
            }

            $base = (int) $e->month_offset;
            // the page counts the payment months from the study start, not from the month of the expense
            $pay = PaymentModeSchedule::compute(PaymentModeSchedule::fitCustomized($terms, (float) $e->amount), (float) $e->amount, 0, $n, self::planEvents($project, $e->installment_plan_id));
            foreach ($shares as $key => $share) {
                $out[$key] ??= ['incurred' => self::zeros($n), 'cash' => self::zeros($n)];
                if ($base < $n) {
                    $out[$key]['incurred'][$base] += round((float) $e->amount * $share, 2);
                }
                foreach ($pay['cash'] as $m => $v) {
                    $out[$key]['cash'][$m] += round($v * $share, 2);
                }
            }
        }

        return $out;
    }

    /** Soft cost and expenses per phase (see SoftCostPhaseSeries). */
    public static function softSeries(Project $project, bool $withRent = true): array
    {
        $plans = $project->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans === []) {
            return [];
        }

        $result = SoftCostService::compute($project, $plans);
        if (! $withRent) {
            foreach ($result['plans'] as &$p) {
                $p['rent_by_phase'] = [];
            }
            unset($p);
        }

        return SoftCostPhaseSeries::build($result, self::months($project));
    }

    /**
     * The inventory (التكوين السلعي) of ONE phase, month by month.
     * Cost in = construction work + land + setup expenses + soft cost (service) + interest on the land loan until the work ends.
     */
    public static function phaseInventory(Project $project, ?int $phaseId): array
    {
        $n = self::months($project);
        $key = (string) ($phaseId ?? 0);
        $revenue = self::phaseRevenue($project, $phaseId);

        $costIn = self::zeros($n);
        $parts = ['construction' => 0.0, 'land' => 0.0, 'setup' => 0.0, 'soft' => 0.0];
        $add = function (string $part, array $series) use (&$costIn, &$parts, $n) {
            foreach ($series as $m => $v) {
                if ($m < $n) {
                    $costIn[$m] += (float) $v;
                    $parts[$part] += (float) $v;
                }
            }
        };

        $plans = $project->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans !== []) {
            foreach (ConstructionService::compute($project, $plans)['phases'] as $ph) {
                if ($ph['id'] === $phaseId) {
                    $add('construction', $ph['work']);
                }
            }
        }
        $land = self::landSchedule($project)[$key] ?? null;
        $add('land', $land['incurred'] ?? []);
        $add('setup', self::setupSchedule($project)[$key]['incurred'] ?? []);
        $add('soft', self::softSeries($project)[$key]['service_expense'] ?? []);

        // Interest on the land loan belongs to the units while they are being built; later it is an expense.
        $interestIn = self::zeros($n);
        $interestExpensed = self::zeros($n);
        $end = $revenue['construction_end'];
        foreach (($land['loan_interest_accrued'] ?? []) as $m => $v) {
            if ($end === null || $m <= $end) {
                $interestIn[$m] += $v;
            } else {
                $interestExpensed[$m] += $v;
            }
        }

        // what is for sale and what for rent, by area
        $soldArea = 0.0;
        $rentArea = 0.0;
        foreach (RentPlanService::inventory($project, $phaseId)['unit_types'] as $t) {
            $soldArea += (int) $t['sold'] * (float) $t['saleable_area_sqm'];
            $rentArea += (int) $t['for_rent'] * (float) $t['saleable_area_sqm'];
        }

        // The rented units move out of stock when the first of the phase's rent plans starts.
        $rentPlans = $project->rentPlans()->where('compound_land_id', $phaseId)->get();
        $transfer = null;
        if ($rentArea > 0 && $rentPlans->isNotEmpty()) {
            $computed = RentPlanService::computePhase($project, $phaseId);
            $renting = array_filter($computed, fn ($r) => $r['counts']['units_rent'] > 0) ?: $computed;
            $starts = [];
            foreach ($renting as $r) {
                if (! $r['start_pending']) {
                    $starts[] = (int) $r['rent_start'];
                }
            }
            $transfer = $starts ? min($starts) : null;
        }

        $ledgerIn = [
            'months' => $n, 'cost_in' => $costIn, 'interest_in' => $interestIn,
            'sold_share' => InventoryLedger::soldShare($soldArea, $rentArea),
            'delivered_share' => $revenue['delivered_share'], 'rent_transfer_month' => $transfer,
        ];
        $ledger = InventoryLedger::compute($ledgerIn);

        return $ledger + ['ledger_in' => $ledgerIn, 
            'revenue' => $revenue, 'cost_parts' => array_map(fn ($v) => round($v, 2), $parts),
            'interest_expensed' => array_map(fn ($v) => round($v, 2), $interestExpensed), 'rent_transfer_month' => $transfer,
        ];
    }
    /**
     * The cash of the whole project month by month, BEFORE any equity or development loan:
     * what customers and tenants pay, less land, setup, construction, soft cost and expenses.
     * The land loan (if any) is part of it: it pays the seller, then it is repaid.
     * Sales commissions are here (paid when the Sales Plan pays the agent), and so is the landowner's share of
     * sales. Corporate tax is added by funding(), because it depends on the loan interest. Not here yet: rent running costs.
     *
     * @return array{months: int, parts: array, net: float[], land_debt: float[]}
     */
    public static function operatingCash(Project $project): array
    {
        return \App\Support\Calculated::once('StudyService.operatingCash', $project, [],
            static fn () => self::operatingCashFresh($project));
    }

    private static function operatingCashFresh(Project $project): array
    {
        $n = self::months($project);
        $parts = [];
        $put = function (string $key, array $series, int $sign = 1) use (&$parts, $n) {
            $parts[$key] ??= self::zeros($n);
            foreach ($series as $m => $v) {
                if ($m < $n) {
                    $parts[$key][$m] += $sign * (float) $v;
                }
            }
        };

        $shares = self::landShareFractions($project);
        $rentEarned = self::zeros($n);      // the rent of each month, whenever it is collected
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $rev = self::phaseRevenue($project, $ph['id']);
            $share = $shares[(string) ($ph['id'] ?? 0)] ?? 0.0;
            // the landowner gets his share of each collection in the month it is received
            $put('land_share', array_map(fn ($v) => $v * $share, $rev['collections']), -1);
            $put('collections', $rev['collections']);
            $put('deposits_in', $rev['deposit_cash']);
            $put('commission', $rev['commission'] ?? [], -1);

            foreach (RentPlanService::computePhase($project, $ph['id']) as $rent) {
                $put('rent', $rent['rent_cash'] ?? []);
                foreach ($rent['rent_due'] ?? [] as $m => $v) {
                    $m < $n && $rentEarned[$m] += $v;
                }
                $put('deposits_in', $rent['deposit_in'] ?? []);
                $put('deposits_in', $rent['deposit_out'] ?? [], -1);
            }
        }

        $plans = $project->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans !== []) {
            $put('construction', ConstructionService::compute($project, $plans)['monthly']['cash'] ?? [], -1);
        }

        $landDebt = self::zeros($n);
        foreach (self::landSchedule($project) as $land) {
            $put('land', $land['cash'] ?? [], -1);
            $put('land_loan_draw', $land['loan_draw'] ?? []);
            $put('land_loan_principal', $land['loan_principal'] ?? [], -1);
            $put('land_loan_interest', $land['loan_interest_paid'] ?? [], -1);
            $bal = 0.0;
            for ($m = 0; $m < $n; $m++) {
                $bal += ($land['loan_draw'][$m] ?? 0) + (($land['loan_interest_accrued'][$m] ?? 0) - ($land['loan_interest_paid'][$m] ?? 0)) - ($land['loan_principal'][$m] ?? 0);
                $landDebt[$m] += max(0.0, $bal);
            }
        }
        foreach (self::setupSchedule($project) as $setup) {
            $put('setup', $setup['cash'] ?? [], -1);
        }
        foreach (self::softSeries($project) as $soft) {
            $put('soft_cost', $soft['service_cash'] ?? [], -1);
            $put('expenses', $soft['sga_cash'] ?? [], -1);
        }

        $net = self::zeros($n);
        foreach ($parts as $series) {
            foreach ($series as $m => $v) {
                $net[$m] += $v;
            }
        }

        return [
            'months' => $n,
            'parts' => array_map(fn ($a) => array_map(fn ($v) => round($v, 2), $a), $parts),
            'net' => array_map(fn ($v) => round($v, 2), $net),
            'rent_earned' => array_map(fn ($v) => round($v, 2), $rentEarned),
            'land_debt' => array_map(fn ($v) => round($v, 2), $landDebt),
        ];
    }

    /** The funding of a study: the need, how it is covered, the loan and the cash left. $settings = the typed choices (else the saved ones). */
    public static function funding(Project $project, ?array $settings = null): array
    {
        return \App\Support\Calculated::once('StudyService.funding', $project, [$settings],
            static fn () => self::fundingFresh($project, $settings));
    }

    private static function fundingFresh(Project $project, ?array $settings = null): array
    {
        $s = ($settings ?? []) + ProjectFunding::forProject($project);
        $timeline = self::timeline($project);
        $result = self::fundingOver(self::extendTo($project, $timeline['months']), $s);

        for ($round = 0; $round < 3; $round++) {
            $need = self::monthsNeeded($project, $result, $timeline['has_rent']);
            if ($need <= $result['months']) {
                break;
            }
            $result = self::fundingOver(self::extendTo($project, $need), $s);
        }

        // a loan may be repaid before its full term: do not show empty months at the end
        if ($result['months'] > $timeline['months']) {
            $used = $timeline['months'];
            foreach (['loan_principal', 'interest_paid', 'loan_draw'] as $key) {
                foreach ($result['monthly'][$key] as $m => $v) {
                    $v > 0.005 && $used = max($used, $m + 1);
                }
            }
            foreach ($result['cash_parts']['tax'] ?? [] as $m => $v) {
                abs($v) > 0.005 && $used = max($used, $m + 1);
            }
            if ($used < $result['months']) {
                $result = self::fundingOver(self::extendTo($project, $used), $s);
            }
        }

        return $result;
    }

    private static function fundingOver(Project $project, array $s): array
    {
        $cash = self::operatingCash($project);
        $n = $cash['months'];
        $start = self::startYm($project);

        // every draw of the loan is a loan of its own, starting in the month it is drawn
        $loanFn = fn (float $principal, int $startMonth) => PaymentModeSchedule::loanSeries(['loan_disbursement_month_offset' => $startMonth] + $s, $principal, $n, $start);

        // Tax and the development loan depend on each other (interest lowers the profit, tax raises the need),
        // so the funding is worked out again until the tax paid no longer changes.
        $taxed = (float) ($project->corporate_tax_rate ?? 0) > 0;
        $basis = $taxed ? self::accrualBasis($project, $cash) : null;
        $paid = self::zeros($n);
        $charge = self::zeros($n);
        for ($round = 0; $round < 12; $round++) {
            $operating = $cash['net'];
            foreach ($paid as $m => $v) {
                $operating[$m] -= $v;
            }
            $result = FundingEngine::compute([
                'months' => $n, 'operating' => $operating,
                'loan_pct' => (float) $s['loan_percent'], 'cushion_pct' => (float) $s['cushion_percent'],
                'equity_month' => (int) $s['equity_month_offset'], 'loan_month' => (int) $s['loan_disbursement_month_offset'], 'loan' => (int) $s['loan_term_months'] > 0 ? $loanFn : null,
                'existing_debt' => $cash['land_debt'],
            ]);
            if (! $taxed) {
                break;
            }
            $charge = self::taxCharge($project, self::accrual($basis, $result['monthly']['interest_accrued'], true)['pbt']);
            $next = self::taxPayments($project, $charge);
            $change = max(array_map(fn ($a, $b) => abs($a - $b), $next, $paid));
            if ($change < 0.05 || $round === 11) {
                break;
            }
            $paid = $next;
        }

        $parts = $cash['parts'];
        $parts['tax'] = array_map(fn ($v) => -$v, $paid);

        return $result + ['settings' => $s, 'cash_parts' => $parts, 'rent_earned' => $cash['rent_earned'], 'tax_charge' => $charge, 'months' => $n];
    }

    /**
     * The Project Cash Flow statement, month by month, with the funding of the study (the saved choices, or $settings).
     *
     * Sections: cash in (customers, rent, deposits), cash out (land, setup, construction, soft cost, expenses),
     * the project's cash flow before financing, then financing (land loan, equity, development loan), then the
     * net cash flow and the cash in the bank. Every row is a monthly series; the page groups them by month,
     * quarter or calendar year.
     *
     * Owners' return: the owners put in the equity (and cushion) and, at the end of the study, take out what is
     * left in the bank after the loans are repaid. Units still unsold and rented assets are NOT valued here
     * (that is the Valuation), so the owners' return is understated for a project that keeps rented assets.
     */
    public static function cashFlow(Project $project, ?array $settings = null, ?array $funding = null): array
    {
        $f = $funding ?? self::funding($project, $settings);
        $n = (int) $f['months'];
        $p = $f['cash_parts'];
        $m = $f['monthly'];
        $z = self::zeros($n);
        $get = fn (string $k) => $p[$k] ?? $z;

        // the land loan is financing, so it is taken out of the project's own cash (the land is shown at its full price)
        $landDraw = $get('land_loan_draw');
        $landPrin = $get('land_loan_principal');
        $landInt = $get('land_loan_interest');

        $rows = [];
        $row = function (string $key, string $section, string $kind, array $series, string $how = 'sum') use (&$rows) {
            $rows[] = ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => $how, 'values' => array_map(fn ($v) => round((float) $v, 2), array_values($series))];
        };
        $add = function (array ...$all) use ($n) {
            $out = array_fill(0, $n, 0.0);
            foreach ($all as $a) {
                foreach ($a as $i => $v) {
                    if ($i < $n) {
                        $out[$i] += (float) $v;
                    }
                }
            }

            return $out;
        };

        $row('collections', 'in', 'line', $get('collections'));
        $row('rent', 'in', 'line', $get('rent'));
        $row('deposits', 'in', 'line', $get('deposits_in'));
        $cashIn = $add($get('collections'), $get('rent'), $get('deposits_in'));
        $row('cash_in', 'in', 'subtotal', $cashIn);

        $row('land', 'out', 'line', $get('land'));
        $row('land_share', 'out', 'line', $get('land_share'));
        $row('setup', 'out', 'line', $get('setup'));
        $row('construction', 'out', 'line', $get('construction'));
        $row('soft_cost', 'out', 'line', $get('soft_cost'));
        $row('expenses', 'out', 'line', $get('expenses'));
        $row('commission', 'out', 'line', $get('commission'));
        $row('tax', 'out', 'line', $get('tax'));
        $cashOut = $add($get('land'), $get('land_share'), $get('setup'), $get('construction'), $get('soft_cost'), $get('expenses'), $get('commission'), $get('tax'));
        $row('cash_out', 'out', 'subtotal', $cashOut);

        $project_cf = $add($cashIn, $cashOut);
        $row('project_cash_flow', 'project', 'total', $project_cf);
        $cum = [];
        $run = 0.0;
        foreach ($project_cf as $i => $v) {
            $run += $v;
            $cum[$i] = $run;
        }
        $row('project_cumulative', 'project', 'balance', $cum, 'end');

        $row('land_loan_draw', 'financing', 'line', $landDraw);
        $row('land_loan_principal', 'financing', 'line', $landPrin);
        $row('land_loan_interest', 'financing', 'line', $landInt);
        $row('equity_in', 'financing', 'line', $m['equity_in']);
        $row('loan_draw', 'financing', 'line', $m['loan_draw']);
        $row('loan_principal', 'financing', 'line', array_map(fn ($v) => -$v, $m['loan_principal']));
        $row('loan_interest', 'financing', 'line', array_map(fn ($v) => -$v, $m['interest_paid']));
        $financing = $add($landDraw, $landPrin, $landInt, $m['equity_in'], $m['loan_draw'],
            array_map(fn ($v) => -$v, $m['loan_principal']), array_map(fn ($v) => -$v, $m['interest_paid']));
        $row('financing', 'financing', 'subtotal', $financing);

        $net = $add($project_cf, $financing);
        $row('net_cash_flow', 'net', 'total', $net);
        $opening = [];
        $prev = 0.0;
        foreach ($net as $i => $v) {
            $opening[$i] = $prev;
            $prev += $v;
        }
        $row('opening_cash', 'net', 'balance', $opening, 'start');
        $row('closing_cash', 'net', 'balance', $m['cash'], 'end');
        $row('debt', 'net', 'balance', $m['total_debt'], 'end');

        // return: before any loan (the whole project) and for the owners
        $equityIn = $m['equity_in'];
        $ownerFlows = array_map(fn ($v) => -$v, $equityIn);
        $end = $n - 1;
        $leftForOwners = ($m['cash'][$end] ?? 0.0) - ($m['total_debt'][$end] ?? 0.0);
        $ownerFlows[$end] += $leftForOwners;
        $equityTotal = array_sum($equityIn);

        $checkGap = round(array_sum($net) - ($m['cash'][$end] ?? 0.0), 2);

        return [
            'months' => $n,
            'rows' => $rows,
            'kpis' => [
                'cash_in' => round(array_sum($cashIn), 2),
                'cash_out' => round(-array_sum($cashOut), 2),
                'project_cash_flow' => round(array_sum($project_cf), 2),
                'peak_need' => $f['need'],
                'peak_month' => $f['peak_month'],
                'project_irr' => FinanceMath::irr($project_cf),
                'project_payback' => FinanceMath::payback($project_cf),
                'owners_irr' => FinanceMath::irr($ownerFlows),
                'owners_multiple' => $equityTotal > 0 ? round($leftForOwners / $equityTotal, 4) : null,
                'owners_profit' => round($leftForOwners - $equityTotal, 2),
                'closing_cash' => round((float) ($m['cash'][$end] ?? 0.0), 2),
                'debt_at_end' => round((float) ($m['total_debt'][$end] ?? 0.0), 2),
                'min_cash' => $f['min_cash'],
                'short_months' => $f['short_months'],
            ],
            'check_gap' => $checkGap,
            'funding' => ['need' => $f['need'], 'equity' => $f['equity'], 'cushion' => $f['cushion'], 'loan' => $f['loan'], 'gap' => $f['gap'], 'converged' => $f['converged']],
        ];
    }

    /**
     * The Project Results Statement: the whole life of the project on a CONTRACT basis.
     *
     *   Revenue      units at their contract value in the month they are SOLD (the maintenance deposit is not revenue),
     *                plus the rent received;
     *   Costs        land, setup, construction and soft cost AS INCURRED (nothing is held back in inventory);
     *   Profit       gross profit, then the expenses (marketing, general, sales commission when paid), then the FULL
     *                finance cost (none of it is capitalised), giving the profit before tax;
     *   Sources and uses of the money, and the return to the owners.
     *
     * It is the owners' view. The Income Statement (revenue at delivery, interest capitalised) comes next and a
     * bridge page explains the difference. Profit here is BEFORE tax; the tax paid is shown in the uses of money.
     */
    public static function resultsStatement(Project $project, ?array $settings = null, ?array $funding = null): array
    {
        $f = $funding ?? self::funding($project, $settings);
        $cf = self::cashFlow($project, $settings, $f);
        $n = (int) $f['months'];
        $z = self::zeros($n);
        $late = self::afterDuration($project, $n);
        $project = self::extendTo($project, $n);

        $sum = function (array &$into, array $series, float $sign = 1.0) use ($n) {
            foreach ($series as $m => $v) {
                if ($m < $n) {
                    $into[$m] += $sign * (float) $v;
                }
            }
        };

        $sales = $z;
        $landShare = $z;
        $fractions = self::landShareFractions($project);
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $rev = self::phaseRevenue($project, $ph['id']);
            $sum($sales, $rev['sales_net'] ?? []);
            $sum($landShare, $rev['sales_net'] ?? [], $fractions[(string) ($ph['id'] ?? 0)] ?? 0.0);
        }

        $land = $z;
        $landInterest = $z;
        foreach (self::landSchedule($project) as $l) {
            $sum($land, $l['incurred'] ?? []);
            $sum($landInterest, $l['loan_interest_accrued'] ?? []);
        }
        $setup = $z;
        foreach (self::setupSchedule($project) as $x) {
            $sum($setup, $x['incurred'] ?? []);
        }
        $soft = $z;
        $sga = $z;
        foreach (self::softSeries($project) as $x) {
            $sum($soft, $x['service_expense'] ?? []);
            $sum($sga, $x['sga_expense'] ?? []);
        }
        $construction = $z;
        $plans = $project->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans !== []) {
            foreach (ConstructionService::compute($project, $plans)['phases'] as $ph) {
                $sum($construction, $ph['work'] ?? []);
            }
        }

        $cashRow = function (string $key) use ($cf, $z) {
            foreach ($cf['rows'] as $r) {
                if ($r['key'] === $key) {
                    return $r['values'];
                }
            }

            return $z;
        };
        $rent = $f['rent_earned'];      // revenue of the month it is earned in, not the month it is collected
        $commission = array_map(fn ($v) => -$v, $cashRow('commission'));      // the cash row is negative
        $devInterest = $f['monthly']['interest_accrued'];

        $rows = [];
        $row = function (string $key, string $section, string $kind, array $series) use (&$rows) {
            $rows[] = ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => 'sum', 'values' => array_map(fn ($v) => round((float) $v, 2), array_values($series))];
        };
        $add = function (array ...$all) use ($n) {
            $out = array_fill(0, $n, 0.0);
            foreach ($all as $a) {
                foreach ($a as $i => $v) {
                    if ($i < $n) {
                        $out[$i] += (float) $v;
                    }
                }
            }

            return $out;
        };
        $neg = fn (array $a) => array_map(fn ($v) => -$v, $a);

        $row('unit_sales', 'revenue', 'line', $sales);
        $row('rent', 'revenue', 'line', $rent);
        $revenue = $add($sales, $rent);
        $row('revenue', 'revenue', 'subtotal', $revenue);

        $row('land', 'cost', 'line', $neg($land));
        $row('land_share', 'cost', 'line', $neg($landShare));
        $row('setup', 'cost', 'line', $neg($setup));
        $row('construction', 'cost', 'line', $neg($construction));
        $row('soft_cost', 'cost', 'line', $neg($soft));
        $devCost = $add($neg($land), $neg($landShare), $neg($setup), $neg($construction), $neg($soft));
        $row('development_cost', 'cost', 'subtotal', $devCost);
        $gross = $add($revenue, $devCost);
        $row('gross_profit', 'cost', 'total', $gross);

        $row('expenses', 'expenses', 'line', $neg($sga));
        $row('commission', 'expenses', 'line', $neg($commission));
        $opex = $add($neg($sga), $neg($commission));
        $row('total_expenses', 'expenses', 'subtotal', $opex);
        $operating = $add($gross, $opex);
        $row('operating_profit', 'expenses', 'total', $operating);

        $row('land_loan_interest', 'finance', 'line', $neg($landInterest));
        $row('loan_interest', 'finance', 'line', $neg($devInterest));
        $finance = $add($neg($landInterest), $neg($devInterest));
        $row('finance_cost', 'finance', 'subtotal', $finance);
        $profit = $add($operating, $finance);
        $row('profit_before_tax', 'finance', 'total', $profit);
        $tax = array_map(fn ($v) => -$v, $f['tax_charge']);        // the same charge as the Income Statement
        $row('tax', 'tax', 'line', $tax);
        $net = $add($profit, $tax);
        $row('net_profit', 'tax', 'total', $net);

        $tot = fn (array $a) => round(array_sum($a), 2);
        $revT = $tot($revenue);
        $devT = -$tot($devCost);
        $costT = $devT - $tot($opex) - $tot($finance);        // all costs, as a positive number
        $profitT = $tot($net);                                  // net profit = after tax
        $pctOf = fn (float $a, float $b) => $b > 0 ? round($a / $b, 4) : null;

        // sources and uses of the money (from the Project Cash Flow, so the two always agree)
        $t = function (string $key) use ($cashRow) {
            return round(array_sum($cashRow($key)), 2);
        };
        $sources = [
            ['key' => 'customers', 'amount' => $t('collections')],
            ['key' => 'rent', 'amount' => $t('rent')],
            ['key' => 'deposits', 'amount' => $t('deposits')],
            ['key' => 'equity', 'amount' => $t('equity_in')],
            ['key' => 'loan', 'amount' => $t('loan_draw')],
            ['key' => 'land_loan', 'amount' => $t('land_loan_draw')],
        ];
        $uses = [
            ['key' => 'land', 'amount' => -$t('land') - $t('land_share')],
            ['key' => 'setup', 'amount' => -$t('setup')],
            ['key' => 'construction', 'amount' => -$t('construction')],
            ['key' => 'soft_cost', 'amount' => -$t('soft_cost')],
            ['key' => 'expenses', 'amount' => -$t('expenses') - $t('commission')],
            ['key' => 'tax', 'amount' => -$t('tax')],
            ['key' => 'interest', 'amount' => -$t('loan_interest') - $t('land_loan_interest')],
            ['key' => 'repayments', 'amount' => -$t('loan_principal') - $t('land_loan_principal')],
            ['key' => 'cash_left', 'amount' => $cf['kpis']['closing_cash']],
        ];
        $withShare = function (array $list) {
            $total = array_sum(array_column($list, 'amount'));

            return array_map(fn ($r) => $r + ['share' => $total > 0 ? round($r['amount'] / $total, 4) : 0.0], $list);
        };
        $sourcesTotal = round(array_sum(array_column($sources, 'amount')), 2);
        $usesTotal = round(array_sum(array_column($uses, 'amount')), 2);

        $equity = $t('equity_in');
        $maxDebt = $f['monthly']['total_debt'] ? max($f['monthly']['total_debt']) : 0.0;

        return [
            'months' => $n,
            'rows' => $rows,
            'kpis' => [
                'revenue' => $revT,
                'sales' => round(array_sum($sales), 2),
                'rent' => round(array_sum($rent), 2),
                'development_cost' => $devT,
                'gross_profit' => $tot($gross),
                'gross_margin' => $pctOf($tot($gross), $revT),
                'operating_profit' => $tot($operating),
                'operating_margin' => $pctOf($tot($operating), $revT),
                'finance_cost' => -$tot($finance),
                'profit_before_tax' => $tot($profit),
                'tax' => -$tot($tax),
                'net_profit' => $profitT,
                'net_margin' => $pctOf($profitT, $revT),
                'total_cost' => round($costT, 2),
                'profit_on_cost' => $pctOf($profitT, $costT),
                'equity' => $equity,
                'return_on_equity' => $pctOf($profitT, $equity),
                'equity_multiple' => $cf['kpis']['owners_multiple'],
                'equity_irr' => $cf['kpis']['owners_irr'],
                'project_irr' => $cf['kpis']['project_irr'],
                'peak_need' => $f['need'],
                'peak_debt' => round($maxDebt, 2),
                'loan_to_cost' => $pctOf($maxDebt, $costT),
                'collected_after_study' => $late['total'],
                'collected_after_limit' => self::afterLimit($project),
            ],
            'sources' => $withShare($sources),
            'uses' => $withShare($uses),
            'sources_total' => $sourcesTotal,
            'uses_total' => $usesTotal,
            'check_gap' => round($sourcesTotal - $usesTotal, 2),
            'funding' => $cf['funding'],
        ];
    }

    /** What customers and tenants still pay after the longest study that is calculated (LONGEST months). It is in no statement. */
    private static function afterLimit(Project $project): float
    {
        $probe = self::extendTo($project, self::LONGEST);
        $after = 0.0;
        foreach (SalesPlanInventory::phases($probe) as $ph) {
            $after += self::phaseRevenue($probe, $ph['id'], self::LONGEST)['totals']['cash_after_study'];
            foreach (RentPlanService::computePhase($probe, $ph['id']) as $rent) {
                $after += array_sum(array_slice($rent['rent_cash'], self::LONGEST));
            }
        }

        return round($after, 2);
    }

    /**
     * What the profit is made of, apart from the development loan interest: each phase's inventory, the rent,
     * the expenses, the commissions, the land loan interest and the landowner's share of sales.
     */
    private static function accrualBasis(Project $project, array $cash): array
    {
        $n = (int) $cash['months'];
        $z = self::zeros($n);

        $phases = [];
        $shareSales = $z;
        $shareRevenue = $z;
        $fractions = self::landShareFractions($project);
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $inv = self::phaseInventory($project, $ph['id']);
            $phases[] = $inv;
            $share = $fractions[(string) ($ph['id'] ?? 0)] ?? 0.0;
            for ($m = 0; $m < $n; $m++) {
                $shareSales[$m] += $share * (float) ($inv['revenue']['sales_net'][$m] ?? 0);
                $shareRevenue[$m] += $share * (float) ($inv['revenue']['revenue'][$m] ?? 0);
            }
        }

        $expenses = $z;
        foreach (self::softSeries($project) as $x) {
            foreach (($x['sga_expense'] ?? []) as $m => $v) {
                $m < $n && $expenses[$m] += $v;
            }
        }
        $landInterest = $z;
        foreach (self::landSchedule($project) as $l) {
            foreach (($l['loan_interest_accrued'] ?? []) as $m => $v) {
                $m < $n && $landInterest[$m] += $v;
            }
        }

        return [
            'months' => $n, 'phases' => $phases, 'share_sales' => $shareSales, 'share_revenue' => $shareRevenue,
            'rent' => $cash['rent_earned'] ?? $z,
            'expenses' => $expenses,
            'commission' => array_map(fn ($v) => -$v, $cash['parts']['commission'] ?? $z),
            'land_interest' => $landInterest,
        ];
    }

    /** Profit before tax month by month for a given development loan interest, and the balances behind it. */
    private static function accrual(array $basis, array $dev, bool $capitalise): array
    {
        $n = (int) $basis['months'];
        $z = self::zeros($n);
        $costTotal = 0.0;
        foreach ($basis['phases'] as $inv) {
            $costTotal += (float) ($inv['totals']['cost'] ?? 0);
        }

        $unitRevenue = $z;
        $salesNet = $z;
        $cos = $z;
        $capitalised = $z;
        $costLeft = 0.0;
        $inventory = $z;
        $property = $z;
        $incurred = $z;
        $receivables = $z;
        $advances = $z;
        foreach ($basis['phases'] as $inv) {
            foreach (($inv['revenue']['revenue'] ?? []) as $m => $v) {
                $m < $n && $unitRevenue[$m] += $v;
            }
            foreach (($inv['revenue']['sales_net'] ?? []) as $m => $v) {
                $m < $n && $salesNet[$m] += $v;
            }
            foreach (($inv['revenue']['receivables'] ?? []) as $m => $v) {
                $m < $n && $receivables[$m] += $v;
            }
            foreach (($inv['revenue']['advances'] ?? []) as $m => $v) {
                $m < $n && $advances[$m] += $v;
            }

            $in = $inv['ledger_in'];
            if ($capitalise) {
                $weight = $costTotal > 0 ? (float) ($inv['totals']['cost'] ?? 0) / $costTotal : 1 / max(1, count($basis['phases']));
                $end = $inv['revenue']['construction_end'] ?? null;
                foreach ($dev as $m => $v) {
                    if ($m < $n && ($end === null || $m <= $end)) {
                        $in['interest_in'][$m] = ($in['interest_in'][$m] ?? 0) + $v * $weight;
                    }
                }
            } else {
                $in['interest_in'] = $z;
            }
            $ledger = InventoryLedger::compute($in);

            $prev = 0.0;
            foreach ($ledger['capitalised_interest_so_far'] as $m => $cum) {
                $m < $n && $capitalised[$m] += $cum - $prev;
                $prev = $cum;
            }
            foreach ($ledger['cost_of_sales'] as $m => $v) {
                $m < $n && $cos[$m] += $v;
            }
            foreach ($ledger['inventory'] as $m => $v) {
                $m < $n && $inventory[$m] += $v;
            }
            foreach ($ledger['investment_property'] as $m => $v) {
                $m < $n && $property[$m] += $v;
            }
            foreach (($in['cost_in'] ?? []) as $m => $v) {
                $m < $n && $incurred[$m] += $v;
            }
            $costLeft += (float) $ledger['totals']['cost'] - (float) $ledger['totals']['cost_of_sales'];
        }

        $pbt = [];
        for ($m = 0; $m < $n; $m++) {
            $incurred[$m] += $basis['share_revenue'][$m];       // the landowner's share is owed as units are delivered
            $pbt[$m] = $unitRevenue[$m] + $basis['rent'][$m] - $cos[$m] - $basis['share_revenue'][$m]
                - $basis['expenses'][$m] - $basis['commission'][$m]
                - $basis['land_interest'][$m] - (float) ($dev[$m] ?? 0) + $capitalised[$m];
        }

        return [
            'pbt' => $pbt, 'unit_revenue' => $unitRevenue, 'sales_net' => $salesNet, 'cos' => $cos, 'capitalised' => $capitalised,
            'cost_left' => $costLeft, 'inventory' => $inventory, 'investment_property' => $property, 'cost_incurred' => $incurred,
            'receivables' => $receivables, 'advances' => $advances,
        ];
    }

    /**
     * The Income Statement (accrual basis): revenue when the units are DELIVERED, cost of sales released from
     * inventory with them, expenses, finance cost, tax.
     *
     *   revenue            units at delivery (net of the maintenance deposit, which is a liability) + rent received
     *   cost of sales      the cost of the delivered units, from the inventory ledger (land, setup, construction,
     *                      soft cost and the interest capitalised into them)
     *   expenses           marketing/general expenses as incurred, sales commissions when paid
     *   finance cost       land loan + development loan interest, less what is capitalised into the units while they
     *                      are being built ($interest = 'capitalise'), or all of it ($interest = 'expense')
     *   tax                the study's corporate tax rate on each calendar year's profit, with earlier losses carried
     *                      forward; paid in the next year (see taxPayments())
     *   landowner share    the % of sales of Land Cost, on the units delivered
     *
     * The development loan interest is shared between the phases by their cost and capitalised until each phase's
     * construction ends. $bridge turns the Results Statement profit into this profit before tax.
     * Not here yet: Zakat, the running cost of rented units.
     */
    public static function incomeStatement(Project $project, ?array $settings = null, string $interest = 'capitalise', ?array $funding = null): array
    {
        $capitalise = $interest !== 'expense';
        $f = $funding ?? self::funding($project, $settings);
        $rs = self::resultsStatement($project, $settings, $f);
        $n = (int) $f['months'];
        $project = self::extendTo($project, $n);
        $z = self::zeros($n);
        $rsRow = function (string $key) use ($rs, $z) {
            foreach ($rs['rows'] as $r) {
                if ($r['key'] === $key) {
                    return $r['values'];
                }
            }

            return $z;
        };

        // ── inventory and cost of sales, phase by phase ──
        $cash = ['months' => $n, 'parts' => $f['cash_parts'], 'rent_earned' => $f['rent_earned']];
        $basis = self::accrualBasis($project, $cash);
        $a = self::accrual($basis, $f['monthly']['interest_accrued'], $capitalise);
        $unitRevenue = $a['unit_revenue'];
        $salesNet = $a['sales_net'];
        $cos = $a['cos'];
        $share = $basis['share_revenue'];
        $capitalised = $a['capitalised'];
        $costLeft = $a['cost_left'];
        $inventory = $a['inventory'];
        $property = $a['investment_property'];
        $incurred = $a['cost_incurred'];
        $receivables = $a['receivables'];
        $advances = $a['advances'];

        $rows = [];
        $row = function (string $key, string $section, string $kind, array $series) use (&$rows) {
            $rows[] = ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => 'sum', 'values' => array_map(fn ($v) => round((float) $v, 2), array_values($series))];
        };
        $add = function (array ...$all) use ($n) {
            $out = array_fill(0, $n, 0.0);
            foreach ($all as $a) {
                foreach ($a as $i => $v) {
                    if ($i < $n) {
                        $out[$i] += (float) $v;
                    }
                }
            }

            return $out;
        };
        $neg = fn (array $a) => array_map(fn ($v) => -$v, $a);

        $rent = $rsRow('rent');
        $row('unit_sales', 'revenue', 'line', $unitRevenue);
        $row('rent', 'revenue', 'line', $rent);
        $revenue = $add($unitRevenue, $rent);
        $row('revenue', 'revenue', 'subtotal', $revenue);

        $row('cost_of_sales', 'cost', 'line', $neg($cos));
        $row('land_share', 'cost', 'line', $neg($share));
        $gross = $add($revenue, $neg($cos), $neg($share));
        $row('gross_profit', 'cost', 'total', $gross);

        $row('expenses', 'expenses', 'line', $rsRow('expenses'));
        $row('commission', 'expenses', 'line', $rsRow('commission'));
        $opex = $add($rsRow('expenses'), $rsRow('commission'));
        $row('total_expenses', 'expenses', 'subtotal', $opex);
        $operating = $add($gross, $opex);
        $row('operating_profit', 'expenses', 'total', $operating);

        $row('land_loan_interest', 'finance', 'line', $rsRow('land_loan_interest'));
        $row('loan_interest', 'finance', 'line', $rsRow('loan_interest'));
        $row('interest_capitalised', 'finance', 'line', $capitalised);
        $finance = $add($rsRow('land_loan_interest'), $rsRow('loan_interest'), $capitalised);
        $row('finance_cost', 'finance', 'subtotal', $finance);
        $pbt = $add($operating, $finance);
        $row('profit_before_tax', 'finance', 'total', $pbt);

        // tax: worked out in funding() on the profit with interest capitalised, the same in both interest views
        $rate = max(0.0, (float) ($project->corporate_tax_rate ?? 0));
        $tax = array_map(fn ($v) => -$v, $f['tax_charge']);
        $row('tax', 'tax', 'line', $tax);
        $net = $add($pbt, $tax);
        $row('net_profit', 'tax', 'total', $net);

        $tot = fn (array $a) => round(array_sum($a), 2);
        $revT = $tot($revenue);
        $pctOf = fn (float $a, float $b) => $b > 0 ? round($a / $b, 4) : null;

        // from the Results Statement (contract basis) to this profit before tax
        $rsProfit = (float) $rs['kpis']['profit_before_tax'];
        $notDelivered = round(array_sum($salesNet) - array_sum($basis['share_sales']) - array_sum($unitRevenue) + array_sum($share), 2);        // sold, not delivered by the end of the study
        $keptAsAssets = round($costLeft, 2);                                             // cost still in inventory or investment property
        $bridge = [
            'results_profit' => round($rsProfit, 2),
            'not_delivered' => $notDelivered > 0.005 ? -$notDelivered : 0.0,
            'kept_as_assets' => $keptAsAssets,
            'income_profit' => $tot($pbt),
            'check_gap' => round($rsProfit - $notDelivered + $keptAsAssets - $tot($pbt), 2),
        ];

        return [
            'months' => $n,
            'rows' => $rows,
            'interest' => $capitalise ? 'capitalise' : 'expense',
            'tax_rate' => $rate,
            'kpis' => [
                'revenue' => $revT,
                'cost_of_sales' => round(array_sum($cos) + array_sum($share), 2),
                'gross_profit' => $tot($gross),
                'gross_margin' => $pctOf($tot($gross), $revT),
                'operating_profit' => $tot($operating),
                'operating_margin' => $pctOf($tot($operating), $revT),
                'finance_cost' => -$tot($finance),
                'interest_capitalised' => $tot($capitalised),
                'profit_before_tax' => $tot($pbt),
                'tax' => -$tot($tax),
                'net_profit' => $tot($net),
                'net_margin' => $pctOf($tot($net), $revT),
                'kept_as_assets' => $keptAsAssets,
                'sold_not_delivered' => $notDelivered,
            ],
            'bridge' => $bridge,
            // what the Balance Sheet needs: month-end balances and the cost incurred each month (before interest)
            'ledger' => [
                'inventory' => $inventory, 'investment_property' => $property, 'cost_incurred' => $incurred,
                'receivables' => $receivables, 'advances' => $advances,
            ],
        ];
    }

    /**
     * Cost incurred less cost paid, to the end of each month, for each party on its own: every construction plan
     * (one activity, one contractor), the land of each phase and the setup expenses of each phase.
     *
     * @return array<int, float[]>
     */
    private static function costParties(Project $project, int $n): array
    {
        $pairs = [];
        $plans = $project->constructionPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans !== []) {
            foreach (ConstructionService::compute($project, $plans)['plans'] as $plan) {
                $pairs[] = [$plan['work'], $plan['cash']];
            }
        }
        foreach (array_merge(array_values(self::landSchedule($project)), array_values(self::setupSchedule($project))) as $item) {
            $pairs[] = [$item['incurred'] ?? [], $item['cash'] ?? []];
        }

        return array_map(function (array $pair) use ($n) {
            $out = [];
            $run = 0.0;
            for ($m = 0; $m < $n; $m++) {
                $run += (float) ($pair[0][$m] ?? 0) - (float) ($pair[1][$m] ?? 0);
                $out[$m] = $run;
            }

            return $out;
        }, $pairs);
    }

    /**
     * The Balance Sheet at the end of every month, built from the same numbers as the Income Statement and the
     * Project Cash Flow, so that  assets = liabilities + equity  has to hold (and is checked).
     *
     *   Assets       cash; receivables (units delivered, not yet paid for); inventory (units for sale, at cost, with the
     *                interest added to it); investment property (units kept for rent, at cost); prepaid costs (paid before the
     *                cost is incurred, party by party)
     *   Liabilities  customer advances (paid before delivery); deposits held; unpaid costs (cost incurred less cost
     *                paid: contractors, the land seller, suppliers); tax payable (charged, not yet paid); the development loan and the land loan (with interest added to them)
     *   Equity       the equity paid in; the profit kept (net profit after tax, to date)
     *
     * Not here yet: Zakat, rent running costs, fair value of the investment property.
     */
    public static function balanceSheet(Project $project, ?array $settings = null, string $interest = 'capitalise'): array
    {
        $f = self::funding($project, $settings);
        $is = self::incomeStatement($project, $settings, $interest, $f);
        $cf = self::cashFlow($project, $settings, $f);
        $n = (int) $f['months'];
        $z = self::zeros($n);

        $find = function (array $rows, string $key) use ($z) {
            foreach ($rows as $r) {
                if ($r['key'] === $key) {
                    return $r['values'];
                }
            }

            return $z;
        };
        $cfRow = fn (string $key) => $find($cf['rows'], $key);
        $isRow = fn (string $key) => $find($is['rows'], $key);
        $cum = function (array $a) use ($n) {
            $out = [];
            $run = 0.0;
            for ($m = 0; $m < $n; $m++) {
                $run += (float) ($a[$m] ?? 0);
                $out[$m] = $run;
            }

            return $out;
        };
        $add = function (array ...$all) use ($n) {
            $out = array_fill(0, $n, 0.0);
            foreach ($all as $a) {
                for ($m = 0; $m < $n; $m++) {
                    $out[$m] += (float) ($a[$m] ?? 0);
                }
            }

            return $out;
        };
        $neg = fn (array $a) => array_map(fn ($v) => -$v, $a);
        $L = $is['ledger'];

        // cost incurred (inventory side, and the expenses charged) against cost paid (cash side)
        $incurred = $cum($add($L['cost_incurred'], $neg($isRow('expenses'))));
        $paid = $cum($neg($add($cfRow('land'), $cfRow('land_share'), $cfRow('setup'), $cfRow('construction'), $cfRow('soft_cost'), $cfRow('expenses'))));
        // What is owed and what is paid in advance are shown side by side: an advance to a contractor does not
        // reduce what is still owed for the land. Each party is compared on its own; what is left of the totals
        // (soft cost) is one more party, so assets and liabilities move together and the sheet balances as before.
        $parties = self::costParties(self::extendTo($project, $n), $n);
        $parties[] = $cum($add($neg($isRow('land_share')), $cfRow('land_share')));    // the landowner's share of sales
        $parties[] = $cum($add($neg($isRow('expenses')), $cfRow('expenses')));
        $unpaid = [];
        $prepaid = [];
        for ($m = 0; $m < $n; $m++) {
            $d = $incurred[$m] - $paid[$m];
            $rest = $d;
            $owed = 0.0;
            foreach ($parties as $party) {
                $v = round((float) ($party[$m] ?? 0), 2);
                $rest -= $v;
                $owed += max(0.0, $v);
            }
            // under 1 of difference is rounding, not somebody's money
            $owed += $rest >= 1 ? $rest : 0.0;
            $unpaid[$m] = max($owed, $d, 0.0);
            $prepaid[$m] = $unpaid[$m] - $d;
        }

        // rent collected ahead of the months it belongs to is owed to the tenants until those months pass
        $unearned = array_map(fn ($v) => max(0.0, round($v, 2)), $cum($add($cfRow('rent'), $neg($f['rent_earned']))));

        $cash = $cfRow('closing_cash');
        $devLoan = $f['monthly']['loan_balance'];
        $landLoan = [];
        foreach ($f['monthly']['total_debt'] as $m => $v) {
            $landLoan[$m] = max(0.0, $v - $devLoan[$m]);
        }
        $deposits = $cum($cfRow('deposits'));
        $taxPayable = $cum($add($neg($isRow('tax')), $cfRow('tax')));      // charged less paid
        $paidIn = $cum($cfRow('equity_in'));
        $kept = $cum($isRow('net_profit'));

        $assets = $add($cash, $L['receivables'], $L['inventory'], $L['investment_property'], $prepaid);
        $liabilities = $add($L['advances'], $unearned, $deposits, $unpaid, $taxPayable, $devLoan, $landLoan);
        $equity = $add($paidIn, $kept);
        $both = $add($liabilities, $equity);
        $gap = [];
        for ($m = 0; $m < $n; $m++) {
            $gap[$m] = round($assets[$m] - $both[$m], 2);
        }

        $rows = [];
        $row = function (string $key, string $section, string $kind, array $series) use (&$rows) {
            $rows[] = ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => 'end', 'values' => array_map(fn ($v) => round((float) $v, 2), array_values($series))];
        };
        $row('cash', 'assets', 'line', $cash);
        $row('receivables', 'assets', 'line', $L['receivables']);
        $row('inventory', 'assets', 'line', $L['inventory']);
        $row('investment_property', 'assets', 'line', $L['investment_property']);
        $row('prepaid_costs', 'assets', 'line', $prepaid);
        $row('total_assets', 'assets', 'total', $assets);
        $row('customer_advances', 'liabilities', 'line', $L['advances']);
        $row('unearned_rent', 'liabilities', 'line', $unearned);
        $row('deposits_held', 'liabilities', 'line', $deposits);
        $row('unpaid_costs', 'liabilities', 'line', $unpaid);
        $row('tax_payable', 'liabilities', 'line', $taxPayable);
        $row('dev_loan', 'liabilities', 'line', $devLoan);
        $row('land_loan', 'liabilities', 'line', $landLoan);
        $row('total_liabilities', 'liabilities', 'subtotal', $liabilities);
        $row('paid_in', 'equity', 'line', $paidIn);
        $row('kept_profit', 'equity', 'line', $kept);
        $row('total_equity', 'equity', 'subtotal', $equity);
        $row('liabilities_and_equity', 'equity', 'total', $both);

        $last = $n - 1;
        $pctOf = fn (float $a, float $b) => $b > 0 ? round($a / $b, 4) : null;
        $debtEnd = (float) ($devLoan[$last] + $landLoan[$last]);
        $maxGap = $gap === [] ? 0.0 : max(array_map('abs', $gap));
        $peakDebt = max(array_map(fn ($a, $b) => $a + $b, $devLoan, $landLoan));

        return [
            'months' => $n,
            'rows' => $rows,
            'interest' => $is['interest'],
            'kpis' => [
                'total_assets' => round($assets[$last], 2),
                'total_liabilities' => round($liabilities[$last], 2),
                'equity' => round($equity[$last], 2),
                'cash' => round((float) $cash[$last], 2),
                'inventory' => round((float) ($L['inventory'][$last] + $L['investment_property'][$last]), 2),
                'debt' => round($debtEnd, 2),
                'peak_debt' => round((float) $peakDebt, 2),
                'equity_ratio' => $pctOf($equity[$last], $assets[$last]),
                'debt_to_equity' => $equity[$last] > 0 ? round($debtEnd / $equity[$last], 4) : null,
            ],
            'check_gap' => round($maxGap, 2),
            'gap_by_month' => $gap,
        ];
    }

    /**
     * The cost of the units kept for rent, month by month (cash): the soft costs and expenses marked "units for rent",
     * plus the part of those marked "both" that falls on the rented area of each phase.
     */
    public static function rentCostCash(Project $project, int $n): array
    {
        $out = self::zeros($n);
        $plans = $project->softCostPlans()->get()->map(fn ($p) => $p->toArray())->all();
        if ($plans === []) {
            return $out;
        }

        $rentShare = [];
        foreach (SalesPlanInventory::phases($project) as $ph) {
            $sold = 0.0;
            $rent = 0.0;
            foreach (RentPlanService::inventory($project, $ph['id'])['unit_types'] as $t) {
                $sold += (int) $t['sold'] * (float) $t['saleable_area_sqm'];
                $rent += (int) $t['for_rent'] * (float) $t['saleable_area_sqm'];
            }
            $rentShare[(string) ($ph['id'] ?? 0)] = ($sold + $rent) > 0 ? $rent / ($sold + $rent) : 0.0;
        }

        foreach (SoftCostService::compute($project, $plans)['plans'] ?? [] as $p) {
            $applies = (string) ($plans[$p['index']]['applies_to'] ?? 'both');
            if ($applies === 'sold') {
                continue;
            }
            // % of sales / rent and % of collection: only the part charged on rent is a cost of the rented units
            if (in_array($p['amount_type'], ['pct_sales', 'pct_collection'], true)) {
                foreach (($p['rent_by_phase'] ?? []) as $byMonth) {
                    foreach ($byMonth as $m => $v) {
                        $m < $n && $out[$m] += (float) $v;
                    }
                }

                continue;
            }
            $total = (float) ($p['total'] ?? 0);
            if ($total <= 0) {
                continue;
            }
            $byPhase = [];
            foreach (($p['slices'] ?? []) as $sl) {
                $byPhase[(string) $sl['phase']] = ($byPhase[(string) $sl['phase']] ?? 0.0) + (float) $sl['amount'];
            }
            foreach ($byPhase as $phase => $amount) {
                $share = ($amount / $total) * ($applies === 'rented' ? 1.0 : ($rentShare[$phase] ?? 0.0));
                foreach (($p['cash'] ?? []) as $m => $v) {
                    if ($m < $n) {
                        $out[$m] += (float) $v * $share;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * The value of the rented units, one line per rent plan: in the last month of its rent duration,
     * the rent of its last 12 months, less their share of the rented units' costs, ÷ the cap rate.
     *
     * The costs of a month are shared by the rent DUE in it: a month without collection still has its costs.
     *
     * @return array<int, array{month: int, net: float, value: float}>
     */
    private static function rentValues(Project $project, float $cap, int $n): array
    {
        $cost = self::rentCostCash($project, $n);
        $rents = [];
        $all = [];
        foreach (SalesPlanInventory::phases($project) as $ph) {
            foreach (RentPlanService::computePhase($project, $ph['id']) as $rent) {
                $rents[] = $rent['rent_due'];
                foreach ($rent['rent_due'] as $m => $v) {
                    $all[$m] = ($all[$m] ?? 0.0) + (float) $v;
                }
            }
        }

        $out = [];
        foreach ($rents as $due) {
            if (array_sum($due) <= 0.004) {
                continue;
            }
            $end = min($n, count($due)) - 1;
            $net = 0.0;
            for ($m = max(0, $end - 11); $m <= $end; $m++) {
                $share = $all[$m] > 0 ? (float) $due[$m] / $all[$m] : 0.0;
                $net += (float) $due[$m] - (float) ($cost[$m] ?? 0) * $share;
            }
            $out[] = ['month' => $end, 'net' => $net, 'value' => $cap > 0 ? max(0.0, $net) / ($cap / 100) : 0.0];
        }

        return $out;
    }

    /**
     * Valuation for the owners: the free cash flow to equity (FCFE) discounted at the owners' cost of equity.
     *
     * FCFE of a month = the project's cash flow (customers and tenants less every cost)
     *                   + land loan and development loan drawn − their interest and repayments − tax.
     * It is what the owners put in (negative) or take out (positive) as the project goes; the loan is fully inside it,
     * so ONLY the cost of equity is used to discount it (no WACC).
     *
     *   • the cushion the owners pay in is an outflow at the start and comes back at the end of the study;
     *   • the cash left in the bank is NOT added again: every month's surplus is counted in the month it arises;
     *   • units for sale: ALL their collections and costs are counted, also after the study duration (see timeline());
     *   • units for sale: no terminal value. Units kept for rent: at the end of each rent plan's duration,
     *     the net rent of its last 12 months ÷ the cap rate;
     *   • what is still owed to the banks at the end is deducted.
     *
     * Rows are monthly series (sum), the page groups them by month, quarter or calendar year.
     */
    public static function valuation(Project $project, ?array $inputs = null, ?array $funding = null): array
    {
        $original = $project;
        $v = ($inputs ?? []) + ProjectValuation::forProject($project);
        $coe = max(0.0, (float) $v['cost_of_equity']);
        $cap = max(0.0, (float) $v['cap_rate']);

        $f = $funding ?? self::funding($project);
        $cf = self::cashFlow($project, null, $f);
        $n = (int) $f['months'];
        $end = $n - 1;
        $late = self::afterDuration($project, $n);
        $project = self::extendTo($project, $n);
        $cfRow = function (string $key) use ($cf, $n) {
            foreach ($cf['rows'] as $r) {
                if ($r['key'] === $key) {
                    return $r['values'];
                }
            }

            return self::zeros($n);
        };
        // every month is inside the calculation, also the ones after the study duration
        $len = $n;
        $pad = fn (array $a) => array_pad(array_values($a), $len, 0.0);

        // the units kept for rent: each rent plan is valued where ITS rent duration ends, on its last 12 months
        $rentValues = self::rentValues($project, $cap, $n);
        $netRent = array_sum(array_column($rentValues, 'net'));
        $hasRent = $rentValues !== [];
        $terminal = array_sum(array_column($rentValues, 'value'));
        $debtEnd = (float) ($f['monthly']['total_debt'][$end] ?? 0.0);
        $cushion = (float) ($f['cushion'] ?? 0.0);
        $cushionMonth = min($end, max(0, (int) ($f['settings']['equity_month_offset'] ?? 0)));

        $series = [];
        $put = function (string $key, string $section, string $kind, array $values, string $how = 'sum') use (&$series) {
            $series[] = ['key' => $key, 'section' => $section, 'kind' => $kind, 'how' => $how, 'values' => array_map(fn ($x) => round((float) $x, 2), array_values($values))];
        };
        $sum = function (array ...$all) use ($len) {
            $o = array_fill(0, $len, 0.0);
            foreach ($all as $a) {
                foreach ($a as $i => $x) {
                    if ($i < $len) {
                        $o[$i] += (float) $x;
                    }
                }
            }

            return $o;
        };

        $tax = $pad($cfRow('tax'));
        // shown before tax here, with the tax paid on its own line
        $project_cf = $pad(array_map(fn ($a, $t) => $a - $t, $cfRow('project_cash_flow'), $cfRow('tax')));
        $landLoan = $sum($cfRow('land_loan_draw'), $cfRow('land_loan_principal'), $cfRow('land_loan_interest'));
        $draw = $pad($cfRow('loan_draw'));
        $prin = $pad($cfRow('loan_principal'));
        $int = $pad($cfRow('loan_interest'));
        $cushOut = array_fill(0, $len, 0.0);
        $cushBack = array_fill(0, $len, 0.0);
        $cushOut[$cushionMonth] = -$cushion;
        $cushBack[$end] = $cushion;
        $tv = array_fill(0, $len, 0.0);
        foreach ($rentValues as $x) {
            $tv[$x['month']] += $x['value'];
        }
        $debt = array_fill(0, $len, 0.0);
        $debt[$end] = -$debtEnd;

        $put('project_cash_flow', 'operations', 'line', $project_cf);
        $put('tax', 'operations', 'line', $tax);
        $put('land_loan', 'debt', 'line', $landLoan);
        $put('loan_draw', 'debt', 'line', $draw);
        $put('loan_principal', 'debt', 'line', $prin);
        $put('loan_interest', 'debt', 'line', $int);
        $put('cushion_in', 'owners', 'line', $cushOut);
        $put('cushion_back', 'owners', 'line', $cushBack);
        $put('terminal_value', 'owners', 'line', $tv);
        $put('debt_at_end', 'owners', 'line', $debt);
        $fcfe = $sum($project_cf, $tax, $landLoan, $draw, $prin, $int, $cushOut, $cushBack, $tv, $debt);
        $put('fcfe', 'result', 'total', $fcfe);

        // discounting, month by month, at the yearly cost of equity; month 0 is today
        $mRate = pow(1 + $coe / 100, 1 / 12) - 1;
        $factor = [];
        $pv = [];
        $cumPv = [];
        $cumFcfe = [];
        $run = 0.0;
        $runPv = 0.0;
        foreach ($fcfe as $i => $x) {
            $factor[$i] = 1 / pow(1 + $mRate, $i);
            $pv[$i] = $x * $factor[$i];
            $run += $x;
            $runPv += $pv[$i];
            $cumFcfe[$i] = $run;
            $cumPv[$i] = $runPv;
        }
        $put('factor', 'result', 'balance', array_map(fn ($x) => round($x, 6), $factor), 'end');
        $put('pv', 'result', 'total', $pv);
        $put('cumulative_pv', 'result', 'balance', $cumPv, 'end');

        $payback = null;
        $below = false;
        foreach ($cumPv as $i => $x) {
            if ($x < -0.005) {
                $below = true;
            } elseif ($below && $x >= -0.005) {
                $payback = $i;
                break;
            }
        }
        // What the owners really put in is the equity and the cushion of the Funding (paid in once, at the start). Adding up
        // the negative months of the FCFE would count the same money again whenever a month's collections are lumpy but the
        // bank balance covers it. What they take out is what they put in plus the whole FCFE, so the gain is never changed.
        $invested = max(0.0, round(array_sum($pad($cfRow('equity_in'))), 2));
        $received = max(0.0, $invested + array_sum($fcfe));

        $warnings = [];
        if ($late['total'] > 0.004) {
            $warnings[] = ['code' => 'late_collections', 'amount' => $late['total'], 'last_month' => $late['last_month']];
        }
        if ($hasRent && $cap <= 0) {
            $warnings[] = ['code' => 'no_cap_rate'];
        }
        if ($debtEnd > 0.5) {
            $warnings[] = ['code' => 'debt_at_end', 'amount' => round($debtEnd, 2)];
        }

        return [
            'months' => $len, 'study_months' => min($n, self::months($original)),
            'rows' => $series,
            'inputs' => ['cost_of_equity' => $coe, 'cap_rate' => $cap],
            'kpis' => [
                'npv' => round($runPv, 2),
                'equity_irr' => FinanceMath::irr($fcfe),
                'discounted_payback' => $payback,
                'equity_put_in' => round($invested, 2),
                'equity_taken_out' => round($received, 2),
                'multiple' => $invested > 0 ? round($received / $invested, 4) : null,
                'net_fcfe' => round(array_sum($fcfe), 2),
                'terminal_value' => round($terminal, 2),
                'net_rent_last_year' => round($netRent, 2),
                'has_rent' => $hasRent,
                'late_collections' => $late['total'],
                'debt_at_end' => round($debtEnd, 2),
            ],
            'warnings' => $warnings,
        ];
    }
}
