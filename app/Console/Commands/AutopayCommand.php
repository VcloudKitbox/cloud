<?php

namespace App\Console\Commands;

use App\Services\Activity;
use App\Services\Autopay;
use Illuminate\Console\Command;

class AutopayCommand extends Command
{
    protected $signature = 'autopay:run';
    protected $description = 'Charge saved cards for invoices that are due';

    public function handle(Autopay $autopay): int
    {
        if (!\App\Support\Settings::bool('autopay.enabled')) { $this->info('Automatic card payments are switched off.'); return self::SUCCESS; }
        Activity::$actor = 'automatic payment';
        $ok = $failed = 0;
        foreach ($autopay->dueInvoices() as $inv) {
            try { $a = $autopay->charge($inv, 'autopay'); $a->status === 'success' ? $ok++ : $failed++; }
            catch (\Throwable $e) { $failed++; $this->warn($inv->number . ': ' . $e->getMessage()); }
        }
        $this->info("Charged {$ok}, not charged {$failed}.");
        return self::SUCCESS;
    }
}
