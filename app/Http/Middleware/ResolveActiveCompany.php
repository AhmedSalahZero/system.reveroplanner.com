<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// ══════════════════════════════════════════════════════════════════
//  ResolveActiveCompany Middleware
//
//  Figures out "which company is this request working inside" and
//  makes it available as $request->activeCompany() everywhere
//  downstream (controllers, policies), so nothing has to branch on
//  role to know the current company.
//
//  - Company Admin / User → always their own company (users.company_id).
//  - Super Admin → whichever company they last "opened" via
//    ActiveCompanyController, tracked in session('active_company_id').
//    If they haven't opened one yet, there is no active company and
//    they're redirected to the Companies Index to pick one.
//
//  Apply this to every route that touches company-scoped data
//  (projects and everything under them, company user management,
//  the aggregated dashboard) — never query those tables without it.
// ══════════════════════════════════════════════════════════════════

class ResolveActiveCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            $companyId = session('active_company_id');
            $company   = $companyId ? Company::find($companyId) : null;

            if (! $company) {
                return redirect()->route('companies.index')
                    ->with('info', __('errors.no_active_company'));
            }
        } else {
            // Company Admin / User — always scoped to their own company.
            $company = $user->company;

            if (! $company) {
                // Shouldn't happen in practice (every non-super-admin user
                // must have a company_id), but fail safe rather than leak
                // an unscoped view of the app.
                abort(403, __('errors.forbidden'));
            }
        }

        $request->attributes->set('activeCompany', $company);

        return $next($request);
    }
}
