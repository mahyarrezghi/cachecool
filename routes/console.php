<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('domains:sync-dns')->everyMinute()->withoutOverlapping();
Schedule::command('domains:auto-verify')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('domains:sync-proxy')->everyMinute()->withoutOverlapping();
Schedule::command('domains:check-tls')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('domains:renewals')->daily()->withoutOverlapping();
Schedule::command('billing:sync')->hourly()->withoutOverlapping();
Schedule::command('sites:prune-uploads')->daily();
Schedule::command('storage:reconcile')->monthlyOn(1, '04:00')->withoutOverlapping();
Schedule::command('privacy:prune')->daily();
Schedule::command('tickets:auto-close')->daily();
