<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

// Helpers to create the people and companies the Feature tests need.
trait MakesAccounts
{
    protected function makeCompany(array $overrides = []): Company
    {
        return Company::create(array_merge([
            'name' => 'Test Company ' . uniqid(),
            'status' => 'active',
        ], $overrides));
    }

    protected function makeUser(string $role = 'company_admin', ?Company $company = null, array $overrides = []): User
    {
        if ($role !== 'super_admin' && $company === null) {
            $company = $this->makeCompany();
        }

        $user = new User();
        $user->forceFill(array_merge([
            'name' => ucfirst(str_replace('_', ' ', $role)) . ' ' . uniqid(),
            'email' => uniqid($role . '_') . '@example.test',
            'password' => Hash::make('password'),
            'role' => $role,
            'company_id' => $role === 'super_admin' ? null : $company?->id,
            'language' => 'en',
            'theme' => 'navy',
            'is_active' => true,
            'email_verified_at' => now(),
        ], $overrides));
        $user->save();

        return $user;
    }

    /** A valid "new project" form, as the Study Info page sends it. */
    protected function projectPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Palm Heights',
            'currency' => 'EGP',
            'project_types' => ['residential'],
            'setup_type' => 'single_building',
            'start_month' => '2027-01',
            'duration_years' => 3,
            'corporate_tax_rate' => 22.5,
        ], $overrides);
    }

    /** A valid loan-calculator form (percentages as typed: 20 means 20%). */
    protected function loanPayload(array $overrides = []): array
    {
        return array_merge([
            'principal' => 1000000,
            'annual_rate' => 20,
            'term_months' => 36,
            'disbursement_date' => '2026-01-01',
            'payment_timing' => 'end',
            'installment_interval' => 'monthly',
            'schedule_type' => 'normal',
            'grace_months' => 0,
            'step_pct' => 0,
            'step_interval' => 'annual',
        ], $overrides);
    }
}
