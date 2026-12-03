<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'ability' => \App\Http\Middleware\Ability::class,
            'active' => \App\Http\Middleware\EnsureActive::class,
            'staff' => \App\Http\Middleware\StaffOnly::class,
            'customer' => \App\Http\Middleware\CustomerOnly::class,
            'store' => \App\Http\Middleware\StoreOpen::class,
        ]);
        // Books signs its webhooks (X-Vcloud-Signature); there is no browser session to carry a CSRF token
        $middleware->validateCsrfTokens(except: ['webhooks/vcloud-books']);
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->trustHosts(at: fn () => array_values(array_filter([($h = parse_url((string) config('app.url'), PHP_URL_HOST)) ? '^' . preg_quote(strtolower($h)) . '$' : null])), subdomains: false);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // staff must set up two-factor sign-in before anything else
        $middleware->appendToGroup('web', \App\Http\Middleware\EnsureTwoFactorSetup::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // business-rule errors (RuntimeException, Books refusals) are shown on the page instead of a 500
        $exceptions->render(function (\RuntimeException $e, Request $request) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface || $e instanceof \PDOException || $e instanceof \Illuminate\Database\QueryException) return null;
            if (!($e instanceof \App\Services\BooksException) && !($e instanceof \App\Services\ResellerClubException) && get_class($e) !== \RuntimeException::class) return null;
            if ($request->expectsJson()) return response()->json(['message' => $e->getMessage()], 422);
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        });
    })->create();
