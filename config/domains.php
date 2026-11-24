<?php

return [
    'list_url' => env('DOMAINS_LIST_URL', 'https://njal.la/list/'),
    'markup' => (float) env('DOMAINS_MARKUP', 1.30),
    'timeout' => (int) env('DOMAINS_TIMEOUT', 10),
    'search_ttl' => (int) env('DOMAINS_SEARCH_TTL', 60),
    'renewal_lead_days' => (int) env('DOMAINS_RENEWAL_LEAD_DAYS', 30),
    'user_agent' => env('DOMAINS_USER_AGENT', 'Cachecool/1.0 (+https://cache.cool)'),
];
