<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Maintenance tasks
    |--------------------------------------------------------------------------
    |
    | Every task is exposed at /cron/{token}, where the token is generated
    | per task in Admin → Settings → Maintenance. Add a task here and it
    | automatically gets its own URL, token and admin card.
    |
    */

    'tasks' => [

        'prune-uploads' => [
            'label' => 'Prune unused uploads',
            'description' => 'Delete site images that are no longer referenced after the grace period.',
            'command' => 'sites:prune-uploads',
        ],

        'billing-sync' => [
            'label' => 'Sync billing',
            'description' => 'Expire plans after the grace period, downgrade canceled plans and send renewal reminders.',
            'command' => 'billing:sync',
        ],

        'tickets-auto-close' => [
            'label' => 'Auto-close tickets',
            'description' => 'Close answered support tickets that have gone quiet for the configured number of days.',
            'command' => 'tickets:auto-close',
        ],

    ],

];
