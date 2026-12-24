<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Oracle\Months;

// The separate calculator of the golden studies must stay separate, and must itself be right.
class OracleIsIndependentTest extends TestCase
{
    public function test_no_oracle_file_uses_the_application(): void
    {
        $files = glob(__DIR__ . '/../Oracle/*.php');
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/\bApp\\\\|\bapp\(|\bresolve\(|Illuminate\\\\/', file_get_contents($file), basename($file));
        }
    }

    public function test_the_calculator_on_flows_with_a_known_answer(): void
    {
        // 100 becomes 121 in two years: 10% a year
        $flows = Months::make()->at(0, -100)->at(24, 121);
        $this->assertEqualsWithDelta(0.10, $flows->irr(), 1e-9);
        $this->assertEqualsWithDelta(0, $flows->npv(0.10), 1e-9);
        $this->assertEqualsWithDelta(21, $flows->npv(0), 1e-9);

        $dip = Months::make()->at(0, -50)->at(1, 30)->at(2, -60)->at(3, 200);
        $this->assertSame(80.0, $dip->peakNeed());
        $this->assertSame(2, $dip->peakMonth());
        $this->assertSame([50.0, 0.0, 30.0], $dip->paidInByOwners()->take(3));
    }
}
