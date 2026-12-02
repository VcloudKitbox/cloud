<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(\App\Services\BooksClient::class);
        $this->app->singleton(\App\Services\Paystack::class);
    }

    public function boot(): void
    {
        // links in emails and the Paystack return address always use APP_URL, never the request's Host header
        if (!$this->app->environment('local') && !$this->app->runningUnitTests() && ($root = rtrim((string) config('app.url'), '/')) !== '') {
            \Illuminate\Support\Facades\URL::forceRootUrl($root);
            if (str_starts_with($root, 'https://')) \Illuminate\Support\Facades\URL::forceScheme('https');
        }
        // the private file store ('local') is encrypted at rest
        \Illuminate\Support\Facades\Storage::extend('encrypted-local', function ($app, array $config) {
            $local = new \League\Flysystem\Local\LocalFilesystemAdapter($config['root'], null, LOCK_EX);
            $adapter = new \App\Support\Files\EncryptedAdapter($local);
            return new \Illuminate\Filesystem\FilesystemAdapter(new \League\Flysystem\Filesystem($adapter, $config), $adapter, $config);
        });
        \Illuminate\Support\Facades\Mail::extend('brevo', fn () => new \App\Mail\Transport\BrevoTransport((string) config('services.brevo.key')));
        \Illuminate\Database\Eloquent\Relations\Relation::enforceMorphMap([
            'customer' => \App\Models\Customer::class, 'contract' => \App\Models\Contract::class, 'subscription' => \App\Models\Subscription::class,
            'invoice' => \App\Models\Invoice::class, 'plan' => \App\Models\Plan::class, 'user' => \App\Models\User::class, 'billing_run' => \App\Models\BillingRun::class,
            'charge' => \App\Models\Charge::class, 'service_request' => \App\Models\ServiceRequest::class, 'card' => \App\Models\CardAuthorization::class,
            'contract_document' => \App\Models\ContractDocument::class,
        ]);
        \Illuminate\Pagination\Paginator::defaultView('partials.pager');
    }
}
