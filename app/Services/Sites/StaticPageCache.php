<?php

namespace App\Services\Sites;

use App\Models\Site;
use App\Models\SitePage;
use App\Services\Templates\Renderer;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class StaticPageCache
{
    public function enabled(): bool
    {
        return (bool) config('sites.static_cache.enabled', true);
    }

    public function basePath(): string
    {
        return rtrim((string) config('sites.static_cache.path', public_path('static')), '/');
    }

    public function isAppHost(string $host): bool
    {
        return $host !== '' && $host === $this->normalizeHost(Site::appHost());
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
    public function hostsFor(Site $site, bool $withWww = true): array
    {
        $hosts = [Str::lower($site->slug.'.'.Site::baseDomain())];

        if ($site->custom_domain) {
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

    /**
     * @return array{files: int, pages: int}
     */
    public function warm(Site $site, Renderer $renderer): array
    {
        if (! $this->enabled()) {
            return ['files' => 0, 'pages' => 0];
        }

        $hosts = $this->hostsFor($site);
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
