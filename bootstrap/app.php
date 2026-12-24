<?php

use App\Http\Middleware\EnsureAccountIsUsable;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveActiveCompany;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        // ── Headers that protect the browser, on every answer ──
        $middleware->append(\App\Http\Middleware\ProtectionHeaders::class);

        // ── A changed password signs the other devices out ─────
        $middleware->authenticateSessions();

        // ── Inertia shared middleware ──────────────────────────
        // Required for Inertia.js to work correctly
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // ── The live numbers leave the messages of a save alone ─
        $middleware->web(replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class]);

        // ── SetLocale runs on every web request ────────────────
        // Must be early so all subsequent code uses correct locale
        $middleware->web(append: [
            SetLocale::class,
            // The browser keeps no copy of any page.
            \App\Http\Middleware\NoStoredPages::class,
            // Re-checks on every request that the person and their company are still allowed in.
            EnsureAccountIsUsable::class,
            // While a page is only being shown, the same data is read from the database once.
            \App\Http\Middleware\ReadDatabaseOnce::class,
        ]);

        // ── Register named middleware aliases ──────────────────
        // These names are used in route files:
        //   Route::middleware(['auth', 'super_admin'])
        //   Route::middleware(['auth', 'verified', 'company'])
        $middleware->alias([
            'super_admin' => EnsureSuperAdmin::class,
            'company'     => ResolveActiveCompany::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->create();
