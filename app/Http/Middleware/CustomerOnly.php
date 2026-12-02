<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The customer area: only customer contacts, and only while their customer is not archived. */
class CustomerOnly
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if (!$u?->isCustomer()) return redirect()->route('dashboard');
        abort_if(!$u->customer || $u->customer->status === 'archived', 403, 'This account is closed. Please contact Vcloud-Kitbox.');
        return $next($request);
    }
}
