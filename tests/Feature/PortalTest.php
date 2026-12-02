<?php

namespace Tests\Feature;

use App\Models\CardAuthorization;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentAttempt;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Autopay;
use App\Services\BillingEngine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use RefreshDatabase;

    private array $books = [];   // fake Books invoices by id
    private int $nextId = 500;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 06:00:00');
        config(['services.books.url' => 'https://books.test', 'services.books.token' => 't', 'services.books.webhook_secret' => 'whsec', 'services.paystack.secret' => 'sk_test', 'services.paystack.url' => 'https://api.paystack.co']);
        $this->seed(DemoSeeder::class);
        // demo lines start "last month": make them due now
        Http::fake(function ($req) {
            $url = $req->url();
            if (str_starts_with($url, 'https://books.test/api/v1/invoices') && $req->method() === 'GET' && str_contains($url, 'external_ref=')) {
                parse_str(parse_url($url, PHP_URL_QUERY), $q);
                return Http::response(['data' => array_values(array_filter($this->books, fn ($b) => $b['external_ref'] === $q['external_ref']))]);
            }
            if ($url === 'https://books.test/api/v1/invoices' && $req->method() === 'POST') {
                $b = $req->data(); $id = ++$this->nextId; $t = collect($b['lines'])->sum(fn ($l) => $l['quantity'] * $l['unit_cost']);
                $this->books[$id] = ['id' => $id, 'number' => (string) $id, 'status' => 'sent', 'client_id' => $b['client_id'], 'date' => $b['date'], 'due_date' => $b['due_date'] ?? null,
                    'currency' => $b['currency'], 'total' => $t, 'balance' => $t, 'paid_to_date' => 0, 'external_ref' => $b['external_ref'], 'lines' => $b['lines'], 'portal_url' => null];
                return Http::response(['data' => $this->books[$id]], 201);
            }
            if (preg_match('#/api/v1/invoices/(\d+)/email$#', $url)) return Http::response([], 202);
            if (preg_match('#/api/v1/invoices/(\d+)/pdf$#', $url)) return Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']);
            if (preg_match('#/api/v1/invoices/(\d+)$#', $url, $m)) return Http::response(['data' => $this->books[$m[1]]]);
            if (str_ends_with($url, '/api/v1/clients') && $req->method() === 'POST') return Http::response(['data' => ['id' => ++$this->nextId]], 201);
            if (str_contains($url, 'paystack.co/transaction/charge_authorization')) {
                $ok = $req->data()['amount'] < 100000000;
                return Http::response(['status' => true, 'message' => 'Charge attempted', 'data' => ['status' => $ok ? 'success' : 'failed', 'gateway_response' => $ok ? 'Approved' : 'Insufficient Funds', 'amount' => $req->data()['amount'], 'currency' => $req->data()['currency']]]);
            }
            if (str_contains($url, 'paystack.co/transaction/initialize')) return Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc', 'reference' => $req->data()['reference']]]);
            if (str_contains($url, 'paystack.co/transaction/verify/')) {
                $ref = basename($url); $a = PaymentAttempt::where('reference', $ref)->first();
                return Http::response(['status' => true, 'data' => ['status' => 'success', 'gateway_response' => 'Successful', 'amount' => (int) round($a->amount * 100), 'currency' => $a->currency,
                    'customer' => ['email' => 'customer@example.com'], 'authorization' => ['authorization_code' => 'AUTH_x1', 'reusable' => true, 'signature' => 'SIG_1', 'last4' => '4081', 'exp_month' => '12', 'exp_year' => '2030', 'brand' => 'visa', 'card_type' => 'visa ', 'bank' => 'TEST BANK']]]);
            }
            if (str_contains($url, 'paystack.co/refund')) return Http::response(['status' => true]);
            return Http::response(['message' => 'unexpected ' . $url], 500);
        });
    }

    private function admin(): User { return User::where('email', 'admin@example.com')->first(); }
    private function customerUser(): User { return User::where('email', 'customer@example.com')->first(); }

    public function test_sign_in_sends_staff_and_customers_to_their_areas(): void
    {
        $this->post('/login', ['email' => 'admin@example.com', 'password' => 'Password123'])->assertRedirect('/dashboard');
        $this->post('/logout');
        $this->post('/login', ['email' => 'customer@example.com', 'password' => 'Password123'])->assertRedirect('/my');
        $this->post('/logout');
        $this->post('/login', ['email' => 'customer@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/forgot-password', ['email' => 'customer@example.com'])->assertSessionHas('ok');
        $this->post('/customers/1/contacts', [])->assertRedirect('/login');
    }

    public function test_staff_pages_render(): void
    {
        $this->actingAs($this->admin());
        $c = Contract::first(); $cu = Customer::first(); $s = Subscription::first();
        foreach (['/dashboard', '/customers', '/customers/create', "/customers/{$cu->id}", "/customers/{$cu->id}/edit", '/contracts', '/contracts/create', "/contracts/{$c->id}", "/contracts/{$c->id}/edit",
                     "/contracts/{$c->id}/services/create", "/services/{$s->id}/edit", '/services', '/services?q=OCEAN', '/plans', '/plans/create', '/billing', '/billing/runs', '/charges', '/charges/create', "/charges/create?customer={$cu->id}",
                     '/invoices', '/payments', '/requests', '/settings/billing', '/settings/payments', '/settings/books', '/settings/contracts', '/settings/company', '/users', '/activity', '/account/two-factor'] as $u) {
            $this->get($u)->assertOk();
        }
    }

    public function test_billing_creates_invoices_in_books_and_moves_lines_on(): void
    {
        Customer::query()->update(['books_client_id' => null]);
        $run = app(BillingEngine::class)->run(today(), 'manual');
        $this->assertSame(3, $run->invoices_count);
        $inv = Invoice::where('customer_id', Customer::where('code', 'ATLOFF')->value('id'))->first();
        $this->assertEquals(1100, (float) $inv->total);
        $this->assertSame("50GB GLOBAL PRIORITY - MV OCEAN STAR\nDECEMBER 2026", $inv->lines[0]['description']);
        $this->assertSame('2027-01-01', Subscription::where('label', 'MV OCEAN STAR')->first()->next_period_start->toDateString());
        $this->assertNotNull(Customer::where('code', 'ATLOFF')->value('books_client_id'), 'client created in Books');
        // nothing billed twice
        $this->assertSame(0, app(BillingEngine::class)->run(today(), 'manual')->invoices_count);
    }

    public function test_part_period_is_prorated_and_suspended_lines_are_not_billed(): void
    {
        Subscription::where('label', 'MV ATLANTIC 7')->first()->update(['status' => 'suspended']);
        $g = app(BillingEngine::class)->preview(Carbon::parse('2026-12-15'))->first(fn ($g) => $g['customer']->code === 'DELRIG');
        $crew = collect($g['lines'])->first(fn ($l) => str_contains($l['description'], 'CREW'));
        $this->assertEquals(round(1500 * 17 / 31, 2), $crew['unit_cost']);
        $atl = app(BillingEngine::class)->preview(today())->first(fn ($g) => $g['customer']->code === 'ATLOFF');
        $this->assertCount(3, $atl['lines']);
    }

    public function test_one_off_charge_rides_on_next_invoice(): void
    {
        $cu = Customer::where('code', 'ATLOFF')->first();
        $this->actingAs($this->admin())->post('/charges', ['customer_id' => $cu->id, 'description' => '50GB TOP-UP - MV OCEAN STAR', 'quantity' => 1, 'unit_price' => 250, 'currency' => 'USD', 'charge_date' => today()->toDateString(), 'then' => 'next'])->assertRedirect();
        app(BillingEngine::class)->run(today(), 'manual');
        $this->assertEquals(1350, (float) Invoice::where('customer_id', $cu->id)->first()->total);
    }

    public function test_customer_sees_only_their_own_records(): void
    {
        app(BillingEngine::class)->run(today(), 'manual');
        $mine = Invoice::where('customer_id', $this->customerUser()->customer_id)->first();
        $other = Invoice::where('customer_id', '!=', $this->customerUser()->customer_id)->first();
        $this->actingAs($this->customerUser());
        foreach (['/my', '/my/services', '/my/contracts', '/my/invoices', "/my/invoices/{$mine->id}", '/my/payment-methods', '/my/requests', '/my/account', '/my/statement'] as $u) $this->get($u)->assertOk();
        $this->get("/my/invoices/{$mine->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/my/invoices/{$other->id}")->assertNotFound();
        $this->get("/my/contracts/" . Contract::where('customer_id', '!=', $this->customerUser()->customer_id)->value('id'))->assertNotFound();
        $this->get('/dashboard')->assertRedirect('/my');
        $this->get('/settings/billing')->assertRedirect('/my');
    }

    public function test_pay_now_saves_card_and_autopay_charges_it(): void
    {
        app(BillingEngine::class)->run(today(), 'manual');
        $inv = Invoice::where('customer_id', $this->customerUser()->customer_id)->first();
        $this->actingAs($this->customerUser())->post("/my/invoices/{$inv->id}/pay", ['save_card' => 1])->assertRedirect('https://checkout.paystack.com/abc');
        $a = PaymentAttempt::latest('id')->first();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'transaction/initialize') && $r->data()['metadata']['document_id'] === $inv->books_id);
        $this->get('/pay/callback?reference=' . $a->reference)->assertRedirect("/my/invoices/{$inv->id}");
        $this->assertSame('success', $a->fresh()->status);
        $card = CardAuthorization::first();
        $this->assertSame('4081', $card->last4);
        $this->assertTrue($card->autopay);

        // a later invoice is charged automatically on its due date
        Carbon::setTestNow('2027-01-01 06:00:00');
        app(BillingEngine::class)->run(today(), 'manual');
        $jan = Invoice::where('customer_id', $inv->customer_id)->latest('id')->first();
        Carbon::setTestNow($jan->due_date->copy()->setTime(10, 0));
        $due = app(Autopay::class)->dueInvoices();
        $this->assertTrue($due->contains('id', $jan->id));
        $attempt = app(Autopay::class)->charge($jan, 'autopay');
        $this->assertSame('success', $attempt->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'charge_authorization') && $r->data()['authorization_code'] === 'AUTH_x1' && $r->data()['metadata']['document_id'] === $jan->books_id);
        $this->assertFalse(app(Autopay::class)->dueInvoices()->contains('id', $jan->id), 'not charged twice');
    }

    public function test_books_webhook_updates_invoice_and_checks_signature(): void
    {
        app(BillingEngine::class)->run(today(), 'manual');
        $inv = Invoice::first();
        $data = ['id' => $inv->books_id, 'number' => $inv->number, 'status' => 'paid', 'client_id' => $inv->customer->books_client_id, 'date' => $inv->date->toDateString(),
            'currency' => $inv->currency, 'total' => $inv->total, 'balance' => '0.00', 'paid_to_date' => $inv->total, 'lines' => []];
        $body = json_encode(['id' => 'evt_1', 'event' => 'invoice.updated', 'data' => $data]);
        $this->call('POST', '/webhooks/vcloud-books', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VCLOUD_SIGNATURE' => 'bad'], $body)->assertStatus(401);
        $this->call('POST', '/webhooks/vcloud-books', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_VCLOUD_SIGNATURE' => hash_hmac('sha256', $body, 'whsec'), 'HTTP_X_VCLOUD_DELIVERY' => 'evt_1'], $body)->assertOk();
        $this->assertSame('paid', $inv->fresh()->status);
        $this->assertEquals(0, (float) $inv->fresh()->balance);
    }

    public function test_contract_lifecycle_renews_and_expires(): void
    {
        $auto = Contract::where('title', 'like', 'Starlink%')->first();
        $fixed = Contract::where('auto_renew', false)->first();
        Carbon::setTestNow($fixed->end_date->copy()->addDays(2));
        app(\App\Services\ContractLifecycle::class)->daily();
        $this->assertSame('expired', $fixed->fresh()->status);
        $this->assertSame(0, $fixed->subscriptions()->where('status', 'active')->count());
        Carbon::setTestNow($auto->end_date->copy()->addDay());
        app(\App\Services\ContractLifecycle::class)->daily();
        $this->assertTrue($auto->fresh()->end_date->gt(today()));
        $this->assertSame('active', $auto->fresh()->status);
    }

    public function test_new_contract_flow(): void
    {
        $this->actingAs($this->admin());
        $cu = Customer::first();
        $this->post('/contracts', ['customer_id' => $cu->id, 'title' => 'Inmarsat Backup', 'start_date' => '2026-12-10', 'term_months' => 12, 'auto_renew' => 1, 'renewal_term_months' => 12,
            'notice_days' => 30, 'currency' => 'USD', 'period_anchor' => 'calendar', 'prorate' => 1])->assertRedirect();
        $c = Contract::latest('id')->first();
        $this->assertSame('2027-12-09', $c->end_date->toDateString());
        $plan = \App\Models\Plan::where('code', 'INM-FBB1G')->first();
        $this->post("/contracts/{$c->id}/services", ['service_type' => 'inmarsat', 'plan_id' => $plan->id, 'label' => 'mv sea lion', 'identifier' => '898701', 'details' => ['msisdn' => '+870 7'],
            'quantity' => 1, 'unit_price' => 980, 'billing_cycle' => 'monthly', 'billing_timing' => 'advance', 'start_date' => '2026-12-10'])->assertRedirect();
        $this->assertSame('pending', $c->subscriptions()->first()->status);
        $this->post("/contracts/{$c->id}/status", ['action' => 'activate'])->assertRedirect();
        $s = $c->subscriptions()->first();
        $this->assertSame('MV SEA LION', $s->label);
        $this->assertSame('2026-12-10', $s->next_period_start->toDateString());
        $this->post("/contracts/{$c->id}/documents", ['files' => [\Illuminate\Http\UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf')], 'customer_visible' => 1])->assertRedirect();
        $doc = $c->documents()->first();
        $this->get("/documents/{$doc->id}")->assertOk();
    }
}
