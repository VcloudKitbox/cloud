<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Services\Activity;
use App\Services\BooksClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $r)
    {
        $q = Customer::query()->withCount(['contracts as live_contracts' => fn ($c) => $c->whereIn('status', ['active', 'suspended']), 'subscriptions as live_services' => fn ($s) => $s->billable()])
            ->with(['subscriptions' => fn ($s) => $s->billable()->with('contract')]);
        if ($r->filled('q')) $q->where(fn ($w) => $w->where('name', 'like', "%{$r->q}%")->orWhere('code', 'like', "%{$r->q}%")->orWhere('email', 'like', "%{$r->q}%"));
        $r->filled('status') ? $q->where('status', $r->status) : $q->where('status', '!=', 'archived');
        if ($r->books === 'unlinked') $q->whereNull('books_client_id');
        $customers = $q->orderBy('name')->paginate(per_page())->withQueryString();
        $balances = \App\Models\Invoice::open()->whereIn('customer_id', $customers->pluck('id'))->selectRaw('customer_id, currency, sum(balance) as total')->groupBy('customer_id', 'currency')->get()->groupBy('customer_id');
        return view('customers.index', compact('customers', 'balances'));
    }

    public function create() { return view('customers.form', ['customer' => new Customer(['currency' => 'USD', 'consolidate_billing' => true, 'status' => 'active'])]); }

    public function store(Request $r)
    {
        $c = Customer::create($this->validated($r));
        Activity::log('added customer', $c);
        return redirect()->route('customers.show', $c)->with('ok', 'Customer added. Link it to its client in Books, then add a contract.');
    }

    public function show(Customer $customer, BooksClient $books)
    {
        $customer->load(['contracts' => fn ($q) => $q->withCount(['subscriptions as live' => fn ($s) => $s->billable()])->latest('start_date'), 'contacts', 'cards',
            'charges' => fn ($q) => $q->with('contract')->latest('charge_date')->limit(20), 'requests' => fn ($q) => $q->latest()->limit(10)]);
        $subs = $customer->subscriptions()->with(['contract', 'plan'])->whereIn('status', ['pending', 'active', 'suspended'])->orderBy('service_type')->orderBy('label')->get();
        $invoices = $customer->invoices()->whereNotNull('books_id')->latest('date')->latest('id')->limit(15)->get();
        $balance = $customer->invoices()->open()->selectRaw('currency, sum(balance) as total')->groupBy('currency')->pluck('total', 'currency')->all();
        return view('customers.show', compact('customer', 'subs', 'invoices', 'balance'));
    }

    public function edit(Customer $customer) { return view('customers.form', compact('customer')); }

    public function update(Request $r, Customer $customer)
    {
        $customer->update($this->validated($r, $customer));
        Activity::log('updated customer', $customer);
        return redirect()->route('customers.show', $customer)->with('ok', 'Customer saved.');
    }

    /** Link to an existing Books client (searched by name), or create one there. */
    public function linkBooks(Request $r, Customer $customer, BooksClient $books)
    {
        if ($r->input('action') === 'unlink') {
            $customer->update(['books_client_id' => null]);
            Activity::log('unlinked from Books client', $customer);
            return back()->with('ok', 'Unlinked from Books.');
        }
        if ($r->input('action') === 'create') {
            $data = $books->createClient(array_filter(['name' => $customer->name, 'currency' => $customer->currency, 'email' => $customer->billingEmail(), 'phone' => $customer->phone,
                'address1' => strtok((string) $customer->address, "\n") ?: null, 'payment_terms' => $customer->payment_terms, 'external_ref' => 'VCKP-CUST-' . $customer->id]), 'vckp-client-' . $customer->id);
            $customer->update(['books_client_id' => $data['id']]);
            Activity::log('created client in Books', $customer, '#' . $data['id']);
            return back()->with('ok', 'Client created in Books and linked.');
        }
        $data = $r->validate(['books_client_id' => ['required', 'integer', Rule::unique('customers')->ignore($customer->id)]],
            ['books_client_id.unique' => 'That Books client is already linked to another customer.']);
        $client = $books->client((int) $data['books_client_id']);
        $customer->update(['books_client_id' => $client['id']]);
        Activity::log('linked to Books client', $customer, $client['name'] . ' #' . $client['id']);
        app(\App\Services\InvoiceSync::class)->pull();
        return back()->with('ok', 'Linked to "' . $client['name'] . '" in Books. Its invoices now show here and in the customer area.');
    }

    private function validated(Request $r, ?Customer $c = null): array
    {
        $d = $r->validate([
            'name' => 'required|string|max:190', 'code' => ['nullable', 'string', 'max:20', 'alpha_dash', Rule::unique('customers')->ignore($c?->id)],
            'email' => 'nullable|email|max:190', 'phone' => 'nullable|string|max:60', 'address' => 'nullable|string|max:500',
            'currency' => 'required|string|size:3', 'payment_terms' => 'nullable|integer|min:0|max:365', 'status' => 'required|in:' . implode(',', array_keys(Customer::STATUSES)),
            'notes' => 'nullable|string|max:5000',
        ]);
        $d['consolidate_billing'] = $r->boolean('consolidate_billing');
        $d['code'] = $d['code'] ? strtoupper($d['code']) : null;
        return $d;
    }
}
