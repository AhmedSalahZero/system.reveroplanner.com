<?php

namespace Tests\Support;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  MakesTenantData — fills a company with one record of EVERY kind it can
//  own (study, land, building, price card, plans, settings lists, a user …)
//  so the security tests can prove company B can never see or change them.
//
//  Rows are written straight into the database. The helper reads each
//  table's columns and fills every required column it was not told about
//  with a harmless dummy value, so it keeps working when columns are added.
// ══════════════════════════════════════════════════════════════════
trait MakesTenantData
{
    /** Insert one row; unknown keys are dropped, required columns are filled. */
    protected function insertRow(string $table, array $values = []): int
    {
        $columns = collect(Schema::getColumns($table))->keyBy('name');
        $row = array_intersect_key($values, $columns->all());

        foreach ($columns as $name => $col) {
            if (array_key_exists($name, $row) || ($col['auto_increment'] ?? false)) {
                continue;
            }
            if (in_array($name, ['created_at', 'updated_at'], true)) {
                $row[$name] = now();
                continue;
            }
            if (($col['nullable'] ?? true) || ($col['default'] ?? null) !== null) {
                continue;
            }
            $row[$name] = $name === "categories" ? "[]" : $this->dummyValueFor($col);
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    private function dummyValueFor(array $col): mixed
    {
        $type = strtolower((string) ($col['type'] ?? ''));
        $typeName = strtolower((string) ($col['type_name'] ?? ''));

        if (str_starts_with($type, 'enum')) {
            preg_match("/'([^']*)'/", (string) $col['type'], $m);

            return $m[1] ?? '';
        }
        if ($typeName === 'json' || $type === 'json') {
            return '[]';
        }
        if (in_array($typeName, ['datetime', 'timestamp'], true)) {
            return now();
        }
        if ($typeName === 'date') {
            return '2027-01-01';
        }
        if ($typeName === 'time') {
            return '00:00:00';
        }
        if (preg_match('/int|decimal|numeric|float|double|real|bit|bool/', $typeName)) {
            return 0;
        }

        return 'x';
    }

    /**
     * One of everything for a company. Every name starts with $tag
     * (for example "ZZB") so a page can be searched for leaked names.
     *
     * @return array<string,int|string>
     */
    protected function seedTenant(string $tag, Company $company): array
    {
        $cid = $company->id;
        $d = ['tag' => $tag, 'company' => $cid];

        $project = [
            'company_id' => $cid, 'currency' => 'EGP', 'start_month' => '2027-01-01',
            'duration_months' => 36, 'corporate_tax_rate' => 0,
            'project_types' => json_encode(['residential']),
        ];

        $d['project'] = $this->insertRow('projects', $project + ['name' => "$tag-project", 'setup_type' => 'multi_building']);
        $d['cproject'] = $this->insertRow('projects', $project + ['name' => "$tag-compound-project", 'setup_type' => 'compound']);

        $d['building'] = $this->insertRow('project_buildings', [
            'project_id' => $d['project'], 'name' => "$tag-building",
            'plot_area_sqm' => 100, 'count' => 1, 'permitted_construction_percent' => 50,
            'selling_structure' => 'per_floor',
        ]);
        $d['floor'] = $this->insertRow('project_building_floors', ['project_building_id' => $d['building']]);

        $d['cland'] = $this->insertRow('compound_lands', ['project_id' => $d['cproject'], 'name' => "$tag-compound-land"]);
        $d['cbuilding'] = $this->insertRow('compound_buildings', [
            'compound_land_id' => $d['cland'], 'name' => "$tag-compound-building",
            'plot_area_sqm' => 100, 'count' => 1, 'permitted_construction_percent' => 50,
            'selling_structure' => 'per_floor',
        ]);

        $d['pricecard'] = $this->insertRow('price_cards', ['project_id' => $d['project']]);
        $d['salesplan'] = $this->insertRow('sales_plans', ['project_id' => $d['project']]);

        $d['plan'] = $this->insertRow('installment_collection_plans', ['company_id' => $cid, 'name' => "$tag-plan"]);
        $d['expense'] = $this->insertRow('expense_items', ['company_id' => $cid, 'name' => "$tag-expense"]);
        $d['govtype'] = $this->insertRow('governmental_expense_types', ['company_id' => $cid, 'name' => "$tag-govtype"]);
        $d['floortype'] = $this->insertRow('floor_types', ['company_id' => $cid, 'name' => "$tag-floortype"]);
        $d['propertytype'] = $this->insertRow('property_types', ['company_id' => $cid, 'name' => "$tag-propertytype"]);
        $d['propertybank'] = $this->insertRow('property_banks', ['company_id' => $cid, 'name' => "$tag-propertybank"]);
        $d['activity'] = $this->insertRow('construction_activities', ['company_id' => $cid, 'name' => "$tag-activity"]);
        $d['type'] = $this->insertRow('service_types', ['company_id' => $cid, 'name' => "$tag-service"]);
        $d['series'] = $this->insertRow('statistica_series', [
            'company_id' => $cid, 'name' => "$tag-series", 'category' => 'commodities', 'frequency' => 'monthly', 'color' => '#1D9E75',
        ]);
        $d['entry'] = $this->insertRow('statistica_entries', ['series_id' => $d['series'], 'entry_date' => '2026-01-01', 'value' => 100]);

        $user = $this->makeUser('user', $company, ['name' => "$tag-user"]);
        $d['user'] = $user->id;

        return $d;
    }
}
