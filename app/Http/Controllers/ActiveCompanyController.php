<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;

// ══════════════════════════════════════════════════════════════════
//  ActiveCompanyController — Super Admin only
//
//  open()  → Super Admin clicks "Open" on a company from the
//            Companies Index. Stores the company id in session and
//            drops them into that company's dashboard with full
//            access, same as a Company Admin would see.
//  exit()  → leaves the opened company, back to the Companies Index.
//
//  Company Admins / Users never hit these routes — their company is
//  fixed to their own account (see ResolveActiveCompany middleware).
// ══════════════════════════════════════════════════════════════════

class ActiveCompanyController extends Controller
{
    public function open(Company $company): RedirectResponse
    {
        session(['active_company_id' => $company->id]);

        return redirect()->route('home');
    }

    public function exit(): RedirectResponse
    {
        session()->forget('active_company_id');

        return redirect()->route('companies.index');
    }
}
