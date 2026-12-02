<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && !($request->user()->active ?? true)) {
            Auth::guard('web')->logout();
            return redirect()->route('login')->withErrors(['email' => 'Your account has been deactivated.']);
        }
        return $next($request);
    }
}
