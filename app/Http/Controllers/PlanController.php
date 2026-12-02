<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Activity;
use App\Services\BooksClient;
use App\Support\ServiceTypes;
use Illuminate\Http\Request;

/** The catalogue of services and prices (plan names print on invoices; codes are Books product codes). */
class PlanController extends Controller
{
    public function index(Request $r)
    {
        $plans = Plan::withCount(['subscriptions as live' => fn ($s) => $s->billable()])
            ->when($r->filled('type'), fn ($q) => $q->where('service_type', $r->type))
            ->when(!$r->boolean('all'), fn ($q) => $q->where('active', true))
            ->orderBy('service_type')->orderBy('name')->get()->groupBy('service_type');
        return view('plans.index', compact('plans'));
    }

    public function create(Request $r) { return view('plans.form', ['plan' => new Plan(['service_type' => $r->input('type', 'starlink'), 'currency' => 'USD', 'billing_cycle' => 'monthly', 'active' => true])]); }

    public function store(Request $r)
    {
        $p = Plan::create($this->validated($r));
        Activity::log('added plan ' . $p->name, $p);
        return redirect()->route('plans.index')->with('ok', 'Plan added.');
    }

    public function edit(Plan $plan) { return view('plans.form', compact('plan')); }

    public function update(Request $r, Plan $plan)
    {
        $old = (float) $plan->price;
        $plan->update($this->validated($r));
        $moved = 0;
        if ($r->boolean('reprice') && abs($old - (float) $plan->price) >= 0.005) {
            $moved = Subscription::where('plan_id', $plan->id)->whereIn('status', ['pending', 'active', 'suspended'])->where('unit_price', $old)->update(['unit_price' => $plan->price]);
        }
        Activity::log('updated plan ' . $plan->name, $plan, $moved ? "repriced $moved service(s) from $old to {$plan->price}" : null);
        return redirect()->route('plans.index')->with('ok', 'Plan saved.' . ($moved ? " $moved service(s) now bill at the new price from their next period." : ''));
    }

    public function destroy(Plan $plan)
    {
        if ($plan->subscriptions()->exists()) { $plan->update(['active' => false]); return back()->with('ok', 'Plan is in use, so it was retired instead of deleted.'); }
        $plan->delete();
        return redirect()->route('plans.index')->with('ok', 'Plan deleted.');
    }

    /** Bring in Books products (by code) that are not in the catalogue yet. */
    public function import(Request $r, BooksClient $books)
    {
        $type = $r->validate(['service_type' => 'required|in:' . implode(',', array_keys(ServiceTypes::TYPES))])['service_type'];
        $n = 0;
        foreach ($books->products() as $p) {
            if (!$p['product_key'] || Plan::where('code', $p['product_key'])->exists()) continue;
            if ($r->filled('match') && stripos($p['product_key'] . ' ' . $p['notes'], $r->match) === false) continue;
            Plan::create(['service_type' => $type, 'name' => mb_strtoupper(strtok((string) ($p['notes'] ?: $p['product_key']), "\n")), 'code' => $p['product_key'],
                'description' => $p['notes'], 'currency' => $p['currency'] ?: 'USD', 'price' => $p['price'] ?? 0, 'billing_cycle' => 'monthly', 'active' => true]);
            $n++;
        }
        Activity::log("imported $n plan(s) from Books products");
        return back()->with('ok', "$n product(s) imported from Books as " . ServiceTypes::label($type) . ' plans. Check their names and billing cycles.');
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'service_type' => 'required|in:' . implode(',', array_keys(ServiceTypes::TYPES)), 'name' => 'required|string|max:190', 'code' => 'nullable|string|max:60',
            'description' => 'nullable|string|max:2000', 'currency' => 'required|string|size:3', 'price' => 'required|numeric|min:0',
            'billing_cycle' => 'required|in:' . implode(',', array_keys(Subscription::CYCLES)), 'allowance' => 'nullable|string|max:120', 'tax_rate' => 'nullable|numeric|min:0|max:100',
        ]);
        $d['active'] = $r->boolean('active');
        return $d;
    }
}
