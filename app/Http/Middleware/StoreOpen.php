<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The public store answers only while it is switched on (Settings → Hosting Store) and ResellerClub is connected. */
class StoreOpen
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(\App\Support\Settings::bool('store.enabled') && app(\App\Services\ResellerClub::class)->configured(), 404);
        return $next($request);
    }
}
