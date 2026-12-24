<?php

namespace Tests\Unit;

use App\Services\DeliveryRecognitionEngine;
use PHPUnit\Framework\TestCase;

// ══════════════════════════════════════════════════════════════════
//  DeliveryRecognitionEngineTest — revenue at delivery, advances, receivables (no database).
//  Every number can be worked out by hand. The main case:
//
//    One sale of 1,000,000 in month 0, paid 10% at signing, 20% in months 3, 6, 9 and 12,
//    and 10% with the delivery payment 24 months after the sale (a 36-month study).
//    Construction ends in month 18.
//      delivery = month 24 (the plan's delivery month, later than construction end)
//      revenue  = 1,000,000 in month 24, nothing before
//      advances = what the buyer paid so far, until delivery
// ══════════════════════════════════════════════════════════════════
class DeliveryRecognitionEngineTest extends TestCase
{
    private function planEvents(): array
    {
        return [
            ['pct' => 10, 'month' => 0, 'type' => 'signing'],
            ['pct' => 20, 'month' => 3, 'type' => 'installment'],
            ['pct' => 20, 'month' => 6, 'type' => 'installment'],
            ['pct' => 20, 'month' => 9, 'type' => 'installment'],
            ['pct' => 20, 'month' => 12, 'type' => 'installment'],
            ['pct' => 10, 'month' => 24, 'type' => 'delivery'],
        ];
    }

    private function input(array $over = []): array
    {
        return array_merge([
            'months' => 36,
            'construction_end' => 18,
            'cohorts' => [['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 24, 'events' => $this->planEvents()]],
        ], $over);
    }

    public function test_revenue_is_booked_in_the_delivery_month_only(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input());

        $this->assertEqualsWithDelta(0, $r['revenue'][23], 0.001);
        $this->assertEqualsWithDelta(1000000, $r['revenue'][24], 0.001);
        $this->assertEqualsWithDelta(1000000, $r['totals']['revenue'], 0.001);
        $this->assertSame(24, $r['deliveries'][0]['delivery_month']);
        $this->assertSame([], $r['warnings']);
    }

    public function test_the_sale_is_booked_when_signed_and_cash_follows_the_plan(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input());

        $this->assertEqualsWithDelta(1000000, $r['sales_booked'][0], 0.001);
        $this->assertEqualsWithDelta(100000, $r['collections'][0], 0.001);
        $this->assertEqualsWithDelta(200000, $r['collections'][3], 0.001);
        $this->assertEqualsWithDelta(200000, $r['collections'][12], 0.001);
        $this->assertEqualsWithDelta(100000, $r['collections'][24], 0.001);
        $this->assertEqualsWithDelta(1000000, $r['totals']['collections'], 0.001);
    }

    public function test_money_paid_before_delivery_is_a_customer_advance(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input());

        $this->assertEqualsWithDelta(100000, $r['advances'][0], 0.001);
        $this->assertEqualsWithDelta(300000, $r['advances'][3], 0.001);
        $this->assertEqualsWithDelta(900000, $r['advances'][12], 0.001);
        $this->assertEqualsWithDelta(900000, $r['advances'][23], 0.001);
        // delivered and fully paid: nothing is owed either way
        $this->assertEqualsWithDelta(0, $r['advances'][24], 0.001);
        $this->assertEqualsWithDelta(0, $r['receivables'][24], 0.001);
    }

    public function test_a_unit_delivered_before_it_is_fully_paid_leaves_a_receivable(): void
    {
        // delivery is month 6 on the plan, construction ends in 6, the last 10% comes in month 24
        $r = DeliveryRecognitionEngine::compute($this->input([
            'construction_end' => 6,
            'cohorts' => [['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 6, 'events' => $this->planEvents()]],
        ]));

        $this->assertEqualsWithDelta(1000000, $r['revenue'][6], 0.001);
        // paid by month 6: 10% + 20% + 20% = 500,000, so 500,000 is owed
        $this->assertEqualsWithDelta(500000, $r['receivables'][6], 0.001);
        $this->assertEqualsWithDelta(0, $r['advances'][6], 0.001);
        $this->assertEqualsWithDelta(100000, $r['receivables'][12], 0.001);
        $this->assertEqualsWithDelta(100000, $r['receivables'][23], 0.001);
        $this->assertEqualsWithDelta(0, $r['receivables'][24], 0.001);
    }

    public function test_the_books_always_balance_each_month(): void
    {
        // collected so far = revenue so far − receivables + advances
        $r = DeliveryRecognitionEngine::compute($this->input([
            'construction_end' => 18,
            'cohorts' => [
                ['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 6, 'events' => $this->planEvents()],
                ['sale_month' => 5, 'value' => 400000, 'delivery_offset' => 30, 'events' => $this->planEvents()],
            ],
        ]));

        $cumCollected = 0.0;
        $cumRevenue = 0.0;
        for ($m = 0; $m < 36; $m++) {
            $cumCollected += $r['collections'][$m];
            $cumRevenue += $r['revenue'][$m];
            $this->assertEqualsWithDelta($cumCollected, $cumRevenue - $r['receivables'][$m] + $r['advances'][$m], 0.05, "month $m");
        }
    }

    // ── the delivery month rules ────────────────────────────────

    public function test_a_unit_cannot_be_delivered_before_it_is_built(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'cohorts' => [['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 6, 'events' => $this->planEvents()]],
        ]));

        $this->assertSame(18, $r['deliveries'][0]['delivery_month']);
        $this->assertEqualsWithDelta(1000000, $r['revenue'][18], 0.001);
        $this->assertSame(1, $r['warnings']['delivery_moved_to_construction_end']);
    }

    public function test_a_plan_without_a_delivery_payment_delivers_when_construction_ends(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'cohorts' => [['sale_month' => 2, 'value' => 500000, 'delivery_offset' => null, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]));

        $this->assertSame(18, $r['deliveries'][0]['delivery_month']);
        $this->assertEqualsWithDelta(500000, $r['revenue'][18], 0.001);
        $this->assertSame([], $r['warnings']);
    }

    public function test_a_sale_after_construction_ends_is_delivered_at_the_plan_month(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'cohorts' => [['sale_month' => 20, 'value' => 500000, 'delivery_offset' => 3, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]));

        $this->assertSame(23, $r['deliveries'][0]['delivery_month']);
    }

    public function test_a_sale_after_construction_ends_with_no_delivery_payment_is_delivered_at_once(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'cohorts' => [['sale_month' => 20, 'value' => 500000, 'delivery_offset' => null, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]));

        $this->assertSame(20, $r['deliveries'][0]['delivery_month']);
    }

    public function test_without_a_construction_end_the_plan_month_is_used_and_flagged(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'construction_end' => null,
            'cohorts' => [['sale_month' => 4, 'value' => 100000, 'delivery_offset' => 10, 'events' => [['pct' => 100, 'month' => 0]]]],
        ]));

        $this->assertSame(14, $r['deliveries'][0]['delivery_month']);
        $this->assertSame(1, $r['warnings']['no_construction_end']);
    }

    public function test_delivery_month_helper(): void
    {
        $this->assertSame([24, null], DeliveryRecognitionEngine::deliveryMonth(0, 24, 18));
        $this->assertSame([18, 'delivery_moved_to_construction_end'], DeliveryRecognitionEngine::deliveryMonth(0, 6, 18));
        $this->assertSame([18, null], DeliveryRecognitionEngine::deliveryMonth(0, null, 18));
        $this->assertSame([5, 'no_construction_end'], DeliveryRecognitionEngine::deliveryMonth(5, null, null));
    }

    // ── maintenance deposit, several sales, outside the study ───

    public function test_the_maintenance_payment_is_a_deposit_not_revenue(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'months' => 24,
            'construction_end' => 6,
            'cohorts' => [['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => null, 'events' => [
                ['pct' => 90, 'month' => 0, 'type' => 'installment'],
                ['pct' => 10, 'month' => 12, 'type' => 'maintenance'],
            ]]],
        ]));

        $this->assertEqualsWithDelta(900000, $r['revenue'][6], 0.001);
        $this->assertEqualsWithDelta(900000, $r['totals']['collections'], 0.001);
        $this->assertEqualsWithDelta(100000, $r['deposit_cash'][12], 0.001);
        $this->assertEqualsWithDelta(0, $r['deposits'][11], 0.001);
        $this->assertEqualsWithDelta(100000, $r['deposits'][12], 0.001);
        $this->assertEqualsWithDelta(100000, $r['deposits'][23], 0.001);
        $this->assertEqualsWithDelta(900000, $r['advances'][5], 0.001);
        $this->assertEqualsWithDelta(0, $r['receivables'][6], 0.001);
    }

    public function test_two_sales_are_delivered_in_their_own_months(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'cohorts' => [
                ['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 24, 'events' => [['pct' => 100, 'month' => 0]]],
                ['sale_month' => 6, 'value' => 600000, 'delivery_offset' => 24, 'events' => [['pct' => 100, 'month' => 0]]],
            ],
        ]));

        $this->assertEqualsWithDelta(1000000, $r['revenue'][24], 0.001);
        $this->assertEqualsWithDelta(600000, $r['revenue'][30], 0.001);
        $this->assertEqualsWithDelta(1600000, $r['totals']['revenue'], 0.001);
        // before month 24 both are advances; after the first is delivered only the second is
        $this->assertEqualsWithDelta(1600000, $r['advances'][23], 0.001);
        $this->assertEqualsWithDelta(600000, $r['advances'][29], 0.001);
        $this->assertEqualsWithDelta(0, $r['advances'][30], 0.001);
    }

    public function test_revenue_after_the_study_is_reported_not_lost(): void
    {
        $r = DeliveryRecognitionEngine::compute($this->input([
            'months' => 12,
            'cohorts' => [['sale_month' => 0, 'value' => 1000000, 'delivery_offset' => 24, 'events' => $this->planEvents()]],
        ]));

        $this->assertEqualsWithDelta(0, $r['totals']['revenue'], 0.001);
        $this->assertEqualsWithDelta(1000000, $r['totals']['revenue_after_study'], 0.001);
        // the instalment of month 12 (200,000) and the delivery payment of month 24 (100,000) fall after a 12-month study
        $this->assertEqualsWithDelta(300000, $r['totals']['cash_after_study'], 0.001);
    }

    public function test_no_sales_gives_zeros(): void
    {
        $r = DeliveryRecognitionEngine::compute(['months' => 12, 'construction_end' => 6, 'cohorts' => []]);

        $this->assertSame(12, count($r['revenue']));
        $this->assertEqualsWithDelta(0, array_sum($r['revenue']), 0.001);
        $this->assertSame([], $r['deliveries']);
    }

    public function test_sales_net_is_the_contract_value_without_the_maintenance_deposit_in_the_sale_month(): void
    {
        $events = [['pct' => 20, 'month' => 0, 'type' => 'signing'], ['pct' => 70, 'month' => 6, 'type' => 'installment'], ['pct' => 10, 'month' => 12, 'type' => 'maintenance']];
        $r = DeliveryRecognitionEngine::compute(['months' => 24, 'construction_end' => 10, 'cohorts' => [
            ['sale_month' => 2, 'value' => 1000000, 'delivery_offset' => 6, 'events' => $events],
            ['sale_month' => 3, 'value' => 500000, 'delivery_offset' => 6, 'events' => $events],
        ]]);

        $this->assertEqualsWithDelta(1000000, $r['sales_booked'][2], 0.001);
        $this->assertEqualsWithDelta(900000, $r['sales_net'][2], 0.001);
        $this->assertEqualsWithDelta(450000, $r['sales_net'][3], 0.001);
        $this->assertEqualsWithDelta(0, $r['sales_net'][4], 0.001);
        $this->assertEqualsWithDelta(1350000, array_sum($r['sales_net']), 0.001);
    }
}
