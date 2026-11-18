<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class RunQueue extends Command
{
    protected $signature = 'queue:work-once';

    protected $description = 'Process the queue until it is empty, then exit';

    public function handle(): int
    {
        return Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--tries' => 3,
            '--timeout' => 60,
        ]);
    }
}
