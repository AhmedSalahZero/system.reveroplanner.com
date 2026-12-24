<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// Pages hold a company's figures: tell the browser to keep no copy of them.
class NoStoredPages
{
    public function handle(Request $request, Closure $next): Response
    {
        // encrypted page history can be thrown away at logout; browsers only allow it over https
        Inertia::encryptHistory($request->secure());

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
