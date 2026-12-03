<?php

namespace App\Console\Commands;

use App\Models\StoreService;
use App\Services\Activity;
use App\Services\Notifier;
use App\Services\ResellerClub;
use App\Services\StoreProvisioner;
use Illuminate\Console\Command;

/** Daily: refresh expiry dates and status of store services from ResellerClub, and remind customers before they expire. */
class StoreSyncCommand extends Command
{
    protected $signature = 'store:sync {--no-remind : Only refresh from ResellerClub}';
    protected $description = 'Refresh domains and hosting from ResellerClub and send renewal reminders';

    public function handle(ResellerClub $rc, StoreProvisioner $provisioner): int
    {
        Activity::$actor = 'store';
        $n = 0; $failed = 0;
        if ($rc->configured()) {
            StoreService::whereNotNull('rc_order_id')->where('status', '!=', 'deleted')
                ->where(fn ($q) => $q->whereNull('synced_at')->orWhere('synced_at', '<', now()->subHours(20)))
                ->orderBy('synced_at')->limit(500)->get()
                ->each(function ($s) use ($provisioner, &$n, &$failed) {
                    try { $provisioner->refresh($s); $n++; } catch (\Throwable $e) { $failed++; $this->warn($s->domain . ': ' . $e->getMessage()); }
                });
        }
        StoreService::where('status', 'active')->whereNotNull('expires_at')->whereDate('expires_at', '<', today())->update(['status' => 'expired']);

        $sent = 0;
        if (!$this->option('no-remind')) {
            $days = max(1, (int) setting('store.reminder_days', 30));
            $due = StoreService::with('customer')->whereIn('status', ['active', 'expired'])->whereNotNull('expires_at')
                ->whereDate('expires_at', '<=', today()->addDays($days))->whereDate('expires_at', '>=', today()->subDays(20))->get()
                // once when it enters the reminder window, then weekly from 7 days before expiry until 20 days after
                ->filter(fn ($s) => !$s->reminded_at || ($s->daysLeft() <= 7 && $s->reminded_at->lt(now()->subDays(6))));
            foreach ($due->groupBy('customer_id') as $services) {
                $c = $services->first()->customer;
                $to = $c?->billingEmail();
                if (!$to) continue;
                Notifier::send($to, 'Renew Your Domains and Services', [
                    'Hello,', 'These services for ' . $c->name . ' expire soon. Renew them online to keep them running:',
                    $services->map(fn ($s) => '• ' . $s->label() . ' — ' . $s->domain . ': ' . ($s->daysLeft() < 0 ? 'expired on ' : 'expires ') . d($s->expires_at))->join("\n"),
                ], route('customer.hosting'), 'Renew Online');
                StoreService::whereIn('id', $services->pluck('id'))->update(['reminded_at' => now()]);
                $sent++;
            }
        }
        $this->info("Refreshed $n service(s), $failed failed. Reminders sent to $sent customer(s).");
        return self::SUCCESS;
    }
}
