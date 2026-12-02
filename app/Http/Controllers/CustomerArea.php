<?php

namespace App\Http\Controllers;

use App\Models\CardAuthorization;
use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\Invoice;
use App\Models\ServiceRequest;
use App\Services\Activity;
use App\Services\BooksClient;
use App\Services\Notifier;
use Illuminate\Http\Request;

/** The customer area: a customer's contacts see only their own company's services, contracts, invoices and cards. */
class CustomerArea extends Controller
{
    private function customer() { return auth()->user()->customer; }

    private function mine($model): void { abort_unless($model->customer_id === auth()->user()->customer_id, 404); }

    public function home()
    {
        $c = $this->customer();
        $subs = $c->subscriptions()->with(['plan', 'contract'])->whereIn('status', ['active', 'suspended'])->get();
        $open = $c->invoices()->visibleToCustomer()->open()->orderBy('due_date')->get();
        return view('customer.home', [
            'c' => $c, 'subs' => $subs, 'open' => $open, 'balance' => $open->groupBy('currency')->map->sum('balance')->all(),
            'overdue' => $open->filter->isOverdue(), 'card' => $c->autopayCard(), 'cards' => $c->cards,
            'recent' => $c->invoices()->visibleToCustomer()->latest('date')->latest('id')->limit(5)->get(),
            'next' => $subs->filter(fn ($s) => $s->next_period_start)->sortBy('next_period_start')->first(),
            'requests' => $c->requests()->whereIn('status', ['open', 'in_progress'])->count(),
        ]);
    }

    public function services()
    {
        $subs = $this->customer()->subscriptions()->with(['plan', 'contract'])->whereIn('status', ['pending', 'active', 'suspended'])->orderBy('service_type')->orderBy('label')->get();
        return view('customer.services', ['subs' => $subs]);
    }

    public function contracts()
    {
        return view('customer.contracts', ['contracts' => $this->customer()->contracts()->where('status', '!=', 'draft')->withCount(['subscriptions as live' => fn ($s) => $s->billable()])->latest('start_date')->get()]);
    }

    public function contract(Contract $contract)
    {
        $this->mine($contract);
        abort_if($contract->status === 'draft', 404);
        $contract->load(['subscriptions.plan', 'documents' => fn ($q) => $q->where('customer_visible', true)]);
        return view('customer.contract', compact('contract'));
    }

    public function document(ContractDocument $document)
    {
        $this->mine($document->contract);
        abort_unless($document->customer_visible && $document->contract->status !== 'draft', 404);
        return DocumentController::stream($document);
    }

    public function invoices(Request $r)
    {
        $q = $this->customer()->invoices()->visibleToCustomer();
        if ($r->status === 'open') $q->open();
        if ($r->status === 'paid') $q->where('status', 'paid');
        return view('customer.invoices', ['invoices' => $q->latest('date')->latest('id')->paginate(25)->withQueryString()]);
    }

    public function invoice(Invoice $invoice)
    {
        $this->mine($invoice);
        abort_if(!$invoice->books_id || in_array($invoice->status, ['draft', 'pending', 'failed']), 404);
        $c = $this->customer();
        return view('customer.invoice', ['invoice' => $invoice, 'card' => $c->autopayCard(),
            'canPay' => $invoice->isOpen() && app(\App\Services\Paystack::class)->configured() && app(\App\Services\Paystack::class)->currencyAllowed($invoice->currency),
            'pending' => $invoice->attempts()->where('status', 'success')->whereNull('books_confirmed_at')->where('created_at', '>=', now()->subDay())->exists()]);
    }

    public function pdf(Invoice $invoice, BooksClient $books)
    {
        $this->mine($invoice);
        abort_if(in_array($invoice->status, ['draft', 'pending', 'failed']), 404);
        return InvoiceController::pdfResponse($invoice, $books);
    }

    public function statement(Request $r, BooksClient $books)
    {
        $c = $this->customer();
        $currencies = $c->invoices()->visibleToCustomer()->distinct()->pluck('currency')->all() ?: [$c->currency];
        $cur = in_array($r->currency, $currencies) ? $r->currency : ($currencies[0] ?? $c->currency);
        $from = $r->date('from') ?? today()->subYear(); $to = $r->date('to') ?? today();
        $st = $c->books_client_id ? rescue(fn () => $books->statement($c->books_client_id, $cur, $from->toDateString(), $to->toDateString()), null) : null;
        return view('customer.statement', compact('st', 'currencies', 'cur', 'from', 'to'));
    }

    public function cards()
    {
        $c = $this->customer();
        return view('customer.cards', ['cards' => $c->cards()->latest()->get(), 'paystack' => app(\App\Services\Paystack::class)->configured(),
            'autopayOn' => \App\Support\Settings::bool('autopay.enabled'), 'timing' => setting('autopay.timing')]);
    }

    public function updateCard(Request $r, CardAuthorization $card)
    {
        $this->mine($card);
        $on = $r->boolean('autopay');
        if ($on) CardAuthorization::where('customer_id', $card->customer_id)->update(['autopay' => false]);
        $card->update(['autopay' => $on, 'consented_at' => $on ? now() : $card->consented_at]);
        Activity::log(($on ? 'switched on' : 'switched off') . ' automatic payment with ' . $card->label(), $card->customer);
        return back()->with('ok', $on ? 'Automatic payments will use ' . $card->label() . '.' : 'Automatic payments switched off. Invoices will wait for you to pay them.');
    }

    public function removeCard(CardAuthorization $card)
    {
        $this->mine($card);
        $card->update(['status' => 'removed', 'autopay' => false, 'authorization_code' => 'removed']);
        Activity::log('removed card ' . $card->label(), $card->customer);
        return back()->with('ok', 'Card removed. It will not be charged again.');
    }

    public function requests()
    {
        $c = $this->customer();
        return view('customer.requests', ['requests' => $c->requests()->with(['subscription', 'user'])->latest()->paginate(25),
            'subs' => $c->subscriptions()->whereIn('status', ['active', 'suspended', 'pending'])->orderBy('label')->get()]);
    }

    public function storeRequest(Request $r)
    {
        $c = $this->customer();
        $d = $r->validate(['type' => 'required|in:' . implode(',', array_keys(ServiceRequest::TYPES)), 'subscription_id' => 'nullable|integer', 'details' => 'required|string|min:5|max:5000']);
        if (!empty($d['subscription_id'])) abort_unless($c->subscriptions()->whereKey($d['subscription_id'])->exists(), 422);
        $req = ServiceRequest::create($d + ['customer_id' => $c->id, 'user_id' => $r->user()->id, 'status' => 'open']);
        Activity::log('sent request: ' . ServiceRequest::TYPES[$req->type], $c, \Illuminate\Support\Str::limit($req->details, 200));
        Notifier::staff('New Customer Request: ' . ServiceRequest::TYPES[$req->type] . ' — ' . $c->name, array_filter([
            $r->user()->name . ' (' . $r->user()->email . ') asks:', $req->details, $req->subscription ? 'Service: ' . $req->subscription->invoiceName() . ($req->subscription->identifier ? ' · ' . $req->subscription->identifier : '') : null,
        ]), route('requests.index'), 'Open Requests');
        return back()->with('ok', 'Request sent. We will update you here and by email.');
    }

    public function account() { return view('customer.account', ['u' => auth()->user()]); }

    public function updateAccount(Request $r)
    {
        $u = $r->user();
        $d = $r->validate(['name' => 'required|string|max:190', 'phone' => 'nullable|string|max:60', 'current_password' => 'nullable|required_with:password|current_password',
            'password' => ['nullable', 'confirmed', \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers()]]);
        $u->update(['name' => $d['name'], 'phone' => $d['phone']] + (!empty($d['password']) ? ['password' => $d['password']] : []));
        return back()->with('ok', 'Your details are saved.');
    }
}
