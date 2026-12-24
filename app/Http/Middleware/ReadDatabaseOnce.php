<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * While numbers are only being shown, each question is asked from the database once: the pages (GET), the live numbers
 * a person sees while typing, and What if. None of them saves anything.
 */
class ReadDatabaseOnce
{
    public function handle(Request $request, Closure $next)
    {
        $connection = DB::connection();

        $onlyShows = $request->isMethod('GET') || $request->routeIs('*.preview', '*.what-if');

        if (! $onlyShows || ! method_exists($connection, 'readOnce')) {
            return $next($request);
        }

        return $connection->readOnce(fn () => $next($request));
    }
}
