<?php

namespace App\Console\Commands;

use App\Services\InvoiceSync;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BooksSyncCommand extends Command
{
    protected $signature = 'books:sync {--all : Pull every invoice, not only recent changes}';
    protected $description = 'Bring invoice status and balances in from Vcloud-Kitbox Books';

    public function handle(InvoiceSync $sync): int
    {
        $since = $this->option('all') ? null : Carbon::parse((string) setting('books.last_sync', now()->subDays(30)->toIso8601String()))->subMinutes(10);
        $started = now();
        $n = $sync->pull($since);
        \App\Models\Setting::updateOrCreate(['key' => 'books.last_sync'], ['value' => $started->toIso8601String()]);
        cache()->forget('settings');
        $this->info("Updated {$n} invoice(s) from Books.");
        return self::SUCCESS;
    }
}
