<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// ══════════════════════════════════════════════════════════════════
//  EnsureAccountIsUsable
//
//  Runs on EVERY web request from a signed-in person and re-checks, each
//  time, the things that used to be checked only at the login form:
//
//   1. the person is still switched on (users.is_active)
//   2. their company is still active (companies.status) — super admins
//      belong to no company, so they skip this
//   3. their email is verified (when verification is switched on)
//
//  So suspending a company or switching someone off takes effect on their
//  very next click, not only the next time they sign in.
//
//  An expired subscription is deliberately NOT blocked here — it only
//  shows the banner (agreed behaviour).
// ══════════════════════════════════════════════════════════════════
class EnsureAccountIsUsable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        if (! $user->is_active) {
            return $this->signOut($request, __('errors.account_suspended'));
        }

        if (! $user->isSuperAdmin() && ! $this->companyIsActive($user)) {
            return $this->signOut($request, __('errors.company_suspended'));
        }

        // The verification pages and sign-out must stay reachable.
        $routeName = (string) $request->route()?->getName();
        $exempt = str_starts_with($routeName, 'verification.') || $routeName === 'logout';

        if (! $exempt && ! $user->hasVerifiedEmail()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Your email address is not verified.'], 403)
                : redirect()->route('verification.notice');
        }

        return $next($request);
    }

    /** Reads the status fresh from the database, so a suspension is seen on the very next request. */
    private function companyIsActive($user): bool
    {
        return $user->company_id
            && Company::whereKey($user->company_id)->value('status') === 'active';
    }

    private function signOut(Request $request, string $message): Response
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $request->expectsJson()
            ? response()->json(['message' => $message], 403)
            : redirect()->route('login')->withErrors(['email' => $message]);
    }
}
