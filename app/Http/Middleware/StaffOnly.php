<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class StaffOnly
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->isCustomer()) return redirect()->route('customer.home');
        return $next($request);
    }
}
