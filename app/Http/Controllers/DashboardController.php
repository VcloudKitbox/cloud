<?php

namespace App\Http\Controllers;

use App\Models\BillingRun;
use App\Models\BillingRunItem;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Models\ServiceRequest;
use App\Models\Subscription;
use App\Services\BillingEngine;
use App\Support\ServiceTypes;

class DashboardController extends Controller
{
    public function __invoke(BillingEngine $engine)
    {
        $subs = Subscription::billable()->with('contract')->whereHas('contract', fn ($q) => $q->whereIn('status', ['active', 'suspended']))->get();
        $byType = collect(ServiceTypes::TYPES)->map(fn ($t, $k) => [
            'label' => $t['label'], 'icon' => $t['icon'], 'count' => $subs->where('service_type', $k)->count(),
            'mrr' => Subscription::mrrBy($subs->where('service_type', $k)),
        ])->filter(fn ($t) => $t['count'] > 0);
        $open = Invoice::open()->selectRaw('currency, sum(balance) as total, count(*) as n')->groupBy('currency')->get();
        $overdue = Invoice::open()->whereDate('due_date', '<', today())->selectRaw('currency, sum(balance) as total, count(*) as n')->groupBy('currency')->get();
        $expiring = Contract::with('customer')->where('status', 'active')->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays(60))->orderBy('end_date')->limit(8)->get();
        $upcoming = rescue(fn () => $engine->preview(today()->addDays(14)), collect(), false);
        $lastRun = BillingRun::latest('id')->first();

        $attention = collect([
            ($n = BillingRunItem::whereIn('status', ['failed', 'skipped'])->where('created_at', '>=', now()->subDays(7))->count()) ? ['r', $n, 'Billing Problems in the Last 7 Days', 'Invoices that could not be created in Books', route('billing.runs'), 'Review'] : null,
            ($n = PaymentAttempt::where('status', 'failed')->where('kind', 'autopay')->where('created_at', '>=', now()->subDays(7))->count()) ? ['r', $n, 'Card Payments Declined', 'Automatic payments that failed this week', route('payments.index', ['status' => 'failed']), 'Review'] : null,
            ($n = PaymentAttempt::where('status', 'success')->whereNull('books_confirmed_at')->where('kind', '!=', 'card_setup')->where('created_at', '<=', now()->subHour())->count()) ? ['a', $n, 'Card Payments Not Yet in Books', 'Paystack took the money but Books has not recorded it — check the Paystack webhook in Books', route('payments.index', ['status' => 'unconfirmed']), 'Check'] : null,
            ($n = ServiceRequest::whereIn('status', ['open'])->count()) ? ['b', $n, 'Open Customer Requests', 'Top-ups, changes and support requests', route('requests.index'), 'Open'] : null,
            ($n = $overdue->sum('n')) ? ['a', $n, 'Overdue Invoices', 'Past their due date in Books', route('invoices.index', ['status' => 'overdue']), 'Chase'] : null,
            ($n = Customer::where('status', 'active')->whereNull('books_client_id')->whereHas('subscriptions', fn ($q) => $q->billable())->count()) ? ['n', $n, 'Customers Not Linked to Books', 'Their first invoice will create the client in Books', route('customers.index', ['books' => 'unlinked']), 'Link'] : null,
            ($n = Contract::where('status', 'draft')->count()) ? ['n', $n, 'Draft Contracts', 'Not active yet, so not billed', route('contracts.index', ['status' => 'draft']), 'Open'] : null,
        ])->filter();

        return view('dashboard', [
            'mrr' => Subscription::mrrBy($subs), 'byType' => $byType, 'activeServices' => $subs->count(),
            'activeContracts' => Contract::where('status', 'active')->count(), 'customers' => Customer::where('status', 'active')->count(),
            'open' => $open, 'overdue' => $overdue, 'expiring' => $expiring, 'upcoming' => $upcoming, 'lastRun' => $lastRun, 'attention' => $attention,
            'recentInvoices' => Invoice::with('customer')->whereNotNull('books_id')->latest('date')->latest('id')->limit(8)->get(),
        ]);
    }
}
