<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until a user has set up two-factor sign-in, every page takes them to it (signing out still works). */
class EnsureTwoFactorSetup
{
    private const ALLOWED = ['two-factor.*', 'logout', 'login'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof \App\Models\User && !$user->hasTwoFactor() && $user->requiresTwoFactor() && !$request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson()) return response()->json(['message' => 'Set up two-factor sign-in first.'], 403);
            return redirect()->route('two-factor.show')->with('warn', 'Vcloud-Kitbox Contracts needs two-factor sign-in. Set it up with an authenticator app on your phone to continue.');
        }
        return $next($request);
    }
}
