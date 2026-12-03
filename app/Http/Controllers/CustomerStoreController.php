<?php

namespace App\Http\Controllers;

use App\Models\StoreOrder;
use App\Models\StoreService;
use App\Services\Activity;
use App\Services\ResellerClub;
use App\Services\StoreCart;
use App\Services\StoreCatalog;
use App\Services\StoreCheckout;
use App\Services\StoreProvisioner;
use Illuminate\Http\Request;

/** Customer area: domains and hosting bought online, their orders, nameservers and renewals. */
class CustomerStoreController extends Controller
{
    private function mine($model): void { abort_unless($model->customer_id === auth()->user()->customer_id, 404); }

    public function index()
    {
        $c = auth()->user()->customer;
        return view('customer.hosting', [
            'services' => $c->storeServices()->where('status', '!=', 'deleted')->orderBy('product')->orderBy('domain')->get(),
            'pending' => $c->storeOrders()->whereIn('status', ['pending_payment', 'paid', 'provisioning', 'partially_failed', 'failed'])->latest()->get(),
        ]);
    }

    public function show(StoreService $service, StoreCatalog $catalog)
    {
        $this->mine($service);
        $terms = [];
        if ($service->product === 'domain') {
            foreach ([1, 2, 3, 5] as $y) if ($service->product_key && ($p = rescue(fn () => $catalog->domainPrice($service->product_key, 'renewdomain', $y), null, false))) $terms[$y * 12] = $p;
        } elseif (config("store.products.{$service->product}")) {
            foreach (config("store.products.{$service->product}.terms") as $m) {
                $p = rescue(fn () => $catalog->price(['product' => $service->product, 'action' => 'renew', 'plan_id' => $service->plan_id, 'months' => $m, 'quantity' => $service->quantity, 'domain' => $service->domain]), null, false);
                if ($p) $terms[$m] = $p;
            }
        }
        return view('customer.hosting-show', ['s' => $service, 'terms' => $terms, 'currency' => $catalog->currency()]);
    }

    public function nameservers(Request $r, StoreService $service, ResellerClub $rc)
    {
        $this->mine($service);
        abort_unless($service->product === 'domain' && $service->rc_order_id, 404);
        $ns = collect(preg_split('/[\s,]+/', strtolower((string) $r->input('ns'))))->map(fn ($n) => trim($n, '. '))->filter()->unique()->values();
        if ($ns->count() < 2 || $ns->count() > 13 || $ns->contains(fn ($n) => !StoreCatalog::validDomain($n))) {
            return back()->withErrors(['general' => 'Enter between 2 and 13 nameservers, e.g. ns1.example.com and ns2.example.com.']);
        }
        $rc->modifyNameservers($service->rc_order_id, $ns->all());
        // keep what was set: a registry can take a moment before RC's details show the new nameservers
        $service->update(['details' => array_merge($service->details ?? [], ['ns' => $ns->all()])]);
        Activity::log('changed nameservers of ' . $service->domain, $service, $ns->join(', '));
        return back()->with('ok', 'Nameservers updated. Changes can take a few hours to reach everyone.');
    }

    public function refresh(StoreService $service, StoreProvisioner $provisioner)
    {
        $this->mine($service);
        $provisioner->refresh($service);
        return back()->with('ok', 'Details refreshed.');
    }

    public function renew(Request $r, StoreService $service, StoreCart $cart, StoreCatalog $catalog)
    {
        $this->mine($service);
        $months = (int) $r->input('months');
        $item = ['product' => $service->product, 'action' => 'renew', 'domain' => $service->domain, 'months' => $months, 'quantity' => $service->quantity,
            'plan_id' => $service->plan_id, 'plan_name' => $service->plan_name, 'classkey' => $service->product === 'domain' ? $service->product_key : null, 'service_id' => $service->id];
        if ($months < 1 || $catalog->price($item) === null) return back()->withErrors(['general' => 'That renewal term is not available.']);
        $cart->add($item);
        return redirect()->route('store.cart')->with('ok', 'Renewal of ' . $service->domain . ' added to your cart.');
    }

    public function orders()
    {
        return view('customer.orders', ['orders' => auth()->user()->customer->storeOrders()->with('items')->latest()->paginate(25)]);
    }

    public function order(StoreOrder $order)
    {
        $this->mine($order);
        return view('customer.order', ['order' => $order->load(['items', 'invoice'])]);
    }

    public function pay(StoreOrder $order, StoreCheckout $checkout)
    {
        $this->mine($order);
        if ($order->isPaid()) return back()->with('ok', 'This order is already paid.');
        if ($order->status === 'cancelled') return back()->withErrors(['general' => 'This order was cancelled. Please place a new one.']);
        return redirect()->away($checkout->pay($order, auth()->user()));
    }
}
