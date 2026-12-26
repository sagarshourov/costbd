<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class RequireCurrentCatalog
{
    public function handle(Request $request, Closure $next)
    {
        // Shared hosting may serve new code before deployment migrations run.
        abort_unless(DB::table('migrations')->where('migration', '2026_12_26_000240_single_catalog')->exists(),
            503, 'Catalog migration required.');
        return $next($request);
    }
}
