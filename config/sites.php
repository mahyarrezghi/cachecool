<?php

$appUrl = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
$appPort = parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_PORT);

return [
    'templates_path' => base_path('templates'),

    'domain' => env('APP_DOMAIN', $appUrl),
    'app_host' => $appUrl,
    'port' => $appPort,
    'scheme' => parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_SCHEME) ?: 'https',

    'server_ip' => env('SITE_SERVER_IP'),

    'nameservers' => array_values(array_filter(array_map(
        fn ($nameserver) => trim(strtolower((string) $nameserver)),
        explode(',', (string) env('DOMAIN_NAMESERVERS', ''))
    ))),

    'tls_probe_host' => env('TLS_PROBE_HOST'),

    'tls_probe_port' => (int) env('TLS_PROBE_PORT', 443),

    // How long a manually entered domain holds its name before another site
    // may claim it. Verified and purchased claims do not expire.
    'domain_claim_days' => (int) env('DOMAIN_CLAIM_DAYS', 7),

    'dns' => [
        'zones_path' => env('DNS_ZONES_PATH'),
        'config_path' => env('DNS_CONFIG_PATH'),
        'zone_file_prefix' => env('DNS_ZONE_FILE_PREFIX', '/var/lib/bind/zones/clients'),
        'reload_command' => env('DNS_RELOAD_COMMAND'),
        'ttl' => (int) env('DNS_ZONE_TTL', 300),
        'soa_email' => env('DNS_SOA_EMAIL', 'admin.'.ltrim((string) env('APP_DOMAIN', $appUrl), '.')),
    ],

    'traefik' => [
        'dynamic_path' => env('TRAEFIK_DYNAMIC_PATH'),
        'cert_resolver' => env('TRAEFIK_CERT_RESOLVER', 'le-http'),
    ],

    'default_storage_mb' => (int) env('DEFAULT_SITE_STORAGE_MB', 250),

    'default_ticket_storage_mb' => (int) env('DEFAULT_TICKET_STORAGE_MB', 50),

    'default_max_open_tickets' => (int) env('DEFAULT_MAX_OPEN_TICKETS', 5),

    'reserved_subdomains' => [
        'www', 'app', 'admin', 'api', 'mail', 'ftp', 'smtp', 'imap', 'pop', 'webmail',
        'cpanel', 'whm', 'autodiscover', 'autoconfig', 'assets', 'storage', 'static',
        'templates', 'template-assets', 'preview', 'dashboard', 'login', 'logout',
        'register', 'password', 'email', 'verify', 'up', 'sitemap', 'robots', 'well-known',
    ],

    'max_upload_kb' => 5120,

    'image_optimize' => (bool) env('IMAGE_OPTIMIZE', true),

    'image_max_dimension' => (int) env('IMAGE_MAX_DIMENSION', 2400),

    // Reject images whose decoded size would exhaust the PHP worker. 24 MP
    // is above any normal camera photo and below GD's memory ceiling.
    'image_max_pixels' => (int) env('IMAGE_MAX_PIXELS', 24_000_000),

    'image_quality' => (int) env('IMAGE_QUALITY', 82),

    'image_optimize_min_bytes' => (int) env('IMAGE_OPTIMIZE_MIN_KB', 300) * 1024,

    'upload_quota_bytes' => (int) env('SITE_UPLOAD_QUOTA_MB', 200) * 1024 * 1024,

    'upload_prune_grace_hours' => (int) env('UPLOAD_PRUNE_GRACE_HOURS', 24),

    'static_cache' => [
        'enabled' => (bool) env('STATIC_CACHE_ENABLED', true),
        'path' => env('STATIC_CACHE_PATH', public_path('static')),
        'max_age' => (int) env('STATIC_CACHE_MAX_AGE', 60),
    ],
];
