<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Ability
{
    public function handle(Request $request, Closure $next, string ...$abilities)   // any one of them is enough
    {
        $user = $request->user();
        if (!$user || !collect($abilities)->contains(fn ($a) => $user->canDo($a))) {
            if ($request->expectsJson()) return response()->json(['message' => 'Your role does not allow this action.'], 403);
            abort(403, 'Your role does not allow this action.');
        }
        return $next($request);
    }
}
