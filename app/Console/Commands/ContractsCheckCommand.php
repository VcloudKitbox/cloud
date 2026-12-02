<?php

namespace App\Console\Commands;

use App\Services\ContractLifecycle;
use Illuminate\Console\Command;

class ContractsCheckCommand extends Command
{
    protected $signature = 'contracts:check';
    protected $description = 'Renew or expire contracts at their end date and send renewal reminders';

    public function handle(ContractLifecycle $life): int
    {
        [$renewed, $expired, $reminded] = $life->daily();
        $this->info("Renewed {$renewed}, expired {$expired}, reminders {$reminded}.");
        return self::SUCCESS;
    }
}
