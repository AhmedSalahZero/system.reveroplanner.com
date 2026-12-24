<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — SuperAdminSeeder
//
//  Creates the one platform-level account that isn't tied to any
//  company. Everything else (companies, Company Admins, Users) is
//  created through the app itself by this Super Admin, once logged
//  in — see CompanyController / ProvisionAccountService.
//
//  ⚠️ Change this email/password before running in anything other
//  than local development.
// ══════════════════════════════════════════════════════════════════

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'admin@magic-reveroplanner.test'],
            [
                'name'              => 'Super Admin',
                'password'          => Hash::make('password'),
                'role'              => 'super_admin',
                'company_id'        => null,
                'is_active'         => true,
                'email_verified_at' => now(),
                'language'          => 'en',
                'theme'             => 'navy',
            ]
        );

        $this->command->info('✅ Super Admin ready: admin@magic-reveroplanner.test / password');
    }
}
