<?php

namespace Tests\Browser\Kit;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BuildsFullCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  The data of the browser tests: a company with one of everything, a study with a very long name and
//  amounts in the billions, a company with nothing in it, and one account for each role.
//  Started by env.js, never by the normal test runs.
// ══════════════════════════════════════════════════════════════════
class SeedBrowserData extends TestCase
{
    use BuildsFullCompany;

    public function test_seed(): void
    {
        $this->assertSame('revero_browser_test', DB::connection()->getDatabaseName(), 'STOP: this is not the browser test database');
        $run = (string) getenv('BROWSER_RUN');
        $this->assertDirectoryExists($run);
        $password = Hash::make((string) file_get_contents("$run/password"));
        $account = fn (User $user, string $name) => $user->forceFill(['email' => "$name@browser.test", 'name' => ucfirst($name) . ' Browser', 'password' => $password])->save();

        $full = $this->fullCompany('Palm');
        DB::table('companies')->where('id', $full['company'])->update(['name' => 'Palm Developments']);

        // names and amounts at the edge of what a real developer types
        $big = $this->saveStudy(['name' => 'New Administrative Capital Central Business District Mixed Use Towers and Boulevard Phase Two', 'setup_type' => 'multi_building',
            'start_month' => '2026-01', 'duration_years' => 10, 'corporate_tax_rate' => 22.5]);
        $this->saveLand($big, 210000, 8750000000);
        $this->saveProperty($big, [['Three bedroom apartment with garden view', 2400, 165.75], ['Rented apartment', 300, 120]], 'residential', ['name' => 'Boulevard residential towers with podium and underground parking']);
        $this->saveSetup($big, ['amount' => 1250000000, 'name' => 'Governmental fees, permits, licences and utility connections']);
        $this->savePrice($big, 'Three bedroom apartment with garden view', 165.75, 98750);
        [$flat, $rented] = [$this->unitKey($big, 'Three bedroom apartment with garden view'), $this->unitKey($big, 'Rented apartment')];
        $this->saveSales($big, ['sales_period_months' => 48, 'installment_plan_id' => $full['params']['buildings']['installmentPlan'], 'agent_percent' => 2,
            'unit_rows' => [['key' => $flat, 'units_for_sale' => 2400], ['key' => $rented, 'units_for_sale' => 0]]]);
        $this->saveRent($big, ['rent_duration_months' => 60, 'unit_rows' => [['key' => $rented, 'units_for_rent' => 300, 'rent_per_unit' => 185000]]]);
        $this->saveConstruction($big, ['rate' => 14500000000, 'duration_months' => 42]);
        $this->saveSoftCosts($big, ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 18500000, 'duration_months' => 60]);
        $this->saveFunding($big, ['loan_percent' => 50, 'cushion_percent' => 5, 'loan_annual_rate' => 24, 'loan_term_months' => 48]);
        $this->saveValuation($big, 25, 9);

        $this->submit('post', 'projects.duplicate', [$big], []);
        $copy = (int) \App\Models\Project::query()->max('id');

        // a study and a Quick Study that together.spec.js saves from two people at the same moment, with the forms it sends
        $plan = $full['params']['buildings']['installmentPlan'];
        $from = count($this->sent);
        $race = $this->saveStudy(['name' => 'Saved by two people', 'setup_type' => 'multi_building', 'start_month' => '2026-01']);
        $this->saveLand($race, 2000, 5000000);
        $this->saveProperty($race, [['Flat', 10, 100], ['Rented flat', 4, 100]]);
        $this->savePrice($race, 'Flat', 100, 20000);
        $this->saveSetup($race, ['amount' => 400000], ['name' => 'Design approval', 'amount' => 150000]);
        [$sold, $let] = [$this->unitKey($race, 'Flat'), $this->unitKey($race, 'Rented flat')];
        $this->saveSales($race, ['sales_period_months' => 6, 'installment_plan_id' => $plan, 'unit_rows' => [['key' => $sold, 'units_for_sale' => 10], ['key' => $let, 'units_for_sale' => 0]]]);
        $this->saveRent($race, ['unit_rows' => [['key' => $let, 'units_for_rent' => 4, 'rent_per_unit' => 15000]]]);
        $this->saveConstruction($race, ['rate' => 12000000, 'duration_months' => 10]);
        $this->saveSoftCosts($race, ['category' => 'general_expense', 'amount_type' => 'monthly', 'amount' => 50000, 'duration_months' => 12]);
        $this->saveFunding($race, ['loan_percent' => 40, 'loan_annual_rate' => 20, 'loan_term_months' => 24]);
        $this->saveValuation($race, 20, 9);
        $this->submit('post', 'quick-studies.store', [], ['name' => 'Quick by two people']);
        $raceQuick = (int) DB::table('projects')->max('id');
        $inputs = $this->get(route('quick-studies.edit', $raceQuick))->assertOk()->viewData('page')['props']['inputs'];
        $this->submit('put', 'quick-studies.update', [$raceQuick], ['inputs' => json_decode(json_encode($inputs), true)]);
        // a study with nothing entered yet, and one that may have a single building only
        $bare = $this->saveStudy(['name' => 'Nothing entered yet', 'setup_type' => 'single_building', 'start_month' => '2026-01']);
        // a company with two admins, each able to switch the other off
        $two = $this->makeCompany(['name' => 'Two Admins']);
        [$chief, $deputy] = [$this->makeUser('company_admin', $two), $this->makeUser('company_admin', $two)];
        $forms = [];
        foreach (array_slice($this->sent, $from) as $form) {
            $forms[$form['route']] = ['method' => $form['method'], 'url' => route($form['route'], $form['params'], false), 'data' => $form['data']];
        }

        // the accounts last: a new password closes the session that is filling the data
        $account($full['admin'], 'admin');
        $company = \App\Models\Company::findOrFail($full['company']);
        $account($this->makeUser('user', $company), 'user');
        $account($this->makeUser('super_admin'), 'super');
        $account($this->makeUser('company_admin', $this->makeCompany(['name' => 'Empty Company'])), 'empty');

        // the same roles with Arabic saved as their language, as the language button does it
        foreach (['admin' => ['company_admin', $company], 'user' => ['user', $company], 'super' => ['super_admin', null], 'empty' => ['company_admin', \App\Models\User::where('email', 'empty@browser.test')->first()->company]] as $name => [$role, $in]) {
            $arabic = $in ? $this->makeUser($role, $in) : $this->makeUser($role);
            $account($arabic, "$name-ar");
            $arabic->forceFill(['name' => ucfirst($name) . ' Browser', 'language' => 'ar'])->save();
        }

        $new = $this->makeUser('user', $company);
        $account($new, 'newcomer');
        $new->forceFill(['email_verified_at' => null])->save();   // has not typed the code of the email yet
        $account($this->makeUser('user', $company), 'forgetful');
        $account($chief, 'chief');
        $account($deputy, 'deputy');

        $p = $full['params'];
        file_put_contents("$run/ids.json", json_encode(['buildings' => $p['buildings'], 'compound' => $p['compound'], 'quick' => $p['quick'], 'big' => ['project' => $big, 'card' => ['unit_name' => 'Rented apartment', 'floor_type_id' => $this->lists['floor'], 'project_type' => 'residential', 'saleable_area_sqm' => 120, 'selling_structure' => 'per_floor']], 'copy' => ['project' => $copy], 'race' => ['project' => $race, 'quick' => $raceQuick, 'forms' => $forms, 'bare' => $bare, 'chief' => $chief->id, 'deputy' => $deputy->id, 'twoAdmins' => $two->id], 'company' => $full['company']]));
    }
}
