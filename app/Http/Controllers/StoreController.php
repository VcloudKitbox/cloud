<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\User;
use App\Services\Activity;
use App\Services\StoreCart;
use App\Services\StoreCatalog;
use App\Services\StoreCheckout;
use App\Support\Countries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The public hosting store: domain search, plans, cart, sign-up and checkout. ResellerClub is only ever called from here on the server. */
class StoreController extends Controller
{
    public function __construct(private StoreCatalog $catalog, private StoreCart $cart) {}

    private function view(string $name, array $data = [])
    {
        return view("store.$name", $data + ['catalog' => $this->catalog, 'cartCount' => $this->cart->count(), 'products' => $this->catalog->enabled()]);
    }

    public function home()
    {
        // "from" price per month of each product (per mailbox for email); a product RC cannot price right now simply shows no price
        $from = [];
        foreach (array_keys($this->catalog->enabled()) as $code) $from[$code] = rescue(fn () => collect($this->catalog->plans($code))->min('from'), null, false);
        return $this->view('home', ['tldList' => array_slice($this->catalog->tlds(), 0, 8), 'from' => $from]);
    }

    public function domains(Request $r)
    {
        $q = trim((string) $r->query('q'));
        $results = []; $error = null; $search = ['label' => null, 'tlds' => []];
        if ($q !== '') {
            $search = $this->catalog->searchNames($q);
            if (!$search['label']) $error = 'Enter a name using letters, numbers and hyphens, e.g. mybusiness or mybusiness.com.ng';
            else {
                try { $results = $this->catalog->search($search['label'], $search['tlds']); }
                catch (\Throwable $e) { report($e); $error = 'Domain search is not available right now. Please try again shortly.'; }
            }
        }
        return $this->view('domains', ['q' => $q, 'results' => $results, 'error' => $error, 'inCart' => $this->cart->domains()]);
    }

    public function product(string $product)
    {
        $p = $this->catalog->product($product);
        abort_unless($p, 404);
        $plans = []; $error = null;
        try { $plans = $this->catalog->plans($product); } catch (\Throwable $e) { report($e); $error = 'Plans could not be loaded right now. Please try again shortly.'; }
        if (!$plans && !$error) $error = 'No plans are on sale for this product at the moment.';
        $myDomains = auth()->user()?->customer?->storeServices()->where('product', 'domain')->whereIn('status', ['active', 'pending'])->pluck('domain')->all() ?? [];
        return $this->view('product', ['p' => $p, 'plans' => $plans, 'error' => $error, 'domains' => array_values(array_unique(array_merge($this->cart->domains(), $myDomains)))]);
    }

    // ------------------------------------------------------------------ cart

    public function cart()
    {
        return $this->view('cart', ['cart' => $this->cart->priced()]);
    }

    public function addDomain(Request $r)
    {
        $d = $r->validate(['domain' => 'required|string|max:253', 'action' => 'required|in:register,transfer', 'years' => 'nullable|integer|min:1|max:10', 'auth_code' => 'nullable|string|max:120']);
        $domain = strtolower(trim($d['domain']));
        $tld = collect($this->catalog->tlds())->sortByDesc(fn ($t) => strlen($t))->first(fn ($t) => str_ends_with($domain, '.' . $t));
        if (!StoreCatalog::validDomain($domain) || !$tld) return back()->withErrors(['general' => 'That domain name or extension is not offered here.']);
        $label = substr($domain, 0, -strlen($tld) - 1);
        $res = collect($this->catalog->search($label, [$tld]))->first();
        if ($d['action'] === 'register' && !$res['available']) return back()->withErrors(['general' => "$domain is no longer available."]);
        if ($d['action'] === 'transfer' && $res['status'] !== 'regthroughothers') return back()->withErrors(['general' => "$domain cannot be transferred to us" . ($res['status'] === 'regthroughus' ? ' (it is already with us).' : '.')]);
        if ($d['action'] === 'transfer' && blank($d['auth_code'] ?? null)) return back()->withErrors(['general' => 'Enter the transfer authorisation (EPP) code from your current registrar.']);
        $item = ['product' => 'domain', 'action' => $d['action'], 'domain' => $domain, 'classkey' => $res['classkey'],
            'months' => 12 * (int) ($d['action'] === 'transfer' ? 1 : ($d['years'] ?? 1)), 'options' => array_filter(['auth_code' => $d['auth_code'] ?? null])];
        if ($this->catalog->price($item) === null) return back()->withErrors(['general' => "$domain cannot be priced right now. Try another extension or term."]);
        $this->cart->add($item);
        return back()->with('ok', ($d['action'] === 'transfer' ? 'Transfer of ' : '') . "$domain added to your cart.");
    }

    public function addProduct(Request $r)
    {
        $code = (string) $r->input('product');
        $p = $this->catalog->product($code);
        abort_unless($p, 404);
        $d = $r->validate([
            'domain' => 'required|string|max:253', 'months' => ['required', 'integer', Rule::in($p['terms'])],
            'plan_id' => $code === 'email' ? 'nullable' : 'required|string|max:30',
            'quantity' => $code === 'email' ? 'required|integer|min:1|max:' . ($p['max_accounts'] ?? 500) : 'nullable',
            'os' => $code === 'vps' ? ['required', Rule::in(array_keys($p['os'] ?? []))] : 'nullable',
        ], ['domain.required' => 'Enter the domain this is for (one you own, or one in your cart).']);
        $domain = strtolower(trim(preg_replace('#^(https?://)?(www\.)?#', '', $d['domain']), " /."));
        if (!StoreCatalog::validDomain($domain)) return back()->withInput()->withErrors(['domain' => 'Enter a full domain name, e.g. mybusiness.com']);
        $item = ['product' => $code, 'action' => 'order', 'domain' => $domain, 'months' => (int) $d['months'], 'quantity' => (int) ($d['quantity'] ?? 1),
            'options' => array_filter(['os' => $d['os'] ?? null])];
        if ($code !== 'email') {
            $plan = $this->catalog->plan($code, (string) $d['plan_id']);
            if (!$plan) return back()->withErrors(['general' => 'That plan is no longer available.']);
            $item += ['plan_id' => $plan['id'], 'plan_name' => $plan['name']];
        }
        if ($this->catalog->price($item) === null) return back()->withInput()->withErrors(['general' => 'That term is not available for this plan. Choose another.']);
        $this->cart->add($item);
        return redirect()->route('store.cart')->with('ok', $p['label'] . " for $domain added to your cart.");
    }

    public function updateItem(Request $r, string $id)
    {
        $r->validate(['months' => 'nullable|integer|min:1|max:120', 'quantity' => 'nullable|integer|min:1|max:500']);
        $this->cart->update($id, array_filter($r->only('months', 'quantity')));
        return back();
    }

    public function removeItem(string $id)
    {
        $this->cart->remove($id);
        return back()->with('ok', 'Removed from your cart.');
    }

    // ------------------------------------------------------------------ checkout

    public function checkout(Request $r)
    {
        $u = $r->user();
        if ($u && !$u->isCustomer()) return redirect()->route('store.cart')->withErrors(['general' => 'You are signed in as staff. Sign out and sign in with a customer account to order.']);
        $cart = $this->cart->priced();
        if (!$cart['items']) return redirect()->route('store.home');
        if (!$u) session(['url.intended' => route('store.checkout')]);
        return $this->view('checkout', ['cart' => $cart, 'user' => $u, 'customer' => $u?->customer, 'countries' => Countries::LIST]);
    }

    public function placeOrder(Request $r, StoreCheckout $checkout)
    {
        $u = $r->user();
        if ($u && !$u->isCustomer()) abort(403);
        $cart = $this->cart->priced();
        if (!$cart['items']) return redirect()->route('store.home');
        if (!$cart['ok']) return redirect()->route('store.cart')->withErrors(['general' => 'Some items could not be priced. Remove them and try again.']);
        $paystack = app(\App\Services\Paystack::class);
        if (!$paystack->configured() || !$paystack->currencyAllowed($cart['currency'])) return back()->withErrors(['general' => 'Online payment in ' . $cart['currency'] . ' is not available at the moment. Please contact us to order.']);

        $rules = [
            'address1' => 'required|string|max:120', 'city' => 'required|string|max:60', 'state' => 'required|string|max:60',
            'country' => ['required', Rule::in(array_keys(Countries::LIST))], 'zipcode' => 'required|string|max:12', 'phone_cc' => 'required|regex:/^\+?\d{1,4}$/',
            'phone' => 'required|regex:/^[\d\s\-()]{6,20}$/', 'terms' => 'accepted',
        ];
        if (!$u) $rules += ['name' => 'required|string|max:100', 'company' => 'nullable|string|max:120', 'email' => 'required|email:rfc|max:150',
            'password' => ['required', 'confirmed', \Illuminate\Validation\Rules\Password::min(10)->letters()->numbers()]];
        $d = $r->validate($rules, ['terms.accepted' => 'Please accept the terms to continue.']);
        $profile = ['address1' => $d['address1'], 'city' => $d['city'], 'state' => $d['state'], 'country' => strtoupper($d['country']), 'zipcode' => $d['zipcode'],
            'phone_cc' => ltrim($d['phone_cc'], '+'), 'phone' => preg_replace('/\D/', '', $d['phone'])];

        if (!$u) {
            $email = strtolower($d['email']);
            if (User::where('email', $email)->exists()) return back()->withInput($r->except('password', 'password_confirmation'))
                ->withErrors(['email' => 'There is already an account with this email. Sign in first, then check out.']);
            $u = DB::transaction(function () use ($d, $email, $profile) {
                $c = Customer::create(['name' => trim($d['company'] ?? '') ?: $d['name'], 'email' => $email, 'phone' => '+' . $profile['phone_cc'] . ' ' . $profile['phone'],
                    'address' => implode("\n", [$profile['address1'], $profile['city'], $profile['state']]), 'currency' => $this->catalog->currency(),
                    'status' => 'active', 'consolidate_billing' => true, 'profile' => $profile, 'source' => 'store']);
                return User::create(['name' => $d['name'], 'email' => $email, 'phone' => $c->phone, 'password' => $d['password'], 'role' => 'customer',
                    'customer_id' => $c->id, 'is_billing_contact' => true, 'active' => true]);
            });
            Auth::login($u);
            $r->session()->regenerate();
            $u->forceFill(['last_login_at' => now()])->save();
            Activity::log('signed up through the online store', $u->customer);
        } else {
            $u->customer->update(['profile' => $profile]);
        }

        $order = $checkout->place($u->customer, $u, $this->cart->items());
        $this->cart->clear();
        try {
            return redirect()->away($checkout->pay($order, $u));
        } catch (\Throwable $e) {
            report($e);
            return redirect()->route('customer.orders.show', $order)->withErrors(['general' => 'Your order is saved, but the payment page could not be opened: ' . $e->getMessage() . ' Try Pay Now again.']);
        }
    }
}
