<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Billing\PlanAccess;
use App\Services\Templates\Renderer;
use App\Support\Settings;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StaticPageCache
{
    public function enabled(): bool
    {
        $setting = Settings::get('static_cache_enabled');

        if ($setting === null) {
            return (bool) config('sites.static_cache.enabled', true);
        }

        return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
    }

    public function maxAge(): int
    {
        $setting = Settings::get('static_cache_max_age');

        return max(0, (int) ($setting ?? config('sites.static_cache.max_age', 60)));
    }

    public function basePath(): string
    {
        return rtrim((string) config('sites.static_cache.path', public_path('static')), '/');
    }

    public function isAppHost(string $host): bool
    {
        return $host !== '' && $host === $this->normalizeHost(Site::appHost());
    }

    public function cacheHostFor(Site $site, string $requestHost): string
    {
        if ($site->isMainSite()) {
            return $this->normalizeHost($site->slug.'.'.Site::baseDomain());
        }

        return $this->normalizeHost($requestHost);
    }

    public function normalizeHost(string $host): string
    {
        $host = Str::lower(rtrim(trim($host), '.'));
        $host = preg_replace('/:\d+$/', '', $host) ?? '';

        if ($host === '' || ! preg_match('/^[a-z0-9.-]+$/', $host) || str_contains($host, '..')) {
            return '';
        }

        return $host;
    }

    /**
     * @return list<string>
     */
    public function hostsFor(Site $site, bool $withWww = true, bool $verifiedCustomOnly = false): array
    {
        $hosts = [Str::lower($site->slug.'.'.Site::baseDomain())];

        if ($site->custom_domain && (! $verifiedCustomOnly || $site->domain_verified_at)) {
            $custom = $this->normalizeHost(Site::normalizeDomain($site->custom_domain) ?? $site->custom_domain);

            if ($custom !== '') {
                $hosts[] = $custom;

                if ($withWww && ! str_starts_with($custom, 'www.')) {
                    $hosts[] = 'www.'.$custom;
                }
            }
        }

        return array_values(array_filter(array_unique($hosts), fn ($host) => ! $this->isAppHost($host)));
    }

    /**
     * @param  list<string>  $hosts
     * @return list<string>
     */
    public function expandHosts(array $hosts, bool $withWww = true): array
    {
        $expanded = [];

        foreach ($hosts as $host) {
            $host = $this->normalizeHost($host);

            if ($host === '' || $this->isAppHost($host)) {
                continue;
            }

            $expanded[$host] = true;

            if ($withWww && ! str_starts_with($host, 'www.')) {
                $expanded['www.'.$host] = true;
            }
        }

        return array_keys($expanded);
    }

    public function filePath(string $host, string $pagePath): string
    {
        $relative = trim($pagePath, '/');
        $segments = $relative === '' ? ['index'] : explode('/', $relative);

        $segments = array_map(function (string $segment) {
            $segment = preg_replace('/[^A-Za-z0-9._-]/', '-', $segment) ?: 'page';

            return in_array($segment, ['.', '..'], true) ? 'page' : $segment;
        }, $segments);

        return $this->basePath().'/'.$host.'/'.implode('/', $segments).'.html';
    }

    public function cachedHtml(Site $site, SitePage $page, string $host): ?string
    {
        if (! $this->enabled()) {
            return null;
        }

        $host = $this->normalizeHost($host);

        if ($host === '' || $this->isAppHost($host)) {
            return null;
        }

        $file = $this->filePath($host, $page->path);

        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    public function lastModified(Site $site, SitePage $page, string $host): ?int
    {
        $host = $this->normalizeHost($host);

        if ($host === '') {
            return null;
        }

        $file = $this->filePath($host, $page->path);

        return is_file($file) ? (int) filemtime($file) : null;
    }

    public function store(Site $site, SitePage $page, string $host, string $html): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $host = $this->normalizeHost($host);

        if ($host === '' || $this->isAppHost($host)) {
            return false;
        }

        $file = $this->filePath($host, $page->path);
        $tmp = $file.'.'.Str::random(8).'.tmp';

        try {
            File::ensureDirectoryExists(dirname($file), 0775, true);
            $this->ensureHeadersFile();
            file_put_contents($tmp, $html);
            @chmod($tmp, 0644);
            rename($tmp, $file);

            return true;
        } catch (\Throwable $e) {
            @unlink($tmp);
            Log::warning('Could not write static page cache', [
                'site' => $site->id,
                'page' => $page->id,
                'host' => $host,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function forgetSite(Site $site): void
    {
        $this->forgetHosts($this->hostsFor($site));
    }

    public function forgetForSiteChange(Site $site): void
    {
        $hosts = $this->hostsFor($site);

        $originalHosts = $this->expandHosts(array_filter([
            $site->getOriginal('slug')
                ? Str::lower($site->getOriginal('slug').'.'.Site::baseDomain())
                : null,
            $site->getOriginal('custom_domain'),
        ]));

        $this->forgetHosts(array_merge($hosts, $originalHosts));
    }

    public function forgetForSiteId(?int $siteId): void
    {
        if (! $siteId) {
            return;
        }

        if ($site = Site::find($siteId)) {
            $this->forgetSite($site);
        }
    }

    /**
     * Remove the cached files for one page without touching its siblings.
     * The old path is removed too so renaming a page never leaves a stale file.
     */
    public function forgetPage(?int $siteId, string $path, ?string $originalPath = null): void
    {
        if (! $siteId || ! ($site = Site::find($siteId))) {
            return;
        }

        $paths = array_values(array_unique(array_filter(
            [$path, $originalPath],
            fn ($value) => is_string($value) && $value !== ''
        )));

        foreach ($this->hostsFor($site) as $host) {
            foreach ($paths as $pagePath) {
                $file = $this->filePath($host, $pagePath);

                if (is_file($file)) {
                    @unlink($file);
                }
            }

            $directory = $this->basePath().'/'.$host;

            if (is_dir($directory) && File::allFiles($directory) === []) {
                File::deleteDirectory($directory);
            }
        }
    }

    /**
     * @param  list<string>  $hosts
     */
    public function forgetHosts(array $hosts): void
    {
        foreach ($this->expandHosts($hosts) as $host) {
            $directory = $this->basePath().'/'.$host;

            if (is_dir($directory)) {
                File::deleteDirectory($directory);
            }
        }
    }

    public function forgetAll(): void
    {
        if (is_dir($this->basePath())) {
            File::deleteDirectory($this->basePath());
        }
    }

    public function ensureHeadersFile(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $content = "<IfModule mod_headers.c>\nHeader set Cache-Control \"public, max-age=".$this->maxAge()."\"\n</IfModule>\n";
        $file = $this->basePath().'/.htaccess';

        try {
            File::ensureDirectoryExists($this->basePath(), 0775, true);

            if (! is_file($file) || file_get_contents($file) !== $content) {
                file_put_contents($file, $content);
                @chmod($file, 0644);
            }
        } catch (\Throwable $e) {
            Log::warning('Could not write static cache headers file', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array{files: int, bytes: int, last_modified: ?int, hosts: int}
     */
    public function statsFor(Site $site): array
    {
        $hosts = $this->hostsFor($site);
        $files = 0;
        $bytes = 0;
        $lastModified = null;

        foreach ($hosts as $host) {
            $directory = $this->basePath().'/'.$host;

            if (! is_dir($directory)) {
                continue;
            }

            foreach (File::allFiles($directory) as $file) {
                $files++;
                $bytes += $file->getSize();
                $lastModified = max($lastModified ?? 0, $file->getMTime());
            }
        }

        return [
            'files' => $files,
            'bytes' => $bytes,
            'last_modified' => $lastModified ?: null,
            'hosts' => count($hosts),
        ];
    }

    /**
     * @return array{files: int, bytes: int, hosts: int}
     */
    public function totals(): array
    {
        $files = 0;
        $bytes = 0;
        $base = $this->basePath();

        if (is_dir($base)) {
            foreach (File::allFiles($base) as $file) {
                if ($file->getFilename() === '.htaccess') {
                    continue;
                }

                $files++;
                $bytes += $file->getSize();
            }
        }

        return [
            'files' => $files,
            'bytes' => $bytes,
            'hosts' => is_dir($base) ? count(File::directories($base)) : 0,
        ];
    }

    /**
     * @return array{files: int, pages: int}
     */
    public function warm(Site $site, Renderer $renderer): array
    {
        if (! $this->enabled()) {
            return ['files' => 0, 'pages' => 0];
        }

        $site->loadMissing('user.subscription.plan');
        $access = app(PlanAccess::class);

        if (! $access->siteCanServe($site, false)) {
            return ['files' => 0, 'pages' => 0];
        }

        $this->ensureHeadersFile();

        $hosts = $this->hostsFor($site, true, true);
        $this->forgetHosts(array_values(array_diff($this->hostsFor($site), $hosts)));

        if (! $access->allowsCustomDomain($site->user)) {
            $baseHost = Str::lower($site->slug.'.'.Site::baseDomain());
            $this->forgetHosts(array_values(array_diff($hosts, [$baseHost])));
            $hosts = [$baseHost];
        }

        $files = 0;
        $pages = 0;

        foreach ($site->pages()->where('is_published', true)->get() as $page) {
            $html = $renderer->render($site, $page);
            $pages++;

            foreach ($hosts as $host) {
                if ($this->store($site, $page, $host, $html)) {
                    $files++;
                }
            }
        }

        return ['files' => $files, 'pages' => $pages];
    }
}
