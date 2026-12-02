<?php

namespace App\Console\Commands;

use App\Services\BillingEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BillingRunCommand extends Command
{
    protected $signature = 'billing:run {--date= : Bill as on this date (YYYY-MM-DD), default today} {--preview : List what would be billed, change nothing}';
    protected $description = 'Create the recurring invoices that are due in Vcloud-Kitbox Books';

    public function handle(BillingEngine $engine): int
    {
        $asOf = $this->option('date') ? Carbon::parse($this->option('date')) : today();
        if ($this->option('preview')) {
            $groups = $engine->preview($asOf);
            $this->table(['Customer', 'Currency', 'Lines', 'Total', 'Problems'], $groups->map(fn ($g) => [$g['customer']->name, $g['currency'], count($g['lines']), number_format($g['total'], 2), implode(' ', $g['problems'])]));
            return self::SUCCESS;
        }
        $cache = cache()->lock('billing-run', 900);
        if (!$cache->get()) { $this->warn('A billing run is already in progress.'); return self::FAILURE; }
        try {
            $run = $engine->run($asOf, 'schedule');
            $this->info("Billing run {$run->id}: {$run->invoices_count} invoice(s), {$run->errors_count} problem(s).");
        } finally { $cache->release(); }
        return self::SUCCESS;
    }
}
