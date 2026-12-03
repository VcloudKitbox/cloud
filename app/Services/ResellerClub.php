<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ResellerClub HTTP API (https://www.resellerclub.com/help, "HTTP API").
 *
 * - Every call is made from this server with the reseller ID and API key; the browser never sees them.
 *   RC only answers servers whose IP is whitelisted (RC panel → Settings → API).
 * - Reads are GET, changes are POST; parameters always travel in the query string, and lists are sent as repeated
 *   keys (ns=a&ns=b), which is how RC reads them.
 * - RC answers errors with HTTP 200 and {"status":"ERROR","message":"..."}; those become ResellerClubException.
 * - Orders are placed with invoice-option=NoInvoice: the customer already paid us by card, and RC debits the
 *   reseller account's funds. Keep enough funds in the RC account.
 */
class ResellerClub
{
    public function configured(): bool
    {
        return filled(config('services.resellerclub.reseller_id')) && filled(config('services.resellerclub.api_key'));
    }

    public function testMode(): bool { return (bool) config('services.resellerclub.test'); }

    private function root(): string { return $this->testMode() ? 'https://test.httpapi.com' : 'https://httpapi.com'; }

    /** RC answers domain availability from a separate host on the live system. */
    private function availabilityRoot(): string { return $this->testMode() ? 'https://test.httpapi.com' : 'https://domaincheck.httpapi.com'; }

    /** Query string with RC's conventions: arrays become repeated keys, booleans become "true"/"false", nulls are left out. */
    public static function query(array $params): string
    {
        $parts = [];
        foreach ($params as $k => $v) {
            foreach (is_array($v) ? $v : [$v] as $one) {
                if ($one === null) continue;
                if (is_bool($one)) $one = $one ? 'true' : 'false';
                $parts[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $one);
            }
        }
        return implode('&', $parts);
    }

    private function auth(): array
    {
        if (!$this->configured()) throw new ResellerClubException('ResellerClub is not connected: set RESELLERCLUB_RESELLER_ID and RESELLERCLUB_API_KEY in .env.');
        return ['auth-userid' => config('services.resellerclub.reseller_id'), 'api-key' => config('services.resellerclub.api_key')];
    }

    /**
     * Call the HTTP API. $path is relative to /api, without the format suffix, e.g. "domains/register".
     * Returns the decoded JSON (an array, or a bare number/string for calls such as customers/signup).
     */
    public function call(string $method, string $path, array $params = [], ?string $root = null)
    {
        $url = ($root ?? $this->root()) . '/api/' . ltrim($path, '/') . '.json?' . self::query($this->auth() + $params);
        return $this->send($method, $url, $path);
    }

    /** RC's REST endpoints (WordPress hosting): /restapi/product/{key}/... with the same authentication. */
    public function rest(string $method, string $path, array $params = [])
    {
        $url = $this->root() . '/' . ltrim($path, '/') . '?' . self::query($this->auth() + $params);
        return $this->send($method, $url, $path);
    }

    private function send(string $method, string $url, string $label)
    {
        try {
            $res = Http::acceptJson()->timeout(60)->connectTimeout(15)->send(strtoupper($method), $url);
        } catch (ConnectionException $e) {
            throw new ResellerClubException('Could not reach ResellerClub: ' . $e->getMessage(), 0, true);
        }
        $body = $res->json() ?? trim($res->body(), "\" \n\r\t");
        if (is_array($body) && strtolower((string) ($body['status'] ?? '')) === 'error') {
            throw new ResellerClubException('ResellerClub: ' . ($body['message'] ?? $body['error'] ?? 'request refused'));
        }
        if ($res->failed()) {
            $msg = is_array($body) ? ($body['message'] ?? $body['error'] ?? null) : null;
            if ($res->status() === 403 || $res->status() === 401) $msg = ($msg ? $msg . ' — ' : '') . 'check the API key and that this server\'s IP is whitelisted in ResellerClub (Settings → API)';
            Log::warning('ResellerClub call failed', ['call' => $label, 'status' => $res->status(), 'body' => mb_substr($res->body(), 0, 500)]);
            throw new ResellerClubException('ResellerClub: ' . ($msg ?: 'HTTP ' . $res->status()), $res->status(), $res->serverError());
        }
        return $body;
    }

    // ------------------------------------------------------------------ catalogue (cached)

    /** Customer selling prices for every product (what customers pay; set in your RC panel). */
    public function customerPrices(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('rc.customer-price');
        return Cache::remember('rc.customer-price', (int) config('store.cache_seconds', 21600), fn () => (array) $this->call('get', 'products/customer-price'));
    }

    /** Active plans of every product, with their specifications. */
    public function planDetails(bool $fresh = false): array
    {
        if ($fresh) Cache::forget('rc.plan-details');
        return Cache::remember('rc.plan-details', (int) config('store.cache_seconds', 21600), fn () => (array) $this->call('get', 'products/plan-details'));
    }

    // ------------------------------------------------------------------ domains

    /** ['example.com' => ['status' => 'available', 'classkey' => 'domcno'], ...] for each name × TLD. */
    public function availability(array $names, array $tlds): array
    {
        $res = $this->call('get', 'domains/available', ['domain-name' => array_values($names), 'tlds' => array_values($tlds)], $this->availabilityRoot());
        return is_array($res) ? $res : [];
    }

    public function registerDomain(array $p): array { return (array) $this->call('post', 'domains/register', $p); }
    public function transferDomain(array $p): array { return (array) $this->call('post', 'domains/transfer', $p); }
    public function renewDomain(array $p): array { return (array) $this->call('post', 'domains/renew', $p); }
    public function domainDetails(int $orderId): array { return (array) $this->call('get', 'domains/details', ['order-id' => $orderId, 'options' => 'All']); }
    public function modifyNameservers(int $orderId, array $ns): array { return (array) $this->call('post', 'domains/modify-ns', ['order-id' => $orderId, 'ns' => array_values($ns)]); }

    /** The RC order id already holding this domain (registered or transferred through this reseller), or null. */
    public function domainOrderId(string $domain): ?int
    {
        try { $id = $this->call('get', 'domains/orderid', ['domain-name' => $domain]); } catch (ResellerClubException $e) { if ($e->retryable) throw $e; return null; }
        return is_numeric($id) ? (int) $id : null;
    }

    // ------------------------------------------------------------------ customers and contacts

    /** The RC customer with this email (RC usernames are email addresses), or null. */
    public function findCustomer(string $email): ?array
    {
        try { $c = $this->call('get', 'customers/details', ['username' => strtolower($email)]); } catch (ResellerClubException $e) { if ($e->retryable) throw $e; return null; }
        return is_array($c) && !empty($c['customerid']) ? $c : null;
    }

    public function signupCustomer(array $p): int
    {
        $id = $this->call('post', 'customers/signup', $p);
        if (is_array($id)) $id = $id['customerid'] ?? $id['entityid'] ?? null;
        if (!is_numeric($id)) throw new ResellerClubException('ResellerClub did not return a customer ID.');
        return (int) $id;
    }

    public function addContact(array $p): int
    {
        $id = $this->call('post', 'contacts/add', $p);
        if (is_array($id)) $id = $id['contactid'] ?? $id['entityid'] ?? null;
        if (!is_numeric($id)) throw new ResellerClubException('ResellerClub did not return a contact ID.');
        return (int) $id;
    }

    // ------------------------------------------------------------------ hosting, email, SSL, VPS (classic HTTP API)

    public function addOrder(string $api, array $p): array { return (array) $this->call('post', "$api/add", $p); }
    public function renewOrder(string $api, array $p): array { return (array) $this->call('post', "$api/renew", $p); }
    public function orderDetails(string $api, int $orderId): array { return (array) $this->call('get', "$api/details", ['order-id' => $orderId]); }

    public function productOrderId(string $api, string $domain): ?int
    {
        try { $id = $this->call('get', "$api/orderid", ['domain-name' => $domain]); } catch (ResellerClubException $e) { if ($e->retryable) throw $e; return null; }
        return is_numeric($id) ? (int) $id : null;
    }
}
