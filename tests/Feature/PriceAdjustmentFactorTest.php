<?php

namespace Tests\Feature;

use App\Models\PriceAdjustmentFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  PriceAdjustmentFactorTest — the Price Adjustment Factors of ONE STUDY.
//  Each study has its own list: Cement can start at 5,000 in Project A and 7,000 in Project B.
//  Worked example: Cement, base 1,000 EGP/ton, tolerance 5%. The company typed 1,030 in
//  Statistica (+3%: inside the band) and later 1,120 (+12%: outside, the full 12% counts).
// ══════════════════════════════════════════════════════════════════
class PriceAdjustmentFactorTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function admin(): array
    {
        $company = $this->makeCompany();

        return [$company, $this->makeUser('company_admin', $company), $this->project($company)];
    }

    private function project($company, string $name = 'Palm'): int
    {
        return $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => $name, 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
    }

    private function factorRow($company, int $project, array $o = []): int
    {
        return $this->insertRow('price_adjustment_factors', array_merge(['company_id' => $company->id, 'project_id' => $project, 'name' => 'Cement', 'base_price' => 1000, 'tolerance_percent' => 5], $o));
    }

    private function series($company, string $name = 'Cement', array $prices = []): int
    {
        $id = $this->insertRow('statistica_series', ['company_id' => $company->id, 'name' => $name, 'unit' => 'EGP/ton', 'color' => '#3b82f6', 'is_active' => 1]);
        foreach ($prices as $date => $value) {
            $this->insertRow('statistica_entries', ['series_id' => $id, 'entry_date' => $date, 'value' => $value]);
        }

        return $id;
    }

    private function body(int $seriesId, array $o = []): array
    {
        return array_replace(['name' => 'Cement', 'unit' => 'EGP/ton', 'statistica_series_id' => $seriesId, 'base_price' => 1000, 'base_date' => '2027-01-01', 'tolerance_percent' => 5], $o);
    }

    public function test_the_page_lists_only_my_companys_factors_with_their_status(): void
    {
        [$company, $user, $pid] = $this->admin();
        $inside = $this->series($company, 'Cement', ['2027-01-15' => 1000, '2027-02-15' => 1030]);
        $outside = $this->series($company, 'Steel', ['2027-01-15' => 30000, '2027-02-15' => 33600]);
        $this->insertRow('price_adjustment_factors', ['company_id' => $company->id, 'project_id' => $pid, 'name' => 'Cement', 'statistica_series_id' => $inside, 'base_price' => 1000, 'tolerance_percent' => 5, 'sort_order' => 1]);
        $this->insertRow('price_adjustment_factors', ['company_id' => $company->id, 'project_id' => $pid, 'name' => 'Steel', 'statistica_series_id' => $outside, 'base_price' => 30000, 'tolerance_percent' => 5, 'sort_order' => 2]);
        $this->insertRow('price_adjustment_factors', ['company_id' => $company->id, 'project_id' => $pid, 'name' => 'Fuel', 'statistica_series_id' => null, 'base_price' => 10, 'tolerance_percent' => 5, 'sort_order' => 3]);
        $this->insertRow('price_adjustment_factors', ['company_id' => $company->id, 'project_id' => $this->project($company, 'Other study'), 'name' => 'Other Study Price', 'base_price' => 1, 'tolerance_percent' => 5]);

        $this->actingAs($user)->get("/projects/{$pid}/price-factors")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Projects/PriceFactors/Index')
                ->has('factors', 3)
                ->where('factors.0.name', 'Cement')->where('factors.0.status', 'inside')->where('factors.0.price_now', 1030)->where('factors.0.change_percent', 3)
                ->where('factors.1.status', 'adjusting')->where('factors.1.change_percent', 12)
                ->where('factors.2.status', 'no_price')
                ->has('series', 2))
            ->assertDontSee('Other Study Price');
    }

    public function test_a_factor_can_be_added_changed_and_deleted(): void
    {
        [$company, $user, $pid] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($series))
            ->assertRedirect("/projects/{$pid}/price-factors")->assertSessionHas('success');
        $factor = PriceAdjustmentFactor::where('project_id', $pid)->firstOrFail();
        $this->assertSame(1000.0, $factor->base_price);
        $this->assertSame(5.0, $factor->tolerance_percent);

        $this->actingAs($user)->put("/projects/{$pid}/price-factors/{$factor->id}", $this->body($series, ['name' => 'Cement 42.5', 'tolerance_percent' => 7.5]))
            ->assertRedirect("/projects/{$pid}/price-factors")->assertSessionHas('success');
        $this->assertSame('Cement 42.5', $factor->fresh()->name);
        $this->assertSame(7.5, $factor->fresh()->tolerance_percent);

        $this->actingAs($user)->delete("/projects/{$pid}/price-factors/{$factor->id}")->assertRedirect("/projects/{$pid}/price-factors");
        $this->assertNull(PriceAdjustmentFactor::find($factor->id));
    }

    public function test_bad_input_is_refused_on_the_right_boxes(): void
    {
        [$company, $user, $pid] = $this->admin();
        $series = $this->series($company);

        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($series, ['name' => '']))->assertSessionHasErrors('name');
        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($series, ['base_price' => 0]))->assertSessionHasErrors('base_price');
        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($series, ['tolerance_percent' => 80]))->assertSessionHasErrors('tolerance_percent');
        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($series, ['statistica_series_id' => null]))->assertSessionHasErrors('statistica_series_id');
        $this->assertSame(0, PriceAdjustmentFactor::count());
    }

    public function test_a_factor_cannot_use_another_companys_price_series(): void
    {
        [, $user, $pid] = $this->admin();
        $other = $this->makeCompany();
        $theirs = $this->series($other, 'Their Cement');

        $this->actingAs($user)->post("/projects/{$pid}/price-factors", $this->body($theirs))->assertSessionHasErrors('statistica_series_id');
        $this->assertSame(0, PriceAdjustmentFactor::count());
    }

    public function test_another_company_cannot_change_or_delete_my_factor(): void
    {
        [$company, , $pid] = $this->admin();
        $series = $this->series($company);
        $factor = PriceAdjustmentFactor::create(['company_id' => $company->id, 'project_id' => $pid, 'name' => 'Cement', 'statistica_series_id' => $series, 'base_price' => 1000, 'tolerance_percent' => 5]);
        $otherCompany = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $otherCompany);

        $this->actingAs($stranger)->put("/projects/{$pid}/price-factors/{$factor->id}", $this->body($this->series($otherCompany), ['name' => 'Hacked']))->assertNotFound();
        $this->actingAs($stranger)->delete("/projects/{$pid}/price-factors/{$factor->id}")->assertNotFound();
        $this->assertSame('Cement', $factor->fresh()->name);
    }

    public function test_the_same_price_can_have_a_different_base_price_in_each_study(): void
    {
        [$company, $user, $a] = $this->admin();
        $b = $this->project($company, 'Project B');
        $series = $this->series($company, 'Cement', ['2027-01-15' => 7350]);

        $this->actingAs($user)->post("/projects/{$a}/price-factors", $this->body($series, ['base_price' => 5000]))->assertSessionHasNoErrors();
        $this->actingAs($user)->post("/projects/{$b}/price-factors", $this->body($series, ['base_price' => 7000]))->assertSessionHasNoErrors();

        $this->actingAs($user)->get("/projects/{$a}/price-factors")->assertInertia(fn ($p) => $p->has('factors', 1)
            ->where('factors.0.base_price', 5000)->where('factors.0.change_percent', 47)->where('factors.0.status', 'adjusting'));
        $this->actingAs($user)->get("/projects/{$b}/price-factors")->assertInertia(fn ($p) => $p->has('factors', 1)
            ->where('factors.0.base_price', 7000)->where('factors.0.change_percent', 5)->where('factors.0.status', 'inside'));
    }

    public function test_a_factor_of_one_study_cannot_be_changed_through_another_study(): void
    {
        [$company, $user, $a] = $this->admin();
        $b = $this->project($company, 'Project B');
        $series = $this->series($company);
        $factor = PriceAdjustmentFactor::create(['company_id' => $company->id, 'project_id' => $a, 'name' => 'Cement', 'statistica_series_id' => $series, 'base_price' => 1000, 'tolerance_percent' => 5]);

        $this->actingAs($user)->put("/projects/{$b}/price-factors/{$factor->id}", $this->body($series, ['name' => 'Moved']))->assertNotFound();
        $this->actingAs($user)->delete("/projects/{$b}/price-factors/{$factor->id}")->assertNotFound();
        $this->assertSame('Cement', $factor->fresh()->name);
    }

    public function test_another_company_cannot_open_or_add_to_my_study(): void
    {
        [, , $pid] = $this->admin();
        $stranger = $this->makeUser('company_admin', $this->makeCompany());

        $this->actingAs($stranger)->get("/projects/{$pid}/price-factors")->assertNotFound();
        $this->actingAs($stranger)->post("/projects/{$pid}/price-factors", $this->body(1))->assertNotFound();
    }

    public function test_deleting_a_study_removes_its_factors(): void
    {
        [$company, , $pid] = $this->admin();
        $this->factorRow($company, $pid);

        DB::table('projects')->where('id', $pid)->delete();

        $this->assertSame(0, DB::table('price_adjustment_factors')->count());
    }
}
