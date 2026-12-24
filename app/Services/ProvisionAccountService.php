<?php

namespace App\Services;

use App\Support\CompanyDefaults;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

// ══════════════════════════════════════════════════════════════════
//  Magic ReveroPlanner — ProvisionAccountService
//  Location: app/Services/ProvisionAccountService.php
//
//  There is no public registration. Every account is created by
//  someone else — a Super Admin or Company Admin, from the Companies
//  / Users screens.
//
//  Company creation and User/Admin creation are two separate steps
//  (createCompany(), then provision() from the Users screen once the
//  company is open) — matching vero-property's actual flow. An
//  earlier pass fused them into one "New Company" form; that's been
//  reverted per direct feedback that it didn't match any of the
//  reference apps.
//
//  provision() sets the password directly when the person creating
//  the account provides one — matching vero-property's UserForm
//  (Password / Confirm Password fields, set on the spot). If no
//  password is given, it falls back to the original behavior: a
//  random unshared password plus a "set your password" email via
//  Laravel's password-reset flow. Both paths stay available since
//  some other flow (see CompanyController::store — a Super Admin
//  bootstrapping a brand-new company for a client who isn't in the
//  room to set their own password) may still want the invite-email
//  path; the Users screen itself always takes the direct-password
//  path now.
// ══════════════════════════════════════════════════════════════════

class ProvisionAccountService
{
    /**
     * Create a new Company on its own — no bundled admin.
     */
    public function createCompany(array $companyFields, User $createdBy): Company
    {
        $company = Company::create([
            ...$companyFields,
            'status'     => $companyFields['status'] ?? 'active',
            'created_by' => $createdBy->id,
        ]);

        // Every company starts with the governmental expenses and the
        // construction activities of the planner (it can edit them).
        CompanyDefaults::seed($company);

        return $company;
    }

    /**
     * Create a Company Admin or User within an existing company.
     * Used by both the Super Admin (while a company is open) and by
     * Company Admins themselves.
     *
     * @param string|null $password  If given, set directly and the
     *        account is immediately usable — no email sent. If null,
     *        falls back to a random unshared password + "set your
     *        password" email (the original invite-only behavior).
     */
    public function provision(
        Company $company,
        string $name,
        string $email,
        string $role,
        array $extra = [],
        ?string $password = null,
        ?User $createdBy = null,
    ): User {
        $user = User::create([
            'name'              => $name,
            'email'             => $email,
            'password'          => Hash::make($password ?? Str::random(40)),
            'role'              => $role,
            'company_id'        => $company->id,
            'created_by'        => $createdBy?->id,
            'language'          => 'en',
            'theme'             => 'navy',
            'is_active'         => $extra['is_active'] ?? true,
            'email_verified_at' => now(), // a trusted admin created this account
            'phone'             => $extra['phone'] ?? null,
            'job_title'         => $extra['job_title'] ?? null,
            // Only meaningful when role === company_admin — the
            // controller is responsible for nulling this out otherwise.
            'admin_user_limit'  => $extra['admin_user_limit'] ?? null,
        ]);

        event(new Registered($user));

        if (!$password) {
            // Reuses the existing password-reset flow: same email template,
            // same reset-password page, same NewPasswordController.
            Password::sendResetLink(['email' => $user->email]);
        }

        return $user;
    }
}
