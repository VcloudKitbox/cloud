<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Activity;
use App\Services\ContractLifecycle;
use App\Support\ServiceTypes;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SubscriptionController extends Controller
{
    public function index(Request $r)
    {
        $q = Subscription::with(['customer', 'contract', 'plan']);
        if ($r->filled('q')) $q->where(fn ($w) => $w->where('label', 'like', "%{$r->q}%")->orWhere('identifier', 'like', "%{$r->q}%")->orWhere('description', 'like', "%{$r->q}%")
            ->orWhere('details', 'like', "%{$r->q}%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$r->q}%")));
        if ($r->filled('type')) $q->where('service_type', $r->type);
        $r->filled('status') ? $q->where('status', $r->status) : $q->whereIn('status', ['pending', 'active', 'suspended']);
        $subs = $q->orderBy('customer_id')->orderBy('service_type')->orderBy('label')->paginate(per_page(100))->withQueryString();
        return view('contracts.services', compact('subs'));
    }

    public function create(Request $r, Contract $contract)
    {
        $plan = $r->filled('plan') ? Plan::find($r->plan) : null;
        $start = $contract->status === 'active' ? today()->max($contract->start_date) : $contract->start_date;
        return view('contracts.service-form', ['contract' => $contract, 'sub' => new Subscription([
            'service_type' => $plan?->service_type ?? $r->input('type', 'starlink'), 'plan_id' => $plan?->id, 'quantity' => 1, 'unit_price' => $plan?->price,
            'billing_cycle' => $plan?->billing_cycle ?? 'monthly', 'billing_timing' => 'advance', 'start_date' => $start, 'end_date' => $contract->auto_renew ? null : $contract->end_date,
        ]), 'plans' => Plan::where('active', true)->orderBy('service_type')->orderBy('name')->get()]);
    }

    public function store(Request $r, Contract $contract, ContractLifecycle $life)
    {
        $d = $this->validated($r);
        $d['contract_id'] = $contract->id;
        $d['customer_id'] = $contract->customer_id;
        $d['status'] = 'pending';
        $s = Subscription::create($d);
        if ($contract->status === 'active') $life->activateLine($s);
        Activity::log('added service ' . $s->invoiceName(), $s, money($s->amount(), $contract->currency) . ' ' . strtolower(Subscription::CYCLES[$s->billing_cycle]));
        if ($r->boolean('another')) return redirect()->route('subscriptions.create', [$contract, 'type' => $s->service_type, 'plan' => $s->plan_id])->with('ok', 'Service added. Add the next one.');
        return redirect()->route('contracts.show', $contract)->with('ok', 'Service added' . ($contract->status === 'active' ? ' and active: billed from ' . $s->start_date->format('j M Y') . '.' : '. It starts billing when the contract is activated.'));
    }

    public function edit(Subscription $subscription)
    {
        return view('contracts.service-form', ['contract' => $subscription->contract, 'sub' => $subscription, 'plans' => Plan::orderBy('service_type')->orderBy('name')->get()]);
    }

    public function update(Request $r, Subscription $subscription)
    {
        $d = $this->validated($r);
        // the next billing date can be moved by hand (e.g. to skip or re-bill a period); otherwise a later start date moves it along
        if ($r->filled('next_period_start') && $subscription->status !== 'pending') $d['next_period_start'] = $r->date('next_period_start')->toDateString();
        elseif (!$subscription->last_billed_at && $subscription->next_period_start) $d['next_period_start'] = $d['start_date'];
        $before = $subscription->only(['unit_price', 'quantity', 'billing_cycle', 'next_period_start']);
        $subscription->update($d);
        $changes = collect($before)->filter(fn ($v, $k) => (string) ($v instanceof Carbon ? $v->toDateString() : $v) !== (string) ($subscription->$k instanceof Carbon ? $subscription->$k->toDateString() : $subscription->$k))
            ->map(fn ($v, $k) => $k . ': ' . ($v instanceof Carbon ? $v->toDateString() : $v) . ' → ' . ($subscription->$k instanceof Carbon ? $subscription->$k->toDateString() : $subscription->$k))->join('; ');
        Activity::log('updated service ' . $subscription->invoiceName(), $subscription, $changes ?: null);
        return redirect()->route('contracts.show', $subscription->contract)->with('ok', 'Service saved.');
    }

    public function status(Request $r, Subscription $subscription, ContractLifecycle $life)
    {
        $action = $r->validate(['action' => 'required|in:activate,suspend,resume,cancel'])['action'];
        match ($action) {
            'activate' => $subscription->contract->status === 'active' ? $life->activateLine($subscription) : throw new \RuntimeException('Activate the contract first.'),
            'suspend' => $life->suspendLine($subscription, $r->boolean('bill_while_suspended')),
            'resume' => $life->resumeLine($subscription),
            'cancel' => $life->cancelLine($subscription, $r->filled('date') ? $r->date('date') : today()),
        };
        Activity::log($action . 'd service ' . $subscription->invoiceName(), $subscription);
        return back()->with('ok', 'Service ' . ['activate' => 'activated', 'suspend' => 'suspended', 'resume' => 'resumed', 'cancel' => 'cancelled'][$action] . '.');
    }

    public function destroy(Subscription $subscription)
    {
        abort_if($subscription->last_billed_at !== null, 422, 'This service has been invoiced: cancel it instead of deleting it.');
        $contract = $subscription->contract;
        Activity::log('deleted service ' . $subscription->invoiceName(), $contract);
        $subscription->delete();
        return redirect()->route('contracts.show', $contract)->with('ok', 'Service deleted.');
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'service_type' => 'required|in:' . implode(',', array_keys(ServiceTypes::TYPES)), 'plan_id' => 'nullable|exists:plans,id',
            'label' => 'nullable|string|max:120', 'description' => 'nullable|string|max:190', 'identifier' => 'nullable|string|max:120',
            'details' => 'nullable|array', 'details.*' => 'nullable|string|max:190',
            'quantity' => 'required|numeric|min:0.01', 'unit_price' => 'required|numeric|min:0', 'billing_cycle' => 'required|in:' . implode(',', array_keys(Subscription::CYCLES)),
            'billing_timing' => 'required|in:advance,arrears', 'start_date' => 'required|date', 'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);
        $d['details'] = array_filter($d['details'] ?? [], fn ($v) => $v !== null && $v !== '') ?: null;
        $d['label'] = $d['label'] ? mb_strtoupper($d['label']) : null;
        return $d;
    }
}
