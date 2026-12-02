<?php

namespace App\Http\Controllers;

use App\Models\Charge;
use App\Models\Contract;
use App\Models\Customer;
use App\Services\Activity;
use Illuminate\Http\Request;

/** One-off charges (data top-ups, installation, hardware, overage) that go on the customer's next invoice. */
class ChargeController extends Controller
{
    public function index(Request $r)
    {
        $charges = Charge::with(['customer', 'contract', 'invoice'])->when(!$r->boolean('all'), fn ($q) => $q->unbilled())->latest('charge_date')->latest('id')->paginate(per_page())->withQueryString();
        return view('billing.charges', compact('charges'));
    }

    public function create(Request $r)
    {
        $customer = $r->filled('customer') ? Customer::with(['contracts' => fn ($q) => $q->whereIn('status', ['active', 'suspended', 'draft'])])->find($r->customer) : null;
        return view('billing.charge-form', ['customer' => $customer, 'customers' => Customer::where('status', 'active')->orderBy('name')->get(),
            'subs' => $customer ? $customer->subscriptions()->whereIn('status', ['active', 'suspended'])->get() : collect(), 'contractId' => $r->contract]);
    }

    public function store(Request $r)
    {
        $d = $r->validate([
            'customer_id' => 'required|exists:customers,id', 'contract_id' => 'nullable|exists:contracts,id', 'subscription_id' => 'nullable|exists:subscriptions,id',
            'description' => 'required|string|max:500', 'quantity' => 'required|numeric|min:0.01', 'unit_price' => 'required|numeric', 'currency' => 'required|string|size:3',
            'product_code' => 'nullable|string|max:60', 'tax_rate' => 'nullable|numeric|min:0|max:100', 'charge_date' => 'required|date',
        ]);
        if (!empty($d['contract_id']) && Contract::find($d['contract_id'])->customer_id != $d['customer_id']) abort(422, 'That contract belongs to another customer.');
        $d['created_by'] = $r->user()->id;
        $c = Charge::create($d);
        Activity::log('added charge ' . $c->description, $c->customer, money($c->amount(), $c->currency));
        $bill = $r->input('then') === 'bill';
        if ($bill) {
            $run = app(\App\Services\BillingEngine::class)->run(today(), 'manual', $r->user()->id, [$c->customer_id]);
            return redirect()->route('billing.runs.show', $run)->with('ok', 'Charge added and billed.');
        }
        return redirect()->route('customers.show', $c->customer_id)->with('ok', 'Charge added. It goes on the next invoice from ' . $c->charge_date->format('j M Y') . '.');
    }

    public function destroy(Charge $charge)
    {
        abort_if($charge->invoice_id, 422, 'This charge is already invoiced. Raise a credit note in Books instead.');
        Activity::log('removed charge ' . $charge->description, $charge->customer);
        $charge->delete();
        return back()->with('ok', 'Charge removed.');
    }
}
