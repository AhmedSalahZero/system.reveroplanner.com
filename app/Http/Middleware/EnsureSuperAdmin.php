<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// ══════════════════════════════════════════════════════════════════
//  EnsureSuperAdmin Middleware
//
//  Protects platform-level routes: creating companies, creating
//  Company Admins, the Companies Index. Applied after 'auth'.
// ══════════════════════════════════════════════════════════════════

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        if (! auth()->user()->isSuperAdmin()) {
            abort(403, __('errors.forbidden'));
        }

        return $next($request);
    }
}
