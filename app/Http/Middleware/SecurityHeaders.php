<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Headers on every response, set here so they survive Nginx configs kept from earlier installs.
 * Referrer-Policy matters most: client-portal links carry a secret key in the URL and must never be sent to other sites.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $res = $next($request);
        $h = $res->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'SAMEORIGIN');
        $h->set('Referrer-Policy', 'same-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(self "https://checkout.paystack.com")');
        if ($request->isSecure()) $h->set('Strict-Transport-Security', 'max-age=31536000');
        if ($request->user() && !$h->has('Content-Disposition')) $h->set('Cache-Control', 'no-store, private');
        return $res;
    }
}
