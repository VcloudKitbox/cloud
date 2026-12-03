<?php

namespace App\Services;

/**
 * What the store sells and for how much, read from ResellerClub: the customer selling prices and plan details set in the
 * RC panel are used as they are (no markup here), in the RC account's selling currency (Settings → Hosting Store).
 * Every price shown or charged is worked out here on the server; nothing the browser sends is trusted.
 */
class StoreCatalog
{
    public function __construct(private ResellerClub $rc) {}

    public function currency(): string { return strtoupper((string) setting('store.currency', 'NGN')); }

    /** Products switched on in Settings → Hosting Store, in catalogue order. */
    public function enabled(): array
    {
        $on = array_filter(array_map('trim', explode(',', (string) setting('store.products'))));
        return array_intersect_key(config('store.products'), array_flip($on));
    }

    public function product(string $code): ?array
    {
        return array_key_exists($code, $this->enabled()) ? config("store.products.$code") + ['code' => $code] : null;
    }

    /** TLDs offered in domain search, e.g. ['com', 'com.ng', 'ng', 'net']. */
    public function tlds(): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($t) => ltrim(strtolower(trim($t)), '.'), explode(',', (string) setting('store.tlds'))))));
    }

    /** The first of the product's candidate keys that RC actually returns prices for. */
    public function productKey(string $code): ?string
    {
        $prices = $this->rc->customerPrices();
        foreach ((array) config("store.products.$code.product_key") as $k) if (isset($prices[$k])) return $k;
        return null;
    }

    // ------------------------------------------------------------------ domains

    /** Price per year for a domain action (addnewdomain, addtransferdomain, renewdomain) at that term, or null if RC has none. */
    public function domainYearPrice(string $classkey, string $action, int $years = 1): ?float
    {
        $map = $this->rc->customerPrices()[$classkey][$action] ?? null;
        if (!is_array($map) || !$map) return null;
        $p = $map[(string) $years] ?? $map['1'] ?? null;
        return is_numeric($p) ? (float) $p : null;
    }

    /** Total for a domain action over $years. */
    public function domainPrice(string $classkey, string $action, int $years): ?float
    {
        $y = $this->domainYearPrice($classkey, $action, $years);
        return $y === null ? null : round($y * $years, 2);
    }

    /** Domain names to check for a search: "acme" → acme.com, acme.com.ng...; "acme.ng" → acme.ng first, then the others. */
    public function searchNames(string $q): array
    {
        $q = strtolower(trim($q));
        $q = preg_replace('#^(https?://)?(www\.)?#', '', $q);
        $q = preg_replace('#[/?\#].*$#', '', $q);
        $tlds = $this->tlds();
        $label = $q; $first = null;
        foreach (collect($tlds)->sortByDesc(fn ($t) => strlen($t)) as $t) {
            if (str_ends_with($q, '.' . $t)) { $label = substr($q, 0, -strlen($t) - 1); $first = $t; break; }
        }
        if (str_contains($label, '.')) $label = strstr($label, '.', true);
        $label = preg_replace('/[^a-z0-9-]/', '', $label);
        $label = trim($label, '-');
        if (!self::validLabel($label)) return ['label' => null, 'tlds' => []];
        $order = $first ? array_values(array_unique(array_merge([$first], $tlds))) : $tlds;
        return ['label' => $label, 'tlds' => $order];
    }

    public static function validLabel(?string $label): bool
    {
        return $label !== null && (bool) preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/', $label) && !str_contains(substr($label, 2, 2), '--');
    }

    public static function validDomain(string $domain): bool
    {
        $parts = explode('.', strtolower($domain));
        if (count($parts) < 2) return false;
        foreach ($parts as $p) if (!self::validLabel($p)) return false;
        return strlen($domain) <= 253;
    }

    /** Availability for $label across $tlds with the price to register (or transfer, when taken). */
    public function search(string $label, array $tlds): array
    {
        $res = $this->rc->availability([$label], $tlds);
        $out = [];
        foreach ($tlds as $t) {
            $name = "$label.$t";
            $r = $res[$name] ?? null;
            $status = strtolower((string) ($r['status'] ?? 'unknown'));
            $class = $r['classkey'] ?? null;
            $available = $status === 'available';
            $taken = in_array($status, ['regthroughothers', 'regthroughus']);
            $out[] = [
                'domain' => $name, 'tld' => $t, 'status' => $status, 'classkey' => $class, 'available' => $available, 'taken' => $taken,
                'register' => $available && $class ? $this->domainYearPrice($class, 'addnewdomain') : null,
                'transfer' => $status === 'regthroughothers' && $class ? $this->domainYearPrice($class, 'addtransferdomain') : null,
                'renew' => $class ? $this->domainYearPrice($class, 'renewdomain') : null,
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------ plans (hosting, WordPress, SSL, VPS) and business email

    /**
     * Plans of a product with their prices: [['id', 'name', 'features' => [...], 'prices' => [months => total], 'from' => monthly]].
     * Prices are per term (already multiplied out), for one unit (one mailbox for email).
     */
    public function plans(string $code): array
    {
        $cfg = config("store.products.$code");
        $key = $this->productKey($code);
        if (!$cfg || !$key) return [];
        $node = $this->rc->customerPrices()[$key];
        $details = $this->rc->planDetails()[$key] ?? [];
        if (!empty($cfg['per_account'])) return $this->accountRanges($code, $node);

        $nodes = isset($node['plans']) && is_array($node['plans']) ? $node['plans'] : $node;
        $plans = [];
        foreach ($nodes as $planId => $p) {
            if (!is_array($p) || in_array($planId, ['addons', 'plans'], true)) continue;
            $add = $p['add'] ?? $p['pricing']['add'] ?? null;
            $prices = $this->termPrices($add, $cfg);
            if (!$prices) continue;
            $d = is_array($details[$planId] ?? null) ? $details[$planId] : [];
            $plans[] = ['id' => (string) $planId, 'name' => self::planName($d, (string) $planId), 'features' => self::features($d),
                'prices' => $prices, 'renew' => $this->termPrices($p['renew'] ?? $p['pricing']['renew'] ?? null, $cfg),
                'from' => min(array_map(fn ($m, $t) => $t / $m, array_keys($prices), $prices))];
        }
        usort($plans, fn ($a, $b) => $a['from'] <=> $b['from']);
        return $plans;
    }

    public function plan(string $code, string $planId): ?array
    {
        return collect($this->plans($code))->firstWhere('id', $planId);
    }

    /** [months => total for the term] for the configured terms RC prices. A single number from RC is a per-month price for every term. */
    private function termPrices($map, array $cfg): array
    {
        $out = [];
        foreach ($cfg['terms'] as $m) {
            $p = is_array($map) ? ($map[(string) $m] ?? null) : $map;
            if (!is_numeric($p) || (float) $p <= 0) continue;
            $out[$m] = round(($cfg['price_unit'] ?? 'month') === 'month' ? (float) $p * $m : (float) $p, 2);
        }
        return $out;
    }

    /** Business email: RC prices per mailbox per month, by number-of-mailboxes range ("1-5", "6-25", ...). */
    private function accountRanges(string $code, array $node): array
    {
        $cfg = config("store.products.$code");
        $out = [];
        foreach ((array) ($node['email_account_ranges'] ?? []) as $range => $p) {
            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', (string) $range, $m)) [$lo, $hi] = [(int) $m[1], (int) $m[2]];
            elseif (preg_match('/^(\d+)/', (string) $range, $m)) [$lo, $hi] = [(int) $m[1], PHP_INT_MAX];
            else continue;
            $prices = $this->termPrices($p['add'] ?? null, $cfg);
            if ($prices) $out[] = ['id' => (string) $range, 'min' => $lo, 'max' => $hi, 'prices' => $prices, 'renew' => $this->termPrices($p['renew'] ?? null, $cfg),
                'from' => min(array_map(fn ($m, $t) => $t / $m, array_keys($prices), $prices))];
        }
        usort($out, fn ($a, $b) => $a['min'] <=> $b['min']);
        return $out;
    }

    /** Price of $accounts mailboxes for $months (the per-mailbox rate of the range the count falls in). */
    public function emailPrice(int $accounts, int $months, bool $renew = false): ?float
    {
        foreach ($this->plans('email') as $r) {
            $prices = $renew ? ($r['renew'] ?: $r['prices']) : $r['prices'];
            if ($accounts >= $r['min'] && $accounts <= $r['max'] && isset($prices[$months])) return round($prices[$months] * $accounts, 2);
        }
        return null;
    }

    /** Total for one cart item, from RC's prices. Null when RC has no price for it (the item cannot be sold). */
    public function price(array $item): ?float
    {
        if ($item['product'] === 'domain') {
            $action = ['register' => 'addnewdomain', 'transfer' => 'addtransferdomain', 'renew' => 'renewdomain'][$item['action']] ?? null;
            return $action && !empty($item['classkey']) ? $this->domainPrice($item['classkey'], $action, intdiv($item['months'], 12)) : null;
        }
        if ($item['product'] === 'email') return $this->emailPrice((int) $item['quantity'], (int) $item['months'], $item['action'] === 'renew');
        $plan = $this->plan($item['product'], (string) $item['plan_id']);
        $prices = $item['action'] === 'renew' ? (($plan['renew'] ?? []) ?: ($plan['prices'] ?? [])) : ($plan['prices'] ?? []);
        return $prices[(int) $item['months']] ?? null;
    }

    private static function planName(array $d, string $id): string
    {
        foreach (['plan_name', 'planname', 'name', 'plan-name', 'description'] as $k) if (!empty($d[$k]) && is_string($d[$k])) return $d[$k];
        return 'Plan ' . $id;
    }

    /** Readable specification lines from RC's plan details (scalars only; -1 means unlimited). */
    private static function features(array $d): array
    {
        $skip = ['plan_name', 'planname', 'name', 'plan-name', 'description', 'plan_id', 'planid', 'default', 'is_default', 'plan_type', 'product_key', 'status', 'sort_order', 'id', 'visible', 'is_active'];
        $out = [];
        foreach ($d as $k => $v) {
            if (in_array(strtolower((string) $k), $skip, true) || is_array($v) || $v === '' || $v === null || is_bool($v)) continue;
            if (str_contains((string) $k, 'price') || str_contains((string) $k, 'cost')) continue;
            $label = ucwords(trim(preg_replace('/\s+/', ' ', str_replace(['_', '-', 'noof', 'no of'], [' ', ' ', 'number of ', 'number of '], strtolower((string) $k)))));
            $out[] = $label . ': ' . ((string) $v === '-1' ? 'Unlimited' : $v);
            if (count($out) >= 8) break;
        }
        return $out;
    }

    /** For Settings and `store:check`: which catalogue products RC prices, the key used and how many plans were found. */
    public function report(): array
    {
        $prices = $this->rc->customerPrices();
        $rows = [];
        foreach (config('store.products') as $code => $cfg) {
            $key = $this->productKey($code);
            $rows[$code] = ['label' => $cfg['label'], 'key' => $key, 'candidates' => (array) $cfg['product_key'], 'plans' => $key ? count($this->plans($code)) : 0,
                'enabled' => isset($this->enabled()[$code])];
        }
        $domainKeys = collect($prices)->filter(fn ($v) => is_array($v) && isset($v['addnewdomain']))->keys();
        return ['products' => $rows, 'domain_keys' => $domainKeys->count(), 'all_keys' => collect($prices)->keys()->reject(fn ($k) => $domainKeys->contains($k))->values()->all()];
    }
}
