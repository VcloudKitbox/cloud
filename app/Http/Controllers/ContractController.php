<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Customer;
use App\Services\Activity;
use App\Services\BooksClient;
use App\Services\ContractLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ContractController extends Controller
{
    public function index(Request $r)
    {
        $q = Contract::with('customer')->withCount(['subscriptions as live' => fn ($s) => $s->billable()])
            ->with(['subscriptions' => fn ($s) => $s->billable()]);
        if ($r->filled('q')) $q->where(fn ($w) => $w->where('number', 'like', "%{$r->q}%")->orWhere('title', 'like', "%{$r->q}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$r->q}%")));
        if ($r->filled('status')) $q->where('status', $r->status);
        if ($r->filled('type')) $q->whereHas('subscriptions', fn ($s) => $s->where('service_type', $r->type));
        if ($r->expiring) $q->whereIn('status', ['active', 'suspended'])->whereNotNull('end_date')->whereDate('end_date', '<=', today()->addDays((int) $r->expiring));
        if ($r->filled('customer')) $q->where('customer_id', $r->customer);
        $contracts = $q->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'draft' THEN 1 WHEN 'suspended' THEN 2 ELSE 3 END")->latest('start_date')->paginate(per_page())->withQueryString();
        return view('contracts.index', compact('contracts'));
    }

    public function create(Request $r)
    {
        $customer = $r->filled('customer') ? Customer::find($r->customer) : null;
        return view('contracts.form', ['contract' => new Contract([
            'customer_id' => $customer?->id, 'currency' => $customer?->currency ?? 'USD', 'start_date' => today()->startOfMonth()->addMonthNoOverflow(), 'term_months' => 12,
            'auto_renew' => true, 'renewal_term_months' => 12, 'notice_days' => 30, 'period_anchor' => 'calendar', 'prorate' => true, 'status' => 'draft',
        ]), 'customers' => Customer::where('status', '!=', 'archived')->orderBy('name')->get(), 'banks' => $this->banks()]);
    }

    public function store(Request $r)
    {
        $d = $this->validated($r);
        $d['number'] = Contract::nextNumber();
        $d['status'] = 'draft';
        $d['created_by'] = $r->user()->id;
        $c = Contract::create($d);
        Activity::log('created contract', $c, $c->title);
        return redirect()->route('contracts.show', $c)->with('ok', 'Contract ' . $c->number . ' created as a draft. Add its services, then activate it to start billing.');
    }

    public function show(Contract $contract)
    {
        $contract->load(['customer', 'subscriptions.plan', 'documents.uploader', 'creator', 'charges' => fn ($q) => $q->latest('charge_date')]);
        $invoices = $contract->invoices()->whereNotNull('books_id')->latest('date')->limit(12)->get();
        $activity = \App\Models\Activity::where(fn ($q) => $q->where('subject_type', 'contract')->where('subject_id', $contract->id))
            ->orWhere(fn ($q) => $q->where('subject_type', 'subscription')->whereIn('subject_id', $contract->subscriptions->pluck('id')))->latest('id')->limit(20)->get();
        return view('contracts.show', compact('contract', 'invoices', 'activity'));
    }

    public function edit(Contract $contract)
    {
        return view('contracts.form', ['contract' => $contract, 'customers' => Customer::orderBy('name')->get(), 'banks' => $this->banks()]);
    }

    public function update(Request $r, Contract $contract)
    {
        $d = $this->validated($r, $contract);
        if ($contract->invoices()->exists() && $d['currency'] !== $contract->currency) return back()->withInput()->withErrors(['currency' => 'This contract has been invoiced; its currency cannot change.']);
        $contract->update($d);
        Activity::log('updated contract', $contract);
        return redirect()->route('contracts.show', $contract)->with('ok', 'Contract saved.');
    }

    public function status(Request $r, Contract $contract, ContractLifecycle $life)
    {
        $action = $r->validate(['action' => 'required|in:activate,suspend,resume,renew,terminate'])['action'];
        match ($action) {
            'activate' => $contract->subscriptions()->count() ? $life->activate($contract) : throw new \RuntimeException('Add at least one service before activating.'),
            'suspend' => $life->suspend($contract, $r->boolean('bill_while_suspended')),
            'resume' => $life->resume($contract),
            'renew' => $life->renew($contract, (int) $r->input('months') ?: null),
            'terminate' => $life->terminate($contract, Carbon::parse($r->validate(['date' => 'required|date'])['date']), $r->input('reason')),
        };
        return back()->with('ok', ['activate' => 'Contract active: its services will be billed from their start dates.', 'suspend' => 'Contract suspended.', 'resume' => 'Contract resumed.',
            'renew' => 'Contract renewed to ' . $contract->fresh()->end_date?->format('j F Y') . '.', 'terminate' => 'Contract terminated.'][$action]);
    }

    public function destroy(Contract $contract)
    {
        abort_unless($contract->status === 'draft' && !$contract->invoices()->exists(), 422, 'Only a draft contract that has never been invoiced can be deleted.');
        Activity::log('deleted draft contract ' . $contract->number, $contract->customer);
        $contract->delete();
        return redirect()->route('contracts.index')->with('ok', 'Draft contract deleted.');
    }

    private function validated(Request $r, ?Contract $c = null): array
    {
        $d = $r->validate([
            'customer_id' => 'required|exists:customers,id', 'title' => 'required|string|max:190', 'start_date' => 'required|date',
            'term_months' => 'nullable|integer|min:1|max:120', 'end_date' => 'nullable|date|after_or_equal:start_date',
            'renewal_term_months' => 'required|integer|min:1|max:60', 'notice_days' => 'required|integer|min:0|max:365', 'currency' => 'required|string|size:3',
            'payment_terms' => 'nullable|integer|min:0|max:365', 'period_anchor' => 'required|in:calendar,anniversary', 'po_number' => 'nullable|string|max:100',
            'bank_account_ids' => 'nullable|array', 'bank_account_ids.*' => 'integer', 'tax_rate' => 'nullable|numeric|min:0|max:100', 'signed_at' => 'nullable|date',
            'customer_signatory' => 'nullable|string|max:190', 'our_signatory' => 'nullable|string|max:190', 'notes' => 'nullable|string|max:10000', 'invoice_notes' => 'nullable|string|max:2000',
        ]);
        $d['auto_renew'] = $r->boolean('auto_renew');
        $d['prorate'] = $r->boolean('prorate');
        $d['bank_account_ids'] = array_values(array_map('intval', $d['bank_account_ids'] ?? [])) ?: null;
        if (empty($d['end_date']) && !empty($d['term_months'])) $d['end_date'] = Carbon::parse($d['start_date'])->addMonthsNoOverflow((int) $d['term_months'])->subDay()->toDateString();
        return $d;
    }

    /** Bank accounts in Books (to choose which print on this contract's invoices); empty when Books is unreachable. */
    private function banks(): array
    {
        return cache()->remember('books.banks', 600, fn () => rescue(fn () => app(BooksClient::class)->bankAccounts(), [], false)) ?: [];
    }
}
