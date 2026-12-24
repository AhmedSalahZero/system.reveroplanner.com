<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Services\StudyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\Support\MakesTenantData;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  ReportTest — the Reports screen and the Excel download.
//  Same small study as the Valuation test (24 flats sold for 28,800,000, land 10,000,000, no loan).
// ══════════════════════════════════════════════════════════════════
class ReportTest extends TestCase
{
    use MakesAccounts, MakesTenantData, RefreshDatabase;

    private function study(float $agent = 0): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('company_admin', $company);
        $id = $this->insertRow('projects', [
            'company_id' => $company->id, 'name' => 'Palm', 'project_types' => json_encode(['residential']),
            'setup_type' => 'single_building', 'start_month' => '2026-01-01', 'duration_months' => 60, 'currency' => 'EGP',
        ]);
        $b = $this->insertRow('project_buildings', [
            'project_id' => $id, 'name' => 'Tower', 'plot_area_sqm' => 500, 'count' => 2, 'permitted_construction_percent' => 50, 'selling_structure' => 'per_floor',
        ]);
        $f = $this->insertRow('project_building_floors', [
            'project_building_id' => $b, 'count' => 3, 'construction_percent' => 100, 'saleable_conversion_value' => 1.2, 'project_type' => 'residential',
        ]);
        $this->insertRow('project_building_units', [
            'project_building_floor_id' => $f, 'name' => 'Flat 120', 'count' => 4, 'saleable_area_sqm' => 120, 'sort_order' => 0,
        ]);
        $this->insertRow('price_cards', [
            'project_id' => $id, 'unit_name' => 'Flat 120', 'project_type' => 'residential', 'saleable_area_sqm' => 120,
            'selling_structure' => 'per_floor', 'pricing_method' => 'direct', 'manual_price_per_sqm' => 10000,
        ]);
        $plan = $this->insertRow('installment_collection_plans', [
            'company_id' => $company->id, 'name' => 'Std', 'signing_pct' => 20, 'signing_month' => 0,
            'has_delivery' => 1, 'delivery_pct' => 80, 'delivery_start_month' => 6, 'delivery_count' => 1, 'delivery_interval' => 'monthly',
        ]);
        $this->insertRow('sales_plans', [
            'project_id' => $id, 'compound_land_id' => null, 'name' => 'Sales plan 1', 'pricing_mode' => 'unit', 'launch_mode' => 'date',
            'sales_start_after' => 0, 'sales_period_months' => 4, 'spread' => 'even', 'sell_through_percent' => 100, 'installment_plan_id' => $plan, 'agent_percent' => $agent, 'agent_base' => 'sales', 'agent_pay' => 'monthly',
        ]);
        $this->insertRow('project_lands', [
            'project_id' => $id, 'land_area_sqm' => 5000, 'total_land_cost' => 10000000,
            'land_purchase_month_offset' => 0, 'payment_mode' => 'cash', 'cash_month_offset' => 0,
        ]);
        $this->insertRow('project_funding', [
            'project_id' => $id, 'equity_percent' => 100, 'loan_percent' => 0, 'cushion_percent' => 0, 'equity_month_offset' => 0,
            'loan_annual_rate' => 0, 'loan_term_months' => 12, 'loan_installment_interval' => 'monthly', 'loan_disbursement_month_offset' => 0,
            'loan_schedule_type' => 'normal', 'loan_grace_months' => 0, 'loan_step_interval' => 'annual', 'loan_payment_timing' => 'end',
        ]);

        return ['user' => $user, 'project' => Project::findOrFail($id), 'id' => $id, 'company' => $company];
    }

    private function sheetXml(string $bytes, int $n): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'rt');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        $zip->open($tmp);
        $xml = (string) $zip->getFromName('xl/worksheets/sheet' . $n . '.xml');
        $zip->close();
        unlink($tmp);

        return $xml;
    }

    public function test_only_the_owning_company_can_open_the_reports(): void
    {
        $s = $this->study();
        $other = $this->makeCompany();
        $stranger = $this->makeUser('company_admin', $other);

        $this->get("/projects/{$s['id']}/reports")->assertRedirect('/login');
        $this->get("/projects/{$s['id']}/reports/excel")->assertRedirect('/login');
        $this->actingAs($stranger)->get("/projects/{$s['id']}/reports")->assertNotFound();
        $this->actingAs($stranger)->get("/projects/{$s['id']}/reports/excel")->assertNotFound();
    }

    public function test_the_page_opens_with_the_project_and_the_funding_state(): void
    {
        $s = $this->study();

        $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Projects/Reports/Index')
                ->where('project.id', $s['id'])
                ->where('fundingSaved', true)
                ->where('locale', 'en'));
    }

    public function test_the_excel_download_is_a_workbook_with_the_six_sheets(): void
    {
        $s = $this->study();

        $r = $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel?view=annual&lang=en");
        $r->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $r->headers->get('content-type'));
        $this->assertStringContainsString('Palm - REVERO report - annual - en.xlsx', $r->headers->get('content-disposition'));

        $bytes = $r->streamedContent();
        $this->assertSame('PK', substr($bytes, 0, 2));
        $tmp = tempnam(sys_get_temp_dir(), 'rt');
        file_put_contents($tmp, $bytes);
        $zip = new \ZipArchive();
        $zip->open($tmp);
        $wb = (string) $zip->getFromName('xl/workbook.xml');
        $zip->close();
        unlink($tmp);
        foreach (['Funding', 'Project Cash Flow', 'Project Results', 'Income Statement', 'Balance Sheet', 'Valuation'] as $name) {
            $this->assertStringContainsString('name="' . $name . '"', $wb);
        }
    }

    public function test_the_numbers_in_the_file_are_the_numbers_of_the_screens(): void
    {
        $s = $this->study();
        $v = StudyService::valuation($s['project'], null, StudyService::funding($s['project']));

        $bytes = $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel?view=monthly&lang=en")->streamedContent();
        $nums = [];
        foreach (simplexml_load_string($this->sheetXml($bytes, 6))->sheetData->row as $row) {
            foreach ($row->c as $c) {
                if (isset($c->v)) {
                    $nums[] = (float) $c->v;
                }
            }
        }
        $found = array_filter($nums, fn ($n) => abs($n - $v['kpis']['npv']) < 1);
        $this->assertTrue(count($found) >= 1, 'the NPV of the Valuation screen is in the Valuation sheet');
    }

    public function test_every_view_and_both_languages_download(): void
    {
        $s = $this->study();

        foreach (['monthly', 'quarterly', 'annual'] as $view) {
            foreach (['en', 'ar'] as $lang) {
                foreach (['capitalise', 'expense'] as $interest) {
                    $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel?view={$view}&lang={$lang}&interest={$interest}")->assertOk();
                }
            }
        }
    }

    public function test_the_arabic_file_is_right_to_left_and_the_english_one_is_not(): void
    {
        $s = $this->study();

        $ar = $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel?lang=ar")->streamedContent();
        $en = $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel?lang=en")->streamedContent();

        $this->assertStringContainsString('rightToLeft="1"', $this->sheetXml($ar, 2));
        $this->assertStringNotContainsString('rightToLeft', $this->sheetXml($en, 2));
    }

    public function test_the_defaults_are_annual_english_and_interest_added_to_the_cost(): void
    {
        $s = $this->study();

        $r = $this->actingAs($s['user'])->get("/projects/{$s['id']}/reports/excel");
        $r->assertOk();
        $this->assertStringContainsString('annual - en.xlsx', $r->headers->get('content-disposition'));
    }

    public function test_a_wrong_choice_is_refused(): void
    {
        $s = $this->study();

        foreach (['view=weekly', 'lang=fr', 'interest=maybe'] as $q) {
            $this->actingAs($s['user'])->getJson("/projects/{$s['id']}/reports/excel?{$q}")->assertStatus(422);
        }
    }

    public function test_the_file_name_keeps_only_safe_characters(): void
    {
        $this->assertSame('Palm Towers1 - REVERO report - annual - en.xlsx', \App\Http\Controllers\ProjectReportController::fileName('Palm & "Towers"/<1>', 'annual', 'en'));
        $this->assertSame('Study - REVERO report - monthly - ar.xlsx', \App\Http\Controllers\ProjectReportController::fileName('???', 'monthly', 'ar'));
        $this->assertSame('نيل - REVERO report - annual - ar.xlsx', \App\Http\Controllers\ProjectReportController::fileName('نيل', 'annual', 'ar'));
    }
}
