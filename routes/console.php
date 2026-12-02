<?php

use Illuminate\Support\Facades\Schedule;

// Times are Africa/Lagos (APP_TIMEZONE). Needs the one cron line: * * * * * php /var/www/vck-portal/artisan schedule:run
Schedule::command('contracts:check')->dailyAt('05:30')->withoutOverlapping();
Schedule::command('billing:run')->dailyAt((string) rescue(fn () => setting('billing.run_time', '06:00'), '06:00', false))->withoutOverlapping();
Schedule::command('autopay:run')->dailyAt('10:00')->withoutOverlapping();
Schedule::command('books:sync')->hourly()->withoutOverlapping();
