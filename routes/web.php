<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BooksWebhookController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\CustomerArea;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ---------------------------------------------------------------- sign in (staff and customers share one sign-in page)
Route::get('/', fn () => redirect()->route(auth()->check() ? (auth()->user()->isCustomer() ? 'customer.home' : 'dashboard') : 'login'));
Route::get('/login', [AuthController::class, 'form'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
Route::post('/two-factor/challenge', [TwoFactorController::class, 'verify'])->middleware('throttle:20,1')->name('two-factor.verify');
Route::get('/forgot-password', [AuthController::class, 'forgot'])->name('password.request');
Route::post('/forgot-password', [AuthController::class, 'sendLink'])->middleware('throttle:5,1')->name('password.email');
Route::get('/set-password/{token}', [AuthController::class, 'resetForm'])->name('password.reset');
Route::post('/set-password', [AuthController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');

// ---------------------------------------------------------------- machine-to-machine
Route::post('/webhooks/vcloud-books', BooksWebhookController::class)->name('webhooks.books');
Route::get('/pay/callback', [PaymentController::class, 'callback'])->name('pay.callback');

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/account/two-factor', [TwoFactorController::class, 'show'])->name('two-factor.show');
    Route::post('/account/two-factor', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
    Route::post('/account/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->middleware('throttle:6,1')->name('two-factor.recovery-codes');
    Route::delete('/account/two-factor', [TwoFactorController::class, 'disable'])->middleware('throttle:6,1')->name('two-factor.disable');

    // ------------------------------------------------------------ customer area
    Route::middleware('customer')->prefix('my')->name('customer.')->group(function () {
        Route::get('/', [CustomerArea::class, 'home'])->name('home');
        Route::get('/services', [CustomerArea::class, 'services'])->name('services');
        Route::get('/contracts', [CustomerArea::class, 'contracts'])->name('contracts');
        Route::get('/contracts/{contract}', [CustomerArea::class, 'contract'])->name('contracts.show');
        Route::get('/documents/{document}', [CustomerArea::class, 'document'])->name('documents.show');
        Route::get('/invoices', [CustomerArea::class, 'invoices'])->name('invoices');
        Route::get('/invoices/{invoice}', [CustomerArea::class, 'invoice'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [CustomerArea::class, 'pdf'])->name('invoices.pdf');
        Route::post('/invoices/{invoice}/pay', [PaymentController::class, 'pay'])->middleware('throttle:10,1')->name('invoices.pay');
        Route::get('/statement', [CustomerArea::class, 'statement'])->name('statement');
        Route::get('/payment-methods', [CustomerArea::class, 'cards'])->name('cards');
        Route::post('/payment-methods', [PaymentController::class, 'addCard'])->middleware('throttle:6,1')->name('cards.add');
        Route::put('/payment-methods/{card}', [CustomerArea::class, 'updateCard'])->name('cards.update');
        Route::delete('/payment-methods/{card}', [CustomerArea::class, 'removeCard'])->name('cards.remove');
        Route::get('/requests', [CustomerArea::class, 'requests'])->name('requests');
        Route::post('/requests', [CustomerArea::class, 'storeRequest'])->middleware('throttle:20,1')->name('requests.store');
        Route::get('/account', [CustomerArea::class, 'account'])->name('account');
        Route::put('/account', [CustomerArea::class, 'updateAccount'])->name('account.update');
    });

    // ------------------------------------------------------------ staff
    Route::middleware(['staff', 'ability:view'])->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::middleware('ability:customers')->group(function () {
            Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
            Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
            Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
            Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
            Route::post('/customers/{customer}/books-link', [CustomerController::class, 'linkBooks'])->name('customers.books-link');
            Route::post('/customers/{customer}/contacts', [UserController::class, 'storeContact'])->name('customers.contacts.store');
            Route::put('/contacts/{user}', [UserController::class, 'updateContact'])->name('contacts.update');
            Route::post('/contacts/{user}/invite', [UserController::class, 'invite'])->name('contacts.invite');
        });
        Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');

        Route::get('/contracts', [ContractController::class, 'index'])->name('contracts.index');
        Route::middleware('ability:contracts')->group(function () {
            Route::get('/contracts/create', [ContractController::class, 'create'])->name('contracts.create');
            Route::post('/contracts', [ContractController::class, 'store'])->name('contracts.store');
            Route::get('/contracts/{contract}/edit', [ContractController::class, 'edit'])->name('contracts.edit');
            Route::put('/contracts/{contract}', [ContractController::class, 'update'])->name('contracts.update');
            Route::post('/contracts/{contract}/status', [ContractController::class, 'status'])->name('contracts.status');
            Route::delete('/contracts/{contract}', [ContractController::class, 'destroy'])->name('contracts.destroy');
            Route::get('/contracts/{contract}/services/create', [SubscriptionController::class, 'create'])->name('subscriptions.create');
            Route::post('/contracts/{contract}/services', [SubscriptionController::class, 'store'])->name('subscriptions.store');
            Route::get('/services/{subscription}/edit', [SubscriptionController::class, 'edit'])->name('subscriptions.edit');
            Route::put('/services/{subscription}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
            Route::post('/services/{subscription}/status', [SubscriptionController::class, 'status'])->name('subscriptions.status');
            Route::delete('/services/{subscription}', [SubscriptionController::class, 'destroy'])->name('subscriptions.destroy');
            Route::post('/contracts/{contract}/documents', [DocumentController::class, 'store'])->name('documents.store');
            Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
        });
        Route::get('/contracts/{contract}', [ContractController::class, 'show'])->name('contracts.show');
        Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
        Route::get('/services', [SubscriptionController::class, 'index'])->name('subscriptions.index');

        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::middleware('ability:contracts')->group(function () {
            Route::get('/plans/create', [PlanController::class, 'create'])->name('plans.create');
            Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
            Route::get('/plans/{plan}/edit', [PlanController::class, 'edit'])->name('plans.edit');
            Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
            Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
            Route::post('/plans/import', [PlanController::class, 'import'])->name('plans.import');
        });

        Route::get('/billing', [BillingController::class, 'upcoming'])->name('billing.upcoming');
        Route::get('/billing/runs', [BillingController::class, 'runs'])->name('billing.runs');
        Route::get('/billing/runs/{run}', [BillingController::class, 'show'])->name('billing.runs.show');
        Route::middleware('ability:billing')->group(function () {
            Route::post('/billing/run', [BillingController::class, 'run'])->middleware('throttle:6,1')->name('billing.run');
            Route::get('/charges/create', [ChargeController::class, 'create'])->name('charges.create');
            Route::post('/charges', [ChargeController::class, 'store'])->name('charges.store');
            Route::delete('/charges/{charge}', [ChargeController::class, 'destroy'])->name('charges.destroy');
            Route::post('/invoices/{invoice}/refresh', [InvoiceController::class, 'refresh'])->name('invoices.refresh');
            Route::post('/invoices/{invoice}/email', [InvoiceController::class, 'email'])->name('invoices.email');
            Route::post('/invoices/{invoice}/charge', [InvoiceController::class, 'charge'])->middleware('throttle:6,1')->name('invoices.charge');
            Route::post('/invoices/sync', [InvoiceController::class, 'sync'])->middleware('throttle:4,1')->name('invoices.sync');
        });
        Route::get('/charges', [ChargeController::class, 'index'])->name('charges.index');
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('/invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('/invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::get('/payments', [InvoiceController::class, 'payments'])->name('payments.index');

        Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
        Route::put('/requests/{serviceRequest}', [RequestController::class, 'update'])->middleware('ability:requests')->name('requests.update');

        Route::middleware('ability:settings')->group(function () {
            Route::get('/settings/{tab?}', [SettingsController::class, 'show'])->name('settings.show');
            Route::post('/settings/{tab}', [SettingsController::class, 'update'])->name('settings.update');
            Route::post('/settings-books/test', [SettingsController::class, 'testBooks'])->name('settings.books-test');
            Route::post('/settings-books/import-clients', [SettingsController::class, 'importClients'])->name('settings.import-clients');
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::post('/users/{user}/two-factor-reset', [TwoFactorController::class, 'reset'])->name('users.two-factor-reset');
            Route::get('/activity', ActivityController::class)->name('activity');
        });
    });
});
