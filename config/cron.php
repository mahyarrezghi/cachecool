<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Token in the URL
    |--------------------------------------------------------------------------
    |
    | GET /cron/{token} is kept for manual runs from the admin UI. Set this to
    | false once every caller sends the X-Cron-Token header to POST /cron, so
    | the secret never appears in a URL (and therefore never in a log).
    |
    */

    'allow_url_token' => (bool) env('CRON_ALLOW_URL_TOKEN', true),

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
            'description' => 'Create renewal invoices, expire plans after the grace period, downgrade canceled plans and send renewal reminders.',
            'command' => 'billing:sync',
        ],

        'tickets-auto-close' => [
            'label' => 'Auto-close tickets',
            'description' => 'Close answered support tickets that have gone quiet for the configured number of days.',
            'command' => 'tickets:auto-close',
        ],

        'domains-check-tls' => [
            'label' => 'Check custom domain TLS',
            'description' => 'Activate verified custom domains once a valid certificate is served.',
            'command' => 'domains:check-tls',
        ],

        'domains-renewals' => [
            'label' => 'Invoice domain renewals',
            'description' => 'Create renewal orders and invoices for domains bought through us before their term ends.',
            'command' => 'domains:renewals',
        ],

        'queue-work' => [
            'label' => 'Process queued mail',
            'description' => 'Send queued email and retry failed deliveries.',
            'command' => 'queue:work-once',
        ],

        'prune-retention' => [
            'label' => 'Prune retention data',
            'description' => 'Delete old form submissions, closed tickets, activity logs, cron runs and failed jobs according to the retention settings.',
            'command' => 'privacy:prune',
        ],

    ],

];
