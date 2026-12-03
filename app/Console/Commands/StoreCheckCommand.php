<?php

namespace App\Console\Commands;

use App\Services\ResellerClub;
use App\Services\StoreCatalog;
use Illuminate\Console\Command;

/** Run this first on the server: proves the RC credentials and IP whitelist work, and shows what the store will sell at what price. */
class StoreCheckCommand extends Command
{
    protected $signature = 'store:check {--domain=example : A name to test domain search with}';
    protected $description = 'Test the ResellerClub connection and show the products, plans and prices the store will offer';

    public function handle(ResellerClub $rc, StoreCatalog $catalog): int
    {
        $this->info('ResellerClub ' . ($rc->testMode() ? 'DEMO (test.httpapi.com)' : 'LIVE (httpapi.com)') . ' · reseller ' . config('services.resellerclub.reseller_id'));
        try {
            $rc->customerPrices(true); $rc->planDetails(true);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            $this->line('Check RESELLERCLUB_RESELLER_ID / RESELLERCLUB_API_KEY in .env, and that this server\'s public IP is whitelisted in RC → Settings → API.');
            return self::FAILURE;
        }
        $r = $catalog->report();
        $this->info("Prices loaded: {$r['domain_keys']} domain extensions. Selling currency set here: " . $catalog->currency() . ' (must match the RC account).');
        $this->table(['Product', 'On Sale', 'RC Key Used', 'Plans', 'Example'], collect($r['products'])->map(function ($p, $code) use ($catalog) {
            $ex = '';
            if ($p['key'] && ($plans = $catalog->plans($code))) {
                $pl = $plans[0]; $m = array_key_first($pl['prices']);
                $ex = ($pl['name'] ?? $pl['id']) . ': ' . money($pl['prices'][$m], $catalog->currency()) . " for $m month(s)";
            }
            return [$p['label'], $p['enabled'] ? 'yes' : 'no', $p['key'] ?: 'NOT FOUND (tried ' . implode(', ', $p['candidates']) . ')', $p['plans'], $ex];
        })->values()->all());
        $this->line('Other product keys in your RC account: ' . implode(', ', $r['all_keys']));
        $this->line('If a product shows NOT FOUND, put the right key from that list in config/store.php.');
        $this->newLine();
        $this->line('Compare one example price above with the RC panel (Settings → Pricing → Customer Pricing) before going live.');

        $search = $catalog->searchNames((string) $this->option('domain'));
        if ($search['label']) {
            try {
                $rows = $catalog->search($search['label'], array_slice($search['tlds'], 0, 4));
                $this->table(['Domain', 'Status', 'Register / Year', 'Transfer / Year'], array_map(fn ($x) => [$x['domain'], $x['status'],
                    $x['register'] !== null ? money($x['register'], $catalog->currency()) : '—', $x['transfer'] !== null ? money($x['transfer'], $catalog->currency()) : '—'], $rows));
            } catch (\Throwable $e) { $this->warn('Domain search: ' . $e->getMessage()); }
        }
        if (!\App\Services\StoreProvisioner::defaultNs()) $this->warn('No default nameservers set (Settings → Hosting Store): domain registrations will fail until they are.');
        return self::SUCCESS;
    }
}
