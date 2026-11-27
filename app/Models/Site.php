<?php

namespace App\Models;

use App\Services\Sites\SiteAssets;
use App\Services\Sites\SiteLocator;
use App\Services\Sites\StaticPageCache;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable([
    'name', 'description', 'template_slug', 'slug', 'custom_domain', 'contact_email',
    'contact_email_verified_at', 'domain_status', 'domain_verification_mode', 'domain_error',
    'domain_checked_at', 'domain_provisioned_at', 'tls_provisioned_at', 'cpanel_alias', 'settings',
])]
class Site extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'domain_verified_at' => 'datetime',
            'domain_checked_at' => 'datetime',
            'domain_provisioned_at' => 'datetime',
            'tls_provisioned_at' => 'datetime',
            'contact_email_verified_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Site $site) {
            $site->uuid ??= (string) Str::uuid();
        });

        static::saved(function (Site $site) {
            app(SiteLocator::class)->forget($site);
            app(StaticPageCache::class)->forgetForSiteChange($site);
        });

        static::deleted(function (Site $site) {
            app(SiteLocator::class)->forget($site);
            app(StaticPageCache::class)->forgetSite($site);
            app(SiteAssets::class)->deleteAll($site);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pages(): HasMany
    {
        return $this->hasMany(SitePage::class)->orderBy('id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function domainOrders(): HasMany
    {
        return $this->hasMany(DomainOrder::class);
    }

    public function copyGenerations(): HasMany
    {
        return $this->hasMany(SiteCopyGeneration::class);
    }

    public function homePage(): ?SitePage
    {
        return $this->pages->firstWhere('path', '/');
    }

    public static function baseDomain(): string
    {
        $domain = Settings::get('sites_domain') ?: config('sites.domain');

        return trim((string) $domain, '.');
    }

    /**
     * @return list<string>
     */
    public static function reservedSubdomains(): array
    {
        $raw = Settings::get('reserved_subdomains');

        if ($raw === null) {
            return array_values((array) config('sites.reserved_subdomains', []));
        }

        $subdomains = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($subdomains)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($slug) => Str::lower(trim((string) $slug)),
            $subdomains
        ))));
    }

    public static function appHost(): string
    {
        $host = Settings::get('app_host');

        return trim((string) ($host ?: config('sites.app_host')), '.');
    }

    /**
     * @return list<string>
     */
    public static function serverIps(): array
    {
        $configured = trim((string) (Settings::get('site_server_ip') ?: config('sites.server_ip', '')));

        if ($configured === '') {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn (string $ip) => strtolower(trim($ip)),
            explode(',', $configured)
        ))));
    }

    public static function serverIp(): ?string
    {
        return self::serverIps()[0] ?? null;
    }

    /**
     * @return list<string>
     */
    public static function nameservers(): array
    {
        $raw = Settings::get('domain_nameservers');

        $nameservers = $raw !== null && $raw !== ''
            ? (is_string($raw) ? json_decode($raw, true) : $raw)
            : config('sites.nameservers', []);

        if (! is_array($nameservers)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($nameserver) => strtolower(rtrim(trim((string) $nameserver), '.')),
            $nameservers
        ))));
    }

    public static function hostWithPort(string $host): string
    {
        $port = config('sites.port');

        return $port ? $host.':'.$port : $host;
    }

    public static function urlFor(string $host): string
    {
        return config('sites.scheme').'://'.static::hostWithPort($host);
    }

    public function isMainSite(): bool
    {
        return $this->exists && (int) Settings::get('main_site_id') === $this->id;
    }

    public function primaryUrl(): string
    {
        if ($this->isMainSite()) {
            return static::urlFor(static::appHost());
        }

        if ($this->custom_domain && $this->domain_verified_at) {
            return static::urlFor($this->custom_domain);
        }

        return $this->subdomainUrl();
    }

    public function subdomainUrl(?string $path = null): string
    {
        $url = static::urlFor($this->slug.'.'.static::baseDomain());

        if ($path && $path !== '/') {
            $url .= '/'.ltrim($path, '/');
        }

        return $url;
    }

    public function pathUrl(string $path): string
    {
        $url = rtrim($this->primaryUrl(), '/');

        return $path === '/' ? $url.'/' : $url.'/'.ltrim($path, '/');
    }

    public function isUsingCustomDomain(): bool
    {
        return (bool) $this->custom_domain && (bool) $this->domain_verified_at;
    }

    public function domainIsActive(): bool
    {
        return $this->domain_status === 'active';
    }

    public function contactEmailIsVerified(): bool
    {
        return (bool) $this->contact_email && (bool) $this->contact_email_verified_at;
    }

    public function verificationToken(): string
    {
        return hash_hmac('sha256', 'site-verify:'.$this->id.':'.$this->custom_domain, config('app.key'));
    }

    public static function customDomainIsTaken(string $domain, ?int $ignoreSiteId = null): bool
    {
        $candidates = [$domain];
        $parts = explode('.', $domain);

        while (count($parts) > 2) {
            array_shift($parts);
            $candidates[] = implode('.', $parts);
        }

        return static::query()
            ->when($ignoreSiteId, fn ($query) => $query->whereKeyNot($ignoreSiteId))
            ->whereIn('custom_domain', $candidates)
            ->exists();
    }

    public static function normalizeDomain(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (! str_contains($value, '://')) {
            $value = 'http://'.$value;
        }

        $host = parse_url($value, PHP_URL_HOST);

        if (! $host) {
            return null;
        }

        $host = Str::lower(rtrim($host, '.'));

        return Str::startsWith($host, 'www.') ? Str::after($host, 'www.') : $host;
    }
}
