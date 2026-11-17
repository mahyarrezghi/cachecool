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

    'reserved_subdomains' => [
        'www', 'app', 'admin', 'api', 'mail', 'ftp', 'smtp', 'imap', 'pop', 'webmail',
        'cpanel', 'whm', 'autodiscover', 'autoconfig', 'assets', 'storage', 'static',
        'templates', 'template-assets', 'preview', 'dashboard', 'login', 'logout',
        'register', 'password', 'email', 'verify', 'up', 'sitemap', 'robots', 'well-known',
    ],

    'max_upload_kb' => 5120,

    'upload_quota_bytes' => (int) env('SITE_UPLOAD_QUOTA_MB', 200) * 1024 * 1024,

    'upload_prune_grace_hours' => (int) env('UPLOAD_PRUNE_GRACE_HOURS', 24),

    'static_cache' => [
        'enabled' => (bool) env('STATIC_CACHE_ENABLED', true),
        'path' => env('STATIC_CACHE_PATH', public_path('static')),
        'max_age' => (int) env('STATIC_CACHE_MAX_AGE', 60),
    ],
];
