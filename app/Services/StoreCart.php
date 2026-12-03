<?php

namespace App\Services;

use Illuminate\Support\Str;

/** The shopping cart, kept in the visitor's session. Prices are never stored here: they are worked out from RC on every view. */
class StoreCart
{
    private const KEY = 'store.cart';
    public const MAX_ITEMS = 25;

    public function __construct(private StoreCatalog $catalog) {}

    public function items(): array { return session(self::KEY, []); }

    public function count(): int { return count($this->items()); }

    public function add(array $item): void
    {
        $items = $this->items();
        if (count($items) >= self::MAX_ITEMS) throw new \RuntimeException('Your cart is full. Please check out the items in it first.');
        // one line per domain action and per product + domain: adding again replaces the earlier choice
        $same = fn ($i) => $i['product'] === $item['product'] && $i['domain'] === $item['domain'] && ($i['product'] !== 'domain' || $i['action'] === $item['action']);
        $items = array_values(array_filter($items, fn ($i) => !$same($i)));
        $items[] = $item + ['id' => Str::random(10), 'options' => [], 'quantity' => 1, 'plan_id' => null, 'plan_name' => null, 'classkey' => null, 'service_id' => null];
        session([self::KEY => $items]);
    }

    public function remove(string $id): void
    {
        session([self::KEY => array_values(array_filter($this->items(), fn ($i) => $i['id'] !== $id))]);
    }

    public function update(string $id, array $changes): void
    {
        session([self::KEY => array_map(fn ($i) => $i['id'] === $id ? array_merge($i, array_intersect_key($changes, array_flip(['months', 'quantity']))) : $i, $this->items())]);
    }

    public function clear(): void { session()->forget(self::KEY); }

    /** Items with today's price (null = RC has no price for it now) and the total. */
    public function priced(): array
    {
        $rows = array_map(fn ($i) => $i + ['amount' => rescue(fn () => $this->catalog->price($i), null, false)], $this->items());
        return ['items' => $rows, 'total' => round(array_sum(array_map(fn ($i) => (float) $i['amount'], $rows)), 2),
            'ok' => $rows && !in_array(null, array_column($rows, 'amount'), true), 'currency' => $this->catalog->currency()];
    }

    /** Domains in the cart (being registered or transferred) — offered as the domain for hosting and email. */
    public function domains(): array
    {
        return array_values(array_unique(array_column(array_filter($this->items(), fn ($i) => $i['product'] === 'domain' && $i['action'] !== 'renew'), 'domain')));
    }
}
