<?php

namespace Tests\Unit;

use App\Services\QuickStudyBuilder as B;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  QuickStudyBuilderTest — the rules of the Quick Study inputs (no database): the Egypt template, what is made
//  safe, the even yearly sales split, the units and the amounts of the fee lines, and what is reported as wrong.
// ══════════════════════════════════════════════════════════════════
class QuickStudyBuilderTest extends TestCase
{
    private function q(array $over = []): array
    {
        $withPlans = ['uses' => ['res' => ['plan_id' => 1], 'com' => ['plan_id' => 1], 'adm' => ['plan_id' => 1], 'med' => ['plan_id' => 1]]];

        return B::normalize(array_replace_recursive($withPlans, $over));        // every use has a plan unless a test says otherwise
    }

    public function test_the_egypt_template_is_complete_and_consistent(): void
    {
        $d = B::defaults();
        $this->assertSame(4, $d['years']);
        $this->assertSame(6, $d['sales_start']);
        $this->assertEquals(2000.0, $d['uses']['res']['area']);
        $this->assertEquals(65000.0, $d['uses']['res']['price']);
        $this->assertEquals(14000.0, $d['uses']['res']['cons']['rate']);
        $this->assertEquals(22.5, $d['tax']);
        foreach (['res', 'com', 'adm', 'med'] as $k) {
            $this->assertEquals(100.0, array_sum(array_column($d['uses'][$k]['cons']['pay'], 'p')));
        }
        $this->assertCount(12, $d['lines']);
        $this->assertSame(['no_plan', 'no_plan'], array_column(B::issues(B::normalize($d)), 'key'));          // the template asks for a plan (the company's own)
        foreach ($d['uses'] as $k => $_) {
            $d['uses'][$k]['plan_id'] = 1;
        }
        $this->assertSame([], B::issues(B::normalize($d)));                    // the template has nothing wrong with it
    }

    public function test_the_sales_follow_the_length_of_the_study_and_always_add_up_to_100(): void
    {
        $this->assertSame(4, B::sellYears($this->q()));
        $this->assertSame(42, B::sellMonths($this->q()));
        $s = B::evenSales(6, 4);
        $this->assertSame([28.6, 28.6, 28.6, 14.2], $s);
        $this->assertEqualsWithDelta(100.0, array_sum($s), 0.0001);
        $this->assertSame([50.0, 50.0], B::evenSales(0, 2));
        $this->assertSame([100.0], B::evenSales(0, 1));
        $this->assertCount(2, $this->q(['years' => 2, 'sales_start' => 0])['uses']['res']['sales']);

        // a different length makes a hand-typed split fall back to the even one
        $typed = $this->q(['uses' => ['res' => ['auto_sales' => false, 'sales' => [10, 90]]]]);
        $this->assertTrue($typed['uses']['res']['auto_sales']);
        $this->assertCount(4, $typed['uses']['res']['sales']);

        // a split typed by hand for the right number of years is kept
        $kept = $this->q(['uses' => ['res' => ['auto_sales' => false, 'sales' => [10, 20, 30, 40]]]]);
        $this->assertFalse($kept['uses']['res']['auto_sales']);
        $this->assertSame([10.0, 20.0, 30.0, 40.0], $kept['uses']['res']['sales']);
    }

    public function test_silly_values_are_made_safe(): void
    {
        $q = $this->q([
            'years' => 99, 'sales_start' => -5, 'land_price' => -1, 'start' => 'tomorrow', 'tax' => 500,
            'uses' => ['res' => ['area' => 'abc', 'unit_size' => 0, 'plan_id' => 'abc', 'cons' => ['curve' => 'zigzag', 'eff' => 0, 'ret' => 90, 'pay' => [['p' => 500, 'days' => -3]]]]],
            'funding' => ['loan_pct' => 130, 'cushion' => -4],
        ]);
        $this->assertSame(10, $q['years']);
        $this->assertSame(0, $q['sales_start']);
        $this->assertEquals(0.0, $q['land_price']);
        $this->assertSame(date('Y-m'), $q['start']);
        $this->assertEquals(100.0, $q['tax']);
        $this->assertEquals(2000.0, $q['uses']['res']['area']);                 // not a number: back to the template
        $this->assertEquals(1.0, $q['uses']['res']['unit_size']);
        $this->assertNull($q['uses']['res']['plan_id']);                         // a plan is a number or nothing
        $this->assertSame('s_curve', $q['uses']['res']['cons']['curve']);
        $this->assertEquals(1.0, $q['uses']['res']['cons']['eff']);
        $this->assertEquals(50.0, $q['uses']['res']['cons']['ret']);                       // retention is held to 50%
        $this->assertEquals([['p' => 100.0, 'days' => 0]], $q['uses']['res']['cons']['pay']);
        $this->assertEquals(100.0, $q['funding']['loan_pct']);
        $this->assertEquals(0.0, $q['funding']['cushion']);
    }

    public function test_a_missing_instalment_interval_is_quarterly_not_zero(): void
    {
        $q = $this->q(['land' => ['down' => 50, 'n' => 2], 'uses' => ['res' => ['area' => 100]]]);
        $this->assertSame(3, $q['land']['every']);
        $this->assertSame(7, $this->q(['uses' => ['res' => ['plan_id' => '7']]])['uses']['res']['plan_id']);
        $this->assertNull($this->q(['uses' => ['res' => ['plan_id' => -4]]])['uses']['res']['plan_id']);
    }

    public function test_units_areas_and_construction_cost(): void
    {
        $q = $this->q(['uses' => ['res' => ['area' => 2000, 'unit_size' => 120], 'com' => ['area' => 400, 'unit_size' => 60]]]);
        $this->assertSame(['res', 'com'], B::usedUses($q));
        $this->assertSame(17, B::unitCount($q, 'res'));
        $this->assertSame(7, B::unitCount($q, 'com'));
        $this->assertSame(24, B::unitsTotal($q));
        $this->assertEquals(2400.0, B::saleableTotal($q));
        $this->assertEqualsWithDelta(2400 / 0.85, B::builtArea($q), 0.0001);
        $this->assertEqualsWithDelta(2400 / 0.85 * 14000, B::constructionCost($q), 0.01);

        $typed = $this->q(['uses' => ['res' => ['area' => 2000, 'cons' => ['built' => 3000]], 'com' => ['area' => 0]]]);
        $this->assertEquals(3000.0, B::builtArea($typed));
        $this->assertEquals(42000000.0, B::constructionCost($typed));

        $none = $this->q(['uses' => ['res' => ['area' => 0], 'com' => ['area' => 0]]]);
        $this->assertSame(['res'], B::usedUses($none));                         // never an empty study
    }

    public function test_the_amount_of_a_fee_line_follows_how_it_is_charged(): void
    {
        $q = $this->q(['land_price' => 90000000, 'uses' => ['res' => ['area' => 2400, 'unit_size' => 120, 'cons' => ['built' => 3000]], 'com' => ['area' => 0]]]);
        $line = fn ($basis, $value, $vat = 0) => ['basis' => $basis, 'value' => $value, 'vat' => $vat];
        $this->assertEquals(2250000.0, B::lineAmount($q, $line('land_pct', 2.5)));
        $this->assertEquals(2565000.0, B::lineAmount($q, $line('land_pct', 2.5, 14)));        // VAT added
        $this->assertEquals(180000.0, B::lineAmount($q, $line('per_built', 60)));
        $this->assertEquals(600000.0, B::lineAmount($q, $line('per_unit', 30000)));           // 20 units
        $this->assertEquals(3000000.0, B::lineAmount($q, $line('fixed', 3000000)));
    }

    public function test_a_setup_expense_is_always_a_one_time_amount(): void
    {
        $q = $this->q(['lines' => [
            ['name' => 'Fee', 'type' => 'setup', 'basis' => 'sales_pct', 'value' => 3],
            ['name' => 'Rent', 'type' => 'setup', 'basis' => 'monthly', 'value' => 5],
            ['name' => 'Ads', 'type' => 'marketing', 'basis' => 'sales_pct', 'value' => 3],
            ['name' => '', 'type' => 'nonsense', 'basis' => 'nonsense', 'value' => 'x'],
        ]]);
        $this->assertSame('fixed', $q['lines'][0]['basis']);
        $this->assertSame('fixed', $q['lines'][1]['basis']);
        $this->assertSame('sales_pct', $q['lines'][2]['basis']);
        $this->assertSame('service', $q['lines'][3]['type']);
        $this->assertSame('Line', $q['lines'][3]['name']);
        $this->assertEquals(0.0, $q['lines'][3]['value']);
    }

    public function test_what_is_wrong_is_reported_by_kind(): void
    {
        $keys = fn (array $in) => array_column(B::issues($this->q($in)), 'key');

        $this->assertSame([], $keys([]));
        $this->assertSame(['sales_total'], $keys(['uses' => ['res' => ['auto_sales' => false, 'sales' => [10, 10, 10, 10]]]]));
        $this->assertSame(['no_plan'], $keys(['uses' => ['res' => ['plan_id' => null]]]));
        $this->assertSame([], $keys(['uses' => ['res' => ['plan_id' => 5]]]));
        $this->assertSame([], $keys(['uses' => ['res' => ['plan_id' => 5], 'com' => ['area' => 0, 'plan_id' => null]]]));      // an unused use needs no plan
        $this->assertSame(['cons_pay'], $keys(['uses' => ['res' => ['cons' => ['pay' => [['p' => 50, 'days' => 0], ['p' => 40, 'days' => 30]]]]]]));
        $this->assertSame([], $keys(['uses' => ['res' => ['cons' => ['pay' => [['p' => 100, 'days' => 0]]]]]]));         // a down payment alone is fine
        $this->assertSame([], $keys(['uses' => ['com' => ['area' => 0, 'cons' => ['pay' => [['p' => 10, 'days' => 0]]]]]]));  // an unused use is not checked
        $this->assertSame(['land_n'], $keys(['land' => ['mode' => 'installments', 'down' => 40, 'n' => 0]]));
        $this->assertSame(['land_loan_term'], $keys(['land' => ['mode' => 'loan', 'down' => 20, 'loan' => ['term' => 0]]]));
        $this->assertSame([], $keys(['land' => ['mode' => 'cash', 'down' => 40, 'n' => 0]]));
        $this->assertSame(['no_area'], $keys(['uses' => ['res' => ['area' => 0], 'com' => ['area' => 0]]]));
    }

    public function test_the_land_loan_is_cleaned_like_the_land_cost_page(): void
    {
        $q = $this->q(['land' => ['mode' => 'loan', 'down' => 20, 'loan' => ['rate' => 18, 'term' => 60, 'interval' => 'yearly', 'type' => 'nonsense', 'timing' => 'later', 'step_interval' => 'weekly']]]);
        $l = $q['land'];
        $this->assertSame('loan', $l['mode']);
        $this->assertSame('monthly', $l['loan']['interval']);          // an unknown interval falls back
        $this->assertSame('normal', $l['loan']['type']);                // an unknown loan type falls back
        $this->assertSame('end', $l['loan']['timing']);
        $this->assertSame('annual', $l['loan']['step_interval']);
        $this->assertEquals(60, $l['loan']['term']);
        $this->assertSame('loan', $this->q(['land' => ['mode' => 'loan']])['land']['mode']);
    }

    public function test_an_old_study_without_a_land_mode_keeps_its_meaning(): void
    {
        $this->assertSame('installments', $this->q(['land' => ['down' => 40, 'n' => 3]])['land']['mode']);
        $this->assertSame('cash', $this->q(['land' => ['down' => 100, 'n' => 0]])['land']['mode']);
        $this->assertSame('cash', $this->q(['land' => ['mode' => 'odd']])['land']['mode']);
    }

    public function test_the_target_percentage_is_kept_and_a_markup_equals_a_margin(): void
    {
        $this->assertSame('markup', $this->q(['target' => ['basis' => 'markup', 'pct' => 25]])['target']['basis']);
        $this->assertSame('margin', $this->q(['target' => ['basis' => 'x']])['target']['basis']);
        $this->assertEquals(20.0, $this->q([])['target']['pct']);
        $this->assertEqualsWithDelta(0.2, \App\Services\QuickStudyTarget::marginOf('markup', 25), 1e-9);
        $this->assertEqualsWithDelta(0.2, \App\Services\QuickStudyTarget::marginOf('margin', 20), 1e-9);
    }

    public function test_the_target_search_finds_the_price_change(): void
    {
        $T = \App\Services\QuickStudyTarget::class;
        $f = fn (float $x) => 0.10 + 0.002 * $x;                                  // a margin that grows with the prices
        $this->assertEqualsWithDelta(15.0, $T::bisect($f, 0.13), 0.05);          // +15% reaches a 13% margin
        $this->assertEqualsWithDelta(-10.0, $T::bisect($f, 0.08), 0.05);
        $this->assertSame(0.0, $T::bisect($f, 0.10, 0.10));                      // already met
        $this->assertNull($T::bisect($f, 0.90));                                  // not reachable by prices
        $this->assertSame($T::LOW, $T::bisect($f, -0.5));                         // met even at the lowest price
    }

    public function test_every_use_has_its_own_construction_and_the_total_is_their_sum(): void
    {
        $q = $this->q(['uses' => [
            'res' => ['area' => 1000, 'cons' => ['eff' => 80, 'rate' => 10000]],
            'com' => ['area' => 400, 'cons' => ['eff' => 100, 'rate' => 20000]],
            'adm' => ['area' => 0], 'med' => ['area' => 0],
        ]]);
        $this->assertEqualsWithDelta(1250.0, B::builtAreaOf($q, 'res'), 0.0001);
        $this->assertEqualsWithDelta(12500000.0, B::constructionCostOf($q, 'res'), 0.01);
        $this->assertEqualsWithDelta(8000000.0, B::constructionCostOf($q, 'com'), 0.01);
        $this->assertEqualsWithDelta(20500000.0, B::constructionCost($q), 0.01);
        $this->assertEqualsWithDelta(1650.0, B::builtArea($q), 0.0001);
    }

    public function test_the_contractor_terms_are_cleaned_like_the_full_study(): void
    {
        $c = $this->q(['uses' => ['res' => ['cons' => [
            'start' => 2, 'months' => 0, 'ret' => 5, 'ret_months' => 9,
            'pay' => [['p' => 20, 'days' => 0], ['p' => 50, 'days' => 45], ['p' => 30, 'days' => 90]],
        ]]]])['uses']['res']['cons'];
        $this->assertSame(1, $c['months']);                                    // a plan lasts at least a month
        $this->assertEquals(5.0, $c['ret']);
        $this->assertSame(9, $c['ret_months']);
        $this->assertSame([0, 45, 90], array_column($c['pay'], 'days'));
    }

    public function test_a_study_saved_with_one_construction_plan_is_shared_between_its_uses(): void
    {
        $old = $this->q(['uses' => ['res' => ['area' => 1500], 'com' => ['area' => 500], 'adm' => ['area' => 0], 'med' => ['area' => 0]],
            'cons' => ['built' => 4000, 'rate' => 12000, 'start' => 4, 'months' => 20, 'pay' => [['p' => 40, 'lag' => 0], ['p' => 60, 'lag' => 2]]]]);
        $this->assertEquals(3000.0, $old['uses']['res']['cons']['built']);     // by saleable area: 75% / 25%
        $this->assertEquals(1000.0, $old['uses']['com']['cons']['built']);
        $this->assertEquals(12000.0, $old['uses']['res']['cons']['rate']);
        $this->assertSame(20, $old['uses']['com']['cons']['months']);
        $this->assertSame([0, 60], array_column($old['uses']['res']['cons']['pay'], 'days'));   // 2 months became 60 days
        $this->assertEqualsWithDelta(48000000.0, B::constructionCost($old), 0.01);
    }
}
