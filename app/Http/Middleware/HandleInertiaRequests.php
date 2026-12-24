<?php

namespace App\Http\Middleware;

use App\Services\CompanySubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),

            'csrf_token' => fn () => csrf_token(),

            'auth' => fn () => $this->resolveAuth($request),

            'activeCompany' => fn () => $this->resolveActiveCompany($request),

            // The company the person is working in, for anyone — shown by name in the top bar.
            'currentCompany' => fn () => $this->resolveCurrentCompany($request),

            // Subscription start / end / days-left for the company the
            // person is working in (own company, or the one a Super Admin
            // has opened). Drives the banner + header counter.
            'subscription' => fn () => $this->resolveSubscription($request),

            'flash' => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
                'warning' => $request->session()->get('warning'),
                'info'    => $request->session()->get('info'),
            ],

            'locale' => app()->getLocale(),

            'translations' => [
                'auth' => Lang::get('auth'),
            ],
        ];
    }

    /**
     * @return array{user: ?array<string, mixed>}
     */
    private function resolveAuth(Request $request): array
    {
        $user = $request->user();

        if (! $user) {
            return ['user' => null];
        }

        return [
            'user' => [
                'id'        => $user->id,
                'name'      => $user->name,
                'email'     => $user->email,
                'role'      => $user->role,
                'theme'     => $user->theme,
                'locale'    => $user->language,
                'language'  => $user->language,
                'is_active' => $user->is_active,
            ],
        ];
    }

    /**
     * Subscription summary for the company in context, or null when
     * there is no company in context or no subscription dates were set.
     *
     * @return array<string, mixed>|null
     */
    private function resolveSubscription(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $company = $user->isSuperAdmin() ? $request->activeCompany() : $user->company;

        if (! $company || ! $company->subscription_end_date) {
            return null;
        }

        return app(CompanySubscriptionService::class)->summary($company);
    }

    /**
     * Only meaningful for Super Admin — lets AppLayout show a
     * "Viewing: [Company] — Exit" banner. Null for Company
     * Admins/Users (they're always in their own company, no banner
     * needed) and for any route not covered by ResolveActiveCompany.
     *
     * @return array{id: int, name: string}|null
     */
    private function resolveActiveCompany(Request $request): ?array
    {
        $user = $request->user();

        if (! $user || ! $user->isSuperAdmin()) {
            return null;
        }

        $company = $request->activeCompany();

        return $company ? ['id' => $company->id, 'name' => $company->name] : null;
    }

    /**
     * The company in context for ANY user: their own company, or the one a Super Admin has opened.
     * Null for a Super Admin who has not opened a company.
     *
     * @return array{id: int, name: string}|null
     */
    private function resolveCurrentCompany(Request $request): ?array
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        $company = $user->isSuperAdmin() ? $request->activeCompany() : $user->company;

        return $company ? ['id' => $company->id, 'name' => $company->name] : null;
    }
}
