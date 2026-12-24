<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\MakesAccounts;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  CurrentCompanyTest — every page is given the name of the company the person works in,
//  so the top bar can show it.
// ══════════════════════════════════════════════════════════════════
class CurrentCompanyTest extends TestCase
{
    use MakesAccounts, RefreshDatabase;

    public function test_a_company_admin_gets_their_own_company_name(): void
    {
        $company = $this->makeCompany(['name' => 'Vero ER']);
        $admin = $this->makeUser('company_admin', $company);

        $this->actingAs($admin)->get('/settings/installment-plans')->assertInertia(fn ($p) => $p
            ->where('currentCompany.id', $company->id)
            ->where('currentCompany.name', 'Vero ER'));
    }

    public function test_a_company_user_gets_their_own_company_name(): void
    {
        $company = $this->makeCompany(['name' => 'Delta Homes']);
        $user = $this->makeUser('user', $company);

        $this->actingAs($user)->get('/settings/installment-plans')->assertInertia(fn ($p) => $p
            ->where('currentCompany.name', 'Delta Homes'));
    }

    public function test_a_super_admin_who_has_not_opened_a_company_gets_none(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->get('/companies')->assertInertia(fn ($p) => $p->where('currentCompany', null));
    }

    public function test_the_name_is_the_one_of_the_signed_in_persons_company_only(): void
    {
        $mine = $this->makeCompany(['name' => 'Mine Ltd']);
        $this->makeCompany(['name' => 'Other Ltd']);
        $admin = $this->makeUser('company_admin', $mine);

        $this->actingAs($admin)->get('/settings/installment-plans')->assertInertia(fn ($p) => $p
            ->where('currentCompany.name', 'Mine Ltd'));
    }
}
