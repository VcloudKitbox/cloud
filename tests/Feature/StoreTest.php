<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Customer;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Models\StoreService;
use App\Models\User;
use App\Services\ResellerClub;
use App\Support\Settings;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** The hosting store end to end, against fake ResellerClub, Paystack and Books APIs. */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    private array $books = [];
    private int $nextId = 900;
    private array $rcOrders = [];          // domain|product => RC order id placed so far
    private string $hostingMode = 'ok';    // ok, refuse (RC says no), lost (RC acts but the answer never arrives)
    private int $endtime;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->endtime = Carbon::parse('2028-12-03')->timestamp;
        config(['services.books.url' => 'https://books.test', 'services.books.token' => 't', 'services.paystack.secret' => 'sk_test', 'services.paystack.url' => 'https://api.paystack.co',
            'services.resellerclub.reseller_id' => '123', 'services.resellerclub.api_key' => 'key', 'services.resellerclub.test' => false]);
        $this->seed(DemoSeeder::class);
        Settings::set('store.default_ns', 'ns1.host.example,ns2.host.example');
        Http::fake(fn ($req) => $this->fake($req));
    }

    /** Query parameters keeping repeated keys: ['ns' => ['a', 'b'], 'years' => ['2']]. */
    private static function params(string $url): array
    {
        $out = [];
        foreach (explode('&', (string) parse_url($url, PHP_URL_QUERY)) as $pair) {
            if ($pair === '') continue;
            [$k, $v] = array_map('rawurldecode', explode('=', $pair, 2) + [1 => '']);
            $out[$k][] = $v;
        }
        return $out;
    }

    private function rcError(string $m) { return Http::response(['status' => 'ERROR', 'message' => $m], 500); }

    private function fake($req)
    {
        $url = $req->url();
        $host = parse_url($url, PHP_URL_HOST);
        $path = parse_url($url, PHP_URL_PATH);
        if (in_array($host, ['httpapi.com', 'domaincheck.httpapi.com'])) {
            $p = self::params($url);
            $this->assertSame('123', $p['auth-userid'][0]);
            $one = fn ($k) => $p[$k][0] ?? null;
            switch ($path) {
                case '/api/products/customer-price.json': return Http::response([
                    'domcno' => ['addnewdomain' => ['1' => '10000.00', '2' => '10000.00'], 'renewdomain' => ['1' => '12000.00'], 'addtransferdomain' => ['1' => '9000.00']],
                    'dotng' => ['addnewdomain' => ['1' => '15000.00'], 'renewdomain' => ['1' => '15000.00'], 'addtransferdomain' => ['1' => '15000.00']],
                    'singledomainhostinglinuxus' => ['1' => ['add' => ['1' => 2000, '12' => 1500], 'renew' => ['12' => 1800], 'ssl' => 0], '2' => ['add' => ['12' => 3000], 'renew' => ['12' => 3200]]],
                    'eeliteus' => ['email_account_ranges' => ['1-5' => ['add' => ['12' => 500], 'renew' => ['12' => 600]], '6-25' => ['add' => ['12' => 400]]]],
                    'virtualserverlinuxus' => ['addons' => ['cpanel' => 5000], 'plans' => ['5' => ['add' => ['1' => 15000, '12' => 12000], 'renew' => ['12' => 12000]]]],
                    'sslcert' => ['10' => ['add' => ['12' => 3000]]],
                ]);
                case '/api/products/plan-details.json': return Http::response([
                    'singledomainhostinglinuxus' => ['1' => ['plan_name' => 'Starter', 'webspace' => '10240', 'no_of_mail_accounts' => '-1'], '2' => ['plan_name' => 'Business']],
                    'virtualserverlinuxus' => ['5' => ['plan_name' => 'VPS 4 GB', 'ram' => '4096']],
                ]);
                case '/api/domains/available.json':
                    $out = [];
                    foreach ($p['domain-name'] as $n) foreach ($p['tlds'] as $t) {
                        $out["$n.$t"] = ['classkey' => $t === 'com' ? 'domcno' : 'dot' . str_replace('.', '', $t), 'status' => $t === 'ng' ? 'regthroughothers' : 'available'];
                    }
                    return Http::response($out);
                case '/api/customers/details.json': return $this->rcError('Customer not found');
                case '/api/customers/signup.json': return Http::response(9001);
                case '/api/contacts/add.json': return Http::response(7001);
                case '/api/domains/orderid.json':
                    return isset($this->rcOrders[$one('domain-name') . '|domain']) ? Http::response($this->rcOrders[$one('domain-name') . '|domain']) : $this->rcError('Website doesn\'t exist');
                case '/api/domains/register.json':
                    $this->assertSame('NoInvoice', $one('invoice-option'));
                    return Http::response(['entityid' => $this->rcOrders[$one('domain-name') . '|domain'] = 555, 'actionstatus' => 'Success', 'description' => $one('domain-name')]);
                case '/api/domains/renew.json':
                    $this->endtime = Carbon::createFromTimestamp($this->endtime)->addYears((int) $one('years'))->timestamp;
                    return Http::response(['entityid' => (int) $one('order-id'), 'actionstatus' => 'Success']);
                case '/api/domains/details.json':
                    return Http::response(['orderid' => (int) $one('order-id'), 'customerid' => 9001, 'endtime' => (string) $this->endtime, 'ns1' => 'ns1.host.example', 'ns2' => 'ns2.host.example',
                        'currentstatus' => 'Active', 'orderstatus' => ['transferlock'], 'isprivacyprotected' => 'true']);
                case '/api/domains/modify-ns.json': return Http::response(['actionstatus' => 'Success']);
                case '/api/singledomainhosting/linux/us/orderid.json':
                    return isset($this->rcOrders[$one('domain-name') . '|hosting']) ? Http::response($this->rcOrders[$one('domain-name') . '|hosting']) : $this->rcError('No order');
                case '/api/singledomainhosting/linux/us/add.json':
                    if ($this->hostingMode === 'refuse') return $this->rcError('Insufficient funds in reseller account');
                    $this->rcOrders[$one('domain-name') . '|hosting'] = 777;
                    if ($this->hostingMode === 'lost') return Http::response('upstream timeout', 504);
                    return Http::response(['entityid' => 777, 'actionstatus' => 'Success']);
                case '/api/singledomainhosting/linux/us/details.json':
                    return Http::response(['orderid' => 777, 'customerid' => 9001, 'endtime' => (string) Carbon::parse('2027-12-03')->timestamp, 'currentstatus' => 'Active',
                        'cpanelurl' => 'https://cp.host.example:2083', 'ipaddress' => '203.0.113.10', 'siteadminpassword' => 'secret']);
            }
            return Http::response(['status' => 'ERROR', 'message' => 'unexpected RC call ' . $path], 500);
        }
        if (str_starts_with($url, 'https://books.test/api/v1/invoices') && $req->method() === 'GET' && str_contains($url, 'external_ref=')) {
            parse_str(parse_url($url, PHP_URL_QUERY), $q);
            return Http::response(['data' => array_values(array_filter($this->books, fn ($b) => $b['external_ref'] === $q['external_ref']))]);
        }
        if ($url === 'https://books.test/api/v1/invoices' && $req->method() === 'POST') {
            $b = $req->data(); $id = ++$this->nextId; $t = collect($b['lines'])->sum(fn ($l) => $l['quantity'] * $l['unit_cost']);
            $this->books[$id] = ['id' => $id, 'number' => 'INV-' . $id, 'status' => 'sent', 'client_id' => $b['client_id'], 'date' => $b['date'], 'due_date' => $b['due_date'] ?? null,
                'currency' => $b['currency'], 'total' => $t, 'balance' => $t, 'paid_to_date' => 0, 'external_ref' => $b['external_ref'], 'lines' => $b['lines']];
            return Http::response(['data' => $this->books[$id]], 201);
        }
        if (preg_match('#/api/v1/invoices/(\d+)$#', $url, $m)) return Http::response(['data' => $this->books[$m[1]]]);
        if (str_ends_with($url, '/api/v1/clients') && $req->method() === 'POST') return Http::response(['data' => ['id' => ++$this->nextId]], 201);
        if (str_contains($url, 'paystack.co/transaction/initialize')) return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => $req->data()['reference']]]);
        if (str_contains($url, 'paystack.co/transaction/verify/')) {
            $a = PaymentAttempt::where('reference', basename($url))->first();
            return Http::response(['status' => true, 'data' => ['status' => 'success', 'gateway_response' => 'Successful', 'amount' => (int) round($a->amount * 100), 'currency' => $a->currency,
                'customer' => ['email' => 'ada@example.com'], 'authorization' => ['reusable' => false]]]);
        }
        return Http::response(['message' => 'unexpected ' . $url], 500);
    }

    private function signup(): array
    {
        return ['name' => 'Ada Obi', 'company' => 'Acme Ventures', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345',
            'address1' => '10 Allen Avenue', 'city' => 'Ikeja', 'state' => 'Lagos', 'country' => 'NG', 'zipcode' => '100001', 'phone_cc' => '234', 'phone' => '8031234567', 'terms' => 1];
    }

    /** Domain (2 years) + Starter hosting (12 months) for acme.com, checked out as a new customer. */
    private function orderDomainAndHosting(): StoreOrder
    {
        $this->post('/store/cart/domain', ['domain' => 'acme.com', 'action' => 'register', 'years' => 2])->assertSessionHasNoErrors();
        $this->post('/store/cart/product', ['product' => 'hosting', 'plan_id' => '1', 'months' => 12, 'domain' => 'acme.com'])->assertRedirect('/store/cart');
        $this->get('/store/cart')->assertOk()->assertSee('38,000.00');
        $this->get('/store/checkout')->assertOk()->assertSee('Registrant details');
        $this->post('/store/checkout', $this->signup())->assertRedirect('https://checkout.paystack.com/abc');
        return StoreOrder::latest('id')->first();
    }

    private function rcSent(string $path): \Illuminate\Support\Collection
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), "/api/$path.json"))->map(fn ($pair) => self::params($pair[0]->url()));
    }

    public function test_query_repeats_list_parameters(): void
    {
        $this->assertSame('ns=a.example&ns=b.example&auto-renew=false&years=2', ResellerClub::query(['ns' => ['a.example', 'b.example'], 'auto-renew' => false, 'skip' => null, 'years' => 2]));
    }

    public function test_store_pages_render_with_prices_from_resellerclub(): void
    {
        $this->get('/store')->assertOk()->assertSee('Web Hosting')->assertSee('1,500.00');
        $this->get('/store/domains?q=acme')->assertOk()->assertSee('acme.com')->assertSee('Available')->assertSee('10,000.00')->assertSee('Transfer it');
        $this->get('/store/hosting')->assertOk()->assertSee('Starter')->assertSee('Unlimited')->assertSee('18,000.00');
        $this->get('/store/vps')->assertOk()->assertSee('VPS 4 GB');
        $this->get('/store/email')->assertOk()->assertSee('Mailboxes');
        $this->get('/store/nonsense')->assertNotFound();
        // the key and reseller id never reach the browser
        $this->get('/store/hosting')->assertDontSee('auth-userid')->assertDontSee('api-key');
    }

    public function test_store_is_closed_when_switched_off_or_not_connected(): void
    {
        Settings::set('store.enabled', '0');
        $this->get('/store')->assertNotFound();
        Settings::set('store.enabled', '1');
        config(['services.resellerclub.api_key' => null]);
        $this->get('/store')->assertNotFound();
    }

    public function test_new_customer_buys_domain_and_hosting_and_both_are_set_up(): void
    {
        $order = $this->orderDomainAndHosting();
        $this->assertEquals(38000, (float) $order->total);
        $this->assertSame('pending_payment', $order->status);
        $this->assertNotNull($order->invoice?->books_id, 'invoice raised in Books');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'transaction/initialize') && $r->data()['amount'] === 3800000 && $r->data()['currency'] === 'NGN'
            && $r->data()['metadata']['document_id'] === $order->invoice->books_id);
        $this->assertCount(0, $this->rcSent('domains/register'), 'nothing ordered before payment');
        $customer = Customer::where('email', 'ada@example.com')->first();
        $this->assertSame('store', $customer->source);
        $this->assertSame('Acme Ventures', $customer->name);

        $a = PaymentAttempt::where('kind', 'store')->first();
        $this->get('/pay/callback?reference=' . $a->reference)->assertRedirect("/my/orders/{$order->id}");

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertSame(9001, (int) $customer->fresh()->rc_customer_id);
        $reg = $this->rcSent('domains/register')->sole();
        $this->assertSame(['ns1.host.example', 'ns2.host.example'], $reg['ns']);
        $this->assertSame(['2'], $reg['years']);
        $this->assertSame(['9001'], $reg['customer-id']);
        $this->assertSame(['7001'], $reg['reg-contact-id']);
        $host = $this->rcSent('singledomainhosting/linux/us/add')->sole();
        $this->assertSame(['1'], $host['plan-id']);
        $this->assertSame(['12'], $host['months']);
        $this->assertSame(['NoInvoice'], $host['invoice-option']);

        $domain = StoreService::where('product', 'domain')->first();
        $this->assertSame('2028-12-03', $domain->expires_at->toDateString());
        $this->assertSame(['ns1.host.example', 'ns2.host.example'], $domain->nameservers());
        $hosting = StoreService::where('product', 'hosting')->first();
        $this->assertSame('https://cp.host.example:2083', $hosting->details['cpanelurl']);
        $this->assertArrayNotHasKey('siteadminpassword', $hosting->details, 'passwords are never kept');

        $this->get('/my/hosting')->assertOk()->assertSee('acme.com')->assertSee('Starter');
        $this->get("/my/hosting/{$hosting->id}")->assertOk()->assertSee('cp.host.example');
        $this->get("/my/orders/{$order->id}")->assertOk()->assertSee('Completed');
    }

    public function test_refused_item_is_reported_and_retry_finishes_it_without_ordering_twice(): void
    {
        Mail::fake();
        $this->hostingMode = 'refuse';
        $order = $this->orderDomainAndHosting();
        $this->get('/pay/callback?reference=' . PaymentAttempt::where('kind', 'store')->value('reference'));
        $this->assertSame('partially_failed', $order->fresh()->status);
        $this->assertStringContainsString('Insufficient funds', $order->items()->where('product', 'hosting')->value('error'));
        Mail::assertSent(Notice::class);

        $this->hostingMode = 'ok';
        $this->post('/logout');
        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $this->get("/store-orders/{$order->id}")->assertOk()->assertSee('Insufficient funds');
        $this->post("/store-orders/{$order->id}/retry")->assertSessionHas('ok');
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertCount(1, $this->rcSent('domains/register'), 'the domain is not registered again');
    }

    public function test_lost_answer_is_adopted_on_retry_not_ordered_again(): void
    {
        $this->hostingMode = 'lost';
        $order = $this->orderDomainAndHosting();
        $this->get('/pay/callback?reference=' . PaymentAttempt::where('kind', 'store')->value('reference'));
        $this->assertSame('partially_failed', $order->fresh()->status);
        $this->hostingMode = 'ok';
        app(\App\Services\StoreProvisioner::class)->provision($order->fresh());
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertCount(1, $this->rcSent('singledomainhosting/linux/us/add'), 'RC already had the order: adopted');
        $this->assertSame(777, (int) StoreService::where('product', 'hosting')->value('rc_order_id'));
    }

    public function test_payment_confirmed_later_by_reconcile_when_customer_never_returns(): void
    {
        $order = $this->orderDomainAndHosting();
        Carbon::setTestNow(now()->addMinutes(5));
        $this->artisan('store:reconcile')->assertSuccessful();
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('success', PaymentAttempt::where('kind', 'store')->value('status'));
    }

    public function test_order_paid_through_books_is_set_up_and_never_charged_by_autopay(): void
    {
        $order = $this->orderDomainAndHosting();
        $this->assertFalse(app(\App\Services\Autopay::class)->dueInvoices()->contains('id', $order->invoice_id), 'store invoices are not autopay invoices');
        // e.g. a bank transfer recorded by staff in Books: Books tells us the invoice is paid
        $b = $this->books[$order->invoice->books_id];
        app(\App\Services\InvoiceSync::class)->store(['status' => 'paid', 'balance' => 0, 'paid_to_date' => $b['total']] + $b);
        $this->assertSame('paid', $order->fresh()->status);
        $this->artisan('store:reconcile')->assertSuccessful();
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_customer_changes_nameservers_and_renews_own_domain_only(): void
    {
        $order = $this->orderDomainAndHosting();
        $this->get('/pay/callback?reference=' . PaymentAttempt::where('kind', 'store')->value('reference'));
        $domain = StoreService::where('product', 'domain')->first();

        $this->put("/my/hosting/{$domain->id}/nameservers", ['ns' => "ns1.cloudflare.com\nns2.cloudflare.com"])->assertSessionHas('ok');
        $this->assertSame(['ns1.cloudflare.com', 'ns2.cloudflare.com'], $this->rcSent('domains/modify-ns')->sole()['ns']);
        $this->put("/my/hosting/{$domain->id}/nameservers", ['ns' => 'only-one.example'])->assertSessionHasErrors();

        // renew for a year: through the cart and Paystack, then RC with the current expiry
        $this->post("/my/hosting/{$domain->id}/renew", ['months' => 12])->assertRedirect('/store/cart');
        $this->get('/store/cart')->assertSee('12,000.00');
        $this->post('/store/checkout', collect($this->signup())->only(['address1', 'city', 'state', 'country', 'zipcode', 'phone_cc', 'phone', 'terms'])->all())
            ->assertRedirect('https://checkout.paystack.com/abc');
        $renewal = StoreOrder::latest('id')->first();
        $this->get('/pay/callback?reference=' . $renewal->attempts()->value('reference'));
        $this->assertSame('completed', $renewal->fresh()->status);
        $sent = $this->rcSent('domains/renew')->sole();
        $this->assertSame([(string) Carbon::parse('2028-12-03')->timestamp], $sent['exp-date']);
        $this->assertSame('2029-12-03', $domain->fresh()->expires_at->toDateString());

        // another customer cannot see or change it
        $this->post('/logout');
        $this->actingAs(User::where('email', 'customer@example.com')->first());
        $this->get("/my/hosting/{$domain->id}")->assertNotFound();
        $this->put("/my/hosting/{$domain->id}/nameservers", ['ns' => "a.example\nb.example"])->assertNotFound();
        $this->get("/my/orders/{$order->id}")->assertNotFound();
    }

    public function test_prices_come_from_resellerclub_not_the_browser(): void
    {
        $this->post('/store/cart/product', ['product' => 'hosting', 'plan_id' => '99', 'months' => 12, 'domain' => 'acme.com'])->assertSessionHasErrors();
        $this->post('/store/cart/product', ['product' => 'hosting', 'plan_id' => '2', 'months' => 1, 'domain' => 'acme.com'])->assertSessionHasErrors();
        $this->post('/store/cart/product', ['product' => 'hosting', 'plan_id' => '1', 'months' => 12, 'domain' => 'acme.com', 'amount' => 1])->assertRedirect('/store/cart');
        $this->get('/store/cart')->assertSee('18,000.00');
        $this->post('/store/cart/domain', ['domain' => 'acme.ng', 'action' => 'register'])->assertSessionHasErrors();
        $this->post('/store/cart/email', [])->assertStatus(405);
        $this->post('/store/cart/product', ['product' => 'email', 'months' => 12, 'quantity' => 8, 'domain' => 'acme.com'])->assertRedirect('/store/cart');
        $this->get('/store/cart')->assertSee('38,400.00');   // 8 mailboxes × 400 × 12
    }

    public function test_staff_store_pages_and_settings_render(): void
    {
        $order = $this->orderDomainAndHosting();
        $this->post('/logout');
        $this->actingAs(User::where('email', 'admin@example.com')->first());
        $this->get('/store-orders')->assertOk()->assertSee($order->number);
        $this->get('/store-orders?status=attention')->assertOk();
        $this->get('/store-services')->assertOk();
        $this->get('/settings/store')->assertOk()->assertSee('Live API');
        $this->post('/settings-store/test')->assertSessionHas('ok');
        $this->post('/settings/store', ['store_enabled' => 1, 'store_currency' => 'ngn', 'store_products' => ['hosting', 'email', 'bogus'], 'store_tlds' => '.COM, com.ng',
            'store_default_ns' => "ns1.a.example\nns2.a.example", 'store_reminder_days' => 21, 'store_order_prefix' => 'GTL-'])->assertSessionHas('ok');
        $this->assertSame('hosting,email', setting('store.products'));
        $this->assertSame('com,com.ng', setting('store.tlds'));
        $this->assertSame('NGN', setting('store.currency'));
        $this->assertSame('ns1.a.example,ns2.a.example', setting('store.default_ns'));
        $this->artisan('store:check')->assertSuccessful();
        $this->artisan('store:sync')->assertSuccessful();
    }
}
