<?php

namespace App\Http\Controllers;

use App\Models\StoreOrder;
use App\Models\StoreService;
use App\Services\Activity;
use App\Services\StoreProvisioner;
use Illuminate\Http\Request;

/** Staff: online store orders (with retry when ResellerClub refused something) and every RC service customers hold. */
class StoreAdminController extends Controller
{
    public function orders(Request $r)
    {
        $q = StoreOrder::with(['customer', 'items'])->latest();
        if ($s = $r->query('status')) $s === 'attention' ? $q->whereIn('status', ['partially_failed', 'failed']) : $q->where('status', $s);
        if ($t = trim((string) $r->query('q'))) $q->where(fn ($w) => $w->where('number', 'like', "%$t%")->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$t%"))
            ->orWhereHas('items', fn ($i) => $i->where('domain', 'like', "%$t%")));
        return view('store.admin.orders', ['orders' => $q->paginate(per_page())->withQueryString(),
            'attention' => StoreOrder::whereIn('status', ['partially_failed', 'failed'])->count()]);
    }

    public function order(StoreOrder $order)
    {
        return view('store.admin.order', ['order' => $order->load(['items.service', 'customer', 'invoice', 'attempts', 'user'])]);
    }

    public function retry(StoreOrder $order, StoreProvisioner $provisioner)
    {
        abort_unless($order->isPaid(), 422, 'This order is not paid.');
        Activity::log('retried setting up store order ' . $order->number, $order);
        $order = $provisioner->provision($order);
        return back()->with($order->status === 'completed' ? 'ok' : 'warn', $order->status === 'completed' ? 'Everything is set up now.' : 'Some items still failed: see the errors below.');
    }

    public function cancel(StoreOrder $order)
    {
        abort_if($order->isPaid(), 422, 'A paid order cannot be cancelled here: refund it in Paystack and Books first.');
        $order->update(['status' => 'cancelled']);
        Activity::log('cancelled unpaid store order ' . $order->number, $order);
        return back()->with('ok', 'Order cancelled.');
    }

    public function services(Request $r)
    {
        $q = StoreService::with('customer')->orderBy('expires_at');
        if ($p = $r->query('product')) $q->where('product', $p);
        if ($r->query('expiring')) $q->whereIn('status', ['active', 'expired'])->whereDate('expires_at', '<=', today()->addDays(30));
        if ($t = trim((string) $r->query('q'))) $q->where(fn ($w) => $w->where('domain', 'like', "%$t%")->orWhere('rc_order_id', $t)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%$t%")));
        return view('store.admin.services', ['services' => $q->paginate(per_page())->withQueryString()]);
    }

    public function refresh(StoreService $service, StoreProvisioner $provisioner)
    {
        $provisioner->refresh($service);
        return back()->with('ok', 'Refreshed from ResellerClub.');
    }
}
