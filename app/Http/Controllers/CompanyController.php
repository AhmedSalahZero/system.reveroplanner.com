<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\CompanyRemover;
use App\Services\ProvisionAccountService;
use App\Services\CompanySubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

// ══════════════════════════════════════════════════════════════════
//  CompanyController — Super Admin only
//
//  index()  → the page Super Admin lands on after login: every
//             company, each with an "Open" button (see
//             ActiveCompanyController::open)
//  create() → form to add a new company (business fields only — no
//             admin creation here; add the first Company Admin from
//             the Users screen after opening the company, same as
//             every other user)
//  store()  → creates the company (see ProvisionAccountService)
//  status() → activates or deactivates it; nothing is deleted
//  destroy() → removes it for good (see CompanyRemover)
// ══════════════════════════════════════════════════════════════════

class CompanyController extends Controller
{
    public function __construct(
        private readonly ProvisionAccountService $provisionAccount,
    ) {}

    public function index(): Response
    {
        $companies = Company::withCount('users')
            ->orderBy('name')
            ->get()
            ->map(fn (Company $company) => [
                'id'         => $company->id,
                'name'       => $company->name,
                'status'     => $company->status,
                'user_count' => $company->users_count,
                'open_url'   => route('companies.open', $company),
                'subscription' => app(CompanySubscriptionService::class)->summary($company),
            ]);

        return Inertia::render('Companies/Index', [
            'companies' => $companies,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Companies/Create');
    }

    public function store(Request $request): RedirectResponse
    {
        $companyFields = $this->validateCompany($request);
        $companyFields = $this->applySubscriptionPayload($companyFields);

        $company = $this->provisionAccount->createCompany($companyFields, $request->user());

        return redirect()
            ->route('companies.index')
            ->with('success', __('companies.created', ['name' => $company->name]));
    }

    public function edit(Company $company): Response
    {
        // Dates are sent as plain YYYY-MM-DD so the date inputs show them
        // correctly (the default JSON form carries a time + UTC shift).
        return Inertia::render('Companies/Edit', [
            'company' => array_merge($company->toArray(), [
                'subscription_start_date' => $company->subscription_start_date?->format('Y-m-d'),
                'subscription_end_date'   => $company->subscription_end_date?->format('Y-m-d'),
            ]),
        ]);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $this->validateCompany($request, $company->id);
        $data = $this->applySubscriptionPayload($data);

        $company->update($data);

        return redirect()
            ->route('companies.index')
            ->with('success', __('companies.updated', ['name' => $company->name]));
    }

    /** Deactivate or activate. The data stays; EnsureAccountIsUsable signs the users of a deactivated company out. */
    public function status(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]);
        $company->update($data);

        $message = $data['status'] === 'active' ? 'companies.activated' : 'companies.deactivated';

        return redirect()->route('companies.index')->with('success', __($message, ['name' => $company->name]));
    }

    /** Removes the company and everything in it. The name has to be typed, as one click must not wipe a client. */
    public function destroy(Request $request, Company $company, CompanyRemover $remover): RedirectResponse
    {
        $request->validate([
            'confirm_name' => ['required', 'string', function ($attribute, $value, $fail) use ($company) {
                if (trim($value) !== trim($company->name)) {
                    $fail(__('companies.name_does_not_match'));
                }
            }],
        ]);

        $name = $company->name;
        $remover->remove($company);

        if ((int) $request->session()->get('active_company_id') === (int) $company->id) {
            $request->session()->forget('active_company_id');
        }

        return redirect()->route('companies.index')->with('success', __('companies.deleted', ['name' => $name]));
    }

    /**
     * Shared validation for the business fields ported from
     * vero-property (Basic Information, Tax, Financial, Subscription,
     * Contact & Location, Notes/Status) — used by both store() and
     * update() so the two never drift out of sync. Deliberately
     * excludes parent_id and enabled_modules (not ported — see the
     * companies migration for why), and validates `status` as an
     * enum rather than an `is_active` boolean, matching the column
     * this app already had before this port.
     */
    private function validateCompany(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name'                => ['required', 'string', 'max:255'],
            'trade_name'          => ['nullable', 'string', 'max:255'],
            'legal_structure'     => ['nullable', 'string', 'max:255'],
            'established_year'    => ['nullable', 'integer', 'min:1900', 'max:' . date('Y')],
            'tax_type'            => ['nullable', Rule::in(['corporate_income_tax', 'zakat'])],
            'currency'            => ['nullable', 'string', 'max:10'],
            'fiscal_year_start'   => ['nullable', Rule::in(['01','02','03','04','05','06','07','08','09','10','11','12'])],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tax_id'              => ['nullable', 'string', 'max:100'],
            'country'             => ['nullable', 'string', 'max:100'],
            'city'                => ['nullable', 'string', 'max:100'],
            'address'             => ['nullable', 'string', 'max:500'],
            'phone'               => ['nullable', 'string', 'max:50'],
            'email'               => ['nullable', 'email', 'max:255'],
            'website'             => ['nullable', 'url', 'max:255'],
            'notes'               => ['nullable', 'string'],
            'status'              => ['required', Rule::in(['active', 'suspended'])],
            'subscription_start_date' => ['nullable', 'date', 'required_with:subscription_duration_months'],
            'subscription_duration_months' => [
                'nullable',
                'integer',
                'required_with:subscription_start_date',
                'min:' . (int) config('subscription.min_duration_months'),
                'max:' . (int) config('subscription.max_duration_months'),
            ],
        ]);
    }

    private function applySubscriptionPayload(array $data): array
    {
        $startDate = $data['subscription_start_date'] ?? null;
        $duration  = $data['subscription_duration_months'] ?? null;

        if (!$startDate || !$duration) {
            $data['subscription_start_date']     = null;
            $data['subscription_duration_months'] = null;
            $data['subscription_end_date']        = null;

            return $data;
        }

        $endDate = app(CompanySubscriptionService::class)->calculateEndDate($startDate, (int) $duration);
        $data['subscription_end_date'] = $endDate->toDateString();

        return $data;
    }
}
