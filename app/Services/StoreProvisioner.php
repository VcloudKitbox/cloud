<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use App\Models\StoreOrderItem;
use App\Models\StoreService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * After Paystack confirms payment: places each item of the order at ResellerClub (domains first, so hosting and email
 * can use them), records the customer's services, and tells staff about anything RC refused (they can retry from the order).
 *
 * Safe to run again: items already done are skipped, and before ordering it checks whether RC already holds that domain
 * or product for this customer (a previous attempt that timed out after RC acted), adopting it instead of ordering twice.
 */
class StoreProvisioner
{
    public function __construct(private ResellerClub $rc) {}

    /** A verified successful store payment: mark the order paid (once) and set everything up. */
    public function paid(PaymentAttempt $a): StoreOrder
    {
        $order = $a->storeOrder;
        $updated = StoreOrder::where('id', $order->id)->whereNull('paid_at')->update(['paid_at' => now(), 'status' => 'paid', 'payment_reference' => $a->reference]);
        if ($updated) Activity::log('paid store order ' . $order->number . ' online', $order, money($a->amount, $a->currency));
        return $this->provision($order->fresh());
    }

    public function provision(StoreOrder $order): StoreOrder
    {
        if (!$order->isPaid() || $order->status === 'cancelled') return $order;
        $lock = Cache::lock('store-provision-' . $order->id, 600);
        if (!$lock->get()) return $order;
        try {
            Activity::$actor ??= 'store';
            $order->update(['status' => 'provisioning', 'error' => null]);
            $items = $order->items()->where('status', '!=', 'done')->get()->sortBy(fn ($i) => $i->product === 'domain' ? 0 : 1);
            foreach ($items as $item) $this->item($item);

            $order->load('items');
            $failed = $order->items->where('status', 'failed');
            $status = $failed->isEmpty() ? 'completed' : ($failed->count() === $order->items->count() ? 'failed' : 'partially_failed');
            $order->update(['status' => $status, 'provisioned_at' => $status === 'completed' ? now() : null,
                'error' => $failed->map(fn ($i) => $i->domain . ': ' . $i->error)->join("\n") ?: null]);

            if ($status === 'completed') $this->tellCustomer($order);
            else Notifier::staff('Store Order ' . $order->number . ' Needs Attention', [
                'Order ' . $order->number . ' from ' . $order->customer->name . ' is paid (' . money($order->total, $order->currency) . ') but ResellerClub refused ' . $failed->count() . ' item(s):',
                $failed->map(fn ($i) => '• ' . $i->title() . ' — ' . $i->error)->join("\n"),
                'Fix the cause (often: not enough funds in the ResellerClub account) and click Retry on the order.',
            ], route('store-orders.show', $order), 'Open Order');
            return $order;
        } finally {
            $lock->release();
        }
    }

    private function item(StoreOrderItem $item): void
    {
        $item->increment('attempts');
        try {
            $customer = $item->order->customer;
            $rcCustomer = $this->ensureCustomer($customer);
            $svc = match (true) {
                $item->product === 'domain' && $item->action === 'register' => $this->registerDomain($item, $customer, $rcCustomer),
                $item->product === 'domain' && $item->action === 'transfer' => $this->transferDomain($item, $customer, $rcCustomer),
                $item->action === 'renew' => $this->renew($item),
                default => $this->orderProduct($item, $customer, $rcCustomer),
            };
            $item->update(['status' => 'done', 'error' => null, 'store_service_id' => $svc->id, 'rc_order_id' => $svc->rc_order_id]);
            Activity::log('set up at ResellerClub: ' . $item->title(), $item->order, 'RC order ' . $svc->rc_order_id);
        } catch (\Throwable $e) {
            Log::warning('Store provisioning failed', ['item' => $item->id, 'e' => $e->getMessage()]);
            $item->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 900)]);
        }
    }

    // ------------------------------------------------------------------ customer and contact at RC

    public function ensureCustomer(Customer $c): int
    {
        if ($c->rc_customer_id) return (int) $c->rc_customer_id;
        if (!$c->profileComplete()) throw new \RuntimeException('The customer\'s address and phone details are incomplete (needed by ResellerClub).');
        $email = $this->email($c);
        if ($found = $this->rc->findCustomer($email)) {
            $id = (int) $found['customerid'];
        } else {
            $p = $c->profile;
            $id = $this->rc->signupCustomer([
                'username' => $email, 'passwd' => self::password(), 'name' => $this->person($c), 'company' => $c->name,
                'address-line-1' => $p['address1'], 'city' => $p['city'], 'state' => $p['state'], 'country' => strtoupper($p['country']), 'zipcode' => $p['zipcode'],
                'phone-cc' => self::digits($p['phone_cc']), 'phone' => self::digits($p['phone']), 'lang-pref' => 'en',
            ]);
        }
        $c->update(['rc_customer_id' => $id]);
        Activity::log('linked to ResellerClub customer', $c, '#' . $id);
        return $id;
    }

    private function ensureContact(Customer $c, int $rcCustomer): int
    {
        if ($c->rc_contact_id) return (int) $c->rc_contact_id;
        $p = $c->profile;
        $id = $this->rc->addContact([
            'name' => $this->person($c), 'company' => $c->name, 'email' => $this->email($c), 'address-line-1' => $p['address1'], 'city' => $p['city'], 'state' => $p['state'],
            'country' => strtoupper($p['country']), 'zipcode' => $p['zipcode'], 'phone-cc' => self::digits($p['phone_cc']), 'phone' => self::digits($p['phone']),
            'customer-id' => $rcCustomer, 'type' => 'Contact',
        ]);
        $c->update(['rc_contact_id' => $id]);
        return $id;
    }

    // ------------------------------------------------------------------ domains

    private function registerDomain(StoreOrderItem $item, Customer $c, int $rcCustomer): StoreService
    {
        if ($svc = $this->adoptDomain($item, $rcCustomer)) return $svc;
        $ns = self::defaultNs();
        if (!$ns) throw new \RuntimeException('No default nameservers are set (Settings → Hosting Store).');
        $contact = $this->ensureContact($c, $rcCustomer);
        $params = ['domain-name' => $item->domain, 'years' => intdiv($item->months, 12), 'ns' => $ns, 'customer-id' => $rcCustomer] + $this->contacts($item->domain, $contact)
            + ['invoice-option' => 'NoInvoice', 'auto-renew' => false];
        $privacy = \App\Support\Settings::bool('store.privacy');
        try {
            $res = $this->rc->registerDomain($params + ($privacy ? ['purchase-privacy' => true, 'protect-privacy' => true] : []));
        } catch (ResellerClubException $e) {
            // some registries do not offer privacy protection: register without it rather than fail
            if (!$privacy || $e->retryable || !str_contains(strtolower($e->getMessage()), 'privacy')) throw $e;
            $res = $this->rc->registerDomain($params);
        }
        return $this->domainService($item, $res, 'active');
    }

    private function transferDomain(StoreOrderItem $item, Customer $c, int $rcCustomer): StoreService
    {
        if ($svc = $this->adoptDomain($item, $rcCustomer)) return $svc;
        $code = (string) ($item->options['auth_code'] ?? '');
        if ($code === '') throw new \RuntimeException('No transfer authorisation (EPP) code was given for ' . $item->domain . '.');
        $contact = $this->ensureContact($c, $rcCustomer);
        $res = $this->rc->transferDomain(['domain-name' => $item->domain, 'auth-code' => $code, 'customer-id' => $rcCustomer] + $this->contacts($item->domain, $contact)
            + ['invoice-option' => 'NoInvoice', 'auto-renew' => false]);
        return $this->domainService($item, $res, 'pending');
    }

    /** RC already has this domain for this customer (an earlier attempt went through): use that order. */
    private function adoptDomain(StoreOrderItem $item, int $rcCustomer): ?StoreService
    {
        $id = $this->rc->domainOrderId($item->domain);
        if (!$id) return null;
        $d = $this->rc->domainDetails($id);
        if ((int) ($d['customerid'] ?? 0) !== $rcCustomer) throw new \RuntimeException($item->domain . ' is already registered with us under another account.');
        return $this->domainService($item, ['entityid' => $id], $item->action === 'transfer' ? 'pending' : 'active', $d);
    }

    private function domainService(StoreOrderItem $item, array $res, string $status, ?array $details = null): StoreService
    {
        $orderId = self::orderId($res);
        if (!$orderId) throw new \RuntimeException('ResellerClub did not confirm the order: ' . ($res['actionstatusdesc'] ?? json_encode($res)));
        $item->update(['rc_response' => self::keep($res)]);
        $details ??= rescue(fn () => $this->rc->domainDetails($orderId), [], false);
        $svc = StoreService::updateOrCreate(['rc_order_id' => $orderId], [
            'customer_id' => $item->order->customer_id, 'product' => 'domain', 'product_key' => $item->product_key, 'domain' => $item->domain, 'status' => $status,
        ]);
        $this->applyDomainDetails($svc, $details);
        return $svc;
    }

    public function applyDomainDetails(StoreService $svc, array $d): void
    {
        if (!$d) return;
        $ns = collect(range(1, 13))->map(fn ($n) => $d['ns' . $n] ?? null)->filter()->values()->all();
        $current = strtolower(implode(' ', (array) ($d['currentstatus'] ?? '')) . ' ' . implode(' ', (array) ($d['orderstatus'] ?? [])));
        $svc->update(array_filter([
            'expires_at' => self::date($d['endtime'] ?? null),
            'status' => str_contains($current, 'deleted') ? 'deleted' : (str_contains($current, 'suspended') ? 'suspended' : (str_contains($current, 'active') ? 'active' : null)),
            'details' => array_merge($svc->details ?? [], array_filter(['ns' => $ns ?: null, 'privacy' => $d['isprivacyprotected'] ?? null, 'locked' => isset($d['orderstatus']) ? in_array('transferlock', (array) $d['orderstatus']) : null], fn ($v) => $v !== null)),
            'synced_at' => now(),
        ], fn ($v) => $v !== null));
    }

    private function contacts(string $domain, int $contact): array
    {
        $tld = Str::after($domain, '.');
        $none = fn ($list) => in_array($tld, config("store.$list", [])) || in_array(Str::afterLast($domain, '.'), config("store.$list", []));
        return ['reg-contact-id' => $contact, 'admin-contact-id' => $none('no_admin_contact') ? -1 : $contact,
            'tech-contact-id' => $none('no_tech_contact') ? -1 : $contact, 'billing-contact-id' => $none('no_billing_contact') ? -1 : $contact];
    }

    // ------------------------------------------------------------------ hosting, WordPress, email, SSL, VPS

    private function orderProduct(StoreOrderItem $item, Customer $c, int $rcCustomer): StoreService
    {
        $cfg = config("store.products.{$item->product}");
        if (!$cfg) throw new \RuntimeException('Unknown product ' . $item->product . '.');
        if ($cfg['driver'] === 'http' && ($id = $this->rc->productOrderId($cfg['api'], $item->domain))) {
            $d = $this->details($item->product, $id);
            if ((int) ($d['customerid'] ?? 0) === $rcCustomer) return $this->productService($item, ['entityid' => $id], $d);
        }

        if ($cfg['driver'] === 'rest') {
            $res = (array) $this->rc->rest('post', $cfg['api'] . '/order', ['domain-name' => $item->domain, 'customer-id' => $rcCustomer, 'plan-id' => $item->plan_id,
                'noOfMonths' => $item->months, 'invoice-option' => 'NoInvoice']);
        } else {
            $p = ['domain-name' => $item->domain, 'customer-id' => $rcCustomer, 'months' => $item->months, 'invoice-option' => 'NoInvoice'];
            if ($item->product === 'email') $p += ['no-of-accounts' => $item->quantity, 'auto-renew' => false];
            else $p += ['plan-id' => $item->plan_id];
            if (in_array($item->product, ['hosting', 'vps'])) $p += ['auto-renew' => false];
            if ($item->product === 'vps' && !empty($item->options['os'])) $p += ['os' => $item->options['os']];
            $res = $this->rc->addOrder($cfg['api'], $p);
        }
        return $this->productService($item, $res);
    }

    private function productService(StoreOrderItem $item, array $res, ?array $details = null): StoreService
    {
        $orderId = self::orderId($res);
        if (!$orderId) throw new \RuntimeException('ResellerClub did not confirm the order: ' . ($res['actionstatusdesc'] ?? $res['message'] ?? json_encode(self::keep($res))));
        $item->update(['rc_response' => self::keep($res)]);
        $svc = StoreService::updateOrCreate(['rc_order_id' => $orderId], [
            'customer_id' => $item->order->customer_id, 'product' => $item->product, 'product_key' => $item->product_key, 'plan_id' => $item->plan_id,
            'plan_name' => $item->plan_name, 'domain' => $item->domain, 'quantity' => $item->quantity, 'status' => 'active',
            'expires_at' => today()->addMonthsNoOverflow($item->months),
        ]);
        $this->applyProductDetails($svc, $details ?? $this->details($item->product, $orderId));
        return $svc;
    }

    public function details(string $product, int $orderId): array
    {
        $cfg = config("store.products.$product");
        return rescue(function () use ($cfg, $orderId) {
            if ($cfg['driver'] === 'rest') {
                $r = (array) $this->rc->rest('get', $cfg['api'], ['order-id' => $orderId, 'filter' => 'orderid']);
                return is_array($r['data'][0] ?? null) ? $r['data'][0] : (is_array(reset($r)) && !isset($r['orderid']) ? reset($r) : $r);
            }
            return $this->rc->orderDetails($cfg['api'], $orderId);
        }, [], false);
    }

    public function applyProductDetails(StoreService $svc, array $d): void
    {
        if (!$d) return;
        // keep a few useful scalars: control panel / server addresses, IPs, usernames, nameservers
        $keep = collect($d)->filter(fn ($v, $k) => is_scalar($v) && $v !== '' && preg_match('/(url|ip|host|server|ns\d|nameserver|username|cpanel|panel|hostname|os)/i', (string) $k)
            && !preg_match('/(pass|secret|key|token)/i', (string) $k))->take(14)->all();
        $current = strtolower((string) ($d['currentstatus'] ?? $d['status'] ?? ''));
        $svc->update(array_filter([
            'expires_at' => self::date($d['endtime'] ?? $d['expiryDate'] ?? $d['endTime'] ?? null),
            'status' => $current === 'active' ? 'active' : (str_contains($current, 'suspend') ? 'suspended' : (str_contains($current, 'delet') ? 'deleted' : null)),
            'details' => array_merge($svc->details ?? [], $keep),
            'synced_at' => now(),
        ], fn ($v) => $v !== null));
    }

    // ------------------------------------------------------------------ renewals

    private function renew(StoreOrderItem $item): StoreService
    {
        $svc = StoreService::where('id', $item->options['service_id'] ?? 0)->where('customer_id', $item->order->customer_id)->firstOrFail();
        if (!$svc->rc_order_id) throw new \RuntimeException('This service has no ResellerClub order to renew.');

        // a retry after an attempt whose answer was lost: if the expiry already moved on, the renewal went through
        $before = $item->options['expires_before'] ?? null;
        $current = $svc->product === 'domain' ? $this->rc->domainDetails($svc->rc_order_id) : $this->details($svc->product, $svc->rc_order_id);
        $end = self::date($current['endtime'] ?? $current['expiryDate'] ?? null);
        if ($before && $end && $end > $before) { $this->refresh($svc, $current); return $svc; }
        if (!$before) $item->update(['options' => array_merge($item->options ?? [], ['expires_before' => $end ?? $svc->expires_at?->toDateString()])]);

        if ($svc->product === 'domain') {
            if (empty($current['endtime'])) throw new \RuntimeException('ResellerClub did not return the current expiry date of ' . $svc->domain . '.');
            $res = $this->rc->renewDomain(['order-id' => $svc->rc_order_id, 'years' => intdiv($item->months, 12), 'exp-date' => (int) $current['endtime'],
                'invoice-option' => 'NoInvoice', 'auto-renew' => false]);
        } else {
            $cfg = config("store.products.{$svc->product}");
            if ($cfg['driver'] === 'rest') {
                $res = (array) $this->rc->rest('patch', $cfg['api'] . '/order/' . $svc->rc_order_id . '/tenure/' . $item->months, ['invoice-option' => 'NoInvoice']);
            } else {
                $p = ['order-id' => $svc->rc_order_id, 'months' => $item->months, 'invoice-option' => 'NoInvoice'];
                if (in_array($svc->product, ['hosting', 'vps', 'email'])) $p += ['auto-renew' => false];
                $res = $this->rc->renewOrder($cfg['api'], $p);
            }
        }
        $item->update(['rc_response' => self::keep($res)]);
        $this->refresh($svc);
        return $svc;
    }

    /** Re-read a service from RC (expiry, status, nameservers, panel details). */
    public function refresh(StoreService $svc, ?array $d = null): StoreService
    {
        if (!$svc->rc_order_id) return $svc;
        if ($svc->product === 'domain') $this->applyDomainDetails($svc, $d ?? $this->rc->domainDetails($svc->rc_order_id));
        else $this->applyProductDetails($svc, $d ?? $this->details($svc->product, $svc->rc_order_id));
        return $svc->fresh();
    }

    // ------------------------------------------------------------------ helpers

    private function tellCustomer(StoreOrder $order): void
    {
        $to = $order->user?->email ?: $order->customer->billingEmail();
        if (!$to) return;
        Notifier::send($to, 'Your Order ' . $order->number . ' Is Ready', [
            'Hello ' . Str::before((string) ($order->user?->name ?? $order->customer->name), ' ') . ',',
            'Thank you for your payment. Everything in order ' . $order->number . ' has been set up:',
            $order->items->map(fn ($i) => '• ' . $i->title())->join("\n"),
            'Domains can take a few hours to work everywhere on the internet. Login details for hosting and email come from our hosting partner by email.',
        ], route('customer.hosting'), 'Manage My Services');
    }

    private function email(Customer $c): string
    {
        $e = $c->contacts()->where('is_billing_contact', true)->value('email') ?: $c->billingEmail();
        if (!$e) throw new \RuntimeException('The customer has no email address.');
        return strtolower($e);
    }

    private function person(Customer $c): string
    {
        return (string) ($c->contacts()->where('is_billing_contact', true)->value('name') ?: $c->contacts()->value('name') ?: $c->name);
    }

    public static function defaultNs(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', strtolower((string) setting('store.default_ns'))))));
    }

    public static function orderId(array $res): ?int
    {
        foreach (['entityid', 'orderid', 'orderId', 'order-id', 'entityId'] as $k) if (!empty($res[$k]) && is_numeric($res[$k])) return (int) $res[$k];
        if (isset($res['data']) && is_array($res['data'])) return self::orderId($res['data']);
        return null;
    }

    /** Store RC's answer without anything sensitive or bulky. */
    private static function keep(array $res): array
    {
        return collect($res)->filter(fn ($v, $k) => is_scalar($v) && !preg_match('/(pass|secret|key|token)/i', (string) $k))->take(20)->all();
    }

    private static function date($v): ?string
    {
        if ($v === null || $v === '') return null;
        if (is_numeric($v)) return Carbon::createFromTimestamp((int) ($v > 99999999999 ? $v / 1000 : $v), config('app.timezone'))->toDateString();   // RC timestamps; Carbon 3 would read them as UTC
        return rescue(fn () => Carbon::parse((string) $v)->toDateString(), null, false);
    }

    public static function digits(?string $v): string { return preg_replace('/\D/', '', (string) $v); }

    /** A strong throwaway password for the customer's RC account (they manage everything here; RC's panel is not used). */
    private static function password(): string
    {
        return 'Qv' . Str::random(9) . random_int(10, 99) . '#a';
    }
}
